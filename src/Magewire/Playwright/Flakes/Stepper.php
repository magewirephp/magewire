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
 * Backs the reactive "playwright-stepper" Flake: its own state, its own update requests.
 */
class Stepper extends Component
{
    public int $value = 0;

    public function increase(): void
    {
        $this->value++;
    }

    public function decrease(): void
    {
        $this->value--;
    }
}
