<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Features\SupportLazyLoading;

use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Features\SupportLazyLoading\SupportLazyLoading;
use Magewirephp\Magewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\ComponentArguments\MagewireArguments;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\ComponentResolver\ComponentResolver;
use Magewirephp\Magewire\Support\DataCollection;
use Magewirephp\Magewire\Tests\Unit\Fixtures\MagewireRuntime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Fixtures/MagewireRuntime.php';

/**
 * Livewire 3.8.14 hardens lazy loading: a placeholder that has not loaded yet accepts nothing but
 * its own __lazyLoad call, and its mount params only load the component they were captured for.
 * Magewire overrides SupportLazyLoading, so both checks are ported by hand. They are driven here
 * through the hook entry points the component lifecycle calls (callHydrate, callUpdate, callCall).
 */
class LazyLoadHardeningTest extends TestCase
{
    use MagewireRuntime;

    private const ID = 'magewire.playwright.lazyloading.onload';
    private const NAME = 'magewire.playwright.lazyloading.onload';

    protected function setUp(): void
    {
        $this->bootMagewireRuntime();
    }

    protected function tearDown(): void
    {
        $this->shutdownMagewireRuntime();
    }

    public function test_unloaded_lazy_component_rejects_a_property_update(): void
    {
        $hook = $this->lazyHook();
        $hook->callHydrate($this->unloadedMemo());

        $this->expectException(CorruptComponentPayloadException::class);
        $hook->callUpdate('count', 'count', 5);
    }

    public function test_unloaded_lazy_component_rejects_a_nested_property_update(): void
    {
        $hook = $this->lazyHook();
        $hook->callHydrate($this->unloadedMemo());

        $this->expectException(CorruptComponentPayloadException::class);
        $hook->callUpdate('items', 'items.0.name', 'probe');
    }

    #[DataProvider('methodsOtherThanLazyLoad')]
    public function test_unloaded_lazy_component_rejects_method_calls_other_than_lazy_load(string $method): void
    {
        $hook = $this->lazyHook();
        $hook->callHydrate($this->unloadedMemo());

        try {
            $hook->callCall($method, [], static function (): void {});
            self::fail(sprintf('Method "%s" was accepted on a lazy component that has not loaded yet.', $method));
        } catch (CorruptComponentPayloadException) {
            // Expected.
        }

        self::assertNull($hook->mountArguments, 'The component was mounted.');
    }

    public static function methodsOtherThanLazyLoad(): array
    {
        return [
            'public method' => ['increment'],
            'mount' => ['mount'],
            'event dispatch' => ['__dispatch'],
            'magic refresh' => ['$refresh'],
            'magic set' => ['$set'],
        ];
    }

    public function test_unloaded_lazy_component_loads_through_its_own_lazy_load(): void
    {
        $hook = $this->lazyHook(['probe' => 'ok']);
        $hook->callHydrate($this->unloadedMemo());
        $returnedEarly = false;

        $hook->callCall('__lazyLoad', [], static function () use (&$returnedEarly): void {
            $returnedEarly = true;
        });

        self::assertSame(['probe' => 'ok'], $hook->mountArguments);
        self::assertTrue($returnedEarly);
    }

    public function test_lazy_component_accepts_calls_once_it_has_loaded_in_the_same_request(): void
    {
        $hook = $this->lazyHook();
        $hook->callHydrate($this->unloadedMemo());
        $hook->callCall('__lazyLoad', [], static function (): void {});

        $hook->callUpdate('count', 'count', 5);
        $hook->callCall('increment', [], static function (): void {});

        $this->addToAssertionCount(1);
    }

    /**
     * Magewire re-derives mount params from layout, so the browser has no business sending any.
     * A client that sends Livewire's mount-params container captured for another component must not
     * get it applied: whether the hook refuses client params outright or verifies them like
     * upstream, the outcome is the same.
     */
    #[DataProvider('mountParamsForAnotherComponent')]
    public function test_lazy_load_rejects_mount_params_from_another_component(string $forId, string $forComponent): void
    {
        $hook = $this->lazyHook(['probe' => 'ok']);
        $hook->callHydrate($this->unloadedMemo());

        try {
            $hook->callCall('__lazyLoad', [$this->mountParamsContainer($forId, $forComponent)], static function (): void {});
            self::fail('Mount params captured for another component loaded this component.');
        } catch (CorruptComponentPayloadException) {
            // Expected.
        }

        self::assertNull($hook->mountArguments, 'The component was mounted.');
    }

    public static function mountParamsForAnotherComponent(): array
    {
        return [
            'different id' => ['another.component', self::NAME],
            'different name' => [self::ID, 'another.component'],
            'different id and name' => ['another.component', 'another.component'],
        ];
    }

    public function test_loaded_lazy_component_accepts_property_updates_and_calls(): void
    {
        $hook = $this->lazyHook();
        $hook->callHydrate(array_replace($this->unloadedMemo(), ['lazyLoaded' => true]));

        $hook->callUpdate('count', 'count', 5);
        $hook->callCall('increment', [], static function (): void {});

        self::assertNull($hook->mountArguments, 'An already loaded component was mounted again.');
    }

    public function test_non_lazy_component_accepts_property_updates_and_calls(): void
    {
        $hook = $this->lazyHook();
        $hook->callHydrate(['id' => self::ID, 'name' => self::NAME]);

        $hook->callUpdate('count', 'count', 5);
        $hook->callCall('increment', [], static function (): void {});

        self::assertNull($hook->mountArguments, 'A non-lazy component was mounted.');
    }

    /**
     * Livewire 3.8.14's encoded "__mountParamsContainer" snapshot, as its placeholder would send it.
     */
    private function mountParamsContainer(string $forId, string $forComponent): string
    {
        return base64_encode(json_encode([
            'data' => [
                'forMount' => ['probe' => 'tampered'],
                'forComponent' => $forComponent,
                'forId' => $forId,
            ],
            'memo' => ['id' => 'container', 'name' => '__mountParamsContainer'],
            'checksum' => str_repeat('0', 64),
        ]));
    }

    private function unloadedMemo(): array
    {
        return [
            'id' => self::ID,
            'name' => self::NAME,
            'lazyLoaded' => false,
            'lazyIsolated' => true,
            'lazyMode' => 'on-load',
        ];
    }

    /**
     * A lazy hook bound to a component whose resolver re-derives the given mount params, with the
     * mount lifecycle captured instead of run.
     */
    private function lazyHook(array $mountParams = []): SupportLazyLoading
    {
        $mountArguments = $this->createMock(DataCollection::class);
        $mountArguments->method('all')->willReturn($mountParams);

        $arguments = $this->createMock(MagewireArguments::class);
        $arguments->method('forMount')->willReturn($mountArguments);

        $resolver = $this->createMock(ComponentResolver::class);
        $resolver->method('arguments')->willReturn($arguments);

        $component = new class extends Component {
            public int $count = 0;

            public array $items = [];

            public function increment(): void
            {
                $this->count++;
            }
        };
        $component->setId(self::ID);
        $component->setName(self::NAME);
        $component->magewireResolver($resolver);

        $hook = new class extends SupportLazyLoading {
            public ?array $mountArguments = null;

            public function callMountLifecycleMethod($params)
            {
                $this->mountArguments = $params;
            }
        };
        $hook->setComponent($component);

        return $hook;
    }
}
