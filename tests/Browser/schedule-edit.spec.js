/**
 * Upload schedule -> fix the preview in the table (resources/js/pages/schedule-edit.js).
 * Uses the truck BRW 1000, the depot BULK DEPOT and the store BRW1 of support/setup.php, on days no other spec uses.
 */
import { expect, signIn, sidebar, test } from './support/test.js';

const csv = [
    'delivery_date,depot,plate_number,store_code',
    '03/03/2031,BULK DEPOT,NOPE 1,BRW1',
    '03/04/2031,BULK DEPOT,BRW 1000,BRW1',
].join('\n');

test('a row with a problem is fixed in the table, and rows can be removed before saving', async ({ page }) => {
    await signIn(page, 'test@example.com');
    // Reached by a soft visit, so the page module has to start without a reload.
    await page.goto('/trips');
    await page.getByRole('link', { name: 'Upload schedule' }).first().click();
    await expect(page).toHaveURL(/\/schedule$/);

    await page.locator('input[type="file"][name="file"]').setInputFiles({ name: 'edit.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
    await page.getByRole('button', { name: 'Check the file' }).click();
    await expect(page.getByText('rows to fix', { exact: true })).toBeVisible();

    const plate = page.getByRole('textbox', { name: 'Plate, line 2' });
    const save = page.getByRole('button', { name: 'Save changes' });
    const discard = page.getByRole('button', { name: 'Discard changes' });
    const changed = page.locator('#edit-changed');

    // Nothing to save until something is typed.
    await expect(plate).toHaveValue('NOPE 1');
    await expect(save).toBeDisabled();

    await plate.fill('BRW 1000');
    await expect(changed).toHaveText('1');
    await expect(save).toBeEnabled();

    // Submitting or saving a draft would drop the edit: it asks to save it first.
    await page.getByRole('button', { name: 'Save as draft' }).click();
    await expect(page.getByText('Save or discard your changes to the rows first.')).toBeVisible();

    // Discard puts the file's own value back.
    await discard.click();
    await expect(plate).toHaveValue('NOPE 1');
    await expect(changed).toHaveText('0');

    // Ticked rows get the same value (here the plate), and are checked when saved.
    await page.getByRole('checkbox', { name: 'Tick line 2' }).check();
    await page.locator('[data-bulk="plate_number"]').fill('BRW 1000');
    await page.getByRole('button', { name: 'Apply to ticked' }).click();
    await expect(plate).toHaveValue('BRW 1000');
    await expect(changed).toHaveText('1');

    await save.click();
    await expect(page.getByText('1 row updated. Everything checks out.')).toBeVisible();
    await expect(page.getByText('Everything checks out.').first()).toBeVisible();
    await expect(page.getByRole('textbox', { name: 'Plate, line 2' })).toHaveValue('BRW 1000');
    await expect(page.getByRole('button', { name: 'Submit and tell truckers' })).toBeEnabled();

    // Remove: marked first, undone with Undo, gone once saved.
    await page.getByRole('checkbox', { name: 'Tick line 3' }).check();
    await page.getByRole('button', { name: 'Remove ticked' }).click();
    await expect(page.locator('[data-when-removed]:not([hidden])')).toHaveCount(1);
    await page.locator('[data-undo]:visible').click();
    await expect(page.locator('[data-when-removed]:not([hidden])')).toHaveCount(0);
    await expect(page.locator('#edit-changed')).toHaveText('0');

    await page.getByRole('checkbox', { name: 'Tick line 3' }).check();
    await page.getByRole('button', { name: 'Remove ticked' }).click();
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByText('1 row removed.')).toBeVisible();
    await expect(page.getByRole('textbox', { name: 'Plate, line 3' })).toHaveCount(0);
    await expect(page.getByRole('textbox', { name: 'Plate, line 2' })).toBeVisible();
});
