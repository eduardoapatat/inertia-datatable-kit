<?php

declare(strict_types=1);

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('php/Feature');

/**
 * The names of the rows of a table response, in order.
 *
 * @return list<string>
 */
function names(TestResponse $response): array
{
    /** @var list<string> */
    return array_column($response->assertOk()->json('data'), 'name');
}

/**
 * A table over any query, to declare the columns a test needs.
 *
 * @param  Builder<covariant Model>  $query
 * @param  list<Column>  $columns
 */
function tableOf(Builder $query, array $columns): DataTable
{
    return new class($query, $columns) extends DataTable
    {
        /**
         * @param  Builder<covariant Model>  $base
         * @param  list<Column>  $declared
         */
        public function __construct(private readonly Builder $base, private readonly array $declared) {}

        public function query(): Builder
        {
            return clone $this->base;
        }

        public function columns(): array
        {
            return $this->declared;
        }
    };
}
