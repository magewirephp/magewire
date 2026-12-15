<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Mechanisms\HandleRequests;

use Exception;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Serialize\SerializerInterface;
use Magewirephp\Magewire\MagewireManager;
use Magewirephp\Magewire\MagewireServiceProvider;
use Magewirephp\Magewire\Mechanisms\HandleComponents\Snapshot;
use Magewirephp\Magewire\Mechanisms\HandleRequests\ComponentRequestContext;
use Magewirephp\Magewire\Mechanisms\HandleRequests\Filter\RequestFilterPipeline;
use Magewirephp\Magewire\Mechanisms\HandleRequests\HandleRequests;
use Magewirephp\Magewire\Mechanisms\HandleRequests\RequestContext;
use Magewirephp\Magewire\Mechanisms\HandleRequests\RequestContextFactory;
use Magewirephp\Magewire\Tests\Unit\Fixtures\MagewireRuntime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

require_once __DIR__ . '/../../Fixtures/MagewireRuntime.php';

/**
 * Livewire 3.8.14 rejects a malformed "components" payload before any component is touched.
 * Magewire overrides handleUpdate(), so the check has to hold here too: the rejection must be an
 * Exception (which the Update controller turns into an error response), never a TypeError or
 * other PHP Error, and no component may be reconstructed or rendered.
 */
class HandleUpdatePayloadValidationTest extends TestCase
{
    use MagewireRuntime;

    private const NO_COMPONENTS = '__no_components_param__';

    private Http $request;

    private MagewireManager $magewireManager;

    protected function setUp(): void
    {
        $this->bootMagewireRuntime();
        $this->ensureGeneratedFactory(RequestContextFactory::class, RequestContext::class);

        $this->request = $this->createMock(Http::class);
        $this->magewireManager = $this->createMock(MagewireManager::class);

        // Rendering a component is the second half of processing it; neither half may run.
        $this->magewireManager->expects(self::never())->method('render');
    }

    protected function tearDown(): void
    {
        $this->shutdownMagewireRuntime();
    }

    #[DataProvider('malformedComponentsParams')]
    public function test_handle_update_rejects_a_malformed_components_payload(mixed $components): void
    {
        $this->assertRejectedWithoutProcessing($components);
    }

    public static function malformedComponentsParams(): array
    {
        return [
            'missing' => [self::NO_COMPONENTS],
            'null' => [null],
            'empty array' => [[]],
            'string' => ['components'],
            'integer' => [1],
        ];
    }

    #[DataProvider('malformedComponentEntries')]
    public function test_handle_update_rejects_a_malformed_component_entry(mixed $entry): void
    {
        $this->assertRejectedWithoutProcessing([$entry]);
    }

    public static function malformedComponentEntries(): array
    {
        $snapshot = '{"data":[],"memo":{"id":"probe","name":"probe"},"checksum":"x"}';

        return [
            'entry is a string' => ['component'],
            'entry is null' => [null],
            'snapshot missing' => [['updates' => [], 'calls' => []]],
            'snapshot null' => [['snapshot' => null, 'updates' => [], 'calls' => []]],
            'snapshot is an array' => [['snapshot' => ['data' => [], 'memo' => []], 'updates' => [], 'calls' => []]],
            'snapshot is an integer' => [['snapshot' => 1, 'updates' => [], 'calls' => []]],
            'updates missing' => [['snapshot' => $snapshot, 'calls' => []]],
            'updates is a string' => [['snapshot' => $snapshot, 'updates' => 'count', 'calls' => []]],
            'updates null' => [['snapshot' => $snapshot, 'updates' => null, 'calls' => []]],
            'calls missing' => [['snapshot' => $snapshot, 'updates' => []]],
            'calls is a string' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => 'increment']],
            'calls null' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => null]],
        ];
    }

    /**
     * In Magewire the update route already turned each entry into a ComponentRequestContext, whose
     * constructor accepts anything for updates and calls. Those must be arrays as well.
     */
    #[DataProvider('malformedRequestContexts')]
    public function test_handle_update_rejects_a_request_context_with_malformed_updates_or_calls(
        mixed $updates,
        mixed $calls
    ): void {
        $this->assertRejectedWithoutProcessing([
            new ComponentRequestContext($this->createMock(Snapshot::class), $calls, $updates),
        ]);
    }

    public static function malformedRequestContexts(): array
    {
        return [
            'updates is a string' => ['count', []],
            'updates null' => [null, []],
            'calls is a string' => [[], 'increment'],
            'calls null' => [[], null],
        ];
    }

    /**
     * Control: a well-formed request context still gets through to reconstruction, so a
     * handleUpdate() that rejects everything cannot pass the cases above.
     */
    public function test_handle_update_reconstructs_a_well_formed_request_context(): void
    {
        $this->stubComponentsParam([
            new ComponentRequestContext($this->createMock(Snapshot::class), [], []),
        ]);

        $reached = new \RuntimeException('reconstruction reached');
        $this->eventBus->on('magewire:component:reconstruct', static function () use ($reached): void {
            throw $reached;
        });

        try {
            $this->handleRequests()->handleUpdate();
            self::fail('handleUpdate() returned without reconstructing the component.');
        } catch (\RuntimeException $exception) {
            self::assertSame($reached, $exception, 'Rejected a well-formed request: ' . $exception->getMessage());
        }
    }

    /**
     * Validation covers the whole payload up front: a well-formed component listed before a
     * malformed one must not be processed either.
     */
    public function test_handle_update_processes_no_component_when_a_later_entry_is_malformed(): void
    {
        $wellFormed = new ComponentRequestContext($this->createMock(Snapshot::class), [], []);

        $this->assertRejectedWithoutProcessing([
            $wellFormed,
            ['snapshot' => '{"data":[],"memo":[],"checksum":"x"}', 'updates' => [], 'calls' => 'increment'],
        ]);
    }

    private function stubComponentsParam(mixed $components): void
    {
        $this->request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => $key === 'components'
                ? ($components === self::NO_COMPONENTS ? $default : $components)
                : $default
        );
    }

    /**
     * Booted like the service provider does at runtime, so the request filter pipeline listens on
     * the "request" event exactly as it does in a real update.
     */
    private function handleRequests(): HandleRequests
    {
        $requestContextFactory = $this->createMock(RequestContextFactory::class);
        $requestContextFactory->method('create')->willReturn($this->createMock(RequestContext::class));

        $handleRequests = new HandleRequests(
            $this->request,
            $this->magewireManager,
            $this->createMock(SerializerInterface::class),
            $this->createMock(MagewireServiceProvider::class),
            $requestContextFactory,
            new RequestFilterPipeline([])
        );

        $handleRequests->boot();

        return $handleRequests;
    }

    private function assertRejectedWithoutProcessing(mixed $components): void
    {
        $this->stubComponentsParam($components);
        $handleRequests = $this->handleRequests();

        $thrown = null;

        try {
            $handleRequests->handleUpdate();
        } catch (Throwable $throwable) {
            $thrown = $throwable;
        }

        self::assertNotNull($thrown, 'A malformed components payload was accepted.');
        // The Update controller turns an Exception into an error response; an Error escapes it.
        self::assertInstanceOf(Exception::class, $thrown, sprintf(
            'A malformed components payload leaked %s instead of an Exception: %s',
            get_class($thrown),
            $thrown->getMessage()
        ));

        self::assertFalse(
            $this->hasFired('magewire:component:reconstruct'),
            'A component was reconstructed from a malformed components payload.'
        );
    }
}
