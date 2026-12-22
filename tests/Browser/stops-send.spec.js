/**
 * Waiting stops -> Send elsewhere (Transpotify / back to the farm) and Sent away -> Put back
 * (resources/js/pages/waiting-stops.js).
 */
import { expect, signIn, sidebar, test } from './support/test.js';

test('a waiting stop is sent to Transpotify or back to the farm, and can be put back', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await sidebar(page, '/trips');
    await page.getByRole('link', { name: 'Waiting stops' }).first().click();
    await expect(page).toHaveURL(/trips\/unassigned/);

    const dialog = page.locator('form[data-work-dialog]').filter({ has: page.locator('[data-send-stops]') });
    const rowOf = (name) => page.locator('li[data-stop]').filter({ hasText: name });

    // One row's own button: the dialog names the store; the depot picker shows only for "Return to farm".
    await rowOf('Other Depot Store').getByRole('button', { name: 'Send elsewhere' }).click();
    await expect(dialog.getByText('Other Depot Store')).toBeVisible();
    await expect(dialog.locator('[data-send-depot]')).toBeHidden();
    await dialog.getByRole('radio', { name: /Return to farm/ }).check();
    await expect(dialog.locator('[data-send-depot]')).toBeVisible();
    // The page's selects are drawn as menus: set the real one and tell the page.
    await dialog.locator('select[name=depot_id]').evaluate((select) => {
        select.value = [...select.options].find((option) => option.text === 'BULK DEPOT').value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await dialog.getByRole('textbox').fill('Store closed');
    await dialog.getByRole('button', { name: 'Send', exact: true }).click();

    await expect(page.getByText('1 stop returned to the farm.')).toBeVisible();
    await expect(rowOf('Other Depot Store')).toHaveCount(0);

    // The bar: tick a stop, send it to Transpotify.
    await page.getByRole('button', { name: 'Select', exact: true }).click();
    const bar = page.getByRole('button', { name: 'Send elsewhere' }).last();
    await expect(bar).toBeDisabled();
    await page.getByText('First Waiting Store').click();
    await expect(bar).toBeEnabled();
    await bar.click();
    await expect(dialog.getByText('1 stop', { exact: true })).toBeVisible();
    await dialog.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(page.getByText('1 stop sent to Transpotify.')).toBeVisible();

    // On record: where it went, who, and the note; Put back returns it to the list.
    await page.getByRole('link', { name: /^Sent away/ }).click();
    await expect(rowOf('Other Depot Store')).toContainText('Returned to farm → BULK DEPOT');
    await expect(rowOf('Other Depot Store')).toContainText('Store closed');
    await expect(rowOf('First Waiting Store')).toContainText('Sent to Transpotify');

    await rowOf('First Waiting Store').getByRole('button', { name: 'Put back' }).click();
    await page.getByRole('button', { name: 'Put back' }).last().click();
    await expect(page.getByText('1 stop is waiting for a truck again.')).toBeVisible();
});
