<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Fixtures\Configurator;

enum Status: string
{
    case Draft = 'draft';
    case Published = 'published';
}
