import { describe, expect, it } from 'vite-plus/test';
import { formatCell } from '@/lib/data-table-format';
import type { DataTableColumn } from '@/types/data-table';

// West of UTC: a date read as UTC midnight would show the day before.
process.env.TZ = 'America/Santiago';

function column(
    type: DataTableColumn['type'],
    extra: Partial<DataTableColumn> = {},
): DataTableColumn {
    return {
        id: 'col',
        type,
        label: 'Col',
        sortable: false,
        searchable: false,
        filterable: false,
        ...extra,
    } as DataTableColumn;
}

const status = column('option', {
    options: [
        { value: 'draft', label: 'Draft' },
        { value: 'active', label: 'Active' },
    ],
});

// ICU puts a narrow no-break space before AM/PM.
const plain = (value: unknown) =>
    typeof value === 'string' ? value.replace(/\s/g, ' ') : value;

describe('formatCell', () => {
    it('shows text as it is', () => {
        expect(formatCell(column('text'), 'Mesa de roble', 'en-US')).toBe(
            'Mesa de roble',
        );
    });

    it('formats numbers in the locale', () => {
        expect(formatCell(column('number'), 1234.5, 'en-US')).toBe('1,234.5');
        expect(formatCell(column('number'), 1234.5, 'es-CL')).toBe('1.234,5');
        expect(formatCell(column('number'), 0, 'en-US')).toBe('0');
    });

    it('keeps booleans for the cell to draw', () => {
        expect(formatCell(column('boolean'), true, 'en-US')).toBe(true);
        expect(formatCell(column('boolean'), false, 'en-US')).toBe(false);
    });

    it('shows the label of an option, or an unknown value as it is', () => {
        expect(formatCell(status, 'draft', 'en-US')).toBe('Draft');
        expect(formatCell(status, 'gone', 'en-US')).toBe('gone');
        expect(
            formatCell(
                column('option', { options: [{ value: 2, label: 'High' }] }),
                2,
                'en-US',
            ),
        ).toBe('High');
    });

    it('lists the labels of a to-many column', () => {
        const tags = { ...status, multiple: true } as DataTableColumn;

        expect(formatCell(tags, ['active', 'draft'], 'en-US')).toEqual([
            'Active',
            'Draft',
        ]);
        expect(
            formatCell(column('text', { multiple: true }), ['a', 'b'], 'en-US'),
        ).toEqual(['a', 'b']);
    });

    it('never moves a date to another day', () => {
        expect(formatCell(column('date'), '2026-12-17', 'en-US')).toBe(
            'Dec 17, 2026',
        );
        expect(formatCell(column('date'), '2026-01-01', 'en-US')).toBe(
            'Jan 1, 2026',
        );
        expect(formatCell(column('date'), '2026-12-17', 'es-CL')).toBe(
            '17-12-2026',
        );
    });

    it('shows a datetime in the browser time zone', () => {
        // Santiago is UTC-3 in December.
        expect(
            plain(
                formatCell(column('datetime'), '2026-12-17T03:00:00Z', 'en-US'),
            ),
        ).toBe('Dec 17, 2026, 12:00 AM');
        expect(
            plain(
                formatCell(column('datetime'), '2026-12-17T02:59:00Z', 'en-US'),
            ),
        ).toBe('Dec 16, 2026, 11:59 PM');
    });

    it('shows a datetime in the time zone it is given, the table one', () => {
        const instant = '2026-12-17T02:59:00Z';

        expect(
            plain(formatCell(column('datetime'), instant, 'en-US', 'UTC')),
        ).toBe('Dec 17, 2026, 2:59 AM');
        expect(
            plain(
                formatCell(column('datetime'), instant, 'en-US', 'Asia/Tokyo'),
            ),
        ).toBe('Dec 17, 2026, 11:59 AM');
    });

    it('falls back to the browser time zone when the one given is not valid', () => {
        expect(
            plain(
                formatCell(
                    column('datetime'),
                    '2026-12-17T02:59:00Z',
                    'en-US',
                    'Mars/Olympus',
                ),
            ),
        ).toBe('Dec 16, 2026, 11:59 PM');
    });

    it('never moves a date, whatever time zone it is given', () => {
        expect(
            formatCell(column('date'), '2026-12-17', 'en-US', 'Asia/Tokyo'),
        ).toBe('Dec 17, 2026');
        expect(
            formatCell(
                column('date'),
                '2026-12-17',
                'en-US',
                'Pacific/Pago_Pago',
            ),
        ).toBe('Dec 17, 2026');
    });

    it('leaves empty values empty', () => {
        for (const type of [
            'text',
            'number',
            'boolean',
            'option',
            'date',
            'datetime',
        ] as const) {
            expect(
                formatCell(column(type, { options: [] }), null, 'en-US'),
            ).toBeNull();
        }

        expect(
            formatCell(
                { ...status, multiple: true } as DataTableColumn,
                [],
                'en-US',
            ),
        ).toBeNull();
        expect(formatCell(column('text'), '', 'en-US')).toBeNull();
    });
});
