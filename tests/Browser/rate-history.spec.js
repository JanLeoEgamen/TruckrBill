/**
 * Master Data -> Rates -> History: the drawer is drawn by the page module, so only a browser can see it.
 * A price is changed, then its History shows the old and the new price.
 */
import { expect, signIn, test } from './support/test.js';

test('a rate shows its price history', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/rates');

    const row = page.locator('#masterlist-table tbody tr', { hasText: 'Cavite' }).first();
    const drawer = page.locator('[data-overlay="rate-history-drawer"]  > div:nth-child(2)');
    const edit = page.locator('[data-overlay="edit-record-drawer"]  > div:nth-child(2)');
    const list = page.locator('#rate-history-list li');

    await row.getByRole('button', { name: 'History' }).click();
    await expect(drawer).toHaveAttribute('aria-hidden', 'false');
    await expect(list.first()).toContainText('In effect');
    await expect(drawer.locator('[data-history-field="province"]')).toHaveText('Cavite');
    await drawer.getByRole('button', { name: 'Close' }).last().click();

    await row.getByRole('button', { name: 'Edit' }).click();
    const price = edit.locator('[name="amount"]');
    await expect(edit).toHaveAttribute('aria-hidden', 'false');
    const before = Number(await price.inputValue());
    await price.fill(String(before + 100));
    await edit.getByRole('button', { name: 'Save' }).click();
    await page.locator('#save-modal-button').click();
    await expect(page.locator('#truckrbill-toast-host [role="status"]').filter({ hasText: 'Rate saved.' })).toBeVisible();

    const money = (value) => '₱' + value.toLocaleString('en-PH', { minimumFractionDigits: 2 });

    await row.getByRole('button', { name: 'History' }).click();
    await expect(list.first()).toContainText(`${money(before)} → ${money(before + 100)}`);

    // Put the price back from the date's own Edit: rate-import.spec.js shares the database.
    await list.first().getByRole('button', { name: 'Edit' }).click();
    await expect(edit).toHaveAttribute('aria-hidden', 'false');
    await expect(drawer).toHaveAttribute('aria-hidden', 'true');
    await price.fill(String(before));
    await edit.getByRole('button', { name: 'Save' }).click();
    await page.locator('#save-modal-button').click();
    await expect(page.locator('#truckrbill-toast-host [role="status"]').filter({ hasText: 'Rate saved.' }).last()).toBeVisible();

    // A later date is not a second row of the list; it is deleted from History.
    const rows = page.locator('#masterlist-table tbody tr');
    const create = page.locator('[data-overlay="create-record-drawer"] > div:nth-child(2)');

    await expect(rows).toHaveCount(1);
    await page.locator('#create-record').click();
    await expect(create).toHaveAttribute('aria-hidden', 'false');
    await create.locator('[name="depot_id"]').selectOption(await page.locator('#edit-depot_id').inputValue());
    await create.locator('[name="truck_type_id"]').selectOption(await page.locator('#edit-truck_type_id').inputValue());
    await create.locator('[name="province"]').fill('Cavite');
    await create.locator('[name="amount"]').fill('4800');
    await create.locator('[name="effective_date"]').fill('2099-01-01');
    await create.getByRole('button', { name: 'Add' }).click();
    await page.locator('#save-modal-button').click();
    await expect(create).toHaveAttribute('aria-hidden', 'true');

    await row.getByRole('button', { name: 'History' }).click();
    await expect(list).toHaveCount(2);
    await expect(list.first()).toContainText('Starts later');
    await expect(rows).toHaveCount(1);
    await list.first().getByRole('button', { name: 'Delete' }).click();
    await expect(drawer).toHaveAttribute('aria-hidden', 'true');
    await page.locator('#delete-modal-button').click();
    await expect(page.locator('#truckrbill-toast-host [role="status"]').filter({ hasText: 'Rate deleted.' })).toBeVisible();
});
