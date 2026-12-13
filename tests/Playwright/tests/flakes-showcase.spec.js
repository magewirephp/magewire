import { test, expect } from '@playwright/test';

// Six Flakes on the developer test page, on its full page cached route and on its non-cacheable twin, plus the
// Flakes the home page carries in developer mode. Every Flake is placed with a `<flake:...>` tag; nothing on these
// pages needs page-specific setup.
//
// What the test page holds (data-testid values come from the page template, mostly passed to the Flake as extra
// attributes, so they also prove attribute pass-through):
//
//   flake-demo-{badge,button,input,stepper,modal,tabs}  one section per Flake, each with a non-empty
//                                                       flake-demo-label ("what to try")
//   flake-badge                                         static badge, rendered with class="playwright-badge" and
//                                                       data-playwright="badge" passed by the template
//   flake-button-primary / flake-button-secondary       static buttons, two variants; the primary one gets
//                                                       x-data="{ clicks: 0 }" x-on:click="clicks++"
//                                                       x-bind:data-clicks="clicks" from the template
//   flake-input-host                                    a regular Magewire component hosting the input Flake, which
//                                                       is bound with wire:model to one of its properties;
//                                                       flake-input-echo shows that property as the server renders
//                                                       it, flake-input-submit (wire:click) sends an update
//   flake-stepper                                       opt-in reactive Flake: its value in an element with role
//                                                       "status" (e.g. <output>), a button named "Increase" (or
//                                                       "Increment") that round-trips to the server
//   flake-modal-open                                    button Flake that opens flake-modal; default slot holds
//                                                       flake-modal-body, named "footer" slot holds button Flake
//                                                       flake-modal-close
//   tabs (inside flake-demo-tabs)                       ARIA tabs (role tab / tabpanel), one named slot per tab;
//                                                       the second tab's panel holds badge Flake flake-tabs-badge
//
// Home page (developer mode only): flake-home-badge (static) and flake-home-stepper (reactive, same contract as
// flake-stepper).
//
// The cached cases need the full page cache (Magento's built-in cache) enabled, as the render-without-components
// suite does. Responses are told apart with X-Magento-Cache-Debug, which Magento sends in developer mode.
// The theme itself caches its own hidden form_key inputs (those of the visitor who primed the cache; Magento and
// Hyvä replace them client-side). That is outside Magewire, so the cache checks look for form keys and session
// values inside the Flakes and the component snapshots, and for session cookie values anywhere in the page.

const CACHED = '/magewire/playwright/flakes';
const UNCACHED = '/magewire/playwright/flakes/uncached';
const HOME = '/';

const FLAKES = ['badge', 'button', 'input', 'stepper', 'modal', 'tabs'];
const STATELESS_SECTIONS = ['badge', 'button', 'modal', 'tabs'];
const UPDATE_URI = '/magewire/update';

const unique = () => `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`;
const fresh = path => `${path}${path.includes('?') ? '&' : '?'}magewire_render=${unique()}`;

function collectErrors(page) {
    const errors = [];

    page.on('pageerror', error => errors.push(`pageerror: ${error.message}`));
    page.on('console', message => {
        // Missing images and other network failures are the store's business, not Magewire's.
        if (message.type() === 'error' && ! message.text().startsWith('Failed to load resource')) {
            errors.push(`console: ${message.text()}`);
        }
    });

    return errors;
}

function cacheDebug(response) {
    return response.headers()['x-magento-cache-debug'];
}

function isUpdate(response) {
    return response.url().includes(UPDATE_URI) && response.request().method() === 'POST';
}

/**
 * Requests a path from a cookieless context until the full page cache answers it. Returns the cookies that
 * context was given and the HTML of the cached response.
 */
async function warmCache(playwright, path) {
    const request = await playwright.request.newContext({ ignoreHTTPSErrors: true });

    try {
        let response = await request.get(path);
        expect(response.status(), `GET ${path}`).toBe(200);

        if (cacheDebug(response) !== 'HIT') {
            response = await request.get(path);
            expect(response.status(), `GET ${path}`).toBe(200);
        }

        expect(cacheDebug(response), `${path} served from the full page cache on the second request`).toBe('HIT');

        return { html: await response.text(), cookies: (await request.storageState()).cookies };
    } finally {
        await request.dispose();
    }
}

