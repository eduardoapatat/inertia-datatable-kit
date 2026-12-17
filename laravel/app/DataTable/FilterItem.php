<?php

declare(strict_types=1);

namespace App\DataTable;

/**
 * One applied column filter, in TanStack Table's ColumnFilter shape ({id, value}). The value
 * takes the shape of TanStack's built-in filter for the column type: text → a string (like
 * includesString), number → [min, max] (like inNumberRange).
 */
final readonly class FilterItem
{
    public function __construct(
        public Column $column,
        public string|NumberRange $value,
    ) {}

    /**
     * @return array{id: string, value: string|array{int|float|null, int|float|null}}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->column->id,
            'value' => $this->value instanceof NumberRange ? $this->value->toArray() : $this->value,
        ];
    }
}
