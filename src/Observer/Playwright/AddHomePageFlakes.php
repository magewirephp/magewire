<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Observer\Playwright;

use Magento\Framework\App\State as ApplicationState;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\LayoutInterface;

/**
 * Developer mode only: adds two Flakes to the home page, to prove Flakes work on an ordinary storefront page that the
 * full page cache stores. Production never gets them.
 */
class AddHomePageFlakes implements ObserverInterface
{
    public const HOME_FULL_ACTION_NAME = 'cms_index_index';
    public const HOME_HANDLE = 'magewire_playwright_home_flakes';

    public function __construct(
        private readonly ApplicationState $applicationState,
        private readonly LayoutInterface $pageLayout
    ) {
    }

    public function execute(Observer $observer): void
    {
        $layout = $observer->getData('layout');

        // Only the page itself: the isolated layouts Flakes and components build during the request load too.
        if ($layout !== $this->pageLayout || $this->applicationState->getMode() !== ApplicationState::MODE_DEVELOPER) {
            return;
        }

        if ($observer->getData('full_action_name') === self::HOME_FULL_ACTION_NAME) {
            $layout->getUpdate()->addHandle(self::HOME_HANDLE);
        }
    }
}
