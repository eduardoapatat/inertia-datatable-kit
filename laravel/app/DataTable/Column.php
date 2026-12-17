<?php

declare(strict_types=1);

namespace App\DataTable;

use Illuminate\Support\Str;

/**
 * A column of the table: what the data is, not how it looks. Presentation belongs to the frontend.
 */
final class Column
{
    private ?string $label = null;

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
     * @return array{id: string, type: string, label: string}
     */
    public function toArray(): array
    {
        $label = __($this->label ?? Str::headline($this->id));

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'label' => is_string($label) ? $label : $this->id,
        ];
    }
}
