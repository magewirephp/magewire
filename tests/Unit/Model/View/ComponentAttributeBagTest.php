<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Model\View;

use Magewirephp\Magewire\Model\View\ComponentAttributeBag;
use Magewirephp\Magewire\Support\DataCollection\Filter;
use PHPUnit\Framework\TestCase;

class ComponentAttributeBagTest extends TestCase
{
    public function test_passed_class_and_style_are_added_to_the_defaults(): void
    {
        $bag = $this->bag(['class' => 'extra', 'style' => 'color: red']);

        self::assertSame(
            'class="base extra" style="display: block; color: red"',
            $bag->toHtml(['class' => 'base', 'style' => 'display: block;'])
        );
    }

    public function test_other_passed_attributes_replace_their_default(): void
    {
        self::assertSame('type="submit"', $this->bag(['type' => 'submit'])->toHtml(['type' => 'button']));
    }

    public function test_flags_render_bare_and_false_or_null_are_left_out(): void
    {
        $bag = $this->bag(['disabled' => true, 'hidden' => false, 'title' => null, 0 => 'x-cloak']);

        self::assertSame('disabled x-cloak', $bag->toHtml());
    }

    public function test_values_are_escaped_and_except_leaves_attributes_out(): void
    {
        $bag = $this->bag(['data-x' => '"><script>', 'id' => 'kept', 'wire:model' => 'name']);

        self::assertSame('data-x="&quot;&gt;&lt;script&gt;" id="kept"', $bag->toHtml([], ['wire:model']));
        self::assertSame((string) $bag, $bag->toHtml());
    }

    /**
     * @param array<string|int, mixed> $items
     */
    private function bag(array $items): ComponentAttributeBag
    {
        return new ComponentAttributeBag($this->createStub(Filter::class), $items);
    }
}
