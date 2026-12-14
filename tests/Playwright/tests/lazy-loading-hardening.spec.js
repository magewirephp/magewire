import { test, expect } from '@playwright/test';

/**
 * End-to-end cover for the Livewire 3.8.14 lazy-load hardening, ported into Magewire: a lazy
 * component that has not loaded yet accepts nothing but its own __lazyLoad call.
 *
 * Each case replays the real, server-signed placeholder snapshot straight against the update
 * endpoint, the way a tampering client would, instead of going through the frontend (which only
 * ever sends __lazyLoad first).
 */

const PATH = '/magewire/playwright/lazyloading';
const UPDATE_URL = '/magewire/update';
const ONLOAD = 'magewire.playwright.lazyloading.onload';

/**
 * Decode + parse the wire:snapshot carried on a component's raw server-rendered root tag.
 */
function placeholderSnapshot(html, wireId) {
    const escaped = wireId.replace(/[.]/g, '\\.');
    const tag = html.match(new RegExp(`<[^>]*\\bwire:id="${escaped}"[^>]*>`));

    if (! tag) {
        throw new Error(`No root tag rendered for ${wireId}`);
    }

    const snapshot = tag[0].match(/wire:snapshot="([^"]*)"/);

    if (! snapshot) {
        throw new Error(`No wire:snapshot on the root tag of ${wireId}`);
    }

    return snapshot[1]
        .replace(/&quot;/g, '"')
        .replace(/&#039;/g, "'")
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&amp;/g, '&');
}

test.describe('Magewire Playwright — Lazy Loading Hardening', () => {
    let formKey;
    let snapshot;

    test.beforeEach(async ({ page }) => {
        const version = Math.floor(Math.random() * 1_000_000);
        await page.goto(`${PATH}?v=${version}`);

        formKey = await page.evaluate(() => window.hyva?.getFormKey?.() || window.FORM_KEY);
        expect(formKey).toBeTruthy();

        // Same browser session, untouched server response: the placeholder as first painted.
        const html = await (await page.request.get(`${PATH}?v=${version}-raw`)).text();
        snapshot = placeholderSnapshot(html, ONLOAD);

        expect(JSON.parse(snapshot).memo.lazyLoaded).toBe(false);
    });

    async function update(page, { updates = {}, calls = [] }) {
        return page.request.post(UPDATE_URL, {
            headers: { 'Content-Type': 'application/json' },
            data: JSON.stringify({
                _token: formKey,
                components: [{ snapshot, updates, calls }],
            }),
            maxRedirects: 0,
        });
    }

    /**
     * Control: the same replayed snapshot loads through __lazyLoad. Without this, the rejections
     * below would also pass on a request the endpoint never accepted in the first place.
     */
    test('loads the placeholder through its own __lazyLoad call', async ({ page }) => {
        const response = await update(page, {
            calls: [{ path: '', method: '__lazyLoad', params: [] }],
        });

        expect(response.status()).toBe(200);

        const body = await response.json();
        expect(JSON.parse(body.components[0].snapshot).memo.lazyLoaded).toBe(true);
        expect(body.components[0].effects.html).toContain('data-testid="lazy-mounted"');
    });

    test('rejects a property update before the placeholder has loaded', async ({ page }) => {
        const response = await update(page, { updates: { count: 99 } });

        expect(response.status()).toBeGreaterThanOrEqual(400);
        expect(await response.text()).not.toContain('"count":99');
    });

    test('rejects a method call before the placeholder has loaded', async ({ page }) => {
        const response = await update(page, {
            calls: [{ path: '', method: 'increment', params: [] }],
        });

        expect(response.status()).toBeGreaterThanOrEqual(400);
        expect(await response.text()).not.toContain('"count":1');
    });

    test('rejects a method call queued ahead of __lazyLoad', async ({ page }) => {
        const response = await update(page, {
            calls: [
                { path: '', method: 'increment', params: [] },
                { path: '', method: '__lazyLoad', params: [] },
            ],
        });

        expect(response.status()).toBeGreaterThanOrEqual(400);
    });
});
