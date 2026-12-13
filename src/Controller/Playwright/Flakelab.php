<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Controller\Playwright;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magewirephp\Magewire\Controller\MagewireDeveloperAction;

/**
 * Flake Lab: four repeated "worlds" of deeply nested Flakes inside one Magewire host. Developer mode only.
 */
class Flakelab extends MagewireDeveloperAction implements HttpGetActionInterface
{
    protected string $pageTitle = 'Magewire / Playwright / Flake Lab';
}
