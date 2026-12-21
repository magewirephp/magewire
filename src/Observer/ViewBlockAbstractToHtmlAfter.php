<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Observer;

use Exception;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Exceptions\ComponentNotFoundException;
use Magewirephp\Magewire\MagewireManager;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\Management\LayoutLifecycleManager;
use Magewirephp\Magewire\Model\App\ExceptionManager;
use Magewirephp\Magewire\Model\View\PageAssets;

use function Magewirephp\Magewire\store;
use function Magewirephp\Magewire\trigger;

class ViewBlockAbstractToHtmlAfter implements ObserverInterface
{
    public function __construct(
        private readonly MagewireManager $magewireManager,
        private readonly ExceptionManager $exceptionManager,
        private readonly LayoutLifecycleManager $componentRenderLifecycleManager,
        private readonly PageAssets $pageAssets
    ) {
    }

    /**
     * @throws Exception
     */
    public function execute(Observer $observer): void
    {
        /** @var AbstractBlock $block */
        $block = $observer->getData('block');
        /** @var Component|mixed $magewire */
        $magewire = $block->getData('magewire');
        /** @var DataObject $transport */
        $transport = $observer->getData('transport');
        $rendered = null;

        if ($magewire) {
            $html = $transport->getHtml();

            try {
                if (! $magewire instanceof Component) {
                    throw new ComponentNotFoundException('Something went wrong.');
                }

                if (! store($magewire)->get('magewire:update', false)) {
                    [$block, $html] = $this->magewireManager->render($block, $html);
                    $observer->setData('block', $block);
                    $rendered = $magewire;
                }
            } catch (Exception $exception) {
                $block = $this->exceptionManager->handleWithBlock($block, $exception);
                // Making sure we do not end up in a cyclic event loop.
                $block->unsetData('magewire');

                $html = $block->toHtml();
            }

            $transport->setHtml($html);
        }

        $lifecycle = $this->componentRenderLifecycleManager->target('magewire')->pop();
        trigger('magento:block:rendered', $lifecycle, $block);

        // Magewire's assets, if the page layout left them to the first top-level component. Rendered once the component
        // left the render stack, so they don't render as part of it.
        if ($rendered !== null) {
            $transport->setHtml($this->pageAssets->renderBefore($rendered) . $transport->getHtml());
        }
    }
}
