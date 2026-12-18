<?php

declare(strict_types=1);

namespace App\DataTable;

/**
 * One applied column filter, in TanStack Table's ColumnFilter shape ({id, value}). The value
 * takes the shape of TanStack's built-in filter for the column type: text → a string (like
 * includesString), number → [min, max] (like inNumberRange), boolean → true/false (like
 * equals), option → the values in the order of the options (like arrIncludesSome), date → [from, to] as
 * YYYY-MM-DD. "empty" goes next to it only when requested: true keeps the rows without a value
 * (added with OR to a range), false only those with one.
 */
final readonly class FilterItem
{
    public function __construct(
        public Column $column,
        /** @var string|NumberRange|DateRange|bool|non-empty-list<int|string>|null */
        public string|NumberRange|DateRange|bool|array|null $value,
        public ?bool $empty = null,
    ) {}

    /**
     * @return array{id: string, value: string|bool|array{int|float|null, int|float|null}|array{?string, ?string}|non-empty-list<int|string>|null, empty?: bool}
     */
    public function toArray(): array
    {
        $filter = [
            'id' => $this->column->id,
            'value' => $this->value instanceof NumberRange || $this->value instanceof DateRange ? $this->value->toArray() : $this->value,
        ];

        if ($this->empty !== null) {
            $filter['empty'] = $this->empty;
        }

        return $filter;
    }
}
