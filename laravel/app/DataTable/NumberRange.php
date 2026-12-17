<?php

declare(strict_types=1);

namespace App\DataTable;

/**
 * An inclusive range with optional bounds, like the value of TanStack Table's inNumberRange
 * filter: [min, max], null for an open bound.
 */
final readonly class NumberRange
{
    private function __construct(
        public ?NumberValue $min,
        public ?NumberValue $max,
    ) {}

    /**
     * ?filter[price]=10 (one value) or ?filter[price][gte]=10&filter[price][lte]=100. An invalid
     * bound is left out and the other one stays; swapped bounds are put in order, as TanStack does.
     */
    public static function parse(mixed $value): ?self
    {
        if (is_string($value)) {
            $number = NumberValue::parse($value);

            return $number === null ? null : new self($number, $number);
        }

        if (! is_array($value)) {
            return null;
        }

        $min = NumberValue::parse($value['gte'] ?? null);
        $max = NumberValue::parse($value['lte'] ?? null);

        if ($min === null && $max === null) {
            return null;
        }

        return $min !== null && $max !== null && $min->value > $max->value ? new self($max, $min) : new self($min, $max);
    }

    /**
     * @return array{int|float|null, int|float|null}
     */
    public function toArray(): array
    {
        return [$this->min?->value, $this->max?->value];
    }
}
