/**
 * The JSON a DataTable sends: Laravel's paginated resource with the table's state in `meta`.
 * The shapes mirror app/DataTable (see its PHPDoc); a change there changes this file too.
 */

export type DataTableColumnType =
    | 'text'
    | 'number'
    | 'boolean'
    | 'option'
    | 'date'
    | 'datetime';

export type DataTableOptionValue = string | number;

export interface DataTableOption {
    value: DataTableOptionValue;
    label: string;
}

interface DataTableColumnBase {
    id: string;
    label: string;
    sortable: boolean;
    searchable: boolean;
    filterable: boolean;
}

export interface DataTableOptionColumn extends DataTableColumnBase {
    type: 'option';
    options: DataTableOption[];
    /** A to-many relation: the value is a list. */
    multiple?: true;
}

export interface DataTableTextColumn extends DataTableColumnBase {
    type: 'text';
    multiple?: true;
}

export interface DataTableScalarColumn extends DataTableColumnBase {
    type: 'number' | 'boolean' | 'date' | 'datetime';
}

export type DataTableColumn =
    | DataTableOptionColumn
    | DataTableTextColumn
    | DataTableScalarColumn;

/** A bound left out is null: [10, null] means "10 or more". */
export type DataTableRange<T> = [T | null, T | null];

/** The value of each column type's filter, as meta.filters echoes it. */
export interface DataTableFilterValues {
    text: string;
    number: DataTableRange<number>;
    boolean: boolean;
    option: DataTableOptionValue[];
    /** Whole days, YYYY-MM-DD. */
    date: DataTableRange<string>;
    datetime: DataTableRange<string>;
}

export type DataTableFilterValue =
    DataTableFilterValues[keyof DataTableFilterValues];

/**
 * A column's filter. `empty` true adds (or alone keeps) the rows without a value; false keeps
 * only the rows with one.
 */
export interface DataTableFilter {
    id: string;
    value: DataTableFilterValue | null;
    empty?: boolean;
}

/** The value a column filter holds in TanStack's state: the filter without its id. */
export type DataTableFilterState = Omit<DataTableFilter, 'id'>;

export interface DataTableSortItem {
    id: string;
    desc: boolean;
}

export interface DataTableOptionCount {
    /** null counts the rows without a value. */
    value: DataTableOptionValue | boolean | null;
    count: number;
}

export interface DataTableBounds {
    min: number | string | null;
    max: number | string | null;
    /** The rows without a value. */
    empty: number;
}

export type DataTableFacet = DataTableOptionCount[] | DataTableBounds;

export interface DataTableMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    path: string;
    per_page_options: number[];
    /** How many columns a request may sort by at once. */
    max_sorts: number;
    /** The zone of a datetime filter's days: datetimes are shown in it. */
    timezone: string;
    sort: DataTableSortItem[];
    filters: DataTableFilter[];
    search: string;
    row_key: string;
    columns: DataTableColumn[];
    facets: Record<string, DataTableFacet>;
}

export type DataTableRow = Record<string, unknown>;

export interface DataTableResource<TRow extends DataTableRow = DataTableRow> {
    data: TRow[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: DataTableMeta;
}
