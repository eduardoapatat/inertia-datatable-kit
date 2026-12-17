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

    /*
    |--------------------------------------------------------------------------
    | Sorting
    |--------------------------------------------------------------------------
    |
    | How many columns a request may sort by at once (?sort=-price,name).
    | A table overrides it with its maxSorts() method.
    |
    */

    'max_sorts' => 3,

];
