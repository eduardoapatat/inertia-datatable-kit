<?php

declare(strict_types=1);

namespace App\DataTable;

use Illuminate\Support\Str;
use LogicException;

/**
 * A column of the table: what the data is, not how it looks. Presentation belongs to the frontend.
 */
final class Column
{
    private ?string $label = null;

    private bool $sortable = false;

    private bool $searchable = false;

    private bool $filterable = false;

    private function __construct(
        public readonly string $id,
        public readonly ColumnType $type,
    ) {}

    public static function text(string $id): self
    {
        return new self($id, ColumnType::Text);
    }

    public static function number(string $id): self
    {
        return new self($id, ColumnType::Number);
    }

    /**
     * The text shown for the column. It goes through __(), like the default one
     * ("released_on" → "Released On"), so it can be translated in lang/{locale}.json.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Allows ?sort= by this column. Opt-in, like an allow-list: sorting by a column
     * without an index can be slow on a big table.
     */
    public function sortable(bool $sortable = true): self
    {
        $this->sortable = $sortable;

        return $this;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /**
     * Includes the column in the global search (?search=…): every word must appear in some
     * searchable column. Text only for now: a number is searched by exact value, which comes
     * with the number filters.
     */
    public function searchable(bool $searchable = true): self
    {
        if ($searchable && $this->type !== ColumnType::Text) {
            throw new LogicException(sprintf(
                'Column "%s": only text columns are searchable for now; searching numbers comes with the number filters.',
                $this->id,
            ));
        }

        $this->searchable = $searchable;

        return $this;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * Allows ?filter[id]=… with the operator implied by the type: a text column keeps the rows
     * that contain the value. Text only for now: the other types come with their own filters.
     */
    public function filterable(bool $filterable = true): self
    {
        if ($filterable && $this->type !== ColumnType::Text) {
            throw new LogicException(sprintf(
                'Column "%s": only text columns are filterable for now; filtering numbers comes with the number filters.',
                $this->id,
            ));
        }

        $this->filterable = $filterable;

        return $this;
    }

    public function isFilterable(): bool
    {
        return $this->filterable;
    }

    /**
     * @return array{id: string, type: string, label: string, sortable: bool, searchable: bool, filterable: bool}
     */
    public function toArray(): array
    {
        $label = __($this->label ?? Str::headline($this->id));

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'label' => is_string($label) ? $label : $this->id,
            'sortable' => $this->sortable,
            'searchable' => $this->searchable,
            'filterable' => $this->filterable,
        ];
    }
}
