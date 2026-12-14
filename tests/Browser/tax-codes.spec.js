/**
 * The Tax Codes page: it draws with the master data script, reached by a soft visit from the sidebar.
 */
import { expect, sidebar, signIn, test } from './support/test.js';

test('a tax code is listed, added, edited and deleted', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await sidebar(page, '/tax-codes');

    const rows = page.locator('#masterlist-table tbody tr');
    const search = page.locator('[data-table-search]');
    const toast = page.locator('#truckrbill-toast-host [role="status"]');
    const added = rows.filter({ hasText: 'WX999' });

    await search.fill('VATINP-S');
    await expect(rows).toHaveCount(1);
    await expect(rows.first()).toContainText('Input Tax - Services');

    await page.locator('#create-record').click();
    await page.locator('#create-type').selectOption('Withholding');
    await page.locator('#create-code').fill('wx999');
    await page.locator('#create-description').fill('Browser test code');
    await page.locator('#create-rate').fill('4');
    await page.locator('#create-record-form [type="submit"]').click();
    await page.locator('#save-modal-button').click();
    await expect(toast.first()).toBeVisible();

    await search.fill('WX999');
    await expect(added).toContainText(/Browser test code4/);

    await added.locator('[data-row-action="edit"]').click();
    await expect(page.locator('#edit-type')).toHaveValue('Withholding');
    await page.locator('#edit-rate').fill('7.5');
    await page.locator('#edit-record-form [type="submit"]').click();
    await page.locator('#save-modal-button').click();
    await expect(added).toContainText(/Browser test code7\.50?/);

    await added.locator('[data-row-action="delete"]').click();
    await page.locator('#delete-modal-button').click();
    await expect(added).toHaveCount(0);
});
