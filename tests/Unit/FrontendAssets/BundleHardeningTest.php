<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\FrontendAssets;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The 3.8.x bundles are Livewire 3.7.15 plus Livewire 3.8.3's query string and effect handling fix
 * (CVE-2026-81887). A rebuild from plain 3.7.15 would silently drop that fix.
 */
class BundleHardeningTest extends TestCase
{
    private const JS_DIR = __DIR__ . '/../../../src/view/base/web/js';

    #[DataProvider('bundles')]
    public function test_bundle_keeps_the_query_string_and_effect_hardening(string $bundle): void
    {
        $source = (string) file_get_contents(self::JS_DIR . '/' . $bundle);

        // Not assertMatchesRegularExpression(): on failure that prints the whole bundle.
        self::assertSame(
            1,
            preg_match('/\w+\s*===?\s*["\']__proto__["\']\s*\|\|\s*\w+\s*===?\s*["\']constructor["\']\s*\|\|\s*\w+\s*===?\s*["\']prototype["\']/', $source),
            "$bundle must not write query string keys onto a prototype."
        );
        self::assertSame(
            1,
            preg_match('/hasOwnProperty\.call\(\s*this\.originalEffects\s*,\s*["\']listeners["\']\s*\)/', $source),
            "$bundle must only read a component's own effects."
        );
    }

    public static function bundles(): array
    {
        return [
            'magewire.js' => ['magewire.js'],
            'magewire.min.js' => ['magewire.min.js'],
            'magewire.esm.js' => ['magewire.esm.js'],
            'magewire.csp.js' => ['magewire.csp.js'],
            'magewire.csp.min.js' => ['magewire.csp.min.js'],
            'magewire.csp.esm.js' => ['magewire.csp.esm.js'],
        ];
    }

    public function test_manifest_hash_matches_the_script_id_in_di_xml(): void
    {
        $manifest = json_decode((string) file_get_contents(self::JS_DIR . '/manifest.json'), true);

        $di = new DOMDocument();
        $di->load(__DIR__ . '/../../../src/etc/frontend/di.xml');
        $ids = ( new DOMXPath($di) )->query("//item[@name='frontend_assets']//item[@name='script']/item[@name='query_params']/item[@name='id']");

        self::assertSame(1, $ids->length);
        self::assertSame($manifest['/magewire.js'], trim($ids->item(0)->textContent));
        self::assertSame($manifest['/magewire.js'], $manifest['/magewire.csp.js']);
    }
}
