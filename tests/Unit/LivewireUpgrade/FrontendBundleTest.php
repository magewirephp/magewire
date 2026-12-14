<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\LivewireUpgrade;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Guards the Livewire pin and the bundled JavaScript built from it.
 *
 * Update the expected versions below together with portman.config.php and the bundles on the
 * next Livewire bump.
 */
class FrontendBundleTest extends TestCase
{
    private const LIVEWIRE_VERSION = '3.8.14';

    private const ALPINE_VERSION = '3.17.6';

    /** The manifest hash of the Livewire 3.7.15 / Alpine 3.15.11 bundles. */
    private const PREVIOUS_MANIFEST_HASH = 'd24a0e56';

    /**
     * Livewire 3.8.x guards effect lookups with an own-property check (js/component.js), which the
     * 3.7.x bundles don't have.
     */
    private const LIVEWIRE_38_MARKER = '/hasOwnProperty\.call\(\s*this\.originalEffects\s*,\s*["\']listeners["\']\s*\)/';

    private const JS_DIR = __DIR__ . '/../../../src/view/base/web/js';

    public function test_portman_pins_livewire_3_8_14(): void
    {
        $config = require __DIR__ . '/../../../portman.config.php';
        $composer = $config['directories']['source']['portman/lib/Livewire']['composer'] ?? [];

        self::assertSame('livewire/livewire', $composer['name'] ?? null);
        self::assertSame('~' . self::LIVEWIRE_VERSION, $composer['version'] ?? null);
        self::assertSame(self::LIVEWIRE_VERSION, $composer['version-lock'] ?? null);
    }

    #[DataProvider('bundles')]
    public function test_bundle_ships_alpine_3_17_6(string $bundle): void
    {
        preg_match_all('/\bversion:\s*"(\d+\.\d+\.\d+)"/', $this->read($bundle), $matches);

        self::assertNotEmpty($matches[1], "$bundle carries no Alpine version.");
        self::assertSame([self::ALPINE_VERSION], array_values(array_unique($matches[1])), "$bundle must bundle Alpine " . self::ALPINE_VERSION . ' only.');
    }

    #[DataProvider('bundles')]
    public function test_bundle_is_built_from_livewire_3_8(string $bundle): void
    {
        self::assertSame(1, preg_match(self::LIVEWIRE_38_MARKER, $this->read($bundle)), "$bundle is not built from Livewire 3.8.x JavaScript.");
    }

    #[DataProvider('cspBundles')]
    public function test_csp_bundle_has_no_runtime_code_evaluation(string $bundle): void
    {
        $source = $this->read($bundle);

        self::assertSame(0, preg_match('/\bnew\s+(Async)?Function\s*\(/', $source), "$bundle must use the @alpinejs/csp build.");
        self::assertSame(0, preg_match('/\bnew\s+AsyncFunction\b/', $source), "$bundle must use the @alpinejs/csp build.");
    }

    #[DataProvider('mappedBundles')]
    public function test_referenced_source_map_matches_its_bundle(string $bundle): void
    {
        self::assertSame(1, preg_match('/sourceMappingURL=\S+/', $this->read($bundle)), "$bundle must reference its source map.");
        preg_match('/sourceMappingURL=(\S+)/', $this->read($bundle), $match);

        $map = json_decode($this->read($match[1]), true);

        self::assertIsArray($map, "{$match[1]} is not valid JSON.");
        self::assertSame(3, $map['version'] ?? null);
        self::assertCount(count($map['sources'] ?? []), $map['sourcesContent'] ?? [], "{$match[1]} must embed every source.");

        $sources = array_combine($map['sources'], $map['sourcesContent']);
        $alpineCore = str_contains($bundle, '.csp.') ? '/alpine/packages/csp/' : '/alpine/packages/alpinejs/';

        self::assertNotEmpty(array_filter(array_keys($sources), static fn ($s) => str_contains($s, $alpineCore)), "{$match[1]} must map to $alpineCore.");

        if (str_contains($bundle, '.csp.')) {
            self::assertEmpty(array_filter(array_keys($sources), static fn ($s) => str_contains($s, '/alpine/packages/alpinejs/')), "{$match[1]} must not contain the non-CSP Alpine build.");
        }

        $component = array_filter($sources, static fn ($content, $source) => str_ends_with($source, 'js/component.js'), ARRAY_FILTER_USE_BOTH);
        self::assertCount(1, $component, "{$match[1]} must contain Livewire's js/component.js.");
        self::assertSame(1, preg_match(self::LIVEWIRE_38_MARKER, (string) reset($component)), "{$match[1]} must map Livewire 3.8.x js/component.js.");

        $alpine = implode("\n", array_filter($sources, static fn ($content, $source) => str_contains($source, $alpineCore), ARRAY_FILTER_USE_BOTH));
        self::assertSame(1, preg_match('/\bversion:\s*"' . preg_quote(self::ALPINE_VERSION, '/') . '"/', $alpine), "{$match[1]} must map to Alpine " . self::ALPINE_VERSION . '.');
    }

    public function test_manifest_hash_is_renewed_and_matches_the_script_id_in_di_xml(): void
    {
        $manifest = json_decode($this->read('manifest.json'), true);

        self::assertIsArray($manifest);
        self::assertArrayHasKey('/magewire.js', $manifest);
        self::assertArrayHasKey('/magewire.csp.js', $manifest);
        self::assertSame($manifest['/magewire.js'], $manifest['/magewire.csp.js']);

        $hash = $manifest['/magewire.js'];

        self::assertNotSame(self::PREVIOUS_MANIFEST_HASH, $hash, 'The manifest still carries the hash of the 3.7.15 bundles.');

        $di = new DOMDocument();
        $di->load(__DIR__ . '/../../../src/etc/frontend/di.xml');
        $ids = ( new DOMXPath($di) )->query("//item[@name='frontend_assets']//item[@name='script']/item[@name='query_params']/item[@name='id']");

        self::assertSame(1, $ids->length, 'src/etc/frontend/di.xml must set exactly one script id query param.');
        self::assertSame($hash, trim($ids->item(0)->textContent));
    }

    public static function bundles(): array
    {
        return array_merge(self::nonCspBundles(), self::cspBundles());
    }

    public static function cspBundles(): array
    {
        return [
            'magewire.csp.js' => ['magewire.csp.js'],
            'magewire.csp.esm.js' => ['magewire.csp.esm.js'],
            'magewire.csp.min.js' => ['magewire.csp.min.js'],
        ];
    }

    /** The ESM and minified bundles ship with a source map. */
    public static function mappedBundles(): array
    {
        return array_filter(self::bundles(), static fn ($name) => str_contains($name, '.esm.') || str_contains($name, '.min.'), ARRAY_FILTER_USE_KEY);
    }

    private static function nonCspBundles(): array
    {
        return [
            'magewire.js' => ['magewire.js'],
            'magewire.esm.js' => ['magewire.esm.js'],
            'magewire.min.js' => ['magewire.min.js'],
        ];
    }

    private function read(string $file): string
    {
        $path = self::JS_DIR . '/' . $file;

        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
