import { test, expect } from '@playwright/test';

/*
 * Flake Lab (/magewire/playwright/flakelab): one Magewire host renders the same "world" four times. Each world nests
 * stateless Flakes three cards deep, has tabs with named slots, a reactive stepper Flake in a tab, another one inside
 * a modal Flake, a form Flake bound to the host with wire:model.live and a button Flake with plain Alpine state.
 * Every world has to keep its own state, also when the host re-renders around it and on a page from the cache.
 */

const PATH = '/magewire/playwright/flakelab';
const WORLDS = ['Aurora', 'Basalt', 'Cobalt', 'Dune'];
const UPDATE_URI = '/magewire/update';

const fresh = () => `${PATH}?magewire_render=${Date.now()}${Math.floor(Math.random() * 1_000_000)}`;

function collectErrors(page) {
    const errors = [];

    page.on('pageerror', error => errors.push(`pageerror: ${error.message}`));
    page.on('console', message => {
        if (message.type() === 'error' && ! message.text().startsWith('Failed to load resource')) {
            errors.push(`console: ${message.text()}`);
        }
    });

    return errors;
}

function isUpdate(response) {
    return response.url().includes(UPDATE_URI) && response.request().method() === 'POST';
}

async function waitForMagewire(page) {
    await page.waitForFunction(() => typeof window.Magewire?.all === 'function' && window.Magewire.all().length > 0);
}

const world = (page, index) => page.getByTestId('lab-world').nth(index);

async function increase(page, stepper, expected) {
    const [update] = await Promise.all([
        page.waitForResponse(isUpdate),
        stepper.getByRole('button', { name: 'Increase' }).click()
    ]);

    expect(update.status()).toBe(200);
    await expect(stepper.getByRole('status')).toHaveText(String(expected));
}

async function typeName(page, index, name) {
    const scope = world(page, index);

    await scope.getByRole('tab', { name: 'Form' }).click();

    const input = scope.getByTestId('lab-input');
    await expect(input).toBeVisible();

    const update = page.waitForResponse(isUpdate);
    await input.fill(name);
    expect((await update).status()).toBe(200);

    await expect(scope.getByTestId('lab-echo')).toHaveText(`Hello, ${name}!`);
}

async function wireIds(page) {
    return page.locator('[data-testid="flake-lab"] [wire\\:id], [data-testid="flake-lab"][wire\\:id]')
        .evaluateAll(elements => elements.map(element => element.getAttribute('wire:id')));
}

