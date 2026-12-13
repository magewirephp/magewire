<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Magewire\Playwright\Flakes;

use Magewirephp\Magewire\Component;

/**
 * An ordinary component hosting the stateless input Flake, which binds its "name" property with wire:model.
 */
class InputHost extends Component
{
    public string $name = '';

    public int $sent = 0;

    public function send(): void
    {
        $this->sent++;
    }
}
