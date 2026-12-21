<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\View\Asset\GroupedCollection;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magewirephp\Magewire\Observer\LayoutGenerateBlocksAfter;
use PHPUnit\Framework\TestCase;

/**
 * The page layout as layout_generate_blocks_after sees it: built, nothing rendered yet.
 */
class LayoutGenerateBlocksAfterTest extends TestCase
{
    private const STYLESHEET_FILE = 'Magewirephp_Magewire::css/magewire.css';
    private const THEME_STYLESHEET_FILE = 'css/styles.css';

    /** @var array<string, string> Element name → parent name. */
    private array $parents = [];

    /** @var array<string, AbstractBlock> */
    private array $blocks = [];

    /** @var array<string, true> */
    private array $headAssets = [];

    /** @var string[] The elements moved into "magewire.assets", in order. */
    private array $moved = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->parents = [
            'magewire' => 'before.body.end',
            'magewire.assets' => 'magewire',
            'magewire.stylesheet' => 'magewire',
            'magewire.priority' => 'after.body.start'
        ];
        $this->blocks = [
            'magewire' => $this->block(),
            'magewire.stylesheet' => $this->block(['file' => self::STYLESHEET_FILE]),
            'magewire.priority' => $this->block(),
            'content.text' => $this->block()
        ];
        $this->headAssets = [self::THEME_STYLESHEET_FILE => true, self::STYLESHEET_FILE => true];
    }

    public function test_a_layout_without_components_moves_the_stylesheet_and_the_priority_block_into_the_root(): void
    {
        $this->observe();

        self::assertNull($this->blocks['magewire']->getData('layout_declares_components'));
        self::assertSame([self::THEME_STYLESHEET_FILE], array_keys($this->headAssets));
        self::assertSame('magewire.assets', $this->parents['magewire.stylesheet']);
        self::assertSame('magewire.assets', $this->parents['magewire.priority']);
        self::assertSame(['magewire.stylesheet', 'magewire.priority'], $this->moved, 'The stylesheet comes first.');
    }

    public function test_a_layout_with_a_component_keeps_the_stylesheet_in_the_head_and_the_priority_block_in_the_body(): void
    {
        $this->blocks['checkout.component'] = $this->block(['magewire' => new \stdClass()]);

        $this->observe();

        $this->assertNothingMoved();
        self::assertTrue($this->blocks['magewire']->getData('layout_declares_components'), 'The root renders as before.');
    }

    /**
     * Magewire v1 compatibility layers declare a component with the array form of the "magewire" argument.
     */
    public function test_a_component_declared_with_the_array_form_counts_as_a_component(): void
    {
        $this->blocks['v1.component'] = $this->block(['magewire' => ['type' => 'Vendor\Module\Magewire\Component']]);

        $this->observe();

        $this->assertNothingMoved();
    }

    public function test_a_component_declared_with_the_boolean_form_counts_as_a_component(): void
    {
        $this->blocks['boolean.component'] = $this->block(['magewire' => true]);

        $this->observe();

        $this->assertNothingMoved();
    }

    public function test_render_without_components_on_the_root_keeps_everything_in_place(): void
    {
        $this->blocks['magewire'] = $this->block(['render_without_components' => true]);

        $this->observe();

        $this->assertNothingMoved();
    }

    public function test_a_stylesheet_the_theme_removed_from_the_head_is_not_brought_back(): void
    {
        unset($this->headAssets[self::STYLESHEET_FILE]);

        $this->observe();

        self::assertNull($this->blocks['magewire']->getData('layout_declares_components'));
        self::assertSame([self::THEME_STYLESHEET_FILE], array_keys($this->headAssets));
        self::assertSame('magewire', $this->parents['magewire.stylesheet']);
        self::assertSame('magewire.assets', $this->parents['magewire.priority']);
    }

    public function test_a_layout_without_the_priority_block_still_moves_the_stylesheet(): void
    {
        unset($this->parents['magewire.priority'], $this->blocks['magewire.priority']);

        $this->observe();

        self::assertArrayNotHasKey(self::STYLESHEET_FILE, $this->headAssets);
        self::assertSame('magewire.assets', $this->parents['magewire.stylesheet']);
    }

    public function test_without_the_stylesheet_block_the_stylesheet_stays_in_the_head(): void
    {
        unset($this->parents['magewire.stylesheet'], $this->blocks['magewire.stylesheet']);

        $this->observe();

        self::assertArrayHasKey(self::STYLESHEET_FILE, $this->headAssets);
        self::assertSame(['magewire.priority'], $this->moved);
    }

    public function test_a_stylesheet_block_without_a_file_leaves_the_head_alone(): void
    {
        $this->blocks['magewire.stylesheet'] = $this->block();

        $this->observe();

        self::assertArrayHasKey(self::STYLESHEET_FILE, $this->headAssets);
        self::assertSame(['magewire.priority'], $this->moved);
    }

    /**
     * The head assets belong to the whole page, e.g. when a module builds a second, isolated page in the same request.
     */
    public function test_a_layout_other_than_the_page_layout_is_left_alone(): void
    {
        $this->observe($this->layout(), $this->layout());

        $this->assertNothingMoved();
    }

    public function test_an_event_without_a_layout_does_not_fail(): void
    {
        $observer = new Observer();

        (new LayoutGenerateBlocksAfter($this->pageConfig(), $this->layout()))->execute($observer);

        $this->assertNothingMoved();
    }

    /**
     * E.g. a layout result for an AJAX response, or a theme that removed the root block.
     */
    public function test_a_layout_without_the_magewire_root_is_left_alone(): void
    {
        unset($this->parents['magewire'], $this->parents['magewire.assets'], $this->blocks['magewire']);

        $this->observe();

        self::assertArrayHasKey(self::STYLESHEET_FILE, $this->headAssets);
        self::assertSame('after.body.start', $this->parents['magewire.priority']);
    }

    private function assertNothingMoved(): void
    {
        self::assertArrayHasKey(self::STYLESHEET_FILE, $this->headAssets);
        self::assertSame('magewire', $this->parents['magewire.stylesheet']);
        self::assertSame('after.body.start', $this->parents['magewire.priority']);
    }

    private function observe(LayoutInterface|null $layout = null, LayoutInterface|null $pageLayout = null): void
    {
        $layout ??= $this->layout();
        $observer = new Observer();
        $observer->setData('layout', $layout);

        (new LayoutGenerateBlocksAfter($this->pageConfig(), $pageLayout ?? $layout))->execute($observer);
    }

    private function layout(): LayoutInterface
    {
        $layout = $this->createStub(LayoutInterface::class);

        $layout->method('hasElement')->willReturnCallback(fn (string $name) => isset($this->parents[$name]));
        $layout->method('getBlock')->willReturnCallback(fn (string $name) => $this->blocks[$name] ?? false);
        $layout->method('getAllBlocks')->willReturnCallback(fn () => $this->blocks);
        $layout->method('setChild')->willReturnCallback(
            function (string $parent, string $element) use ($layout) {
                self::assertArrayHasKey($element, $this->parents, "\"$element\" is not in the layout.");
                $this->parents[$element] = $parent;
                $this->moved[] = $element;

                return $layout;
            }
        );

        return $layout;
    }

    private function pageConfig(): PageConfig
    {
        $assets = $this->createStub(GroupedCollection::class);
        $assets->method('has')->willReturnCallback(fn (string $file) => isset($this->headAssets[$file]));
        $assets->method('remove')->willReturnCallback(function (string $file) {
            unset($this->headAssets[$file]);
        });

        $pageConfig = $this->createStub(PageConfig::class);
        $pageConfig->method('getAssetCollection')->willReturn($assets);

        return $pageConfig;
    }

    private function block(array $data = []): AbstractBlock
    {
        $block = new class extends AbstractBlock {
            /** A layout block without Magento's block context; only its data is used here. */
            public function __construct()
            {
            }
        };
        $block->setData($data);

        return $block;
    }
}
