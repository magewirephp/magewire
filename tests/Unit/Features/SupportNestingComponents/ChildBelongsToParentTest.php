<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Features\SupportNestingComponents;

use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Features\SupportNestingComponents\SupportNestingComponents;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContext;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContext\Effects;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContext\Memo;
use Magewirephp\Magewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Magewirephp\Magewire\Tests\Unit\Fixtures\MagewireRuntime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Magewirephp\Magewire\store;
use function Magewirephp\Magewire\trigger;

require_once __DIR__ . '/../../Fixtures/MagewireRuntime.php';

/**
 * A child that its parent renders again in the same request must have been mounted by that parent,
 * under that key. Driven through the events SupportNestingComponents::provide() listens to.
 */
class ChildBelongsToParentTest extends TestCase
{
    use MagewireRuntime;

    protected function setUp(): void
    {
        $this->bootMagewireRuntime();
        SupportNestingComponents::$stubbedChildren = [];
        SupportNestingComponents::provide();
    }

    protected function tearDown(): void
    {
        SupportNestingComponents::$stubbedChildren = [];
        $this->shutdownMagewireRuntime();
    }

    public function test_mounted_child_carries_its_parent_and_key_through_the_snapshot_memo(): void
    {
        $child = $this->component('child');
        trigger('mount', $child, [], 'key-1', $this->component('parent'));

        self::assertSame(['parent', 'key-1'], $this->dehydratedMemo($child)['parent'] ?? null);
    }

    public function test_parent_memo_survives_an_update_of_the_child(): void
    {
        $child = $this->component('child');
        $this->hook($child)->hydrate(['id' => 'child', 'children' => [], 'parent' => ['parent', 'key-1']]);

        self::assertSame(['parent', 'key-1'], $this->dehydratedMemo($child)['parent'] ?? null);
    }

    public function test_component_without_a_parent_carries_no_parent_memo(): void
    {
        $component = $this->component('root');
        trigger('mount', $component, [], null, null);

        self::assertArrayNotHasKey('parent', $this->dehydratedMemo($component));
    }

    public function test_child_of_the_rendering_parent_is_accepted(): void
    {
        $this->renderChildAgain('parent', 'key-1', 'child');
        $this->hook($this->component('child'))->hydrate(['id' => 'child', 'children' => [], 'parent' => ['parent', 'key-1']]);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('foreignParents')]
    public function test_child_of_another_parent_or_key_is_rejected(array $memo): void
    {
        $this->renderChildAgain('parent', 'key-1', 'child');

        $this->expectException(CorruptComponentPayloadException::class);
        $this->hook($this->component('child'))->hydrate(['id' => 'child', 'children' => []] + $memo);
    }

    public static function foreignParents(): array
    {
        return [
            'another parent' => [['parent' => ['other', 'key-1']]],
            'another key' => [['parent' => ['parent', 'key-2']]],
            'no parent' => [[]],
        ];
    }

    /** The parent finds the child among the ones it rendered before, so it only stubs it. */
    private function renderChildAgain(string $parentId, string $key, string $childId): void
    {
        $parent = $this->component($parentId);
        store($parent)->set('previousChildren', [$key => ['div', $childId]]);

        trigger('pre-mount', 'child', [], $key, $parent, static function (): void {});
    }

    private function dehydratedMemo(Component $component): array
    {
        $context = new ComponentContext(null, $component, false, new Effects(), new Memo());
        $this->hook($component)->dehydrate($context);

        return $context->getMemo()->toArray();
    }

    private function hook(Component $component): SupportNestingComponents
    {
        $hook = new SupportNestingComponents();
        $hook->setComponent($component);

        return $hook;
    }

    private function component(string $id): Component
    {
        $component = new class extends Component {};
        $component->setId($id);
        $component->setName($id);

        return $component;
    }
}
