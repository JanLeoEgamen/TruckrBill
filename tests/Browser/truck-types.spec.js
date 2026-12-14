/**
 * Truck types: a Master Data tab reached by soft visits, and a new type is offered to a truck at once.
 */
import { expect, sidebar, signIn, test } from './support/test.js';

test('a truck type is added, offered to trucks and deleted', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await sidebar(page, '/truckers');

    const tab = async (pathname) => {
        await page.locator(`#page-root nav a[href$="${pathname}"]`).click();
        await page.waitForURL((url) => url.pathname === pathname);
    };
    const rows = page.locator('#masterlist-table tbody tr');
    const added = rows.filter({ hasText: 'WING VAN' });
    const toast = page.locator('#truckrbill-toast-host [role="status"]');
    const choice = page.locator('#create-truck_type_id option', { hasText: 'WING VAN' });

    await tab('/truck-types');
    await expect(rows.filter({ hasText: 'L300' })).toHaveCount(1);

    await page.locator('#create-record').click();
    await page.locator('#create-name').fill('wing van');
    await page.locator('#create-record-form [type="submit"]').click();
    await page.locator('#save-modal-button').click();
    await expect(toast.first()).toBeVisible();
    await expect(added).toHaveCount(1);

    await tab('/trucks');
    await expect(choice).toHaveCount(1);

    await tab('/truck-types');
    await added.locator('[data-row-action="delete"]').click();
    await page.locator('#delete-modal-button').click();
    await expect(added).toHaveCount(0);
});
