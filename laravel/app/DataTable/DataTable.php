<?php

declare(strict_types=1);

namespace App\DataTable;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use LogicException;

/**
 * A server-side table: reads its state from the query string (?page=2&per_page=20) and
 * answers with Laravel's paginated resource shape (data, links, meta). What the table adds
 * (columns, row_key, per_page_options) goes inside meta, as Laravel's docs do with additional().
 * Return it from a route or pass it as an Inertia prop.
 *
 * @implements Arrayable<string, mixed>
 *
 * @phpstan-consistent-constructor
 */
abstract class DataTable implements Arrayable, Responsable
{
    /**
     * @return Builder<covariant Model>
     */
    abstract public function query(): Builder;

    /**
     * @return list<Column>
     */
    abstract public function columns(): array;

    /**
     * Prefix of the query parameters ("users" → users_page), for pages with more than one table.
     */
    public function name(): ?string
    {
        return null;
    }

    /**
     * Rows per page when the request does not ask for an allowed size. It must be one of perPageOptions().
     */
    public function perPage(): int
    {
        $perPage = config('datatable.per_page');

        if (! is_int($perPage)) {
            throw new LogicException(sprintf(
                '%s: config datatable.per_page must be an integer. Copy config/datatable.php or override perPage().',
                static::class,
            ));
        }

        return $perPage;
    }

    /**
     * The page sizes a request may ask for (?per_page=…).
     *
     * @return list<int>
     */
    public function perPageOptions(): array
    {
        $options = config('datatable.per_page_options');

        if (! is_array($options) || ! array_is_list($options) || array_filter($options, fn (mixed $option): bool => ! is_int($option)) !== []) {
            throw new LogicException(sprintf(
                '%s: config datatable.per_page_options must be a list of integers. Copy config/datatable.php or override perPageOptions().',
                static::class,
            ));
        }

        /** @var list<int> $options */
        return $options;
    }

    public static function make(mixed ...$arguments): static
    {
        return new static(...$arguments);
    }

    public function toResource(Request $request): AnonymousResourceCollection
    {
        $columns = $this->columns();
        $perPageOptions = $this->validPerPageOptions();
        $perPage = $this->perPageFrom($request, $perPageOptions);
        $page = $this->positiveInteger($request->query($this->parameter('page'))) ?? 1;

        $query = $this->query();
        $model = $query->getModel();
        // Offset pagination needs a total order: without it a row can repeat or vanish between pages.
        $query->orderBy($model->getQualifiedKeyName());

        $paginator = $this->paginate($query, $perPage, $page)
            ->withQueryString()
            ->through(fn (Model $row): array => $this->row($row, $columns));

        // Laravel merges this meta into the paginator's one (array_merge_recursive).
        return JsonResource::collection($paginator)->additional(['meta' => [
            'per_page_options' => $perPageOptions,
            'row_key' => $model->getKeyName(),
            'columns' => array_map(fn (Column $column): array => $column->toArray(), $columns),
        ]]);
    }

    /**
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse
    {
        return $this->toResource($request)->toResponse($request);
    }

    /**
     * The same payload as the response: what an Inertia prop receives.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        /** @var Request $request */
        $request = app('request');

        /** @var array<string, mixed> */
        return $this->toResponse($request)->getData(true);
    }

    /**
     * A page past the last one (the rows shrank while the link stayed) shows the last page.
     *
     * @param  Builder<covariant Model>  $query
     * @return LengthAwarePaginator<int, Model>
     */
    private function paginate(Builder $query, int $perPage, int $page): LengthAwarePaginator
    {
        $pageName = $this->parameter('page');
        $paginator = (clone $query)->paginate($perPage, ['*'], $pageName, $page);

        if ($paginator->currentPage() > $paginator->lastPage()) {
            return $query->paginate($perPage, ['*'], $pageName, $paginator->lastPage(), $paginator->total());
        }

        return $paginator;
    }

    /**
     * The row key and the declared columns only: never every attribute of the model.
     *
     * @param  list<Column>  $columns
     * @return array<string, mixed>
     */
    private function row(Model $model, array $columns): array
    {
        $row = [$model->getKeyName() => $model->getKey()];

        foreach ($columns as $column) {
            $row[$column->id] = $model->getAttribute($column->id);
        }

        return $row;
    }

    /**
     * @param  list<int>  $options
     */
    private function perPageFrom(Request $request, array $options): int
    {
        $requested = $this->positiveInteger($request->query($this->parameter('per_page')));

        if ($requested !== null && in_array($requested, $options, true)) {
            return $requested;
        }

        $default = $this->perPage();

        if (! in_array($default, $options, true)) {
            throw new LogicException(sprintf(
                '%s: the default per page (%d) must be one of the per page options [%s]. Override perPage() or change config/datatable.php.',
                static::class, $default, implode(', ', $options),
            ));
        }

        return $default;
    }

    /**
     * @return list<int>
     */
    private function validPerPageOptions(): array
    {
        $options = $this->perPageOptions();

        if ($options === [] || array_filter($options, fn (int $option): bool => $option < 1) !== []) {
            throw new LogicException(sprintf(
                '%s: the per page options must be a non-empty list of positive integers. Override perPageOptions() or copy config/datatable.php.',
                static::class,
            ));
        }

        return $options;
    }

    private function parameter(string $key): string
    {
        $name = $this->name();

        return $name === null ? $key : "{$name}_{$key}";
    }

    private function positiveInteger(mixed $value): ?int
    {
        $integer = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return is_int($integer) ? $integer : null;
    }
}
