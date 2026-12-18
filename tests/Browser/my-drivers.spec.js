/**
 * My Drivers, on a phone: a trucker adds, edits and removes a driver of their company. The dialogs
 * and the confirm are the shared ones; every form is sent in the background.
 */
import { expect, signIn, test } from './support/test.js';

test.use({ viewport: { width: 390, height: 760 } });

test('a trucker adds, edits and removes a driver', async ({ page }) => {
    await signIn(page, 'trucker@example.com');
    await page.goto('/my-drivers');
    await expect(page.getByText('No drivers yet. Add the first one.')).toBeVisible();

    await page.getByRole('button', { name: 'Add driver' }).click();
    const add = page.getByRole('dialog').filter({ visible: true });
    await add.getByLabel('Name').fill('Pedro Browser');
    await add.getByLabel('Mobile').fill('09170000000');
    await add.getByRole('button', { name: 'Add driver' }).click();

    const card = page.locator('#page-root li', { hasText: 'Pedro Browser' });
    await expect(card).toBeVisible();
    await expect(card).toContainText('09170000000');
    await expect(page.getByText('Pedro Browser was added.')).toBeVisible();

    await card.getByRole('button', { name: 'Edit' }).click();
    const edit = page.getByRole('dialog').filter({ visible: true });
    await edit.getByLabel('Name').fill('Pedro Renamed');
    await edit.getByLabel('Role').selectOption('Crew');
    await edit.getByRole('button', { name: 'Save' }).click();

    const renamed = page.locator('#page-root li', { hasText: 'Pedro Renamed' });
    await expect(renamed).toContainText('Crew');

    if (process.env.DRIVER_SHOTS) {
        await page.screenshot({ path: `${process.env.DRIVER_SHOTS}/my-drivers.png`, fullPage: true });
    }

    await renamed.getByRole('button', { name: 'Remove' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('No drivers yet. Add the first one.')).toBeVisible();
});
