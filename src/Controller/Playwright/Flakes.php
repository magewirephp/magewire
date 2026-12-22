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
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\State as ApplicationState;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magewirephp\Magewire\Controller\MagewireDeveloperAction;

/**
 * Six Flakes to try by hand and in Playwright.
 *
 * /magewire/playwright/flakes is cacheable by the full page cache; /magewire/playwright/flakes/uncached renders the
 * same page plus a non-cacheable block, so it never comes from the cache.
 */
class Flakes extends MagewireDeveloperAction implements HttpGetActionInterface
{
    public const UNCACHED_PARAM = 'uncached';
    public const UNCACHED_HANDLE = 'magewire_playwright_flakes_uncached';

    protected string $pageTitle = 'Magewire / Playwright / Flakes';

    public function __construct(
        PageFactory $pageFactory,
        ForwardFactory $resultForwardFactory,
        ApplicationState $applicationState,
        Title $title,
        private readonly RequestInterface $request
    ) {
        parent::__construct($pageFactory, $resultForwardFactory, $applicationState, $title);
    }

    protected function page(): Page
    {
        if ($this->request->getParam(self::UNCACHED_PARAM) === null) {
            return parent::page();
        }

        $this->pageTitle .= ' / Uncached';
        $page = parent::page();
        $page->addHandle(self::UNCACHED_HANDLE);

        return $page;
    }
}
