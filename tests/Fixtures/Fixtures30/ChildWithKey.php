<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Fixtures\Fixtures30;

use Cycle\Annotated\Annotation\Table\PrimaryKey;

/**
 * A child class that declares the key of its parent's table.
 */
#[PrimaryKey(['a', 'b'])]
class ChildWithKey {}
