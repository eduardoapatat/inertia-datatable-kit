<?php

declare(strict_types=1);

arch('does not leave debugging calls')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('uses strict types')
    ->expect(['App\DataTable', 'Tests'])
    ->toUseStrictTypes();

// The kit is copied into any Laravel app: it may only use itself, PHP and the framework.
arch('the kit does not depend on the app or the tests')
    ->expect('App\DataTable')
    ->toOnlyUse(['App\DataTable', 'Illuminate', '__', 'app', 'config']);
