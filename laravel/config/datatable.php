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

    /*
    |--------------------------------------------------------------------------
    | Global search
    |--------------------------------------------------------------------------
    |
    | ?search= is cut at this many characters and words: every word is one
    | more condition over every searchable column.
    |
    */

    'max_search_length' => 100,

    'max_search_words' => 10,

    /*
    |--------------------------------------------------------------------------
    | Column filters
    |--------------------------------------------------------------------------
    |
    | A text filter (?filter[name]=…) is cut at this many characters.
    |
    */

    'max_filter_length' => 100,

];
