/**
 * Soft navigation (resources/js/ui/soft-nav.js): what only a browser can show.
 */
import { expect, sidebar, signIn, test } from './support/test.js';

const rows = (page, table) => page.locator(`${table} tbody tr button[data-row-action]`).first();

// Set on the window once: a full page load would lose it.
const markDocument = (page) => page.evaluate(() => { window.__sameDocument = true; });
const sameDocument = (page) => page.evaluate(() => window.__sameDocument === true);

test('the sidebar swaps pages without a reload, and Back and Forward do too', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/roles');
    await expect(rows(page, '#roles-table')).toBeVisible();
    await markDocument(page);

    await sidebar(page, '/users');
    await expect(rows(page, '#users-table')).toBeVisible();

    await sidebar(page, '/settings');
    await expect(page.locator('#settings-form')).toBeVisible();

    await sidebar(page, '/roles');
    await expect(rows(page, '#roles-table')).toBeVisible();

    await page.goBack();
    await page.waitForURL('**/settings');
    await expect(page.locator('#settings-form')).toBeVisible();

    await page.goBack();
    await page.waitForURL('**/users');
    await expect(rows(page, '#users-table')).toBeVisible();

    await page.goForward();
    await page.waitForURL('**/settings');
    await expect(page.locator('#settings-form')).toBeVisible();

    expect(await sameDocument(page)).toBe(true);
});

test('coming back to a page leaves no listeners behind, and one click sends one request', async ({ page }) => {
    // Counts the document / window listeners that are still attached through an abort signal,
    // which is how soft-nav ties a page's listeners to the visit.
    await page.addInitScript(() => {
        const original = EventTarget.prototype.addEventListener;

        window.__pageListeners = 0;

        EventTarget.prototype.addEventListener = function (type, listener, options) {
            if ((this === document || this === window) && options?.signal && !options.signal.aborted) {
                window.__pageListeners += 1;
                original.call(options.signal, 'abort', () => { window.__pageListeners -= 1; }, { once: true });
            }

            return original.call(this, type, listener, options);
        };
    });

    await signIn(page, 'test@example.com');
    await page.goto('/users');
    await expect(rows(page, '#users-table')).toBeVisible();
    await markDocument(page);

    const listeners = () => page.evaluate(() => window.__pageListeners);
    const onFirstVisit = await listeners();

    expect(onFirstVisit).toBeGreaterThan(0);

    for (let round = 0; round < 3; round++) {
        await sidebar(page, '/roles');
        await expect(rows(page, '#roles-table')).toBeVisible();
        await sidebar(page, '/users');
        await expect(rows(page, '#users-table')).toBeVisible();
    }

    await expect.poll(listeners).toBe(onFirstVisit);

    const requests = [];
    page.on('request', (request) => {
        if (/\/users\/\d+\/edit$/.test(new URL(request.url()).pathname)) {
            requests.push(request.url());
        }
    });

    await page.locator('#users-table button[data-row-action="view"]').first().click();
    await expect(page.locator('#view-user-name')).not.toBeEmpty();
    // Long enough for a second handler's request to show up.
    await page.waitForTimeout(1500);

    expect(requests).toHaveLength(1);
    expect(await sameDocument(page)).toBe(true);
});

// A page script once bound every `aria-haspopup` button, the shell's too: the account menu opened invisible.
test('the account menu still opens and closes on a page with a script and after leaving it', async ({ page }) => {
    await signIn(page, 'test@example.com');

    const button = page.locator('button[aria-controls="desktop-account"]');
    const panel = page.locator('#desktop-account');
    const openAndClose = async () => {
        await button.click();
        await expect(panel).toBeVisible();
        await expect(button).toHaveAttribute('aria-expanded', 'true');
        await button.click();
        await expect(panel).toBeHidden();
    };

    await page.goto('/users');
    await openAndClose();
    await sidebar(page, '/roles');
    await openAndClose();
    await sidebar(page, '/users');
    await openAndClose();
});
