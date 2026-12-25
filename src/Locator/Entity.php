<?php

declare(strict_types=1);

namespace Cycle\Annotated\Locator;

use Cycle\Annotated\Annotation\Entity as Attribute;

final class Entity
{
    /**
     * @param \ReflectionClass<*> $class
     */
    public function __construct(
        public readonly Attribute $attribute,
        public readonly \ReflectionClass $class,
    ) {}
}
