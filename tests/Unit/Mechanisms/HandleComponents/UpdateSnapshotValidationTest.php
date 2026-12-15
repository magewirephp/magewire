<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Mechanisms\HandleComponents;

use Exception;
use Magento\Framework\View\Element\AbstractBlock;
use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Mechanisms\HandleComponents\Checksum;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContext;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContextFactory;
use Magewirephp\Magewire\Mechanisms\HandleComponents\HandleComponents;
use Magewirephp\Magewire\Tests\Unit\Fixtures\MagewireRuntime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

require_once __DIR__ . '/../../Fixtures/MagewireRuntime.php';

/**
 * Livewire 3.8.14 validates the snapshot and call structure before a component is hydrated.
 * Magewire overrides HandleComponents::update(), so the check has to hold here too: a malformed
 * snapshot or call is rejected with an Exception and leaves the component exactly as it was.
 */
class UpdateSnapshotValidationTest extends TestCase
{
    use MagewireRuntime;

    private Component $component;

    private AbstractBlock $block;

    private HandleComponents $handleComponents;

    protected function setUp(): void
    {
        $this->bootMagewireRuntime();
        $this->ensureGeneratedFactory(ComponentContextFactory::class, ComponentContext::class);

        HandleComponents::$componentStack = [];
        HandleComponents::$renderStack = [];

        $this->component = new class extends Component {
            public int $count = 1;

            public function increment(): void
            {
                $this->count++;
            }
        };

        $this->block = $this->createMock(AbstractBlock::class);
        $this->block->method('getData')->willReturnCallback(
            fn ($key = '', $index = null) => $key === 'magewire' ? $this->component : null
        );
        $this->block->method('getNameInLayout')->willReturn('probe');

        $contextFactory = $this->createMock(ComponentContextFactory::class);
        $contextFactory->method('create')->willReturn($this->createMock(ComponentContext::class));

        $this->handleComponents = new HandleComponents($contextFactory, $this->createMock(Checksum::class), []);
    }

    protected function tearDown(): void
    {
        HandleComponents::$componentStack = [];
        HandleComponents::$renderStack = [];

        $this->shutdownMagewireRuntime();
    }

    #[DataProvider('malformedSnapshots')]
    public function test_update_rejects_a_malformed_snapshot(mixed $snapshot): void
    {
        $this->assertRejectedWithoutStateChange($snapshot, ['count' => 5], []);
    }

    public static function malformedSnapshots(): array
    {
        $valid = self::validSnapshot();

        return [
            'snapshot is a string' => ['{"data":[]}'],
            'snapshot is null' => [null],
            'data missing' => [self::without($valid, 'data')],
            'data is a string' => [array_replace($valid, ['data' => 'count'])],
            'data is null' => [array_replace($valid, ['data' => null])],
            'memo missing' => [self::without($valid, 'memo')],
            'memo is a string' => [array_replace($valid, ['memo' => 'probe'])],
            'checksum missing' => [self::without($valid, 'checksum')],
            'checksum is an integer' => [array_replace($valid, ['checksum' => 123])],
            'checksum is an array' => [array_replace($valid, ['checksum' => ['x']])],
            'memo.id missing' => [array_replace($valid, ['memo' => ['name' => 'probe']])],
            'memo.id is an integer' => [array_replace($valid, ['memo' => ['id' => 1, 'name' => 'probe']])],
            'memo.id is an array' => [array_replace($valid, ['memo' => ['id' => ['probe'], 'name' => 'probe']])],
            'memo.name missing' => [array_replace($valid, ['memo' => ['id' => 'probe']])],
            'memo.name is null' => [array_replace($valid, ['memo' => ['id' => 'probe', 'name' => null]])],
            'memo.name is an array' => [array_replace($valid, ['memo' => ['id' => 'probe', 'name' => ['probe']]])],
        ];
    }

    #[DataProvider('malformedCalls')]
    public function test_update_rejects_a_malformed_call(array $calls): void
    {
        $this->assertRejectedWithoutStateChange(self::validSnapshot(), ['count' => 5], $calls);
    }

    public static function malformedCalls(): array
    {
        return [
            'call is a string' => [['increment']],
            'call is null' => [[null]],
            'method missing' => [[['params' => []]]],
            'method is an integer' => [[['method' => 1, 'params' => []]]],
            'method is an array' => [[['method' => ['increment'], 'params' => []]]],
            'params missing' => [[['method' => 'increment']]],
            'params is a string' => [[['method' => 'increment', 'params' => 'x']]],
            'params is null' => [[['method' => 'increment', 'params' => null]]],
            'second call malformed' => [[
                ['method' => 'increment', 'params' => []],
                ['method' => 'increment', 'params' => 'x'],
            ]],
        ];
    }

    private function assertRejectedWithoutStateChange(mixed $snapshot, array $updates, array $calls): void
    {
        $thrown = null;

        try {
            $this->handleComponents->update($snapshot, $updates, $calls, $this->block);
        } catch (Throwable $throwable) {
            $thrown = $throwable;
        }

        self::assertNotNull($thrown, 'A malformed snapshot or call was accepted.');
        self::assertInstanceOf(Exception::class, $thrown, sprintf(
            'A malformed snapshot or call leaked %s instead of an Exception: %s',
            get_class($thrown),
            $thrown->getMessage()
        ));

        self::assertSame(1, $this->component->count, 'The component state changed.');
        self::assertFalse($this->hasFired('hydrate'), 'The component was hydrated.');
        self::assertFalse($this->hasFired('update'), 'A property update was applied.');
        self::assertFalse($this->hasFired('call'), 'A method call was dispatched.');
        self::assertSame([], HandleComponents::$componentStack, 'The component was left on the component stack.');
    }

    private static function validSnapshot(): array
    {
        return [
            'data' => ['count' => 1],
            'memo' => ['id' => 'probe', 'name' => 'probe'],
            'checksum' => 'checksum',
        ];
    }

    private static function without(array $snapshot, string $key): array
    {
        unset($snapshot[$key]);

        return $snapshot;
    }
}
