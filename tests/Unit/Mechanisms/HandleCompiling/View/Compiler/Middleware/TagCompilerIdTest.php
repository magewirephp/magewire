<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Mechanisms\HandleCompiling\View\Compiler\Middleware;

use Magewirephp\Magewire\Mechanisms\HandleCompiling\View\Compiler\Middleware\Blade;
use Magewirephp\Magewire\Mechanisms\HandleCompiling\View\Compiler\Middleware\Flake;
use Magewirephp\Magewire\Mechanisms\HandleCompiling\View\Compiler\Middleware\Slots;
use PHPUnit\Framework\TestCase;

/**
 * Compiled tag ids end up in rendered HTML (wire:id, the host's children keys), also in pages from the full page
 * cache. Compiling the same template again must therefore give the same ids.
 */
class TagCompilerIdTest extends TestCase
{
    private const TEMPLATE = <<<'PHTML'
        <div>
            <flake:playwright-card prop:variant="accent">
                <slot:header><flake:playwright-heading>Title</flake:playwright-heading></slot:header>
                <flake:playwright-stepper data-testid="one"/>
                <flake:playwright-stepper data-testid="two"/>
            </flake:playwright-card>
            <magewire:child/>
        </div>
        PHTML;

    public function test_compiling_a_template_twice_gives_the_same_ids(): void
    {
        $first = $this->compile(self::TEMPLATE);
        $second = $this->compile(self::TEMPLATE);

        self::assertSame($first, $second);
        self::assertCount(4, $this->ids($first, 'flake'));
        self::assertCount(1, $this->ids($first, 'magewire'));
    }

    public function test_separate_compiler_instances_give_the_same_ids(): void
    {
        self::assertSame((new Flake())->compile(self::TEMPLATE), (new Flake())->compile(self::TEMPLATE));
    }

    public function test_every_tag_in_a_template_gets_its_own_id(): void
    {
        $ids = $this->ids($this->compile(self::TEMPLATE), 'flake');

        self::assertSame($ids, array_unique($ids));
    }

    public function test_another_template_gets_other_ids(): void
    {
        $ids = $this->ids($this->compile(self::TEMPLATE), 'flake');
        $other = $this->ids($this->compile(str_replace('Title', 'Another title', self::TEMPLATE)), 'flake');

        self::assertNotSame($ids, $other);
    }

    public function test_ids_are_five_uppercase_letters(): void
    {
        foreach ($this->ids($this->compile(self::TEMPLATE), 'flake') as $id) {
            self::assertMatchesRegularExpression('/^[A-Z]{5}$/', $id);
        }
    }

    /**
     * Runs the tag middlewares in their configured order: slots, flake, blade.
     */
    private function compile(string $template): string
    {
        $value = $template;

        foreach ([new Slots(), new Flake(), new Blade()] as $compiler) {
            $value = $compiler->compile($value);
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function ids(string $compiled, string $prefix): array
    {
        preg_match_all("/@magewireComponent\\(prefix: '{$prefix}', id: '([^']+)'/", $compiled, $matches);

        return $matches[1];
    }
}
