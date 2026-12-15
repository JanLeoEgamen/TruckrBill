/**
 * The button in the toast after an action goes to the next page, without a reload (ui/toast.js).
 */
import { expect, fixtures, signIn, test } from './support/test.js';

test('the toast after confirming a trip links to the trips', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/trips/' + fixtures().trip);
    await page.evaluate(() => { window.stayed = true; });

    await page.locator('form[action$="/confirm"] button').click();
    // The "are you sure" dialog is added at the end of the page.
    await page.getByRole('button', { name: 'Confirm trip' }).last().click();

    const toast = page.locator('#truckrbill-toast-host [role="status"]');
    await expect(toast).toContainText('Trip confirmed.');

    await toast.getByRole('link', { name: 'View trips' }).click();
    await expect(page).toHaveURL(/\/trips$/);
    await expect(toast).toHaveCount(0);
    expect(await page.evaluate(() => window.stayed)).toBe(true);
});
