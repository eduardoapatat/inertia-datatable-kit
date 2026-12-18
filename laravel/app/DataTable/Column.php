<?php

declare(strict_types=1);

namespace App\DataTable;

use BackedEnum;
use Closure;
use Illuminate\Support\Str;
use LogicException;

/**
 * A column of the table: what the data is, not how it looks. Presentation belongs to the frontend.
 */
final class Column
{
    private ?string $label = null;

    private bool $sortable = false;

    private bool $searchable = false;

    private bool $filterable = false;

    private bool $faceted = false;

    private bool $computed = false;

    /** @var list<ColumnOption> */
    private array $options = [];

    /** The to-one relation the value comes from ("category" in "category.name"), or null. */
    public readonly ?string $relation;

    /** The attribute holding the value, on the model or on the related one ("name"). */
    public readonly string $attribute;

    private function __construct(
        public readonly string $id,
        public readonly ColumnType $type,
    ) {
        $path = explode('.', $id);

        if (count($path) > 2) {
            throw new LogicException(sprintf('Column "%s": only one relation level is supported, as "relation.attribute".', $id));
        }

        if (in_array('', $path, true)) {
            throw new LogicException(sprintf('Column "%s": a relation column is written "relation.attribute".', $id));
        }

        [$this->relation, $this->attribute] = count($path) === 2 ? $path : [null, $id];
    }

    public static function text(string $id): self
    {
        return new self($id, ColumnType::Text);
    }

    public static function number(string $id): self
    {
        return new self($id, ColumnType::Number);
    }

    public static function boolean(string $id): self
    {
        return new self($id, ColumnType::Boolean);
    }

    /**
     * A day of the calendar, without a time (a DATE column): the same day anywhere in the world,
     * so it never goes through a time zone. It reaches the frontend as "2026-12-17".
     */
    public static function date(string $id): self
    {
        return new self($id, ColumnType::Date);
    }

    /**
     * An instant (a DATETIME or TIMESTAMP column), held in the app's time zone. It reaches the
     * frontend in UTC ("2026-12-17T13:00:00Z"), to be shown in the user's own.
     */
    public static function dateTime(string $id): self
    {
        return new self($id, ColumnType::DateTime);
    }

    /**
     * A column that holds one of a known set of values: the cases of a backed enum, or a list
     * of value => label. Labels go through __(); an enum's default to its case name
     * ("InStock" → "In Stock"), or come from $label (fn (Status $status) => $status->label()).
     * Mind that PHP turns a numeric key ('10') into an integer: the option value is then 10.
     *
     * @template TEnum of BackedEnum
     *
     * @param  class-string<TEnum>|array<int|string, string>  $options
     * @param  (Closure(TEnum): string)|null  $label
     */
    public static function option(string $id, string|array $options, ?Closure $label = null): self
    {
        $column = new self($id, ColumnType::Option);

        if (is_array($options)) {
            if ($label !== null) {
                throw new LogicException(sprintf('Column "%s": a label closure only applies to an enum.', $id));
            }

            foreach ($options as $value => $text) {
                $column->options[] = new ColumnOption($value, self::translate($text));
            }
        } elseif (is_subclass_of($options, BackedEnum::class)) {
            foreach ($options::cases() as $case) {
                $column->options[] = new ColumnOption($case->value, $label !== null ? $label($case) : self::translate(Str::headline($case->name)));
            }
        }

        if ($column->options === []) {
            throw new LogicException(sprintf('Column "%s": options must be a backed enum or a list of value => label.', $id));
        }

        return $column;
    }

    /**
     * @return list<ColumnOption>
     */
    public function options(): array
    {
        return $this->options;
    }

    /**
     * The declared option a stored or requested value stands for, if any.
     */
    public function optionFor(mixed $value): ?ColumnOption
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        foreach ($this->options as $option) {
            if ($option->is($value)) {
                return $option;
            }
        }

        return null;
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
     * Allows ?sort= by this column. Opt-in, like an allow-list: sorting by a column
     * without an index can be slow on a big table.
     */
    public function sortable(bool $sortable = true): self
    {
        $this->sortable = $sortable;

        return $this;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /**
     * Includes the column in the global search (?search=…): every word must appear in some
     * searchable column. A text column matches when it contains the word; a number column when
     * the word is a number equal to its value (searching "30" should not find 130 or 300); an
     * option column when the label of its value contains the word.
     */
    public function searchable(bool $searchable = true): self
    {
        if ($searchable && in_array($this->type, [ColumnType::Boolean, ColumnType::Date, ColumnType::DateTime], true)) {
            throw new LogicException(sprintf('Column "%s": a %s column cannot be searched; make it filterable instead.', $this->id, $this->type->value));
        }

        $this->searchable = $searchable;

        return $this;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * Allows ?filter[id]=… with the operator implied by the type: a text column keeps the rows
     * that contain the value (?filter[name]=mesa); a number column, the rows inside an inclusive
     * range (?filter[price][gte]=10&filter[price][lte]=100, or ?filter[price]=10 for one value); a
     * boolean column, the rows with that value (?filter[featured]=true); an option column, the rows
     * with any of the values (?filter[status][]=draft&filter[status][]=active); a date or datetime
     * column, the rows inside a range of whole days (?filter[released_on][gte]=2026-12-01&
     * filter[released_on][lte]=2026-12-15, or ?filter[released_on]=2026-12-17). Every type also takes
     * ?filter[id][empty]=true|false: only the rows without a value, or only those with one.
     */
    public function filterable(bool $filterable = true): self
    {
        $this->filterable = $filterable;

        return $this;
    }

    public function isFilterable(): bool
    {
        return $this->filterable;
    }

    /**
     * Sends in meta.facets what the filter of this column can offer, over the rows of every
     * other filter and the search: the rows of each option (options and booleans, and the rows
     * without a value), or the lowest and highest value (numbers and days). One query each.
     */
    public function faceted(bool $faceted = true): self
    {
        if ($faceted && $this->type === ColumnType::Text) {
            throw new LogicException(sprintf('Column "%s": a text column cannot be faceted; use an option column for a list of values.', $this->id));
        }

        $this->faceted = $faceted;

        return $this;
    }

    public function isFaceted(): bool
    {
        return $this->faceted;
    }

    /**
     * The value is an alias the table's query() selects (withCount(), withSum(), an addSelect()
     * subquery or expression), not a column of the table: it can still be sorted, filtered,
     * searched and faceted.
     */
    public function computed(bool $computed = true): self
    {
        if ($computed && $this->relation !== null) {
            throw new LogicException(sprintf('Column "%s": a computed column is an alias of query(), not a relation path.', $this->id));
        }

        $this->computed = $computed;

        return $this;
    }

    public function isComputed(): bool
    {
        return $this->computed;
    }

    /**
     * @return array{id: string, type: string, label: string, sortable: bool, searchable: bool, filterable: bool, options?: list<array{value: int|string, label: string}>}
     */
    public function toArray(): array
    {
        $column = [
            'id' => $this->id,
            'type' => $this->type->value,
            'label' => self::translate($this->label ?? Str::headline(str_replace('.', ' ', $this->id))),
            'sortable' => $this->sortable,
            'searchable' => $this->searchable,
            'filterable' => $this->filterable,
        ];

        if ($this->type === ColumnType::Option) {
            $column['options'] = array_map(fn (ColumnOption $option): array => $option->toArray(), $this->options);
        }

        return $column;
    }

    private static function translate(string $text): string
    {
        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }
}
