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

    public static function boolean(string $id): self
    {
        return new self($id, ColumnType::Boolean);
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
     * searchable column. A text column matches when it contains the word; a number column when
     * the word is a number equal to its value (searching "30" should not find 130 or 300).
     */
    public function searchable(bool $searchable = true): self
    {
        if ($searchable && $this->type === ColumnType::Boolean) {
            throw new LogicException(sprintf('Column "%s": a boolean column cannot be searched; make it filterable instead.', $this->id));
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
     * that contain the value (?filter[name]=mesa); a number column, the rows inside an inclusive
     * range (?filter[price][gte]=10&filter[price][lte]=100, or ?filter[price]=10 for one value); a
     * boolean column, the rows with that value (?filter[featured]=true). Every type also takes
     * ?filter[id][empty]=true|false: only the rows without a value, or only those with one.
     */
    public function filterable(bool $filterable = true): self
    {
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
