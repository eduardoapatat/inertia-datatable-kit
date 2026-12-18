<?php

declare(strict_types=1);

namespace App\DataTable;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A range of whole days from the query string, written as YYYY-MM-DD, what an
 * <input type="date"> sends: ?filter[col][gte]=2026-12-01&filter[col][lte]=2026-12-15, or
 * ?filter[col]=2026-12-17 for one day. Either day may be missing (an open range).
 */
final readonly class DateRange
{
    private function __construct(
        public ?string $from,
        public ?string $to,
    ) {}

    public static function parse(mixed $value): ?self
    {
        if (is_string($value)) {
            $day = self::day($value);

            return $day === null ? null : new self($day, $day);
        }

        if (! is_array($value)) {
            return null;
        }

        $from = self::day($value['gte'] ?? null);
        $to = self::day($value['lte'] ?? null);

        if ($from === null && $to === null) {
            return null;
        }

        // YYYY-MM-DD orders as text.
        return $from !== null && $to !== null && $from > $to ? new self($to, $from) : new self($from, $to);
    }

    /**
     * Where a date column starts and where it stops, the day after the last one (exclusive):
     * a value with a time ("2026-12-17 00:00:00", what the "date" cast writes in SQLite) still
     * falls inside its day.
     *
     * @return array{?string, ?string}
     */
    public function days(): array
    {
        return [$this->from, $this->to === null ? null : $this->start($this->to, new DateTimeZone('UTC'))->modify('+1 day')->format('Y-m-d')];
    }

    /**
     * The instants where those days begin and end in $zone (the user's), written in $storage,
     * the zone the database holds the values in.
     *
     * @return array{?string, ?string}
     */
    public function instants(DateTimeZone $zone, DateTimeZone $storage): array
    {
        $format = fn (DateTimeImmutable $instant): string => $instant->setTimezone($storage)->format('Y-m-d H:i:s');

        return [
            $this->from === null ? null : $format($this->start($this->from, $zone)),
            $this->to === null ? null : $format($this->start($this->to, $zone)->modify('+1 day')),
        ];
    }

    /**
     * @return array{?string, ?string}
     */
    public function toArray(): array
    {
        return [$this->from, $this->to];
    }

    private function start(string $day, DateTimeZone $zone): DateTimeImmutable
    {
        return new DateTimeImmutable($day, $zone);
    }

    private static function day(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return $text;
    }
}
