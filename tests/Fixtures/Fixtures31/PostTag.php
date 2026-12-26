<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Fixtures\Fixtures31;

use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\PrimaryKey;

/**
 * A pivot keyed by its links; the relation adds both fields.
 */
#[Entity(table: 'keyed_post_tags')]
#[PrimaryKey(['post_id', 'tag_id'])]
class PostTag {}
