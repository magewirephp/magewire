<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config as PageConfig;

/**
 * Magewire's stylesheet (in the head) and its priority block (at the start of the body, with the window.Magewire object
 * proxy) render before the page content, so before Magewire knows whether a component renders. Once the page layout is
 * built, it is known whether the layout declares one.
 *
 * If it does, the root block is flagged, so the page renders exactly as before, also when the declared component doesn't
 * render. If it doesn't, both move into the "magewire.assets" container of the root block, which Magewire renders right
 * before the first top-level component (see \Magewirephp\Magewire\Model\View\PageAssets): a page without components
 * gets neither, and a component that only appears while the page renders, e.g. a Flake, still gets both before its
 * markup.
 */
class LayoutGenerateBlocksAfter implements ObserverInterface
{
    private const ROOT = 'magewire';
    private const ASSETS = 'magewire.assets';
    private const STYLESHEET = 'magewire.stylesheet';
    private const PRIORITY = 'magewire.priority';
    private const DECLARES_COMPONENTS = 'layout_declares_components';

    public function __construct(
        private readonly PageConfig $pageConfig,
        private readonly LayoutInterface $pageLayout
    ) {
    }

    public function execute(Observer $observer): void
    {
        $layout = $observer->getData('layout');

        // The head assets belong to the whole page, so only the page's own layout decides about them.
        if ($layout !== $this->pageLayout || ! $layout->hasElement(self::ASSETS)) {
            return;
        }

        if ($this->declaresComponents($layout)) {
            $root = $layout->getBlock(self::ROOT);

            if ($root instanceof AbstractBlock) {
                $root->setData(self::DECLARES_COMPONENTS, true);
            }

            return;
        }

        $this->moveStylesheet($layout);

        if ($layout->hasElement(self::PRIORITY)) {
            $layout->setChild(self::ASSETS, self::PRIORITY, 'priority');
        }
    }

    /**
     * Takes the stylesheet out of the head, unless the theme already removed it there.
     */
    private function moveStylesheet(LayoutInterface $layout): void
    {
        $stylesheet = $layout->getBlock(self::STYLESHEET);
        $file = $stylesheet instanceof AbstractBlock ? (string) $stylesheet->getData('file') : '';
        $assets = $this->pageConfig->getAssetCollection();

        if ($file === '' || ! $assets->has($file)) {
            return;
        }

        $assets->remove($file);
        $layout->setChild(self::ASSETS, self::STYLESHEET, 'stylesheet');
    }

    /**
     * Whether a block of the layout is a Magewire component, or the root block renders without components.
     */
    private function declaresComponents(LayoutInterface $layout): bool
    {
        $root = $layout->getBlock(self::ROOT);

        if ($root instanceof AbstractBlock && $root->getData('render_without_components')) {
            return true;
        }

        foreach ($layout->getAllBlocks() as $block) {
            if ($block->getData('magewire')) {
                return true;
            }
        }

        return false;
    }
}
