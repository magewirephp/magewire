<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Fixtures;

use ArrayObject;

class DependencyResolverConsumer
{
    public function __construct(
        private readonly ArrayObject $service,
        ArrayObject $unstored,
        ArrayObject|null $optional = null
    ) {
        // The second and third arguments deliberately are not retained as properties.
    }
}
