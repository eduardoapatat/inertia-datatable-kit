<?php

declare(strict_types=1);

namespace App\DataTable;

enum ColumnType: string
{
    case Text = 'text';
    case Number = 'number';
    case Boolean = 'boolean';
    case Option = 'option';
    case Date = 'date';
    case DateTime = 'datetime';
}
