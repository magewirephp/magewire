<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Model\View;

use Magewirephp\Magewire\Support\DataCollection;
use Stringable;

/**
 * The attributes a component tag received that are not props, e.g. class, data-*, aria-*, wire:* and x-*.
 *
 * A component template renders them on its root (or any other) element:
 *
 *     <span <?= $__attributes->toHtml(['class' => 'badge']) ?>>
 */
class ComponentAttributeBag extends DataCollection implements Stringable
{
    /** Attributes whose default and passed values are combined instead of the passed value replacing the default. */
    private const APPENDABLE = ['class' => ' ', 'style' => '; '];

    public function __toString(): string
    {
        return $this->toHtml();
    }

    /**
     * Render the attributes as an HTML attribute string.
     *
     * Defaults belong to the component: a passed "class" or "style" is added to the default, any other passed
     * attribute replaces its default. A true value renders the bare attribute name, false and null leave it out.
     *
     * @param array<string, mixed> $defaults
     * @param list<string> $except Attribute names to leave out, e.g. those already rendered on another element.
     */
    public function toHtml(array $defaults = [], array $except = []): string
    {
        $attributes = $defaults;

        foreach ($this->attributes() as $name => $value) {
            $attributes[$name] = $this->combine(self::APPENDABLE[$name] ?? null, $attributes[$name] ?? null, $value);
        }

        $attributes = array_diff_key(array_filter($attributes, static fn (mixed $value): bool => $value !== null && $value !== false), array_flip($except));
        $parts = [];

        foreach ($attributes as $name => $value) {
            $parts[] = $value === true ? $name : $name . '="' . htmlspecialchars($this->stringify($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        return implode(' ', $parts);
    }

    /**
     * Passed attributes keyed by name. Valueless attributes stored under a numeric key become a true flag.
     *
     * @return array<string, mixed>
     */
    private function attributes(): array
    {
        $attributes = [];

        foreach ($this->all() as $name => $value) {
            if (is_int($name)) {
                [$name, $value] = [(string) $value, true];
            }

            $attributes[$name] = $value;
        }

        unset($attributes['']);

        return $attributes;
    }

    /**
     * A passed value replaces the default, unless the attribute is appendable and both are strings.
     */
    private function combine(string|null $separator, mixed $default, mixed $value): mixed
    {
        if ($separator === null || ! is_string($default) || ! is_string($value)) {
            return $value;
        }

        return implode($separator, array_filter([rtrim($default, $separator), $value], strlen(...)));
    }

    private function stringify(mixed $value): string
    {
        if (is_array($value)) {
            return array_is_list($value) ? implode(' ', array_filter($value, is_scalar(...))) : (string) json_encode($value);
        }

        return is_scalar($value) || $value instanceof Stringable ? (string) $value : '';
    }
}
