<?php
/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Mechanisms\HandleComponents;

use Exception;
use InvalidArgumentException;
use function Magewirephp\Magewire\config;
use function Magewirephp\Magewire\on;
use function Magewirephp\Magewire\store;
use function Magewirephp\Magewire\trigger;
use function Magewirephp\Magewire\wrap;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\RuntimeException;
use Magento\Framework\View\Element\AbstractBlock;
use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Magewirephp\Magewire\Drawer\Utils;
use Magewirephp\Magewire\Exceptions\ComponentNotFoundException;
use Magewirephp\Magewire\Exceptions\MethodNotFoundException;

class HandleComponents extends \Livewire\Mechanisms\HandleComponents\HandleComponents
{
    /**
     * The active synthesizer list is injected via DI (see the frontend and
     * adminhtml di.xml) and assigned in the constructor below. Livewire's
     * upstream default referenced
     * Carbon/Collection/Stringable synths that Magewire does not ship; declaring
     * an empty default here keeps them out of the generated dist output.
     *
     * @var array
     */
    protected $propertySynthesizers = [];

    public function __construct(
        private readonly ComponentContextFactory $componentContextFactory,
        private readonly Checksum $checksum,
        protected array $synthesizers = []
    ) {
        // Improve modularity by injecting property synthesizers via dependency injection.
        $this->propertySynthesizers = $synthesizers;
    }

    public static function provide()
    {
        on('pre-mount', function ($target, $view) {
            return function ($html) use ($view, $target) {
                if (method_exists($target, 'render')) {
                    return $target->render();
                }

                return $html;
            };
        });
    }

    public function mount($name, $params = [], $key = null, AbstractBlock|null $block = null, Component|null $component = null)
    {
        $parent = last(self::$componentStack);

        if ($html = $this->shortCircuitMount($name, $params, $key, $parent)) {
            $shortCircuitHtml = $html;

            return function (AbstractBlock $block, string $html) use ($shortCircuitHtml) {
                return [$block, $shortCircuitHtml];
            };
        }

        if ($block === null) {
            throw new InvalidArgumentException('Argument $block can not be null.');
        }

        $context = $this->componentContextFactory->create([
            'block' => $block,
            'component' => $component,
            'mounting' => true,
        ]);

        if (config('app.debug')) {
            $start = microtime(true);
        }

        $finish = trigger('mount', $component, $params, $key, $parent);

        if (config('app.debug')) {
            trigger('profile', 'mount', $component->getId(), [$start ?? 0, microtime(true)]);
        }

        $this->pushOntoComponentStack($component);
        $start = config('app.debug') ? microtime(true) : null;

        /*
         * This function is divided based on the original design due to the presence of both pre and post-render
         * mechanisms within Magento. It serves as a form of middleware where the Magewire mechanism is embedded
         * around it, instead of being directly responsible for rendering the component. The standard Block render
         * mechanism within Magewire remains responsible for the actual rendering process and does return HTML.
         */
        return function (AbstractBlock $block, string $html) use ($component, $context, $start, $finish) {
            if (config('app.debug')) {
                $start = microtime(true);
            }
            $html = $this->render($component, '<div></div>', $html);
            if (config('app.debug')) {
                trigger('profile', 'render', $component->getId(), [$start, microtime(true)]);
            }

            if (config('app.debug')) {
                $start = microtime(true);
            }
            trigger('dehydrate', $component, $context);

            $snapshot = $this->snapshot($component, $context);
            if (config('app.debug')) {
                trigger('profile', 'dehydrate', $component->getId(), [$start, microtime(true)]);
            }

            trigger('destroy', $component, $context);

            $html = Utils::insertAttributesIntoHtmlRoot($html, [
                'wire:snapshot' => $snapshot,
                'wire:effects' => $context->getEffects()->toArray(),
            ]);

            $this->popOffComponentStack();

            return [$block, $finish($html, $snapshot)];
        };
    }

    /**
     * @throws FileSystemException
     * @throws ComponentNotFoundException
     * @throws MethodNotFoundException
     * @throws RuntimeException
     */
    public function update($snapshot, $updates, $calls, AbstractBlock|null $block = null)
    {
        if ($block === null) {
            throw new InvalidArgumentException('Argument $block can not be of type null.');
        }

        $this->ensureUpdateStructureIsValid($snapshot, $calls);

        $data = $snapshot['data'];
        $memo = $snapshot['memo'];

        if (config('app.debug')) {
            $start = microtime(true);
        }

        [$component, $context] = $this->fromSnapshot($snapshot, $block);

        $this->pushOntoComponentStack($component);

        trigger('hydrate', $component, $memo, $context);

        $this->updateProperties($component, $updates, $data, $context);

        if (config('app.debug')) {
            trigger('profile', 'hydrate', $component->getId(), [$start ?? 0, microtime(true)]);
        }

        $this->callMethods($component, $calls, $context);

        /*
         * This function is divided based on the original design due to the presence of both pre and post-render
         * mechanisms within Magento. It serves as a form of middleware where the Magewire mechanism is embedded
         * around it, instead of being directly responsible for rendering the component. The standard Block render
         * mechanism within Magewire remains responsible for the actual rendering process.
         */
        return function (AbstractBlock $block, string $html) use ($snapshot, $context, $component) {
            if (config('app.debug')) {
                $start = microtime(true);
            }

            if ($html = $this->render($component, '', $html)) {
                $context->addEffect('html', $html);
                if (config('app.debug')) {
                    trigger('profile', 'render', $component->getId(), [$start ?? 0, microtime(true)]);
                }
            }

            if (config('app.debug')) {
                $start = microtime(true);
            }

            trigger('dehydrate', $component, $context);

            $snapshot = $this->snapshot($component, $context);

            if (config('app.debug')) {
                trigger('profile', 'dehydrate', $component->getId(), [$start ?? 0, microtime(true)]);
            }

            trigger('destroy', $component, $context);

            $this->popOffComponentStack();

            return [$snapshot, $context->effects];
        };
    }

