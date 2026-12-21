<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Observer;

use Exception;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\EventBus;
use Magewirephp\Magewire\MagewireManager;
use Magewirephp\Magewire\Mechanisms\DataStore;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\Layout\LayoutLifecycle;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\Management\LayoutLifecycleManager;
use Magewirephp\Magewire\Model\App\ExceptionManager;
use Magewirephp\Magewire\Model\View\PageAssets;
use Magewirephp\Magewire\Observer\ViewBlockAbstractToHtmlAfter;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Where the page's Magewire assets go when the page layout left them to the first top-level component (see PageAssets).
 */
class ViewBlockAbstractToHtmlAfterTest extends TestCase
{
    private const COMPONENT_HTML = '<div wire:snapshot="{}" wire:id="component">Component</div>';

    private ObjectManagerInterface|null $previousObjectManager = null;

    private DataStore $dataStore;

    private Component $component;

    /** @var string[] What happened, in order. */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->previousObjectManager = (new ReflectionProperty(ObjectManager::class, '_instance'))->getValue();

        $this->dataStore = new DataStore();
        $eventBus = new EventBus();
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            fn (string $class) => match ($class) {
                DataStore::class => $this->dataStore,
                EventBus::class => $eventBus,
                default => null
            }
        );
        ObjectManager::setInstance($objectManager);

        $this->component = $this->createStub(Component::class);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(ObjectManager::class, '_instance'))->setValue(null, $this->previousObjectManager);
    }

    public function test_a_rendered_component_gets_the_assets_once_it_left_the_render_stack(): void
    {
        $html = $this->observe($this->magewireManager());

        self::assertSame('ASSETS' . self::COMPONENT_HTML, $html);
        self::assertSame(['render', 'pop', 'assets'], $this->calls);
    }

    public function test_a_component_update_leaves_the_assets_alone(): void
    {
        $this->dataStore->set($this->component, 'magewire:update', true);

        $html = $this->observe($this->magewireManager());

        self::assertSame('<div>Template</div>', $html);
        self::assertNotContains('assets', $this->calls);
    }

    /**
     * Its exception block takes its place, without the assets: the root block renders them instead (see PageAssets).
     */
    public function test_a_component_that_fails_to_render_leaves_the_assets_to_the_root_block(): void
    {
        $magewireManager = $this->createStub(MagewireManager::class);
        $magewireManager->method('render')->willThrowException(new Exception('Rendering failed.'));

        $html = $this->observe($magewireManager);

        self::assertSame('Exception', $html);
        self::assertNotContains('assets', $this->calls);
    }

    private function observe(MagewireManager $magewireManager): string
    {
        $block = $this->block(['magewire' => $this->component]);
        $transport = new DataObject(['html' => '<div>Template</div>']);
        $observer = new Observer(['block' => $block, 'transport' => $transport]);

        (new ViewBlockAbstractToHtmlAfter(
            $magewireManager,
            $this->exceptionManager(),
            $this->lifecycleManager(),
            $this->pageAssets()
        ))->execute($observer);

        return (string) $transport->getData('html');
    }

    private function magewireManager(): MagewireManager
    {
        $magewireManager = $this->createStub(MagewireManager::class);
        $magewireManager->method('render')->willReturnCallback(function (AbstractBlock $block) {
            $this->calls[] = 'render';

            return [$block, self::COMPONENT_HTML];
        });

        return $magewireManager;
    }

    private function exceptionManager(): ExceptionManager
    {
        $exceptionBlock = $this->createStub(AbstractBlock::class);
        $exceptionBlock->method('toHtml')->willReturn('Exception');

        $exceptionManager = $this->createStub(ExceptionManager::class);
        $exceptionManager->method('handleWithBlock')->willReturn($exceptionBlock);

        return $exceptionManager;
    }

    private function lifecycleManager(): LayoutLifecycleManager
    {
        $lifecycle = $this->createStub(LayoutLifecycle::class);
        $lifecycle->method('pop')->willReturnCallback(function () use (&$lifecycle) {
            $this->calls[] = 'pop';

            return $lifecycle;
        });

        $lifecycleManager = $this->createStub(LayoutLifecycleManager::class);
        $lifecycleManager->method('target')->willReturn($lifecycle);
        $lifecycleManager->method('forMagewire')->willReturn($lifecycle);

        return $lifecycleManager;
    }

    private function pageAssets(): PageAssets
    {
        $pageAssets = $this->createStub(PageAssets::class);
        $pageAssets->method('renderBefore')->willReturnCallback(function () {
            $this->calls[] = 'assets';

            return 'ASSETS';
        });

        return $pageAssets;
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
