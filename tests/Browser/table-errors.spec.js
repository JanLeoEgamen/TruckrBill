/**
 * A table whose data cannot be loaded shows a notice with a Try again button, never the
 * "DataTables warning: ... Ajax error" browser alert (ui/table-errors.js).
 */
import { expect, signIn, test } from './support/test.js';

test('a failing feed retries once by itself, then offers Try again instead of an alert', async ({ page }) => {
    const dialogs = [];

    page.on('dialog', (dialog) => { dialogs.push(dialog.message()); dialog.dismiss(); });

    await signIn(page, 'test@example.com');

    let failing = true;
    let requests = 0;
    const endpoint = await (async () => {
        await page.goto('/users');
        return page.locator('#users-table').getAttribute('data-endpoint');
    })();
    const path = new URL(endpoint, page.url()).pathname;

    await page.route((url) => url.pathname === path, (route) => {
        requests += 1;

        return failing ? route.fulfill({ status: 500, contentType: 'application/json', body: '{"message":"Server Error"}' }) : route.continue();
    });

    await page.reload();

    const notice = page.locator('[data-table-error]');

    // First try, one silent retry, then the notice.
    await expect(notice).toBeVisible();
    expect(requests).toBe(2);
    expect(dialogs).toEqual([]);

    // The server recovers: Try again loads the rows and the notice goes.
    failing = false;
    await notice.getByRole('button', { name: 'Try again' }).click();
    await expect(notice).toHaveCount(0);
    await expect(page.locator('#users-table tbody tr').first()).toContainText('@');
    expect(dialogs).toEqual([]);
});