    /**
     * Rejects a malformed snapshot or call before anything gets hydrated.
     *
     * @throws CorruptComponentPayloadException
     */
    protected function ensureUpdateStructureIsValid($snapshot, $calls): void
    {
        if (! is_array($snapshot)
            || ! is_array($snapshot['data'] ?? null)
            || ! is_array($snapshot['memo'] ?? null)
            || ! is_string($snapshot['checksum'] ?? null)
            || ! is_string($snapshot['memo']['id'] ?? null)
            || ! is_scalar($snapshot['memo']['name'] ?? null)
            || ! is_array($calls)
        ) {
            throw new CorruptComponentPayloadException();
        }

        foreach ($calls as $call) {
            if (! is_array($call)
                || ! is_string($call['method'] ?? null)
                || ! is_array($call['params'] ?? null)
            ) {
                throw new CorruptComponentPayloadException();
            }
        }
    }

    protected function render($component, $default = null, string|null $html = null)
    {
        $replace = store($component)->get('skipRender', false);

        if ($replace) {
            // A string skipRender value (e.g. a lazy-loading placeholder) replaces the
            // block output entirely; a boolean true keeps the block-rendered HTML.
            $replace = value(is_string($replace) ? $replace : (is_string($html) ? $html : $default));

            if (! $replace) {
                return '';
            }

            return Utils::insertAttributesIntoHtmlRoot($replace, [
                'wire:id' => $component->getId(),
            ]);
        }

        [ $block, $properties ] = $this->getView($component);

        return $this->trackInRenderStack($component, function () use ($component, $block, $properties, $html) {
            $finish = trigger('render', $component, $block, $properties);

            $html = Utils::insertAttributesIntoHtmlRoot($html, [
                'wire:id' => $component->getId(),
            ]);

            return $finish($html, function ($newHtml) use (&$html) {
                $html = $newHtml;
            }, $component->block());
        });
    }

    protected function trackInRenderStack($component, $callback)
    {
        static::$renderStack[] = $component;

        // Pop it even when rendering throws, so a failed render doesn't leave it on the stack.
        try {
            return $callback();
        } finally {
            array_pop(static::$renderStack);
        }
    }

    protected function hydrateForUpdate($raw, $path, $value, $context)
    {
        $meta = $this->getMetaForPath($raw, $path);

        // If we have meta data already for this property, let's use that to get a synth...
        if ($meta) {
            return $this->hydratePropertyUpdate([$value, $meta], $context, $path, $raw);
        }

        // If we don't, let's check to see if it's a typed property and fetch the synth that way...
        $parent = str($path)->contains('.')
            ? data_get($context->component, str($path)->beforeLast('.')->toString())
            : $context->component;

        $childKey = str($path)->afterLast('.');

        if ($parent && is_object($parent) && property_exists($parent, $childKey) && Utils::propertyIsTyped($parent, $childKey)) {
            $type = Utils::getProperty($parent, $childKey)->getType();

            $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

            foreach ($types as $type) {
                $synth = $this->getSynthesizerByType($type->getName(), $context, $path);

                if ($synth) return $synth->hydrateFromType($type->getName(), $value);
            }
        }

        return $value;
    }

    protected function getMetaForPath($raw, $path)
    {
        $segments = explode('.', $path);

        $first = array_shift($segments);

        [$data, $meta] = Utils::isSyntheticTuple($raw) ? $raw : [$raw, null];

        if ($path !== '') {
            $value = $data[$first] ?? null;

            return $this->getMetaForPath($value, implode('.', $segments));
        }

        return $meta;
    }

    protected function getView($component)
    {
//        WIP
//        if (method_exists($component, 'render')) {
//            $block = wrap($component)->render();
//
//            if ($block instanceof AbstractBlock) {
//                $block->setData($component->getBlock()->getData());
//                $block->setNameInLayout($component->getBlock()->getNameInLayout());
//
//                $component->getResolver()->construct($block);
//            }
//        }

        return [$component->block(), Utils::getPublicPropertiesDefinedOnSubclass($component)];
    }

