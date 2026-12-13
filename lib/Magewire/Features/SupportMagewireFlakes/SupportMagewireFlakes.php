<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Features\SupportMagewireFlakes;

use Magento\Framework\DataObject;
use Magewirephp\Magento\Framework\View\TemplateEngine\Php\TemplateRenderDataTransferObject;
use Magewirephp\Magewire\Component;
use Magewirephp\Magewire\ComponentHook;
use Magewirephp\Magewire\Features\SupportMagewireFlakes\Contracts\FlakeRenderContextInterface;
use Magewirephp\Magewire\Mechanisms\HandleComponents\ComponentContext;
use Magewirephp\Magewire\Model\View\ComponentAttributeBag;
use Magewirephp\Magewire\Support\Concerns\AsDataObject;
use Magewirephp\Magewire\Support\Factory;

use function Magewirephp\Magewire\on;

/**
 * Keeps what a Flake tag passed (its attributes and props) available to the Flake's own template.
 *
 * A stateless Flake renders once, inside its host, so its tag is always at hand. A reactive Flake renders again on
 * every update request, rebuilt from the Flakes layout without the page or the tag it came from. Its tag attributes
 * and props therefore travel in the snapshot memo, which the checksum protects, and are handed to its template again
 * as $__attributes and $__props.
 */
class SupportMagewireFlakes extends ComponentHook
{
    use AsDataObject;

    public const BLOCK_DATA_KEY = 'magewire:flake';
    public const MEMO_KEY = 'flake';

    public function provide(): void
    {
        on('magento:template:render', static function (TemplateRenderDataTransferObject $dto) {
            $flake = self::tag($dto->block());

            if ($flake === null) {
                return;
            }

            $dto->dictionary([
                '__attributes' => Factory::create(ComponentAttributeBag::class, ['items' => $flake['attributes']]),
                '__props' => $flake['props']
            ]);
        });

        on('hydrate', static function (Component $component, array $memo) {
            $flake = $memo[self::MEMO_KEY] ?? null;

            // Shape is checked when read, see tag().
            if (is_array($flake)) {
                $component->magewireBlock()?->setData(self::BLOCK_DATA_KEY, $flake);
            }
        });

        on('dehydrate', static function (Component $component, ComponentContext $context) {
            $flake = self::tag($component->magewireBlock());

            /*
             * Also when the tag passed nothing: the memo is what marks the block as a Flake on an update request, so its
             * template gets an (empty) $__attributes and $__props there too.
             */
            if ($flake === null) {
                return;
            }

            $context->addMemo(self::MEMO_KEY, [
                'attributes' => self::serializable($flake['attributes']),
                'props' => self::serializable($flake['props'])
            ]);
        });
    }

    /**
     * What the tag of the Flake this block renders passed: from its render context on the first render, from the
     * snapshot memo on an update request.
     *
     * @return array{attributes: array<string|int, mixed>, props: array<string, mixed>}|null
     */
    private static function tag(mixed $block): array|null
    {
        if (! $block instanceof DataObject) {
            return null;
        }

        $context = $block->getData('flake:context');

        if ($context instanceof FlakeRenderContextInterface) {
            return ['attributes' => $context->attributes()->all(), 'props' => $context->props()->all()];
        }

        $flake = $block->getData(self::BLOCK_DATA_KEY);

        if (! is_array($flake)) {
            return null;
        }

        return [
            'attributes' => is_array($flake['attributes'] ?? null) ? $flake['attributes'] : [],
            'props' => is_array($flake['props'] ?? null) ? $flake['props'] : []
        ];
    }

    /**
     * Only scalar values (and lists of them) survive the snapshot: objects bound to a tag cannot be rebuilt later.
     *
     * @param array<string|int, mixed> $values
     * @return array<string|int, mixed>
     */
    private static function serializable(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => self::isScalarish(is_array($value) ? $value : [$value]));
    }

    /**
     * @param array<mixed> $values
     */
    private static function isScalarish(array $values): bool
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null && ! is_scalar($value)) === [];
    }
}
