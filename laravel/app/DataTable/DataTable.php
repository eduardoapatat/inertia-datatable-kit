<?php

declare(strict_types=1);

namespace App\DataTable;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use LogicException;
use stdClass;

/**
 * A server-side table: reads its state from the query string (?page=2&per_page=20) and
 * answers with Laravel's paginated resource shape (data, links, meta). What the table adds
 * (columns, row_key, per_page_options, max_sorts) goes inside meta, as Laravel's docs do with additional().
 * Return it from a route or pass it as an Inertia prop.
 *
 * @implements Arrayable<string, mixed>
 *
 * @phpstan-consistent-constructor
 */
abstract class DataTable implements Arrayable, Responsable
{
    /**
     * The ids of the columns of a to-many relation in this request: their value is a list.
     *
     * @var array<string, true>
     */
    private array $toMany = [];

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
        $sort = $this->sortFrom($request, $columns);
        $searchable = array_values(array_filter($columns, fn (Column $column): bool => $column->isSearchable()));
        $search = $searchable === [] ? '' : $this->searchFrom($request);
        $filters = $this->filtersFrom($request, $columns);

        $order = $sort !== [] ? $sort : SortItem::parseList($this->defaultSort());
        $query = $this->query();

        if ($this->touchesComputed($columns, $filters, $search === '' ? [] : $searchable, $order)) {
            $query = $this->wrap($query);
        }

        $model = $query->getModel();
        $relations = [];
        $this->toMany = [];

        foreach ($columns as $column) {
            if ($column->isFaceted() && ! $column->isFilterable()) {
                throw new LogicException(sprintf('Column "%s": a faceted column must be filterable.', $column->id));
            }

            if ($column->relation !== null) {
                if ($this->isToMany($this->relation($model, $column->relation, $column->id))) {
                    $this->checkToMany($column);
                    $this->toMany[$column->id] = true;
                }

                $relations[$column->relation] = $column->relation;
            }
        }

        // Each relation loads once for the whole page, never once per row.
        $query->with(array_values($relations));
        $this->applyFilters($query, $filters);
        $this->applySearch($query, $searchable, $search);
        $this->applySort($query, $order);

        $facets = [];

        foreach ($columns as $column) {
            if ($column->isFaceted()) {
                $facets[$column->id] = $this->facet($column, $filters, $searchable, $search);
            }
        }

        $paginator = $this->paginate($query, $perPage, $page)
            ->withQueryString()
            ->through(fn (Model $row): array => $this->row($row, $columns));

