<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\ViewModel\Playwright;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;
use Magewirephp\Magewire\Features\SupportMagewireViewModel\MagewireViewModelInterface;
use Magewirephp\Magewire\Magewire\Playwright\RenderTime\BasicFactory;

/**
 * Renders a component from a block it creates while the page renders, as a module might from a template.
 */
class RenderTime implements ArgumentInterface
{
    public function __construct(
        private readonly BasicFactory $componentFactory,
        private readonly MagewireViewModelInterface $magewireViewModel
    ) {
    }

    public function renderComponent(AbstractBlock $host): string
    {
        return $host->getLayout()->createBlock(
            Template::class,
            'magewire.playwright.render-time.component',
            [
                'data' => [
                    'magewire' => $this->componentFactory->create(),
                    'view_model' => $this->magewireViewModel,
                    'template' => 'Magewirephp_Magewire::tests/magewire/playwright/render_time/component.phtml'
                ]
            ]
        )->toHtml();
    }
}
