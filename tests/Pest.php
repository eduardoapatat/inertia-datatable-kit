<?php

declare(strict_types=1);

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
