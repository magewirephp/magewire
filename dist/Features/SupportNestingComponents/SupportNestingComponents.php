<?php
/**
 * Livewire copyright © Caleb Porzio (https://github.com/livewire/livewire).
 * Magewire copyright © Willem Poortman 2024-present.
 * All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */
namespace Magewirephp\Magewire\Features\SupportNestingComponents;

use Magewirephp\Magewire\Drawer\Utils;
use Magewirephp\Magewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use function Magewirephp\Magewire\on;
use function Magewirephp\Magewire\store;
use function Magewirephp\Magewire\trigger;
use function Magewirephp\Magewire\config;
use Magewirephp\Magewire\ComponentHook;
class SupportNestingComponents extends ComponentHook
{
    static function provide()
    {
        on('flush-state', function () {
            static::$stubbedChildren = [];
        });
        on('pre-mount', function ($name, $params, $key, $parent, $hijack) {
            // If this has already been rendered spoof it...
            if ($parent && static::hasPreviouslyRenderedChild($parent, $key)) {
                [$tag, $childId] = static::getPreviouslyRenderedChild($parent, $key);
                static::$stubbedChildren[$childId] = static::parentMemo($parent, $key);
                $finish = trigger('mount.stub', $tag, $childId, $params, $parent, $key);
                $html = "<{$tag} wire:id=\"{$childId}\"></{$tag}>";
                static::setParentChild($parent, $key, $tag, $childId);
                $hijack($finish($html));
            }
        });
        on('mount', function ($component, $params, $key, $parent) {
            $start = null;
            if ($parent && config('app.debug')) {
                $start = microtime(true);
            }
            if ($parent) {
                store($component)->set('parent', static::parentMemo($parent, $key));
            }
            static::setParametersToMatchingProperties($component, $params);
            return function ($html) use ($component, $key, $parent, $start) {
                if ($parent) {
                    if (config('app.debug')) {
                        trigger('profile', 'child:' . $component->getId(), $parent->getId(), [$start, microtime(true)]);
                    }
                    preg_match('/<([a-zA-Z0-9\-]*)/', $html, $matches, PREG_OFFSET_CAPTURE);
                    $tag = $matches[1][0];
                    static::setParentChild($parent, $key, $tag, $component->getId());
                }
            };
        });
    }
    /**
     * A child that a parent rendered again in this request must have been mounted by that same
     * parent under that same key.
     *
     * Upstream checks this on "snapshot-verified", but Magewire verifies every snapshot up front
     * in the update route, before any parent rendered. Hydrate runs per component in request
     * order, the same point upstream's check runs at.
     */
    function hydrate($memo)
    {
        $id = $memo['id'] ?? null;
        if (is_string($id) && array_key_exists($id, static::$stubbedChildren) && ($memo['parent'] ?? null) !== static::$stubbedChildren[$id]) {
            throw new CorruptComponentPayloadException();
        }
        $children = $memo['children'];
        static::setPreviouslyRenderedChildren($this->component, $children);
        if (isset($memo['parent'])) {
            $this->storeSet('parent', $memo['parent']);
        }
        $this->ifThisComponentIsAChildThatHasBeenRemovedByTheParent(function () {
            // Let's skip its render so that we aren't wasting extra rendering time
            // on a component that has already been thrown-away by its parent...
            $this->component->skipRender();
        });
    }
    function dehydrate($context)
    {
        $skipRender = $this->storeGet('skipRender');
        if ($skipRender) {
            $this->keepRenderedChildren();
        }
        $this->storeRemovedChildrenToReferenceWhenThoseChildrenHydrateSoWeCanSkipTheirRenderAndAvoideUselessWork();
        $context->addMemo('children', $this->getChildren());
        if ($this->storeHas('parent')) {
            $context->addMemo('parent', $this->storeGet('parent'));
        }
    }
    function getChildren()
    {
        return $this->storeGet('children', []);
    }
    function setChild($key, $tag, $id)
    {
        $this->storePush('children', [$tag, $id], $key);
    }
    static function setParentChild($parent, $key, $tag, $id)
    {
        store($parent)->push('children', [$tag, $id], $key);
    }
    static function setPreviouslyRenderedChildren($component, $children)
    {
        store($component)->set('previousChildren', $children);
    }
    static function hasPreviouslyRenderedChild($parent, $key)
    {
        return array_key_exists($key, store($parent)->get('previousChildren', []));
    }
    static function getPreviouslyRenderedChild($parent, $key)
    {
        return store($parent)->get('previousChildren')[$key];
    }
    function keepRenderedChildren()
    {
        $this->storeSet('children', $this->storeGet('previousChildren'));
    }
    static function setParametersToMatchingProperties($component, $params)
    {
        $componentProperties = Utils::getPublicPropertiesDefinedOnSubclass($component);
        foreach ($params as $property => $value) {
            if (array_key_exists($property, $componentProperties)) {
                $component->{$property} = $value;
                // Assign public component properties that have matching parameters.
            }
        }
    }
    protected function storeRemovedChildrenToReferenceWhenThoseChildrenHydrateSoWeCanSkipTheirRenderAndAvoideUselessWork()
    {
        // Get a list of children that we're "removed" in this request...
        $removedChildren = array_diff_key($this->storeGet('previousChildren', []), $this->getChildren());
        foreach ($removedChildren as $key => $child) {
            store()->push('removedChildren', $key, $child[1]);
        }
    }
    protected function ifThisComponentIsAChildThatHasBeenRemovedByTheParent($callback)
    {
        $removedChildren = store()->get('removedChildren', []);
        if (isset($removedChildren[$this->component->getId()])) {
            $callback();
            store()->unset('removedChildren', $this->component->getId());
        }
    }
    static function parentMemo($parent, $key)
    {
        return [$parent->getId(), (string) $key];
    }
    public static $stubbedChildren = [];
}