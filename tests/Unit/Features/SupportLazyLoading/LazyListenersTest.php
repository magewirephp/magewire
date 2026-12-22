<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Features\SupportLazyLoading;

use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Features\SupportEvents\SupportEvents;
use Magewirephp\Magewire\Features\SupportMagewireEvents\SupportMagewireEvents;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContext;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContext\Effects;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContext\Memo;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\ComponentArguments\LayoutArgumentOverlay;
use Magewirephp\Magewire\Tests\Unit\Fixtures\MagewireRuntime;
use PHPUnit\Framework\TestCase;

use function Magewirephp\Magewire\store;

require_once __DIR__ . '/../../Fixtures/MagewireRuntime.php';

/**
 * A placeholder rejects everything but its own __lazyLoad, events included. So a lazy component may
 * only register its listeners in the browser once it has loaded.
 */
class LazyListenersTest extends TestCase
{
    use MagewireRuntime;

    protected function setUp(): void
    {
        $this->bootMagewireRuntime();
    }

    protected function tearDown(): void
    {
        $this->shutdownMagewireRuntime();
    }

    public function test_placeholder_registers_no_listeners(): void
    {
        self::assertNull($this->listenersAfterDehydrate(mounting: true, store: ['isLazyLoadMounting' => true]));
    }

    public function test_lazy_component_registers_its_listeners_when_it_loads(): void
    {
        self::assertSame(
            ['probe:kept', 'probe:removed'],
            $this->listenersAfterDehydrate(mounting: false, store: ['isLazyLoadHydrating' => true])
        );
    }

    public function test_regular_component_registers_its_listeners_on_mount_only(): void
    {
        self::assertSame(['probe:kept', 'probe:removed'], $this->listenersAfterDehydrate(mounting: true));
        self::assertNull($this->listenersAfterDehydrate(mounting: false));
    }

    public function test_listener_removed_through_layout_stays_removed_when_a_lazy_component_loads(): void
    {
        self::assertSame(
            ['probe:kept'],
            $this->listenersAfterDehydrate(
                mounting: false,
                store: ['isLazyLoadHydrating' => true],
                layoutListeners: ['probe:removed' => false]
            )
        );
    }

    private function listenersAfterDehydrate(bool $mounting, array $store = [], array $layoutListeners = []): array|null
    {
        $component = new class extends Component {
            protected $listeners = ['probe:kept' => 'onKept', 'probe:removed' => 'onRemoved'];
        };
        $component->setId('probe');
        $component->setName('probe');

        foreach ($store as $key => $value) {
            store($component)->set($key, $value);
        }

        $context = new ComponentContext(null, $component, $mounting, new Effects(), new Memo());

        $overlay = $this->createMock(LayoutArgumentOverlay::class);
        $overlay->method('get')->willReturn($layoutListeners);
        $overlay->method('removed')->willReturnCallback(
            static fn (array $listeners, array $tombstones) => array_filter(
                $listeners,
                static fn ($listener) => in_array($listener, $tombstones, true)
            )
        );

        foreach ([new SupportEvents(), new SupportMagewireEvents($overlay)] as $hook) {
            $hook->setComponent($component);
            $hook->dehydrate($context);
        }

        return $context->getEffects()->getData('listeners');
    }
}