/**
 * Cookie values a visitor got (session id, form key, ...), long enough to be recognisable in a page.
 */
function sessionValues(cookies) {
    return cookies.map(cookie => decodeURIComponent(cookie.value)).filter(value => value.length >= 8);
}

function expectNoSessionValues(html, cookies, label) {
    const found = sessionValues(cookies).filter(value => html.includes(value));
    expect(found, `${label}: per-visitor cookie values baked into the HTML`).toEqual([]);
}

/**
 * Form keys the theme rendered into the page: on a cached page they are those of the visitor who primed the cache.
 * The theme's own hidden inputs are Magento's business; Magewire and its Flakes must not repeat them.
 */
function formKeys(html) {
    const keys = new Set();

    for (const pattern of [
        /name=["']form_key["'][^>]*?value=["']([^"']+)["']/g,
        /value=["']([^"']+)["'][^>]*?name=["']form_key["']/g,
        /["']?form_key["']?\s*:\s*["']([A-Za-z0-9]{8,})["']/g,
    ]) {
        for (const match of html.matchAll(pattern)) {
            keys.add(match[1]);
        }
    }

    return [...keys];
}

/**
 * The markup Magewire owns on a page: the Flake sections and every component snapshot, read from the raw HTML
 * with JavaScript off so nothing on the page rewrites it first.
 */
async function magewireMarkup(browser, html, selector) {
    const context = await browser.newContext({ javaScriptEnabled: false });

    try {
        const page = await context.newPage();
        await page.setContent(html, { waitUntil: 'domcontentloaded' });

        return await page.evaluate(sel => {
            const parts = [...document.querySelectorAll(sel)].map(element => element.outerHTML);
            const snapshots = [...document.querySelectorAll('[wire\\:snapshot]')].map(element => element.getAttribute('wire:snapshot'));

            return [...parts, ...snapshots].join('\n');
        }, selector);
    } finally {
        await context.close();
    }
}

async function expectNoPrivateValuesInMagewireMarkup(browser, html, cookies, selector, label) {
    const markup = await magewireMarkup(browser, html, selector);
    expect(markup.length, `${label}: Magewire markup found`).toBeGreaterThan(0);

    const values = [...sessionValues(cookies), ...formKeys(html)];
    const found = values.filter(value => markup.includes(value));
    expect(found, `${label}: form key or session values inside Flakes or snapshots`).toEqual([]);
    expect(/name=["']form_key["']/.test(markup), `${label}: a form_key field inside Flakes or snapshots`).toBe(false);
}

function expectEveryTagCompiled(html) {
    expect(/<\/?flake:/i.test(html), 'an uncompiled <flake:...> tag in the HTML').toBe(false);
}

async function open(page, path) {
    const response = await page.goto(path);
    expect(response.status(), `GET ${path}`).toBe(200);

    return response;
}

async function waitForMagewire(page) {
    // Boolean result: window.Magewire is a proxy that also answers "then", so returning it would never settle.
    await page.waitForFunction(() => typeof window.Magewire?.all === 'function' && window.Magewire.all().length > 0);
}

async function stepperRoundTrip(page, stepper) {
    const value = stepper.getByRole('status');
    const increase = stepper.getByRole('button', { name: /increase|increment/i });

    await expect(stepper).toHaveAttribute('wire:id', /.+/);
    await expect(stepper).toHaveAttribute('wire:snapshot', /.+/);
    const id = await stepper.getAttribute('wire:id');
    const before = Number((await value.innerText()).trim());
    expect(Number.isInteger(before), 'the stepper shows a whole number').toBe(true);

    const [update] = await Promise.all([page.waitForResponse(isUpdate), increase.click()]);
    expect(update.status(), 'stepper update request').toBe(200);
    await expect(value).toHaveText(String(before + 1));

    const [second] = await Promise.all([page.waitForResponse(isUpdate), increase.click()]);
    expect(second.status(), 'second stepper update request').toBe(200);
    await expect(value).toHaveText(String(before + 2));

    await expect(stepper, 'the stepper keeps its own component id').toHaveAttribute('wire:id', id);
}

async function inputRoundTrip(page) {
    const host = page.getByTestId('flake-input-host');
    const field = page.getByTestId('flake-demo-input').getByRole('textbox').first();
    const echo = host.getByTestId('flake-input-echo');
    const text = `Flake ${unique()}`;

    await expect(field).toBeVisible();
    await field.fill(text);

    const [update] = await Promise.all([page.waitForResponse(isUpdate), host.getByTestId('flake-input-submit').click()]);
    expect(update.status(), 'input update request').toBe(200);
    await expect(echo).toHaveText(text);
    await expect(field).toHaveValue(text);
}

async function modalOpensAndCloses(page) {
    const modal = page.getByTestId('flake-modal');

    await expect(modal).toBeHidden();
    await page.getByTestId('flake-modal-open').click();
    await expect(modal).toBeVisible();
    await expect(modal.getByTestId('flake-modal-body')).toBeVisible();
    await modal.getByTestId('flake-modal-close').click();
    await expect(modal).toBeHidden();
}

async function tabsSwitch(page) {
    const demo = page.getByTestId('flake-demo-tabs');
    const tabs = demo.getByRole('tab');
    const badge = page.getByTestId('flake-tabs-badge');

    expect(await tabs.count(), 'number of tabs').toBeGreaterThanOrEqual(2);
    await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'true');
    await expect(badge).toBeHidden();

    await tabs.nth(1).click();
    await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
    await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'false');
    await expect(badge).toBeVisible();
    await expect(demo.getByRole('tabpanel')).toHaveCount(1);

    await tabs.nth(0).click();
    await expect(badge).toBeHidden();
}

for (const [route, path] of [['cached', CACHED], ['uncached', UNCACHED]]) {
    test.describe(`Magewire Flakes — ${route} test page`, () => {
        test('shows six Flakes, each with a label of what to try', async ({ page }) => {
            const errors = collectErrors(page);
            const response = await page.goto(path);
            expect(response.status()).toBe(200);
            expectEveryTagCompiled(await response.text());

            for (const flake of FLAKES) {
                const section = page.getByTestId(`flake-demo-${flake}`);
                await expect(section, `${flake} section`).toBeVisible();
                await expect(section.getByTestId('flake-demo-label'), `${flake} label`).toHaveText(/\S/);
            }

            expect(errors).toEqual([]);
        });

        test('badge and button Flakes are static and pass props and attributes through to their root', async ({ page }) => {
            await open(page, path);

            const badge = page.getByTestId('flake-badge');
            await expect(badge).toBeVisible();
            await expect(badge).toHaveText(/\S/);
            await expect(badge).toHaveAttribute('data-playwright', 'badge');
            await expect(badge).toHaveClass(/(^|\s)playwright-badge(\s|$)/);
            const badgeClasses = (await badge.getAttribute('class')).trim().split(/\s+/);
            expect(badgeClasses.length, 'the passed class is merged with the badge\'s own classes').toBeGreaterThan(1);

            const primary = page.getByTestId('flake-button-primary');
            const secondary = page.getByTestId('flake-button-secondary');
            await expect(primary).toBeVisible();
            await expect(secondary).toBeVisible();
            expect(await primary.evaluate(element => element.tagName)).toBe('BUTTON');
            expect(await primary.getAttribute('class'), 'button variants look different').not.toBe(await secondary.getAttribute('class'));

            // x-* attributes reach the root and Alpine runs them.
            await primary.click();
            await expect(primary).toHaveAttribute('data-clicks', '1');

            for (const flake of STATELESS_SECTIONS) {
                const section = page.getByTestId(`flake-demo-${flake}`);
                await expect(section.locator('[wire\\:id]'), `${flake} has no component id`).toHaveCount(0);
                await expect(section.locator('[wire\\:snapshot]'), `${flake} has no snapshot`).toHaveCount(0);
            }
        });

        test('the input Flake binds wire:model to its host component and the server echoes the value', async ({ page }) => {
            const errors = collectErrors(page);
            await open(page, path);
            await waitForMagewire(page);

            const host = page.getByTestId('flake-input-host');
            const field = page.getByTestId('flake-demo-input').getByRole('textbox').first();

            await expect(host).toHaveAttribute('wire:id', /.+/);
            expect(
                await field.evaluate(element => [...element.attributes].some(attribute => attribute.name.startsWith('wire:model'))),
                'the input element carries wire:model'
            ).toBe(true);
            expect(
                await field.evaluate(element => element.closest('[wire\\:id]')?.getAttribute('data-testid')),
                'the input Flake has no component of its own; its closest component is the host'
            ).toBe('flake-input-host');

            await inputRoundTrip(page);
            expect(errors).toEqual([]);
        });

        test('the reactive stepper Flake round-trips to the server and keeps its own wire:id', async ({ page }) => {
            const errors = collectErrors(page);
            await open(page, path);
            await waitForMagewire(page);

            await stepperRoundTrip(page, page.getByTestId('flake-stepper'));
            expect(errors).toEqual([]);
        });

        test('the modal Flake nests button Flakes through its default and named footer slots', async ({ page }) => {
            const errors = collectErrors(page);
            await open(page, path);

            const modal = page.getByTestId('flake-modal');
            const body = modal.getByTestId('flake-modal-body');
            const close = modal.getByTestId('flake-modal-close');

            await expect(close).toHaveCount(1);
            await expect(body).toHaveCount(1);
            expect(await close.evaluate(element => element.tagName), 'the footer holds a rendered button Flake').toBe('BUTTON');
            expect(
                await body.evaluate((element, closeTestId) => element.querySelector(`[data-testid="${closeTestId}"]`) === null, 'flake-modal-close'),
                'the footer slot renders apart from the default slot'
            ).toBe(true);
            expect(
                await body.evaluate(element => {
                    const closeButton = document.querySelector('[data-testid="flake-modal-close"]');
                    return Boolean(element.compareDocumentPosition(closeButton) & Node.DOCUMENT_POSITION_FOLLOWING);
                }),
                'the footer slot comes after the body'
            ).toBe(true);
            expect(await page.getByTestId('flake-modal-open').evaluate(element => element.tagName)).toBe('BUTTON');

            await modalOpensAndCloses(page);
            expect(errors).toEqual([]);
        });

        test('the tabs Flake renders one named slot per tab and nests a badge Flake', async ({ page }) => {
            const errors = collectErrors(page);
            await open(page, path);

            await expect(page.getByTestId('flake-tabs-badge').locator('xpath=ancestor-or-self::*[@*[name()="wire:id"]]')).toHaveCount(0);
            await tabsSwitch(page);
            expect(errors).toEqual([]);
        });
    });
}

test.describe('Magewire Flakes — full page cache', () => {
    test('the test page is served from the full page cache without per-visitor values', async ({ browser, playwright }) => {
        const { html, cookies } = await warmCache(playwright, CACHED);

        expectEveryTagCompiled(html);
        expect(html.includes('wire:snapshot'), 'the cached page holds component snapshots').toBe(true);
        expectNoSessionValues(html, cookies, 'cached test page');
        await expectNoPrivateValuesInMagewireMarkup(browser, html, cookies, '[data-testid^="flake-demo-"]', 'cached test page');
    });

    test('a new session on a cached test page can use wire:model and the reactive stepper', async ({ browser, playwright }) => {
        const warmed = await warmCache(playwright, CACHED);

        // A fresh browser context: no cookies, so a first-time visitor whose page the cache answers.
        const context = await browser.newContext({ ignoreHTTPSErrors: true });
        const page = await context.newPage();

        try {
            const errors = collectErrors(page);
            const response = await page.goto(CACHED);
            expect(response.status()).toBe(200);
            expect(cacheDebug(response), 'the second session gets the cached page').toBe('HIT');

            const html = await response.text();
            expectNoSessionValues(html, warmed.cookies, 'HTML cached for the first session');

            await waitForMagewire(page);
            await inputRoundTrip(page);
            await stepperRoundTrip(page, page.getByTestId('flake-stepper'));
            await modalOpensAndCloses(page);
            await tabsSwitch(page);

            expectNoSessionValues(html, (await context.storageState()).cookies, 'HTML served to the second session');
            expect(errors).toEqual([]);
        } finally {
            await context.close();
        }
    });

    test('two sessions on the cached page keep their own stepper state', async ({ browser, playwright }) => {
        await warmCache(playwright, CACHED);

        const first = await browser.newContext({ ignoreHTTPSErrors: true });
        const second = await browser.newContext({ ignoreHTTPSErrors: true });

        try {
            const firstPage = await first.newPage();
            const secondPage = await second.newPage();

            expect(cacheDebug(await firstPage.goto(CACHED))).toBe('HIT');
            await waitForMagewire(firstPage);
            const start = Number((await firstPage.getByTestId('flake-stepper').getByRole('status').innerText()).trim());
            await stepperRoundTrip(firstPage, firstPage.getByTestId('flake-stepper'));

            expect(cacheDebug(await secondPage.goto(CACHED))).toBe('HIT');
            await expect(secondPage.getByTestId('flake-stepper').getByRole('status')).toHaveText(String(start));
        } finally {
            await first.close();
            await second.close();
        }
    });

    test('the uncached twin is never served from the full page cache', async ({ playwright }) => {
        const request = await playwright.request.newContext({ ignoreHTTPSErrors: true });

        try {
            const first = await request.get(UNCACHED);
            expect(first.status()).toBe(200);
            const second = await request.get(UNCACHED);
            expect(second.status()).toBe(200);
            expect(cacheDebug(second), 'second request to the uncached twin').not.toBe('HIT');
            expectEveryTagCompiled(await second.text());
        } finally {
            await request.dispose();
        }
    });
});

test.describe('Magewire Flakes — home page in developer mode', () => {
    test('a fresh render of the home page shows a static and a reactive Flake that updates', async ({ page }) => {
        const errors = collectErrors(page);
        const response = await page.goto(fresh(HOME));
        expect(response.status()).toBe(200);
        expect(cacheDebug(response), 'a unique URL is rendered, not taken from the cache').not.toBe('HIT');
        expectEveryTagCompiled(await response.text());

        await expect(page.getByTestId('flake-home-badge')).toBeVisible();
        await expect(page.getByTestId('flake-home-badge').locator('xpath=ancestor-or-self::*[@*[name()="wire:id"]]')).toHaveCount(0);

        await waitForMagewire(page);
        await stepperRoundTrip(page, page.getByTestId('flake-home-stepper'));
        expect(errors).toEqual([]);
    });

    test('a new session on the cached home page can use its reactive Flake', async ({ browser, playwright }) => {
        const warmed = await warmCache(playwright, HOME);
        expectNoSessionValues(warmed.html, warmed.cookies, 'cached home page');
        await expectNoPrivateValuesInMagewireMarkup(
            browser,
            warmed.html,
            warmed.cookies,
            '[data-testid="flake-home-badge"], [data-testid="flake-home-stepper"]',
            'cached home page'
        );

        const context = await browser.newContext({ ignoreHTTPSErrors: true });
        const page = await context.newPage();

        try {
            const errors = collectErrors(page);
            const response = await page.goto(HOME);
            expect(response.status()).toBe(200);
            expect(cacheDebug(response), 'the second session gets the cached home page').toBe('HIT');

            await expect(page.getByTestId('flake-home-badge')).toBeVisible();
            await waitForMagewire(page);
            await stepperRoundTrip(page, page.getByTestId('flake-home-stepper'));
            expect(errors).toEqual([]);
        } finally {
            await context.close();
        }
    });
});
