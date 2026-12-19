<?php
/**
 * Livewire copyright © Caleb Porzio (https://github.com/livewire/livewire).
 * Magewire copyright © Willem Poortman 2024-present.
 * All rights reserved.
 *
 * Please read the README and LICENSE files for more
 * details on copyrights and license information.
 */
namespace Magewirephp\Magewire\Features\SupportLockedProperties;

class CannotUpdateLockedPropertyException extends \Exception
{
    public function __construct(public $property)
    {
        parent::__construct('Cannot update locked property: [' . $this->property . ']');
    }
    public function report(): bool
    {
        return !config('app.debug');
    }
    // In debug mode, let Laravel render the full error page.
    // In production, return a generic 419 to avoid leaking details.
    public function render($request)
    {
        if (config('app.debug')) {
            return false;
        }
        return response('', 419);
    }
}