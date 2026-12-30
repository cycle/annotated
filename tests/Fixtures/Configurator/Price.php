<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Fixtures\Configurator;

class Price
{
    public static function typecast(mixed $value): self
    {
        return new self();
    }
}
