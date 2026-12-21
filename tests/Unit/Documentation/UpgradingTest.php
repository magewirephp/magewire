<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Documentation;

use PHPUnit\Framework\TestCase;

class UpgradingTest extends TestCase
{
    private const HEADING = '### Nothing renders on pages without components';

    public function test_upgrading_documents_that_nothing_renders_on_pages_without_components(): void
    {
        $section = $this->section();

        self::assertStringContainsString('`window.Magewire`', $section);
        self::assertStringContainsString('window.MagewireAddons', $section);
        self::assertStringContainsString('window.MagewireUtilities', $section);
        self::assertStringContainsString('magewire.alpinejs.load', $section);
        self::assertStringContainsString('magewire.css', $section);
        self::assertStringContainsString('magewire:init', $section);
    }

    public function test_upgrading_documents_the_render_without_components_opt_out_xml(): void
    {
        $section = $this->section();

        self::assertMatchesRegularExpression('#```xml\s.*?</referenceBlock>\s*```#s', $section);
        self::assertMatchesRegularExpression('#<referenceBlock\s+name="magewire"\s*>#', $section);
        self::assertMatchesRegularExpression(
            '#<argument\s+name="render_without_components"\s+xsi:type="boolean"\s*>\s*true\s*</argument>#',
            $section
        );
    }

    /**
     * The section under its heading, up to the next heading of the same or a higher level.
     */
    private function section(): string
    {
        $upgrading = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../../../UPGRADING.md'));
        $start = strpos($upgrading, self::HEADING . "\n");

        self::assertNotFalse($start, 'UPGRADING.md has no "' . self::HEADING . '" section.');

        $body = substr($upgrading, $start + strlen(self::HEADING));

        return preg_match('/^#{1,3} /m', $body, $next, PREG_OFFSET_CAPTURE) === 1
            ? substr($body, 0, $next[0][1])
            : $body;
    }
}
