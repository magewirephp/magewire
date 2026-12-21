<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Magewire\Playwright\RenderTime;

use Magewirephp\Magewire\Component;

/**
 * A component whose block a template creates while the page renders, so the page layout doesn't declare it.
 */
class Basic extends Component
{
    public string $origin = 'render-time';
}