    /**
     * @throws ComponentNotFoundException
     * @throws FileSystemException
     * @throws RuntimeException
     * @throws Exception
     */
    public function fromSnapshot($snapshot, AbstractBlock|null $block = null)
    {
        if (! $block instanceof AbstractBlock) {
            throw new Exception(
                sprintf('Invalid block type: %s', is_object($block) ? get_class($block) : 'Unknown')
            );
        } elseif (! $block->getData('magewire') instanceof Component) {
            throw new ComponentNotFoundException(
                sprintf('Unable to find component: [%s]', $block->getNameInLayout())
            );
        }

        /** @var Component $component */
        $component = $block->getData('magewire');

        $context = $this->componentContextFactory->create([
            'component' => $component,
            'block' => $block,
        ]);

        $this->hydrateProperties($context->getComponent(), $snapshot['data'], $context);

        return [$component, $context];
    }

    public function snapshot($component, $context = null)
    {
        $context ??= $this->componentContextFactory->create(['component' => $component]);

        $data = $this->dehydrateProperties($component, $context);

        $snapshot = [
            'data' => $data,
            'memo' => [
                'id' => $component->getId(),
                'name' => $component->getName(),
                ...$context->getMemo()->toArray(),
            ],
        ];

        $snapshot['checksum'] = $this->checksum->generate($snapshot);

        return $snapshot;
    }

    /**
     * @throws MethodNotFoundException
     */
    protected function callMethods($root, $calls, $context)
    {
        $returns = [];

        foreach ($calls as $idx => $call) {
            $method = $call['method'];
            $params = $call['params'];

            $earlyReturnCalled = false;
            $earlyReturn = null;
            $returnEarly = function ($return = null) use (&$earlyReturnCalled, &$earlyReturn) {
                $earlyReturnCalled = true;
                $earlyReturn = $return;
            };

            $finish = trigger('call', $root, $method, $params, $context, $returnEarly);

            if ($earlyReturnCalled) {
                $returns[] = $finish($earlyReturn);

                continue;
            }

            $methods = Utils::getPublicMethodsDefinedBySubClass($root);

            // Also remove "render" from the list...
            $methods =  array_values(array_diff($methods, ['render']));

            // @todo: put this in a better place:
            $methods[] = '__dispatch';

            if (! in_array($method, $methods)) {
                throw new MethodNotFoundException($method);
            }

            if (config('app.debug')) {
                $start = microtime(true);
            }
            $return = wrap($root)->{$method}(...$params);
            if (config('app.debug')) {
                trigger('profile', 'call' . $idx, $root->getId(), [$start, microtime(true)]);
            }

            $returns[] = $finish($return);
        }

        $context->addEffect('returns', $returns);
    }

    protected function dehydrateProperties($component, $context)
    {
        $data = Utils::getPublicPropertiesDefinedOnSubclass($component);

        foreach ($data as $key => $value) {
            $data[$key] = $this->dehydrate($value, $context, $key);
        }

        return $data;
    }

    protected function dehydrate($target, $context, $path)
    {
        if (Utils::isAPrimitive($target)) {
            return $target;
        }

        $synth = $this->propertySynth($target, $context, $path);

        [ $data, $meta ] = $synth->dehydrate($target, function ($name, $child) use ($context, $path) {
            return $this->dehydrate($child, $context, "{$path}.{$name}");
        });

        $meta['s'] = $synth::getKey();

        return [$data, $meta];
    }

    protected function hydrate($valueOrTuple, $context, $path)
    {
        if (! Utils::isSyntheticTuple($value = $tuple = $valueOrTuple)) {
            return $value;
        }

        [$value, $meta] = $tuple;

        if ($this->isRemoval($value) && str($path)->contains('.')) {
            return $value;
        }

        $synth = $this->propertySynth($meta['s'], $context, $path);

        return $synth->hydrate($value, $meta, function ($name, $child) use ($context, $path) {
            return $this->hydrate($child, $context, "{$path}.{$name}");
        });
    }

    /**
     * @throws Exception
     */
    protected function getSynthesizerByKey($key, $context, $path)
    {
        foreach ($this->propertySynthesizers as $synth) {
            if ($synth::getKey() === $key) {
                return ObjectManager::getInstance()->create($synth, [
                    'context' => $context,
                    'path' => $path
                ]);
            }
        }

        throw new Exception('No synthesizer found for key: "' . $key . '"');
    }

    /**
     * @throws Exception
     */
    protected function getSynthesizerByTarget($target, $context, $path)
    {
        foreach ($this->propertySynthesizers as $synth) {
            if ($synth::match($target)) {
                return ObjectManager::getInstance()->create($synth, [
                    'context' => $context,
                    'path' => $path
                ]);
            }
        }

        throw new Exception('Property type not supported in Magewire for property: [' . json_encode($target) . ']');
    }
}
