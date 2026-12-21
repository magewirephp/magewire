<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Model\View;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\Layout\LayoutLifecycle;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\Management\LayoutLifecycleManager;
use Magewirephp\Magewire\Model\View\PageAssets;
use PHPUnit\Framework\TestCase;
use WeakMap;

class PageAssetsTest extends TestCase
{
    private const ASSETS = '<link rel="stylesheet" href="magewire.css"><script>window.Magewire = new Proxy({}, {});</script>';

    /** @var WeakMap<Component, Component> Child → parent component. */
    private WeakMap $parents;

    protected function setUp(): void
    {
        $this->parents = new WeakMap();
    }

    public function test_the_first_top_level_component_gets_the_assets_and_the_next_one_nothing(): void
    {
        $pageAssets = $this->pageAssets($this->root());

        self::assertSame(self::ASSETS, $pageAssets->renderBefore($this->component()));
        self::assertSame('', $pageAssets->renderBefore($this->component()));
    }

    /**
     * A child renders, and so asks, before its parent: the assets belong before the parent's markup instead.
     */
    public function test_a_nested_component_leaves_the_assets_to_its_parent(): void
    {
        $pageAssets = $this->pageAssets($this->root());
        $parent = $this->component();
        $child = $this->component();
        $this->parents[$child] = $parent;

        self::assertSame('', $pageAssets->renderBefore($child));
        self::assertSame(self::ASSETS, $pageAssets->renderBefore($parent));
    }

    /**
     * The root block renders the assets when no component took them, e.g. because the only one failed to render.
     */
    public function test_the_root_block_gets_the_assets_only_if_no_component_took_them(): void
    {
        $pageAssets = $this->pageAssets($this->root());
        self::assertSame(self::ASSETS, $pageAssets->render());

        $pageAssets = $this->pageAssets($this->root());
        $pageAssets->renderBefore($this->component());
        self::assertSame('', $pageAssets->render());
    }

    public function test_renders_nothing_without_the_root_block(): void
    {
        self::assertSame('', $this->pageAssets(false)->renderBefore($this->component()));
    }

    private function pageAssets(AbstractBlock|false $root): PageAssets
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturnCallback(static fn (string $name) => $name === 'magewire' ? $root : false);

        $lifecycle = $this->createStub(LayoutLifecycle::class);
        $lifecycle->method('parentComponent')->willReturnCallback(fn (Component $component) => $this->parents[$component] ?? null);

        $lifecycleManager = $this->createStub(LayoutLifecycleManager::class);
        $lifecycleManager->method('forMagewire')->willReturn($lifecycle);

        return new PageAssets($layout, $lifecycleManager);
    }

    private function root(): AbstractBlock
    {
        $root = $this->createStub(AbstractBlock::class);
        $root->method('getChildHtml')->willReturnCallback(static fn (string $alias) => $alias === 'assets' ? self::ASSETS : '');

        return $root;
    }

    private function component(): Component
    {
        return $this->createStub(Component::class);
    }
}
