<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Model\View;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\Management\LayoutLifecycleManager;

/**
 * Renders the "magewire.assets" container of the Magewire root block once per request: right before the first top-level
 * component (see \Magewirephp\Magewire\Observer\ViewBlockAbstractToHtmlAfter), or else from the root block itself.
 *
 * The container only holds something when the page layout declares no component: Magewire's stylesheet and its priority
 * block, moved there from the head and the start of the body (see
 * \Magewirephp\Magewire\Observer\LayoutGenerateBlocksAfter). A component that only appears while the page renders, e.g.
 * a Flake, then still gets both before its markup. The root block renders the container when no component took it,
 * e.g. because the only one failed to render, so Magewire's UI never renders without its stylesheet.
 */
class PageAssets implements ArgumentInterface
{
    private const ROOT = 'magewire';
    private const ASSETS = 'assets';

    private bool $rendered = false;

    public function __construct(
        private readonly LayoutInterface $layout,
        private readonly LayoutLifecycleManager $layoutLifecycleManager
    ) {
    }

    /**
     * The container's output for the first top-level component, an empty string for every other component.
     *
     * A nested component renders inside its parent, so the assets go before the parent instead.
     */
    public function renderBefore(Component $component): string
    {
        if ($this->layoutLifecycleManager->forMagewire()->parentComponent($component) !== null) {
            return '';
        }

        return $this->render();
    }

    /**
     * The container's output the first time, an empty string after that.
     */
    public function render(): string
    {
        if ($this->rendered) {
            return '';
        }

        $this->rendered = true;
        $root = $this->layout->getBlock(self::ROOT);

        return $root instanceof AbstractBlock ? (string) $root->getChildHtml(self::ASSETS) : '';
    }
}
