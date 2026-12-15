/**
 * Master Data: the lists are links of the sidebar's Master Data group. Moving between them is a soft
 * visit (no browser reload) and the current list is the one highlighted in the menu.
 */
import { expect, sidebar, signIn, test } from './support/test.js';

test('a list in the sidebar group is opened without reloading the browser', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await sidebar(page, '/truckers');
    await expect(page.locator('#masterlist-table tbody tr').first()).toBeVisible();

    // Lost on a browser reload.
    await page.evaluate(() => { window.sameDocument = true; });

    for (const pathname of ['/trucks', '/rates', '/truckers']) {
        await sidebar(page, pathname);
        await expect(page.locator('#app-sidebar nav a[aria-current="page"]')).toHaveAttribute('href', new RegExp(pathname + '$'));
        await expect(page.locator('#masterlist-table')).toBeVisible();
    }

    expect(await page.evaluate(() => window.sameDocument)).toBe(true);
});