        // Laravel merges this meta into the paginator's one (array_merge_recursive).
        return JsonResource::collection($paginator)->additional(['meta' => [
            'per_page_options' => $perPageOptions,
            // So the frontend stops offering more sorts than the request may hold.
            'max_sorts' => $this->maxSorts(),
            // The zone of a datetime filter's days, so the frontend shows datetimes in the same one.
            'timezone' => $this->timezone(),
            // Only the requested sort: echoing the default one would show it as the user's choice,
            // and removing it would bring it back.
            'sort' => array_map(fn (SortItem $item): array => $item->toArray(), $sort),
            'filters' => array_map(fn (FilterItem $filter): array => $filter->toArray(), $filters),
            'search' => $search,
            'row_key' => $model->getKeyName(),
            'columns' => array_map(fn (Column $column): array => $column->toArray() + (isset($this->toMany[$column->id]) ? ['multiple' => true] : []), $columns),
            // An object even without facets: the frontend reads it by column id.
            'facets' => $facets === [] ? new stdClass : $facets,
        ]]);
    }

    /**
     * The sort when the request has none, in the same syntax as ?sort= ("-created_at,name").
     * It may use any attribute of the model, also one that is not a column of the table.
     */
    public function defaultSort(): string
    {
        return '';
    }

    /**
     * The time zone of the days in a datetime filter: "2026-12-17" runs from midnight to midnight
     * there. Return the user's when users are in other zones than the app.
     */
    public function timezone(): string
    {
        $zone = config('app.timezone', 'UTC');

        return is_string($zone) ? $zone : 'UTC';
    }

    /**
     * How many columns a request may sort by at once.
     */
    public function maxSorts(): int
    {
        $maxSorts = config('datatable.max_sorts', 3);

        return is_int($maxSorts) ? $maxSorts : 3;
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
     * The faceted row model: the rows of the table's query, the search and every filter but the
     * column's own, so the other options still show the rows they would add.
     *
     * @param  list<FilterItem>  $filters
     * @param  list<Column>  $searchable
     * @return list<array{value: int|string|bool|null, count: int}>|array{min: int|float|string|null, max: int|float|string|null, empty: int}
     */
    private function facet(Column $column, array $filters, array $searchable, string $search): array
    {
        $filters = array_values(array_filter($filters, fn (FilterItem $filter): bool => $filter->column->id !== $column->id));
        $query = $this->query();

        if ($column->isComputed() || $this->touchesComputed([$column, ...$searchable, ...array_map(fn (FilterItem $filter): Column => $filter->column, $filters)], $filters, $search === '' ? [] : $searchable, [])) {
            $query = $this->wrap($query);
        }

        $this->applyFilters($query, $filters);
        $this->applySearch($query, $searchable, $search);

        $counts = [];
        $empty = 0;

        if (isset($this->toMany[$column->id])) {
            $rows = $this->toManyCounts(clone $query, $column);
            // A scope, like the filters: the table's own orWhere stays one condition next to it.
            $empty = $query->withGlobalScope('datatable.facet', function (Builder $rows) use ($column): void {
                $this->whereOn($rows, $column, fn (Builder $where, string $value) => $this->whereNotEmpty($where, $value, false), not: true);
            })->count();
        } else {
            // One value per row: a relation value comes from the same subquery as its sort.
            $values = $column->relation === null
                ? $query->select($query->qualifyColumn($column->attribute).' as facet_value')
                : $query->select(['facet_value' => $this->relatedRows($query->getModel(), $column->relation, $column->attribute, $column->id)->limit(1)]);
            $facet = $query->getModel()->getConnection()->query()->fromSub($values, 'facet');

            if (in_array($column->type, [ColumnType::Number, ColumnType::Date, ColumnType::DateTime], true)) {
                // count() skips nulls: the difference is the rows without a value, in the same query.
                $bounds = $facet->selectRaw('min(facet_value) as min_value, max(facet_value) as max_value, count(*) - count(facet_value) as empty_count')->first();

                return [
                    'min' => $this->boundFrom($column, $bounds?->min_value),
                    'max' => $this->boundFrom($column, $bounds?->max_value),
                    'empty' => is_numeric($bounds?->empty_count) ? (int) $bounds->empty_count : 0,
                ];
            }

            $rows = $facet->select('facet_value')->selectRaw('count(*) as facet_count')->groupBy('facet_value')->get();
        }

        foreach ($rows as $row) {
            $count = is_numeric($row->facet_count) ? (int) $row->facet_count : 0;
            $value = $row->facet_value === null ? null : $this->valueOf($column, $row->facet_value);

            if ($value === null) {
                $empty += $row->facet_value === null ? $count : 0;

                continue;
            }

            // A stored value no option declares is not offered (valueOf passes it as it is).
            $key = var_export($value, true);
            $counts[$key] = ($counts[$key] ?? 0) + $count;
        }

        $values = $column->type === ColumnType::Boolean
            ? [true, false]
            : array_map(fn (ColumnOption $option): int|string => $option->value, $column->options());

        return [
            ...array_map(fn (int|string|bool $value): array => ['value' => $value, 'count' => $counts[var_export($value, true)] ?? 0], $values),
            ['value' => null, 'count' => $empty],
        ];
    }

    /**
     * Rows per related value of a to-many column: a row counts once in each value it has. The
     * existence query of whereHas() refers to the parent table by its name, so the filtered rows
     * are cross joined under that name and its correlation joins them (pivot, through table and
     * the constraints of the relation method included).
     *
     * @param  Builder<covariant Model>  $rows
     * @return Collection<int, stdClass>
     */
    private function toManyCounts(Builder $rows, Column $column): Collection
    {
        $model = $rows->getModel();
        $related = $this->relatedRows($model, (string) $column->relation, $column->attribute, $column->id)
            ->addSelect($model->getQualifiedKeyName().' as facet_row')
            ->crossJoinSub($rows, $model->getTable());

        return $model->getConnection()->query()
            ->fromSub($related, 'facet')
            ->select('facet_value')
            ->selectRaw('count(distinct facet_row) as facet_count')
            ->groupBy('facet_value')
            ->get();
    }

    /**
     * The lowest or highest value of a number or day facet; for an instant, its day in the
     * table's time zone, the zone the days of the filter are in.
     */
    private function boundFrom(Column $column, mixed $value): int|float|string|null
    {
        if ($value === null) {
            return null;
        }

        if ($column->type !== ColumnType::DateTime) {
            $bound = $this->valueOf($column, $value);

            return is_int($bound) || is_float($bound) || is_string($bound) ? $bound : null;
        }

        return $this->instantFrom($value)?->setTimezone(new DateTimeZone($this->timezone()))->format('Y-m-d');
    }

    /**
     * Whether the request filters, searches or sorts a computed column.
     *
     * @param  list<Column>  $columns
     * @param  list<FilterItem>  $filters
     * @param  list<Column>  $searched
     * @param  list<SortItem>  $sort
     */
    private function touchesComputed(array $columns, array $filters, array $searched, array $sort): bool
    {
        $computed = [];

        foreach ($columns as $column) {
            if ($column->isComputed()) {
                $computed[$column->id] = true;
            }
        }

        foreach ([...array_map(fn (FilterItem $filter): string => $filter->column->id, $filters), ...array_map(fn (Column $column): string => $column->id, $searched), ...array_map(fn (SortItem $item): string => $item->id, $sort)] as $id) {
            if (isset($computed[$id])) {
                return true;
            }
        }

        return false;
    }

    /**
     * SQL cannot use a select alias in WHERE (nor in an ORDER BY expression on Postgres): over
     * the query as a derived table, a computed value is a column like any other. Named as the
     * table, so qualified columns and the correlations of relation subqueries still resolve; the
     * scopes of the query already ran inside it.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<Model>
     */
    private function wrap(Builder $query): Builder
    {
        $model = $query->getModel();

        return $model->newQueryWithoutScopes()->fromSub($query, $model->getTable());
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
     * The requested search, trimmed and cut at config('datatable.max_search_length').
     */
    private function searchFrom(Request $request): string
    {
        return $this->textFrom($request->query($this->parameter('search')), 'datatable.max_search_length') ?? '';
    }

    /**
     * Text from the query string, trimmed and cut at the configured length. A NUL byte or invalid
     * UTF-8 makes it no text at all: Postgres rejects both, SQLite cuts at NUL and MySQL reads
     * the bytes its own way, so the same request would find other rows on each database.
     */
    private function textFrom(mixed $value, string $maxLengthKey): ?string
    {
        if (! is_string($value) || str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8')) {
            return null;
        }

        $maxLength = config($maxLengthKey, 100);
        $text = trim(mb_substr(trim($value), 0, is_int($maxLength) ? $maxLength : 100));

        return $text === '' ? null : $text;
    }

    /**
     * One filter per filterable column, in the order of the columns: ?filter[name]=mesa. A value
     * the column type cannot take (a list or an operator on a text column) drops the filter.
     *
     * @param  list<Column>  $columns
     * @return list<FilterItem>
     */
    private function filtersFrom(Request $request, array $columns): array
    {
        $values = $request->query($this->parameter('filter'));

        if (! is_array($values)) {
            return [];
        }

        $filters = [];

        foreach ($columns as $column) {
            if (! $column->isFilterable()) {
                continue;
            }

            $raw = $values[$column->id] ?? null;
            // ?filter[col][empty]=true|false sits next to the array form of any type.
            $empty = is_array($raw) ? $this->booleanFrom($raw['empty'] ?? null) : null;

            $value = match ($column->type) {
                ColumnType::Number => NumberRange::parse($raw),
                ColumnType::Boolean => $this->booleanFrom($raw),
                ColumnType::Text => $this->textFrom($raw, 'datatable.max_filter_length'),
                ColumnType::Option => $this->optionsFrom($column, $raw),
                ColumnType::Date, ColumnType::DateTime => DateRange::parse($raw),
            };

            if ($value !== null || $empty !== null) {
                $filters[] = new FilterItem($column, $value, $empty);
            }
        }

        return $filters;
    }

    /**
     * The declared options among ?filter[status]=draft or ?filter[status][]=draft&…, in the order
     * of the options and once each. Only list items count: [empty] sits next to them.
     *
     * @return non-empty-list<int|string>|null
     */
    private function optionsFrom(Column $column, mixed $raw): ?array
    {
        $requested = match (true) {
            is_string($raw) => [$raw],
            is_array($raw) => array_filter($raw, fn (mixed $value, int|string $key): bool => is_int($key) && is_string($value), ARRAY_FILTER_USE_BOTH),
            default => [],
        };
        $requested = array_map(trim(...), $requested);
        $values = [];

        foreach ($column->options() as $option) {
            foreach ($requested as $value) {
                if ($option->is($value)) {
                    $values[] = $option->value;

                    break;
                }
            }
        }

        return $values === [] ? null : $values;
    }

    /**
     * true/false, or 1/0 as an HTML checkbox sends them; anything else is no boolean.
     */
    private function booleanFrom(mixed $value): ?bool
    {
        return match (is_string($value) ? trim($value) : null) {
            'true', '1' => true,
            'false', '0' => false,
            default => null,
        };
    }

    /**
     * Every filter must hold. Like the search, it goes in as a scope so the table's own
     * conditions keep their meaning.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<FilterItem>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if ($filters === []) {
            return;
        }

        $query->withGlobalScope('datatable.filters', function (Builder $query) use ($filters): void {
            foreach ($filters as $filter) {
                // One group per column: its OR (a range or the rows without a value) stays inside it.
                $query->where(function (Builder $where) use ($filter): void {
                    $type = $filter->column->type;
                    $notEmpty = fn (Builder $query, string $column) => $this->whereNotEmpty($query, $column, $type === ColumnType::Text);

                    if ($filter->value !== null) {
                        $this->whereOn($where, $filter->column, fn (Builder $query, string $column) => $this->whereValue($query, $column, $type, $filter->value));
                    }

                    // Empty is "no value": with a relation, also no related row at all.
                    if ($filter->empty === true) {
                        // With a value, empty adds its rows: "between 10 and 100" AND "empty" never holds.
                        $this->whereOn($where, $filter->column, $notEmpty, $filter->value === null ? 'and' : 'or', not: true);
                    } elseif ($filter->empty === false) {
                        $this->whereOn($where, $filter->column, $notEmpty);
                    }
                });
            }
        });
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  string|NumberRange|DateRange|bool|non-empty-list<int|string>  $value
     */
    private function whereValue(Builder $query, string $column, ColumnType $type, string|NumberRange|DateRange|bool|array $value): void
    {
        if ($value instanceof DateRange) {
            // The day after the last one, exclusive: the last day counts whole, up to 23:59:59.
            [$from, $until] = $type === ColumnType::DateTime
                ? $value->instants(new DateTimeZone($this->timezone()), $this->storageTimezone())
                : $value->days();

            if ($from !== null) {
                $query->where($column, '>=', $from);
            }

            if ($until !== null) {
                $query->where($column, '<', $until);
            }

            return;
        }

        if (is_array($value)) {
            $query->whereIn($column, $value);

            return;
        }

        if ($value instanceof NumberRange) {
            if ($value->min !== null) {
                $this->whereNumber($query, $column, '>=', $value->min);
            }

            if ($value->max !== null) {
                $this->whereNumber($query, $column, '<=', $value->max);
            }

            return;
        }

        if (is_bool($value)) {
            $query->where($column, $value);

            return;
        }

        $this->whereContains($query, $column, $value);
    }

    /**
     * A condition on the column: on the model's own one, or on the related one inside whereHas(),
     * which applies the constraints of the relation method. With not, the condition must not
     * hold: for a relation, no related row may meet it, so a row without one passes.
     *
     * @param  Builder<covariant Model>  $query
     * @param  Closure(Builder<covariant Model>, string): void  $condition  receives the qualified column
     * @param  'and'|'or'  $boolean
     */
    private function whereOn(Builder $query, Column $column, Closure $condition, string $boolean = 'and', bool $not = false): void
    {
        if ($column->relation === null) {
            $nested = fn (Builder $where) => $condition($where, $where->qualifyColumn($column->attribute));
            $not ? $query->whereNot($nested, boolean: $boolean) : $query->where($nested, boolean: $boolean);

            return;
        }

        // The related query qualifies with its alias: Eloquent renames the table of a self-referencing relation.
        $query->has($column->relation, $not ? '<' : '>=', 1, $boolean, fn (Builder $related) => $condition($related, $related->qualifyColumn($column->attribute)));
    }

    /**
     * A value: not NULL, and for text also not '' (a blank SKU and a missing one are the same to a user).
     *
     * @param  Builder<covariant Model>  $query
     */
    private function whereNotEmpty(Builder $query, string $column, bool $isText): void
    {
        $query->whereNotNull($column);

        if ($isText) {
            $query->where($column, '<>', '');
        }
    }

    /**
     * Every word must appear in some searchable column. It goes in as a scope so Eloquent groups
     * the table's own conditions: "stock = 0 or price > 1000" stays one condition next to it.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<Column>  $columns
     */
    private function applySearch(Builder $query, array $columns, string $search): void
    {
        $maxWords = config('datatable.max_search_words', 10);
        $words = preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_slice(array_values(array_unique($words)), 0, is_int($maxWords) ? $maxWords : 10);

        if ($columns === [] || $words === []) {
            return;
        }

        $query->withGlobalScope('datatable.search', function (Builder $query) use ($columns, $words): void {
            foreach ($words as $word) {
                $number = NumberValue::parse($word);

                $query->where(function (Builder $group) use ($columns, $word, $number): void {
                    foreach ($columns as $column) {
                        if ($column->type === ColumnType::Number) {
                            if ($number !== null) {
                                $this->whereOn($group, $column, fn (Builder $where, string $qualified) => $this->whereNumber($where, $qualified, '=', $number), 'or');
                            }

                            continue;
                        }

                        if ($column->type === ColumnType::Option) {
                            // Labels are what the user sees, and they are only known here, translated.
                            $matches = array_filter($column->options(), fn (ColumnOption $option): bool => str_contains(mb_strtolower($option->label), $word));

                            if ($matches !== []) {
                                $values = array_map(fn (ColumnOption $option): int|string => $option->value, array_values($matches));
                                $this->whereOn($group, $column, function (Builder $where, string $qualified) use ($values): void {
                                    $where->whereIn($qualified, $values);
                                }, 'or');
                            }

                            continue;
                        }

                        $this->whereOn($group, $column, fn (Builder $where, string $qualified) => $this->whereContains($where, $qualified, $word), 'or');
                    }

                    // A word no searchable column can take (text on number columns only) matches no row:
                    // an empty group would match them all.
                    if ($group->getQuery()->wheres === []) {
                        $group->whereRaw('0 = 1');
                    }
                });
            }
        });
    }

    /**
     * Postgres types a parameter by its column, so 1.5 or a number over its range fails on an
     * integer column instead of matching nothing. There the number goes as numeric, which
     * compares with any column type; MySQL converts on its own.
     *
     * @param  Builder<covariant Model>  $query
     * @param  '='|'>='|'<='  $operator
     */
    private function whereNumber(Builder $query, string $column, string $operator, NumberValue $number): void
    {
        $driver = $query->getModel()->getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            $query->where($column, $operator, new Expression('?::numeric'));
            $query->getQuery()->addBinding($number->text, 'where');

            return;
        }

        // PDO sends a decimal to SQLite as text, and a computed value (a column of the wrapped
        // query) has no numeric affinity to convert it: there 31 <= '4.5' would hold.
        if ($driver === 'sqlite') {
            $query->where($column, $operator, new Expression('cast(? as numeric)'));
            $query->getQuery()->addBinding($number->text, 'where');

            return;
        }

        $query->where($column, $operator, $number->value);
    }

    /**
     * Case-insensitive "contains", with the user's % and _ matched literally. Laravel's
     * whereLike() escapes nothing and SQLite has no default escape character in LIKE, so
     * SQLite gets an explicit ESCAPE.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function whereContains(Builder $query, string $column, string $value): void
    {
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value).'%';

        if ($query->getModel()->getConnection()->getDriverName() === 'sqlite') {
            // Raw SQL with a safe identifier: the column is a searchable one and wrap() quotes it.
            // @phpstan-ignore argument.type
            $query->whereRaw($query->getGrammar()->wrap($column)." like ? escape '\\'", [$pattern]);

            return;
        }

        $query->whereLike($column, $pattern);
    }

    /**
     * The requested sort, keeping only sortable columns, the first mention of each and at most maxSorts().
     *
     * @param  list<Column>  $columns
     * @return list<SortItem>
     */
    private function sortFrom(Request $request, array $columns): array
    {
        $value = $request->query($this->parameter('sort'));

        if (! is_string($value)) {
            return [];
        }

        $sortable = [];

        foreach ($columns as $column) {
            if ($column->isSortable()) {
                $sortable[$column->id] = true;
            }
        }

        $sort = [];

        foreach (SortItem::parseList($value) as $item) {
            if (count($sort) >= $this->maxSorts()) {
                break;
            }

            if (isset($sortable[$item->id]) && ! isset($sort[$item->id])) {
                $sort[$item->id] = $item;
            }
        }

        return array_values($sort);
    }

    /**
     * Rows without a value go last in both directions, like a spreadsheet: each database puts
     * NULL somewhere else (first in MySQL and SQLite, last in Postgres) and MySQL has no NULLS
     * LAST, so "column IS NULL" goes first. The primary key breaks the ties, in the direction of
     * the first column, so offset pagination never repeats or skips a row.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<SortItem>  $sort
     */
    private function applySort(Builder $query, array $sort): void
    {
        $model = $query->getModel();
        $key = $model->getKeyName();
        $isKeySorted = false;

        foreach ($sort as $item) {
            if (str_contains($item->id, '.')) {
                $this->sortByRelation($query, $item);

                continue;
            }

            $column = $model->qualifyColumn($item->id);

            // Raw SQL with a safe identifier: the id passed the sortable allow-list (or comes from
            // defaultSort(), written by the developer) and wrap() quotes it for this database.
            // @phpstan-ignore argument.type
            $query->orderByRaw($query->getGrammar()->wrap($column).' is null')
                ->orderBy($column, $item->desc ? 'desc' : 'asc');

            $isKeySorted = $isKeySorted || $item->id === $key;
        }

        if (! $isKeySorted) {
            $query->orderBy($model->getQualifiedKeyName(), ($sort[0] ?? null)?->desc ? 'desc' : 'asc');
        }
    }

    /**
     * A correlated subquery per row, not a join: a join repeats or mixes rows and leaves
     * columns like id ambiguous. The subqueries take the related rows that have a value, with
     * the constraints of the relation method, as whereHas() does; "has one" goes first, so a
     * row without a value (or without a related row) goes last in both directions.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function sortByRelation(Builder $query, SortItem $item): void
    {
        [$name, $attribute] = explode('.', $item->id, 2);
        $model = $query->getModel();

        if ($this->isToMany($this->relation($model, $name, $item->id))) {
            throw new LogicException(sprintf('Column "%s": a column of the to-many relation %s() cannot be sorted.', $item->id, $name));
        }

        $query->orderBy($this->relatedRows($model, $name, $attribute, $item->id)->select(new Expression('count(*) > 0')), 'desc');
        $query->orderBy($this->relatedRows($model, $name, $attribute, $item->id)->limit(1), $item->desc ? 'desc' : 'asc');
    }

    /**
     * The related rows of each row that have a value, selecting it: correlated to the outer
     * query, with the constraints of the relation method, as whereHas() does.
     *
     * @return Builder<Model>
     */
    private function relatedRows(Model $model, string $name, string $attribute, string $columnId): Builder
    {
        // A new relation each time: a self-referencing one renames the table of its related model.
        $relation = $this->relation($model, $name, $columnId);
        $rows = $relation->getRelationExistenceQuery($relation->getRelated()->newQuery(), $model->newQuery())
            ->mergeConstraintsFrom($relation->getQuery());
        $column = $rows->qualifyColumn($attribute);

        return $rows->whereNotNull($column)->select($column.' as facet_value');
    }

    /**
     * The to-one relation a column reads, checked once per request: the message names what to use.
     *
     * @return BelongsTo<Model, Model>|HasOne<Model, Model>|HasOneThrough<Model, Model, Model>|MorphOne<Model, Model>|HasMany<Model, Model>|MorphMany<Model, Model>|BelongsToMany<Model, Model>|HasManyThrough<Model, Model, Model>
     */
    private function relation(Model $model, string $name, string $columnId): BelongsTo|HasOne|HasOneThrough|MorphOne|HasMany|MorphMany|BelongsToMany|HasManyThrough
    {
        if (! method_exists($model, $name)) {
            throw new LogicException(sprintf('Column "%s": %s has no relation %s().', $columnId, $model::class, $name));
        }

        /** @var mixed $relation */
        $relation = Relation::noConstraints(fn (): mixed => $model->{$name}());

        if (! $relation instanceof Relation) {
            throw new LogicException(sprintf('Column "%s": %s::%s() does not return a relation.', $columnId, $model::class, $name));
        }

        // A morphTo has no single related table to read from.
        if ($relation instanceof MorphTo || ! ($relation instanceof BelongsTo || $relation instanceof HasOne || $relation instanceof HasOneThrough || $relation instanceof MorphOne
            || $relation instanceof HasMany || $relation instanceof MorphMany || $relation instanceof BelongsToMany || $relation instanceof HasManyThrough)) {
            throw new LogicException(sprintf(
                'Column "%s": %s() is a %s relation; use belongsTo, hasOne, hasOneThrough, morphOne, hasMany, morphMany, belongsToMany or hasManyThrough.',
                $columnId,
                $name,
                substr((string) strrchr($relation::class, '\\'), 1),
            ));
        }

        return $relation;
    }

    private function isToMany(object $relation): bool
    {
        return $relation instanceof HasMany || $relation instanceof MorphMany || $relation instanceof BelongsToMany || $relation instanceof HasManyThrough;
    }

    /**
     * A list of values can be filtered ("some value is …") and searched, but it has no single
     * value to sort by, and a range or a day of a list has no meaning a filter could keep.
     */
    private function checkToMany(Column $column): void
    {
        if ($column->type !== ColumnType::Option && $column->type !== ColumnType::Text) {
            throw new LogicException(sprintf('Column "%s": a %s column cannot read the to-many relation %s(); use an option or a text column, whose filter takes a list.', $column->id, $column->type->value, $column->relation));
        }

        if ($column->isSortable()) {
            throw new LogicException(sprintf('Column "%s": a column of the to-many relation %s() cannot be sorted.', $column->id, $column->relation));
        }
    }

    /**
     * The distinct values of a to-many column: the declared options in their order, then the
     * values no option declares; text sorted. Rows without a value are left out.
     *
     * @param  iterable<mixed>  $related
     * @return list<mixed>
     */
    private function listOf(Column $column, iterable $related): array
    {
        $values = [];

        foreach ($related as $model) {
            $value = $model instanceof Model ? $this->valueOf($column, $model->getAttribute($column->attribute)) : null;

            if ($value !== null && ! ($column->type === ColumnType::Text && $value === '') && ! in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        $byText = fn (mixed $a, mixed $b): int => strcmp(is_scalar($a) ? (string) $a : '', is_scalar($b) ? (string) $b : '');

        if ($column->type === ColumnType::Text) {
            usort($values, $byText);

            return $values;
        }

        $declared = array_values(array_filter(
            array_map(fn (ColumnOption $option): int|string => $option->value, $column->options()),
            fn (int|string $option): bool => in_array($option, $values, true),
        ));
        $unknown = array_values(array_filter($values, fn (mixed $value): bool => ! in_array($value, $declared, true)));
        usort($unknown, $byText);

        return [...$declared, ...$unknown];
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
            if (isset($this->toMany[$column->id])) {
                $related = $model->getRelationValue((string) $column->relation);
                $row[$column->id] = $this->listOf($column, is_iterable($related) ? $related : []);

                continue;
            }

            if ($column->isComputed() && ! array_key_exists($column->attribute, $model->getAttributes())) {
                throw new LogicException(sprintf('Column "%s": computed, but query() does not select it; add it with withCount(), withSum() or addSelect().', $column->id));
            }

            $source = $column->relation === null ? $model : $model->getRelationValue($column->relation);
            $row[$column->id] = $this->valueOf($column, $source instanceof Model ? $source->getAttribute($column->attribute) : null);
        }

        return $row;
    }

    /**
     * The JSON shape comes from the column type, not from the database: without a model cast
     * MySQL and SQLite give booleans as 0/1, and MySQL and Postgres give decimals as strings.
     */
    private function valueOf(Column $column, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($column->type) {
            ColumnType::Number => $this->numberFrom($value),
            ColumnType::Boolean => is_bool($value) ? $value : $this->booleanFromDatabase($value),
            ColumnType::Text => $value,
            // The value as declared in the options; one they do not know goes as it is.
            ColumnType::Option => $column->optionFor($value)->value ?? ($value instanceof BackedEnum ? $value->value : $value),
            ColumnType::Date => $this->dayFrom($value),
            // In UTC, as ISO 8601: any JavaScript engine reads it and shows it in the user's zone.
            ColumnType::DateTime => $this->instantFrom($value)?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        };
    }

    /**
     * The day as it is, never through a time zone: the "date" cast gives midnight in the app's
     * zone, which in UTC is still the day before in America.
     */
    private function dayFrom(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 ? substr($value, 0, 10) : null;
    }

    /**
     * A stored instant; one without an offset is in the zone Laravel writes it in.
     */
    private function instantFrom(mixed $value): ?DateTimeImmutable
    {
        try {
            $instant = $value instanceof DateTimeInterface
                ? DateTimeImmutable::createFromInterface($value)
                : (is_string($value) ? new DateTimeImmutable($value, $this->storageTimezone()) : null);
        } catch (Exception) {
            return null;
        }

        return $instant;
    }

    /**
     * The zone Laravel writes dates in, and so the one a value without an offset is in.
     */
    private function storageTimezone(): DateTimeZone
    {
        $zone = config('app.timezone', 'UTC');

        return new DateTimeZone(is_string($zone) ? $zone : 'UTC');
    }

    /**
     * A number that is not finite is none: SQLite keeps one over the double range as Infinity,
     * which JSON cannot hold, and it would break every response of the table.
     */
    private function numberFrom(mixed $value): int|float|null
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            $integer = filter_var($value, FILTER_VALIDATE_INT);
            $value = $integer !== false ? $integer : (float) $value;
        }

        return is_int($value) || (is_float($value) && is_finite($value)) ? $value : null;
    }

    private function booleanFromDatabase(mixed $value): ?bool
    {
        return match ($value) {
            1, '1', 't', 'true' => true,
            0, '0', 'f', 'false' => false,
            default => null,
        };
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
