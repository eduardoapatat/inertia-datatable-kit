<?php

declare(strict_types=1);

namespace App\DataTable;

/**
 * One value an option column can hold, with the text the user sees for it.
 */
final readonly class ColumnOption
{
    public function __construct(
        public int|string $value,
        public string $label,
    ) {}

    /**
     * Values are compared as text: the query string gives "1" for the option 1, and PHP turns
     * the array key '10' into the integer 10.
     */
    public function is(mixed $value): bool
    {
        return (is_string($value) || is_int($value)) && (string) $value === (string) $this->value;
    }

    /**
     * @return array{value: int|string, label: string}
     */
    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label];
    }
}
