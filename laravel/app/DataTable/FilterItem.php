<?php

declare(strict_types=1);

namespace App\DataTable;

/**
 * One applied column filter, in TanStack Table's ColumnFilter shape ({id, value}). The value
 * takes the shape of TanStack's built-in filter for the column type: text → a string.
 */
final readonly class FilterItem
{
    public function __construct(
        public Column $column,
        public string $value,
    ) {}

    /**
     * @return array{id: string, value: string}
     */
    public function toArray(): array
    {
        return ['id' => $this->column->id, 'value' => $this->value];
    }
}
