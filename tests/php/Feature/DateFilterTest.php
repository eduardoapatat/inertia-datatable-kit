<?php

declare(strict_types=1);

use App\DataTable\Column;
use Tests\Fixtures\Models\Product;

afterEach(function (): void {
    date_default_timezone_set('UTC');
});

/**
 * Three days of the year and a row without dates. Febrero holds what Eloquent's "date" cast
 * writes ("Y-m-d 00:00:00"), which SQLite keeps whole in a date column.
 */
function createDatedProducts(): void
{
    Product::factory()->create(['name' => 'Enero', 'released_on' => '2026-01-31', 'published_at' => '2026-12-16 23:59:59']);
    Product::factory()->create(['name' => 'Febrero', 'released_on' => '2026-02-01 00:00:00', 'published_at' => '2026-12-17 00:00:00']);
    Product::factory()->create(['name' => 'Diciembre', 'released_on' => '2026-12-17', 'published_at' => '2026-12-17 23:59:59']);
    Product::factory()->create(['name' => 'Sin fecha', 'released_on' => null, 'published_at' => null]);
}

// A date never goes through a time zone: east of UTC its midnight is still the day before in
// UTC, and west of it the browser would bring it back to the day before.
it('sends a date as its day and an instant in UTC, with or without a cast', function (string $zone, array $instants, string $route): void {
    config(['app.timezone' => $zone]);
    date_default_timezone_set($zone);
    Product::factory()->create(['name' => 'Lámpara', 'released_on' => '2026-12-17', 'published_at' => '2026-12-17 10:00:00']);
    Product::factory()->create(['name' => 'Mesa', 'released_on' => null, 'published_at' => null]);
    Product::factory()->create(['name' => 'Silla', 'released_on' => '2026-12-15 00:00:00', 'published_at' => '2026-12-31 23:30:00']);

    $rows = $this->getJson("{$route}?sort=name")->assertOk()->json('data');

    expect(array_map(fn (array $row): array => [$row['name'], $row['released_on'], $row['published_at']], $rows))->toBe([
        ['Lámpara', '2026-12-17', $instants[0]],
        ['Mesa', null, null],
        ['Silla', '2026-12-15', $instants[1]],
    ]);
})->with([
    'Santiago, UTC-3 in summer' => ['America/Santiago', ['2026-12-17T13:00:00Z', '2027-01-01T02:30:00Z']],
    'Tokyo, UTC+9' => ['Asia/Tokyo', ['2026-12-17T01:00:00Z', '2026-12-31T14:30:00Z']],
])->with(['/dates', '/dates-cast']);

it('describes the date columns with their type', function (): void {
    $this->getJson('/dates')
        ->assertOk()
        ->assertJsonPath('meta.columns.1.type', 'date')
        ->assertJsonPath('meta.columns.2.type', 'datetime');
});

it('keeps the rows inside a range of whole days', function (string $query, array $expected, array $echo): void {
    createDatedProducts();

    $response = $this->getJson("/dates?sort=released_on&{$query}");

    expect(names($response))->toBe($expected);
    $response->assertJsonPath('meta.filters', [$echo]);
})->with([
    'both bounds' => ['filter[released_on][gte]=2026-01-31&filter[released_on][lte]=2026-02-01', ['Enero', 'Febrero'], ['id' => 'released_on', 'value' => ['2026-01-31', '2026-02-01']]],
    'only the first day' => ['filter[released_on][gte]=2026-02-01', ['Febrero', 'Diciembre'], ['id' => 'released_on', 'value' => ['2026-02-01', null]]],
    'only the last day, whole even with a time' => ['filter[released_on][lte]=2026-02-01', ['Enero', 'Febrero'], ['id' => 'released_on', 'value' => [null, '2026-02-01']]],
    'one day' => ['filter[released_on]=2026-12-17', ['Diciembre'], ['id' => 'released_on', 'value' => ['2026-12-17', '2026-12-17']]],
    'days swapped' => ['filter[released_on][gte]=2026-12-17&filter[released_on][lte]=2026-01-31', ['Enero', 'Febrero', 'Diciembre'], ['id' => 'released_on', 'value' => ['2026-01-31', '2026-12-17']]],
    'spaces around' => ['filter[released_on]=%202026-12-17%20', ['Diciembre'], ['id' => 'released_on', 'value' => ['2026-12-17', '2026-12-17']]],
    'one day invalid: the other stays' => ['filter[released_on][gte]=2026-02-01&filter[released_on][lte]=2026-02-30', ['Febrero', 'Diciembre'], ['id' => 'released_on', 'value' => ['2026-02-01', null]]],
    'a datetime column: the whole day' => ['filter[published_at]=2026-12-17', ['Febrero', 'Diciembre'], ['id' => 'published_at', 'value' => ['2026-12-17', '2026-12-17']]],
    'a datetime column: until the end of the day' => ['filter[published_at][lte]=2026-12-16', ['Enero'], ['id' => 'published_at', 'value' => [null, '2026-12-16']]],
    'without a value' => ['filter[released_on][empty]=true', ['Sin fecha'], ['id' => 'released_on', 'value' => null, 'empty' => true]],
    'a range or without a value' => ['filter[released_on][gte]=2026-12-01&filter[released_on][empty]=true', ['Diciembre', 'Sin fecha'], ['id' => 'released_on', 'value' => ['2026-12-01', null], 'empty' => true]],
]);

