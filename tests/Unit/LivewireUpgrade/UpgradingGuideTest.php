<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\LivewireUpgrade;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Magewire 3.9.0 ships Livewire 3.8.14. UPGRADING.md has to tell integrators what changes for them.
 */
class UpgradingGuideTest extends TestCase
{
    private const GUIDE = __DIR__ . '/../../../UPGRADING.md';

    public function test_upgrading_guide_has_a_3_9_0_section(): void
    {
        self::assertNotSame('', $this->section(), 'UPGRADING.md has no heading for 3.9.0.');
    }

    #[DataProvider('requiredTopics')]
    public function test_upgrading_guide_3_9_0_section_covers(string $pattern, string $topic): void
    {
        self::assertMatchesRegularExpression(
            $pattern,
            $this->section(),
            sprintf('The 3.9.0 section of UPGRADING.md does not mention %s.', $topic)
        );
    }

    public static function requiredTopics(): array
    {
        return [
            'livewire version' => ['/Livewire[^\n]*3\.8\.14|3\.8\.14[^\n]*Livewire/i', 'Livewire 3.8.14'],
            'alpine version' => ['/Alpine[^\n]*3\.17\.6|3\.17\.6[^\n]*Alpine/i', 'Alpine 3.17.6'],
            'refresh open pages' => ['/refresh|reload/i', 'refreshing pages that were already open'],
            'payload validation' => ['/payload/i', 'the stricter payload validation'],
            'lazy-load hardening' => ['/lazy/i', 'the lazy-load hardening'],
            'laravel-only fixes left out' => ['/Laravel/', 'what was left out as Laravel-only'],
        ];
    }

    /**
     * The text under the first heading naming 3.9.0, up to the next heading of the same or a
     * higher level.
     */
    private function section(): string
    {
        $guide = (string) file_get_contents(self::GUIDE);

        if (! preg_match('/^(#{1,6})[^\n]*\b3\.9(\.0)?\b[^\n]*$/m', $guide, $heading, PREG_OFFSET_CAPTURE)) {
            return '';
        }

        $level = strlen($heading[1][0]);
        $body = substr($guide, $heading[0][1] + strlen($heading[0][0]));

        if (preg_match('/^#{1,' . $level . '}[^#]/m', $body, $next, PREG_OFFSET_CAPTURE)) {
            $body = substr($body, 0, $next[0][1]);
        }

        return $heading[0][0] . $body;
    }
}
