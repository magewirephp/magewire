<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Features\SupportMagewireFlakes\Layout;

use Magento\Framework\View\LayoutInterface;
use Magewirephp\Magewire\Features\SupportMagewireFlakes\Contracts\FlakeNamespaceInterface;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\Management\LayoutManager;

class FlakeLayoutFactory
{
    /**
     * @param LayoutManager $layoutManager
     */
    public function __construct(
        private readonly LayoutManager $layoutManager
    ) {
    }

    /**
     * Create a fresh pageless layout for a namespace.
     *
     * @param FlakeNamespaceInterface $namespace
     */
    public function create(FlakeNamespaceInterface $namespace): LayoutInterface
    {
        /*
         * Not cacheable: the page cache plugins act on every layout that generates its elements. A cacheable flake
         * layout would mark the response public (also on a page that holds a non-cacheable block) and depersonalize
         * the session halfway through rendering the page. Whether a page is cached is up to the page layout only.
         */
        $layout = $this->layoutManager->factory()->create(['cacheable' => false]);
        $layout = $this->layoutManager->decorator()->decorateForPagelessBlockFetching($layout);
        $layout->getUpdate()->addHandle($namespace->handles());

        return $layout;
    }
}