// 17 December in Santiago (UTC-3 in summer) runs from 03:00 UTC to 03:00 UTC the next day.
it('takes the days of a datetime filter in the time zone of the table', function (string $route, array $expected): void {
    Product::factory()->create(['name' => '16 a las 23:59 en Santiago', 'published_at' => '2026-12-17 02:59:59']);
    Product::factory()->create(['name' => '17 a las 00:00 en Santiago', 'published_at' => '2026-12-17 03:00:00']);
    Product::factory()->create(['name' => '17 a las 23:59 en Santiago', 'published_at' => '2026-12-18 02:59:59']);
    Product::factory()->create(['name' => '18 a las 00:00 en Santiago', 'published_at' => '2026-12-18 03:00:00']);

    expect(names($this->getJson("{$route}?sort=published_at&filter[published_at]=2026-12-17")))->toBe($expected);
})->with([
    'the app time zone, UTC' => ['/dates', ['16 a las 23:59 en Santiago', '17 a las 00:00 en Santiago']],
    'the user time zone' => ['/dates-santiago', ['17 a las 00:00 en Santiago', '17 a las 23:59 en Santiago']],
]);

it('takes the stored instants in the app time zone', function (): void {
    config(['app.timezone' => 'America/Santiago']);
    Product::factory()->create(['name' => 'Tarde', 'published_at' => '2026-12-17 23:00:00']);
    Product::factory()->create(['name' => 'Mañana siguiente', 'published_at' => '2026-12-18 00:30:00']);

    expect(names($this->getJson('/dates?filter[published_at]=2026-12-17')))->toBe(['Tarde']);
});

it('drops a date that is not a real day written as YYYY-MM-DD', function (string $query): void {
    createDatedProducts();

    $this->getJson("/dates?{$query}")
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.filters', []);
})->with([
    'a day that does not exist' => ['filter[released_on]=2026-02-30'],
    'a month that does not exist' => ['filter[released_on]=2026-13-01'],
    'month zero' => ['filter[released_on]=2026-00-10'],
    'year zero' => ['filter[released_on]=0000-01-01'],
    'day first' => ['filter[released_on]=17-12-2026'],
    'slashes' => ['filter[released_on]=2026%2F12%2F17'],
    'without dashes' => ['filter[released_on]=20261217'],
    'without leading zeros' => ['filter[released_on]=2026-1-5'],
    'a time' => ['filter[published_at]=2026-12-17T10:00'],
    'a date and time' => ['filter[published_at]=2026-12-17%2010:00:00'],
    'a word' => ['filter[released_on]=today'],
    'empty' => ['filter[released_on]='],
    'a list' => ['filter[released_on][]=2026-12-17'],
    'a nested day' => ['filter[released_on][gte][]=2026-12-17'],
    'unknown operators only' => ['filter[released_on][gt]=2026-12-17&filter[released_on][eq]=2026-12-17'],
]);

it('sorts by date with the rows without a value last', function (string $sort, array $expected): void {
    createDatedProducts();

    expect(names($this->getJson("/dates?sort={$sort}")))->toBe($expected);
})->with([
    'a date, ascending' => ['released_on', ['Enero', 'Febrero', 'Diciembre', 'Sin fecha']],
    'a date, descending' => ['-released_on', ['Diciembre', 'Febrero', 'Enero', 'Sin fecha']],
    'a datetime, descending' => ['-published_at', ['Diciembre', 'Febrero', 'Enero', 'Sin fecha']],
]);

it('cannot search a date', function (Closure $column, string $message): void {
    expect($column)->toThrow(LogicException::class, $message);
})->with([
    'date' => [fn () => Column::date('released_on')->searchable(), 'Column "released_on": a date column cannot be searched'],
    'datetime' => [fn () => Column::dateTime('published_at')->searchable(), 'Column "published_at": a datetime column cannot be searched'],
]);

it('tells the frontend the time zone of its days', function (): void {
    $this->getJson('/dates')->assertOk()->assertJsonPath('meta.timezone', 'UTC');
    $this->getJson('/dates-santiago')->assertOk()->assertJsonPath('meta.timezone', 'America/Santiago');

    config(['app.timezone' => 'Europe/Madrid']);

    $this->getJson('/dates')->assertOk()->assertJsonPath('meta.timezone', 'Europe/Madrid');
});
