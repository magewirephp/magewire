import { test, expect } from '@playwright/test';

// Magewire adds nothing to a page that has no component: no magewire.css, no early scripts in after.body.start
// (incl. the window.Magewire object proxy) and no root output. Only the
// "magewire.alpinejs.load" container still renders, so the theme's Alpine.js keeps loading. Whether a page has
// components is decided from its layout; a component that only appears while the page renders gets the stylesheet
// and the object proxy right before its markup.
//
// Category, product and checkout cases use Luma sample data (see README) and Hyvä Checkout; they skip where those
// are missing. Pages are requested with a unique query string, so each render bypasses the full page cache.

const HOME = '/';
const CATEGORY = '/gear/bags.html';
const PRODUCT = '/joust-duffle-bag.html';
const ADDONS = '/magewire/playwright/addons';
const DIRECTIVES = '/magewire/playwright/directives';
const RENDER_TIME = '/magewire/playwright/rendertime';

const MAGEWIRE_STYLES = /Magewirephp_Magewire\/css\/magewire(?:\.min)?\.css/;
const OBJECT_PROXY = /window\.Magewire\s*=\s*new Proxy\(/;
const ROOT_OUTPUT = [/new MagewireResource\(/, /x-data="magewireNotifier"/];
const ALPINE_SCRIPT = /<script\b[^>]*\bsrc="[^"]*alpine[^"]*\.js[^"]*"/i;

const unique = () => `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`;
const uncached = path => `${path}${path.includes('?') ? '&' : '?'}magewire_render=${unique()}`;

// Booleans instead of toMatch() on the page, so a failure names what was found instead of printing the whole page.
function expectNothingFromMagewire(html) {
    expect(MAGEWIRE_STYLES.test(html), 'magewire.css link').toBe(false);
    expect(OBJECT_PROXY.test(html), 'window.Magewire object proxy').toBe(false);
    ROOT_OUTPUT.forEach(signature => expect(signature.test(html), `Magewire root output ${signature}`).toBe(false));
}

function expectFullMagewire(html) {
    expect(MAGEWIRE_STYLES.test(html), 'magewire.css link').toBe(true);
    expect(OBJECT_PROXY.test(html), 'window.Magewire object proxy').toBe(true);
    ROOT_OUTPUT.forEach(signature => expect(signature.test(html), `Magewire root output ${signature}`).toBe(true));
}

function expectAlpineScript(html) {
    expect(ALPINE_SCRIPT.test(html), 'Alpine.js script').toBe(true);
}

function magewireTraces(html) {
    return {
        styles: MAGEWIRE_STYLES.test(html),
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
    for (const [name, path] of [['CMS home', HOME], ['category', CATEGORY], ['product', PRODUCT]]) {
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

    for (const [name, path] of [['category', CATEGORY], ['CMS home', HOME]]) {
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
    test('a page whose layout declares components keeps the stylesheet in the head and the object proxy at the start of the body', async ({ page }) => {
        const errors = collectErrors(page);
        const response = await page.goto(uncached(DIRECTIVES));
        expect(response.status()).toBe(200);

        const html = await response.text();
        const head = html.slice(0, html.indexOf('</head>'));
        const firstComponent = html.indexOf('wire:snapshot');
        expect(firstComponent, 'the page renders Magewire components').toBeGreaterThan(-1);
        expect(MAGEWIRE_STYLES.test(head), 'magewire.css in the head').toBe(true);
        const proxy = html.search(OBJECT_PROXY);
        expect(proxy, 'object proxy in the body').toBeGreaterThan(html.indexOf('<body'));
        expect(proxy, 'object proxy before the main content').toBeLessThan(html.indexOf('id="maincontent"'));
        expect(proxy, 'object proxy before the first component').toBeLessThan(firstComponent);
        expect(html.match(new RegExp(MAGEWIRE_STYLES.source, 'g')), 'one magewire.css link').toHaveLength(1);
        expect(html.match(new RegExp(OBJECT_PROXY.source, 'g')), 'one object proxy').toHaveLength(1);
        expectFullMagewire(html);

        await page.waitForFunction(() => window.Magewire?.all?.()?.length > 0);
        expect(errors).toEqual([]);
    });

    test('the checkout with a cart item keeps all of Magewire, and its steps update', async ({ page }) => {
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
        expectFullMagewire(html);

        await page.waitForFunction(() => window.Magewire?.all?.()?.some(component => component.el?.id === 'shipping-methods'));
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
    test('the addons page, which opts in, keeps all of Magewire and its notifier works', async ({ page }) => {
        const errors = collectErrors(page);
        const response = await page.goto(uncached(ADDONS));
        expect(response.status()).toBe(200);

        const html = await response.text();
        expect(html.includes('wire:snapshot'), 'the page has a Magewire component').toBe(false);
        expectFullMagewire(html);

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

test.describe('Magewire — a component the page layout does not declare', () => {
    test('gets the stylesheet and the object proxy right before its markup', async ({ page }) => {
        const errors = collectErrors(page);
        const response = await page.goto(uncached(RENDER_TIME));
        expect(response.status()).toBe(200);

        const html = await response.text();
        const component = html.indexOf('data-testid="render-time-component"');
        expect(component, 'the template rendered the component').toBeGreaterThan(-1);
        expect(html.includes('wire:snapshot'), 'the page has a Magewire component').toBe(true);

        // The layout declares no component, so the head has nothing from Magewire...
        const head = html.slice(0, html.indexOf('</head>'));
        expect(MAGEWIRE_STYLES.test(head), 'magewire.css in the head').toBe(false);

        // ...and the stylesheet and the object proxy render right before the component instead.
        const beforeComponent = html.slice(html.indexOf('data-testid="render-time-host"'), component);
        expect(MAGEWIRE_STYLES.test(beforeComponent), 'magewire.css right before the component').toBe(true);
        expect(OBJECT_PROXY.test(beforeComponent), 'object proxy right before the component').toBe(true);
        expect(MAGEWIRE_STYLES.test(html.slice(component)), 'magewire.css after the component').toBe(false);
        expectFullMagewire(html);

        // The component's inline script ran before the Magewire bundle and found the proxy.
        expect(await page.evaluate(() => window.magewirePlaywrightRenderTime)).toEqual({ proxied: true });

        await page.waitForFunction(() => window.Magewire?.all?.()?.some(c => c.el?.dataset.testid === 'render-time-component'));
        await expect(page.getByTestId('render-time-origin')).toHaveText('render-time');
        await expect(page.getByTestId('render-time-loading')).toBeHidden();
        expect(await page.evaluate(() => [...document.styleSheets].some(sheet => /Magewirephp_Magewire\/css\/magewire/.test(sheet.href ?? '')))).toBe(true);
        expect(errors).toEqual([]);
    });
});
