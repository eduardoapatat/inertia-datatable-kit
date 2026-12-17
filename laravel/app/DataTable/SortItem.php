<?php

declare(strict_types=1);

namespace App\DataTable;

/**
 * One column of a sort, in TanStack Table's ColumnSort shape ({id, desc}).
 */
final readonly class SortItem
{
    public function __construct(
        public string $id,
        public bool $desc,
    ) {}

    /**
     * Parses the JSON:API style used in the query string and in defaultSort(): "-price,name".
     *
     * @return list<self>
     */
    public static function parseList(string $sort): array
    {
        $items = [];

        foreach (explode(',', $sort) as $part) {
            $part = trim($part);
            $desc = str_starts_with($part, '-');
            $id = trim($desc ? substr($part, 1) : $part);

            if ($id !== '') {
                $items[] = new self($id, $desc);
            }
        }

        return $items;
    }

    /**
     * @return array{id: string, desc: bool}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'desc' => $this->desc];
    }
}
