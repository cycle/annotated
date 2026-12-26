<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Fixtures\Fixtures31;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'keyed_tags')]
class Tag
{
    #[Column(type: 'primary')]
    public int $id;
}
