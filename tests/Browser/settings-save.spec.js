/**
 * Saving System Configuration: a change of brand reloads the page, and the "saved" toast must survive it.
 */
import { expect, signIn, test } from './support/test.js';

test('the saved toast is still shown after the reload a brand change causes', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/settings');

    const name = page.locator('#settings-form input[name="app_name"]');
    const toast = page.locator('#truckrbill-toast-host [role="status"]');
    const original = await name.inputValue();

    const save = async (value) => {
        await name.fill(value);
        // Gone once the page has been loaded again.
        await page.evaluate(() => { window.beforeSave = true; });
        await page.locator('#settings-form [type="submit"]').click();
        await page.locator('#save-modal-button').click();
        await page.waitForFunction(() => !window.beforeSave);
    };

    await save('Renamed app');
    await expect(toast).toBeVisible();
    await expect(name).toHaveValue('Renamed app');

    // Shown once: another load does not bring it back.
    await page.reload();
    await expect(name).toHaveValue('Renamed app');
    await expect(toast).toHaveCount(0);

    // The other specs expect the name they started with.
    await save(original);
    await expect(toast).toBeVisible();
});
