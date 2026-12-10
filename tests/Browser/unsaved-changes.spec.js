/**
 * "Discard changes?" (resources/js/ui/unsaved-guard.js): asked only when something was typed.
 */
import { expect, signIn, test } from './support/test.js';

test('closing a drawer or leaving the page asks only when something was typed', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/users');

    const create = page.locator('#create-user');
    const drawer = page.locator('[data-overlay="create-user-drawer"]');
    const name = page.locator('#create-user-first-name');
    const backdrop = drawer.locator('> div').first();
    const cancel = drawer.getByRole('button', { name: 'Cancel' });
    const dialog = page.getByRole('alertdialog', { name: 'Discard changes?' });

    // The page's script has run once the table is drawn.
    await expect(page.locator('#users-table tbody tr button[data-row-action]').first()).toBeVisible();

    // Untouched: closes at once.
    await create.click();
    await cancel.click();
    await expect(backdrop).toHaveAttribute('aria-hidden', 'true');

    // Typed: the first click only asks, inline on the button; the second closes.
    await create.click();
    await name.fill('Acme');
    await cancel.click();
    const armed = drawer.getByRole('button', { name: 'Click again to discard' });
    await expect(armed).toBeVisible();
    await expect(backdrop).toHaveAttribute('aria-hidden', 'false');
    await expect(name).toHaveValue('Acme');
    // Typing again puts the button back.
    await name.fill('Acme Foods');
    await expect(cancel).toBeVisible();

    // The X does the same, and a double click is not two decisions.
    const close = drawer.locator('button').first();
    await close.dblclick();
    await expect(backdrop).toHaveAttribute('aria-hidden', 'false');
    await page.waitForTimeout(500);
    await close.click();
    await expect(backdrop).toHaveAttribute('aria-hidden', 'true');

    // A form on a page, left through the sidebar and with Back.
    await page.locator('#app-sidebar a[data-label="System Configuration"]').click();
    await page.locator('#settings-form input[name="app_name"]').fill('Changed name');
    await page.locator('#app-sidebar a[data-label="Dashboard"]').click();
    await dialog.locator('[data-confirm-no]').click();
    await expect(page).toHaveURL(/settings/);
    await page.goBack();
    await dialog.locator('[data-confirm-no]').click();
    await expect(page).toHaveURL(/settings/);
    await expect(page.locator('#settings-form input[name="app_name"]')).toHaveValue('Changed name');
    await page.locator('#app-sidebar a[data-label="Dashboard"]').click();
    await dialog.locator('[data-confirm-yes]').click();
    await expect(page).toHaveURL(/dashboard/);
});
