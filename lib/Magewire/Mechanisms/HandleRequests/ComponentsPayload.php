<?php

/**
 * Copyright © Willem Poortman 2021-present. All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */

declare(strict_types=1);

namespace Magewirephp\Magewire\Mechanisms\HandleRequests;

use Magewirephp\Magewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;

/**
 * Shape check for the "components" payload of an update request, mirroring Livewire's.
 *
 * A malformed payload is rejected as a whole, before any component is touched, with an
 * Exception the update controller turns into an error response.
 */
class ComponentsPayload
{
    /**
     * @throws CorruptComponentPayloadException
     */
    public static function assertWellFormed(mixed $components): void
    {
        if (! is_array($components) || $components === []) {
            throw new CorruptComponentPayloadException();
        }

        foreach ($components as $component) {
            if (! static::isWellFormedComponent($component)) {
                throw new CorruptComponentPayloadException();
            }
        }
    }

    /**
     * A snapshot string has to decode to an array before its checksum can be verified.
     *
     * @throws CorruptComponentPayloadException
     */
    public static function assertDecodedSnapshot(mixed $snapshot): array
    {
        if (! is_array($snapshot)) {
            throw new CorruptComponentPayloadException();
        }

        return $snapshot;
    }

    /**
     * A raw entry carries a string snapshot plus array updates and calls. Once the update route
     * turned it into a ComponentRequestContext, its updates and calls still have to be arrays.
     */
    public static function isWellFormedComponent(mixed $component): bool
    {
        if ($component instanceof ComponentRequestContext) {
            return $component->isWellFormed();
        }

        return is_array($component) && is_string($component['snapshot'] ?? null) && is_array($component['updates'] ?? null) && is_array($component['calls'] ?? null);
    }
}
