<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Page size
    |--------------------------------------------------------------------------
    |
    | Defaults for every table; a table overrides them with its $perPage and
    | $perPageOptions properties. A requested per_page outside the options
    | falls back to the default, so nobody can ask for every row at once.
    |
    */

    'per_page' => 10,

    'per_page_options' => [10, 20, 30, 50],

];