test.describe('Magewire Flakes — Flake Lab', () => {
    test.beforeEach(async ({ page }) => {
        page.errors = collectErrors(page);
        await page.goto(fresh());
        await waitForMagewire(page);
    });

    test.afterEach(async ({ page }) => {
        expect(page.errors).toEqual([]);
    });

    test('renders four worlds of nested Flakes with nine components of their own', async ({ page }) => {
        await expect(page).toHaveTitle('Magewire / Playwright / Flake Lab');
        await expect(page.getByTestId('lab-world')).toHaveCount(4);

        for (const [index, name] of WORLDS.entries()) {
            const scope = world(page, index);

            await expect(scope.getByRole('heading', { name, exact: true })).toBeVisible();
            await expect(scope.getByTestId('lab-world-badge')).toHaveText(`World ${index + 1}`);
            await expect(scope.getByRole('tab')).toHaveText(['Play', 'Nest', 'Form']);
            await expect(scope.getByTestId('lab-stepper')).toHaveAttribute('aria-label', `${name} quantity`);
            await expect(scope.getByTestId('lab-modal-stepper')).toHaveAttribute('aria-label', `${name} modal quantity`);

            // Three cards deep, each nested inside the previous one, with a badge in the deepest.
            const deepest = scope.getByTestId('lab-depth-1').getByTestId('lab-depth-2').getByTestId('lab-depth-3');
            await expect(deepest).toHaveCount(1);
            await expect(deepest.getByTestId('lab-depth-badge')).toHaveText('depth 3');
            await expect(deepest.locator('.mw-flake-card__header')).toHaveText(`Deepest card of ${name}`);
        }

        // The host plus two reactive steppers per world, each with its own wire:id.
        const ids = await wireIds(page);
        expect(ids).toHaveLength(9);
        expect(new Set(ids).size).toBe(9);

        // No tag is left uncompiled.
        expect(await page.content()).not.toMatch(/<\/?(flake|slot):/);
    });

    test('every world keeps its own stepper, Alpine and tab state', async ({ page }) => {
        await increase(page, world(page, 0).getByTestId('lab-stepper'), 1);
        await increase(page, world(page, 0).getByTestId('lab-stepper'), 2);
        await increase(page, world(page, 2).getByTestId('lab-stepper'), 1);

        const alpine = world(page, 1).getByTestId('lab-alpine');
        await alpine.click();
        await alpine.click();
        await alpine.click();
        await expect(alpine).toHaveText('Alpine clicks: 3');

        await world(page, 3).getByRole('tab', { name: 'Nest' }).click();
        await expect(world(page, 3).getByTestId('lab-depth-badge')).toBeVisible();
        await expect(world(page, 3).getByTestId('lab-stepper')).toBeHidden();

        const values = await page.getByTestId('lab-stepper').locator('output').allTextContents();
        expect(values.map(value => value.trim())).toEqual(['2', '0', '1', '0']);
        await expect(page.getByTestId('lab-alpine')).toHaveText(['Alpine clicks: 0', 'Alpine clicks: 3', 'Alpine clicks: 0', 'Alpine clicks: 0']);

        // Only world 4 switched tabs.
        for (const index of [0, 1, 2]) {
            await expect(world(page, index).getByTestId('lab-stepper')).toBeVisible();
            await expect(world(page, index).getByTestId('lab-depth-badge')).toBeHidden();
        }
    });

    test('four form Flakes bind to the host with wire:model.live', async ({ page }) => {
        const names = ['Ada', 'Grace', 'Linus', 'Margaret'];

        for (const [index, name] of names.entries()) {
            await typeName(page, index, name);
        }

        // Every world kept its own value and its Form tab, through four host re-renders.
        for (const [index, name] of names.entries()) {
            await expect(world(page, index).getByTestId('lab-input')).toBeVisible();
            await expect(world(page, index).getByTestId('lab-input')).toHaveValue(name);
            await expect(world(page, index).getByTestId('lab-echo')).toHaveText(`Hello, ${name}!`);
        }
    });

    test('each world opens its own modal, with a reactive Flake inside it', async ({ page }) => {
        for (const index of [1, 3]) {
            const scope = world(page, index);
            const modal = scope.getByTestId('lab-modal');

            await scope.getByTestId('lab-modal-open').click();
            await expect(modal).toBeVisible();
            await expect(modal.getByRole('heading', { name: `${WORLDS[index]} modal` })).toBeVisible();
            await expect(page.locator('[data-testid="lab-modal"]:visible')).toHaveCount(1);

            await increase(page, modal.getByTestId('lab-modal-stepper'), 1);
            await expect(modal).toBeVisible();

            await modal.getByTestId('lab-modal-close').click();
            await expect(modal).toBeHidden();
        }

        const values = await page.getByTestId('lab-modal-stepper').locator('output').allTextContents();
        expect(values.map(value => value.trim())).toEqual(['0', '1', '0', '1']);
    });

    test('re-rendering the host keeps every nested Flake and its state', async ({ page }) => {
        await increase(page, world(page, 1).getByTestId('lab-stepper'), 1);
        await world(page, 2).getByTestId('lab-modal-open').click();
        await increase(page, world(page, 2).getByTestId('lab-modal-stepper'), 1);
        await world(page, 2).getByTestId('lab-modal-close').click();
        await typeName(page, 0, 'Ada');

        const before = await wireIds(page);

        for (const expected of ['1', '2']) {
            const [update] = await Promise.all([page.waitForResponse(isUpdate), page.getByTestId('lab-rerender').click()]);
            expect(update.status()).toBe(200);
            await expect(page.getByTestId('lab-renders')).toHaveText(expected);
        }

        expect(await wireIds(page)).toEqual(before);

        const values = await page.getByTestId('lab-stepper').locator('output').allTextContents();
        expect(values.map(value => value.trim())).toEqual(['0', '1', '0', '0']);
        const modalValues = await page.getByTestId('lab-modal-stepper').locator('output').allTextContents();
        expect(modalValues.map(value => value.trim())).toEqual(['0', '0', '1', '0']);

        await expect(world(page, 0).getByTestId('lab-echo')).toHaveText('Hello, Ada!');
        await expect(page.getByTestId('lab-depth-badge')).toHaveCount(4);
        await expect(page.getByTestId('lab-depth-3')).toHaveCount(4);

        // Still reactive after the host re-rendered around it.
        await increase(page, world(page, 1).getByTestId('lab-stepper'), 2);
    });
});

test.describe('Magewire Flakes — Flake Lab from the full page cache', () => {
    test('a new session on the cached lab page can use every world', async ({ browser, playwright }) => {
        const request = await playwright.request.newContext({ ignoreHTTPSErrors: true });
        let response = await request.get(PATH);

        if (response.headers()['x-magento-cache-debug'] !== 'HIT') {
            response = await request.get(PATH);
        }

        expect(response.headers()['x-magento-cache-debug']).toBe('HIT');
        await request.dispose();

        const context = await browser.newContext({ ignoreHTTPSErrors: true });
        const page = await context.newPage();

        try {
            const errors = collectErrors(page);
            const visit = await page.goto(PATH);
            expect(visit.headers()['x-magento-cache-debug']).toBe('HIT');
            await waitForMagewire(page);

            for (const index of [0, 1, 2, 3]) {
                await increase(page, world(page, index).getByTestId('lab-stepper'), 1);
            }

            await typeName(page, 3, 'Cached visitor');
            await world(page, 0).getByTestId('lab-modal-open').click();
            await increase(page, world(page, 0).getByTestId('lab-modal-stepper'), 1);

            expect(errors).toEqual([]);
        } finally {
            await context.close();
        }
    });
});
