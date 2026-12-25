<?php

declare(strict_types=1);

use Cycle\Testing\Config;
use Cycle\Testing\Database\Layout;
use Cycle\Testing\ORM\OrmPlugin;

return Config::forPackage('cycle/annotated', root: __DIR__)
    ->unit('tests/Unit')
    // MariaDB runs the MySQL driver, so it takes the MySQL folder too.
    ->feature(
        'tests/Feature',
        folders: ['mariadb' => 'MySQL'],
        layout: Layout::prefixed(['secondary' => 'secondary_']),
        plugins: [new OrmPlugin()],
    )
    ->regression('tests/Regression', plugins: [new OrmPlugin()])
    ->build();
