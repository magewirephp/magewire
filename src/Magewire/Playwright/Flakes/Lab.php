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
 * Host of the Flake Lab: one wire:model target per world and a re-render to prove nested Flakes survive it.
 */
class Lab extends Component
{
    public const WORLDS = ['Aurora', 'Basalt', 'Cobalt', 'Dune'];

    /** @var list<string> */
    public array $names = ['', '', '', ''];

    public int $renders = 0;

    public function rerender(): void
    {
        $this->renders++;
    }
}
