import { test, expect } from '@playwright/test';

// Magewire adds nothing to a page that has no component: no magewire.css, no early scripts in after.body.start
// (incl. the window.Magewire object proxy), no root output and no priority markers. Only the
// "magewire.alpinejs.load" container still renders, so the theme's Alpine.js keeps loading.
//
// Category, product and checkout cases use Luma sample data (see README) and Hyvä Checkout; they skip where those
// are missing. Pages are requested with a unique query string, so each render bypasses the full page cache.
//
// The CMS case uses the "enable-cookies" page Magento installs, not the home page: in developer mode the home page
// carries Flakes (see flakes-showcase.spec.js), so it is a page with components there.

const CMS_PAGE = '/enable-cookies';
const CATEGORY = '/gear/bags.html';
const PRODUCT = '/joust-duffle-bag.html';
const ADDONS = '/magewire/playwright/addons';

const MAGEWIRE_STYLES = /Magewirephp_Magewire\/css\/magewire(?:\.min)?\.css/;
const PRIORITY_MARKERS = /data-magewire-priority|type="text\/x-magewire"/;
const OBJECT_PROXY = /window\.Magewire\s*=\s*new Proxy\(/;
const ROOT_OUTPUT = [/new MagewireResource\(/, /x-data="magewireNotifier"/];
const ALPINE_SCRIPT = /<script\b[^>]*\bsrc="[^"]*alpine[^"]*\.js[^"]*"/i;

const unique = () => `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`;
const uncached = path => `${path}${path.includes('?') ? '&' : '?'}magewire_render=${unique()}`;

// Booleans instead of toMatch() on the page, so a failure names what was found instead of printing the whole page.
function expectNothingFromMagewire(html) {
    expect(MAGEWIRE_STYLES.test(html), 'magewire.css link').toBe(false);
    expect(PRIORITY_MARKERS.test(html), 'priority markers').toBe(false);
    expect(OBJECT_PROXY.test(html), 'window.Magewire object proxy').toBe(false);
    ROOT_OUTPUT.forEach(signature => expect(signature.test(html), `Magewire root output ${signature}`).toBe(false));
}

function expectFullMagewireWithoutMarkers(html) {
    expect(MAGEWIRE_STYLES.test(html), 'magewire.css link').toBe(true);
    expect(OBJECT_PROXY.test(html), 'window.Magewire object proxy').toBe(true);
    ROOT_OUTPUT.forEach(signature => expect(signature.test(html), `Magewire root output ${signature}`).toBe(true));
    expect(PRIORITY_MARKERS.test(html), 'priority markers').toBe(false);
}

function expectAlpineScript(html) {
    expect(ALPINE_SCRIPT.test(html), 'Alpine.js script').toBe(true);
}

function magewireTraces(html) {
    return {
        styles: MAGEWIRE_STYLES.test(html),
        markers: PRIORITY_MARKERS.test(html),
        proxy: OBJECT_PROXY.test(html),
        root: ROOT_OUTPUT.map(signature => signature.test(html)),
    };
}

function collectErrors(page) {
    const errors = [];

    page.on('pageerror', error => errors.push(`pageerror: ${error.message}`));
    page.on('console', message => {
        // Missing images and other network failures are the store's business, not Magewire's or Alpine's.
        if (message.type() === 'error' && ! message.text().startsWith('Failed to load resource')) {
            errors.push(`console: ${message.text()}`);
        }
    });

    return errors;
}

async function expectAlpineStarts(page) {
    await page.waitForFunction(() => window.Alpine && document.querySelector('[x-data]')?._x_dataStack);
}

async function visitPageWithoutComponents(page, path) {
    const errors = collectErrors(page);
    const response = await page.goto(uncached(path));

    test.skip(response.status() === 404, `${path} needs the Luma sample data.`);
    expect(response.status()).toBe(200);

    const html = await response.text();
    expect(html.includes('wire:snapshot'), 'the page has a Magewire component').toBe(false);

    return { html, errors };
}

test.describe('Magewire — pages without components', () => {
    for (const [name, path] of [['CMS', CMS_PAGE], ['category', CATEGORY], ['product', PRODUCT]]) {
        test(`the ${name} page gets nothing from Magewire and Alpine.js still starts`, async ({ page }) => {
            const { html, errors } = await visitPageWithoutComponents(page, path);

            expectNothingFromMagewire(html);
            expectAlpineScript(html);

            await expectAlpineStarts(page);
            expect(await page.evaluate(() => typeof window.Magewire)).toBe('undefined');
            expect(errors).toEqual([]);
        });
    }

    test('the 404 page gets nothing from Magewire and Alpine.js still starts', async ({ page }) => {
        const errors = collectErrors(page);
        const response = await page.goto(`/magewire-playwright-no-such-page-${unique()}`);

        expect(response.status()).toBe(404);

        const html = await response.text();
        expectNothingFromMagewire(html);

        // DDEV's nginx (fastcgi_intercept_errors) replaces Magento's 404 page with its own, which has no Alpine.js.
        test.skip(Boolean(response.headers()['x-ddev-404-source']), 'The web server replaced Magento\'s 404 page.');

        expectAlpineScript(html);
        await expectAlpineStarts(page);
        expect(await page.evaluate(() => typeof window.Magewire)).toBe('undefined');
        expect(errors).toEqual([]);
    });

    for (const [name, path] of [['category', CATEGORY], ['CMS', CMS_PAGE]]) {
        test(`a ${name} page from the full page cache gets nothing from Magewire, like the uncached one`, async ({ playwright }) => {
            // A fresh context without cookies, as a first-time visitor whose request the page cache answers.
            const request = await playwright.request.newContext({ ignoreHTTPSErrors: true });
            const url = uncached(path);

            try {
                const uncachedResponse = await request.get(url);
                test.skip(uncachedResponse.status() === 404, `${path} needs the Luma sample data.`);
                expect(uncachedResponse.status()).toBe(200);

                const cachedResponse = await request.get(url);
                expect(cachedResponse.status()).toBe(200);
                expect(cachedResponse.headers()['x-magento-cache-debug'], 'served from the full page cache').toBe('HIT');

                const uncachedHtml = await uncachedResponse.text();
                const cachedHtml = await cachedResponse.text();

                expectNothingFromMagewire(uncachedHtml);
                expectNothingFromMagewire(cachedHtml);
                expect(magewireTraces(cachedHtml)).toEqual(magewireTraces(uncachedHtml));
                expectAlpineScript(cachedHtml);
            } finally {
                await request.dispose();
            }
        });
    }
});

test.describe('Magewire — pages with components', () => {
    test('the checkout with a cart item keeps all of Magewire without the markers, and its steps update', async ({ page }) => {
        const errors = collectErrors(page);
        const product = await page.goto(PRODUCT);
        test.skip(product.status() === 404, `${PRODUCT} needs the Luma sample data.`);

        await Promise.all([
            page.waitForResponse(response => response.url().includes('/checkout/cart/add')),
            page.locator('#product-addtocart-button').click(),
        ]);

        const response = await page.goto('/checkout');
        const html = await response.text();
        test.skip(! html.includes('id="hyva-checkout-main"'), 'The checkout is not Hyvä Checkout.');

        expect(html.includes('wire:snapshot'), 'the checkout renders Magewire components').toBe(true);
        expectFullMagewireWithoutMarkers(html);

        await page.waitForFunction(() => window.Magewire?.all?.().some(component => component.el?.id === 'shipping-methods'));
        await expect(page.locator('#guest_details')).toBeVisible();
        await expect(page.locator('#shipping')).toBeVisible();

        const shippingMethod = page.locator('#shipping-method-flatrate');
        const [update] = await Promise.all([
            page.waitForResponse(response => response.url().includes('/magewire/update')),
            shippingMethod.check(),
        ]);

        expect(update.status()).toBe(200);
        await expect(shippingMethod).toBeChecked();
        expect(errors).toEqual([]);
    });
});

test.describe('Magewire — render_without_components', () => {
    test('the addons page, which opts in, keeps all of Magewire without the markers and its notifier works', async ({ page }) => {
        const errors = collectErrors(page);
        const response = await page.goto(uncached(ADDONS));
        expect(response.status()).toBe(200);

        const html = await response.text();
        expect(html.includes('wire:snapshot'), 'the page has a Magewire component').toBe(false);
        expectFullMagewireWithoutMarkers(html);

        // Boolean result: window.Magewire is a proxy that also answers "then", so returning it would never settle.
        await page.waitForFunction(() => Boolean(window.MagewireAddons?.notifier) && typeof window.Magewire === 'object');

        const fixture = page.getByTestId('addons-notifier');
        const message = `Rendered without components ${unique()}`;

        await fixture.getByTestId('addons-notifier-message').fill(message);
        await fixture.getByTestId('addons-notifier-type').selectOption('info');
        await fixture.getByTestId('addons-notifier-create').click();

        await expect(page.locator('.magewire-notifier-message').filter({ hasText: message })).toBeVisible();
        expect(errors).toEqual([]);
    });
});
