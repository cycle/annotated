<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Fixtures\Fixtures30;

use Cycle\Annotated\Annotation\Table\Index;
use Cycle\Annotated\Annotation\Table\PrimaryKey;

/**
 * Declares a unique index over the key after the key itself.
 */
#[PrimaryKey(['a', 'b'])]
#[Index(columns: ['a', 'b'], unique: true)]
class KeyWithIndex {}
