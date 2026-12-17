<?php

declare(strict_types=1);

namespace App\DataTable;

/**
 * A number read from the query string: only plain decimals ("-12", "3.5"), never exponents,
 * INF, hexadecimal or decimal commas, which each database reads in its own way.
 */
final readonly class NumberValue
{
    private const MAX_LENGTH = 20;

    /**
     * @param  numeric-string  $text  as written, for the SQL binding
     */
    private function __construct(
        public string $text,
        public int|float $value,
    ) {}

    public static function parse(mixed $value): ?self
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim($value);

        if (! is_numeric($text) || strlen($text) > self::MAX_LENGTH || preg_match('/^-?\d+(\.\d+)?$/', $text) !== 1) {
            return null;
        }

        $integer = filter_var($text, FILTER_VALIDATE_INT);

        return new self($text, $integer !== false ? $integer : (float) $text);
    }
}
