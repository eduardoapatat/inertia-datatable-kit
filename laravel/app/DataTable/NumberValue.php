<?php

declare(strict_types=1);

namespace App\DataTable;

/**
 * A number read from the query string: only plain decimals ("-12", "3.5"), never exponents,
 * INF, hexadecimal or decimal commas, which each database reads in its own way. At most 15
 * significant digits, what a double (and JavaScript) holds exactly: past them MySQL and SQLite
 * compare a rounded number while Postgres compares the exact one, and the echo in meta.filters
 * could not be sent back as it is.
 */
final readonly class NumberValue
{
    private const MAX_LENGTH = 20;

    private const MAX_SIGNIFICANT_DIGITS = 15;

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

        [$integerPart, $fraction] = explode('.', ltrim($text, '-')) + [1 => ''];

        if (strlen(ltrim($integerPart.rtrim($fraction, '0'), '0')) > self::MAX_SIGNIFICANT_DIGITS) {
            return null;
        }

        $integer = filter_var($text, FILTER_VALIDATE_INT);

        return new self($text, $integer !== false ? $integer : (float) $text);
    }
}
