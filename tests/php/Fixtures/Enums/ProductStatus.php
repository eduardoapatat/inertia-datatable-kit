<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

/**
 * Declared in the order of the workflow, which is not the alphabetical one.
 */
enum ProductStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'In progress',
            self::Active => 'On sale',
            self::Archived => 'Withdrawn',
        };
    }
}
