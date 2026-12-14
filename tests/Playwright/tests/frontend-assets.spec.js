import { test, expect } from '@playwright/test';
import { readFileSync } from 'fs';
import { resolve } from 'path';

/**
 * The storefront runs on the Magewire bundle rebuilt from Livewire 3.8.14, which carries
 * Alpine 3.17.6, and requests it with the manifest hash so browsers drop the old bundle.
 */

const PATH = '/magewire/playwright/directives';
const ALPINE_VERSION = '3.17.6';

const manifest = JSON.parse(readFileSync(
    resolve(__dirname, '../../../src/view/base/web/js/manifest.json'),
    'utf8',
));

test.describe('Magewire Playwright — Frontend Assets', () => {
    test.beforeEach(async ({ page }) => {
        const version = Math.floor(Math.random() * 1_000_000);
        await page.goto(`${PATH}?v=${version}`);
        await page.waitForFunction(() => window.Alpine && window.MagewireUtilities);
    });

    test('runs on the bundled Alpine 3.17.6', async ({ page }) => {
        expect(await page.evaluate(() => window.Alpine.version)).toBe(ALPINE_VERSION);
    });

    test('requests the Magewire bundle with the manifest hash', async ({ page }) => {
        const sources = await page.evaluate(() => Array.from(document.scripts, script => script.src)
            .filter(src => /\/magewire(\.csp)?(\.esm)?(\.min)?\.js(\?|$)/.test(src)));

        expect(sources).toHaveLength(1);

        const bundle = new URL(sources[0]);
        const file = bundle.pathname.match(/\/magewire(\.csp)?/)[0] + '.js';

        expect(bundle.searchParams.get('id')).toBe(manifest[file]);
    });
});
