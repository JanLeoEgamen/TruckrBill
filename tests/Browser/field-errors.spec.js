/**
 * A field that fails validation shakes and turns red (ui/field-errors.js): errors printed by the
 * server, the browser's own, and the ones an AJAX save answers with.
 */
import { expect, signIn, test } from './support/test.js';

test('a refused sign in shakes the field that has the message', async ({ page }) => {
    await page.goto('/login');
    await page.fill('input[name="email"]', 'test@example.com');
    await page.fill('input[name="password"]', 'not-the-password');
    await page.locator('form button[type="submit"]').click();

    const email = page.locator('input[name="email"]');

    await expect(email).toHaveAttribute('data-invalid', '');
    await email.fill('someone@example.com');
    await expect(email).not.toHaveAttribute('data-invalid');
});

test('users: required fields, a server refusal and an invite shake their fields', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/users');
    await expect(page.getByRole('cell', { name: 'customer@example.com' })).toBeVisible();

    // The browser's own validation.
    await page.click('#create-user');
    await page.click('#create-user-submit');
    await expect(page.locator('#create-user-first-name')).toHaveAttribute('data-invalid', '');
    await expect(page.locator('#create-user-first-name')).toHaveClass(/field-shake/);

    // The server's: nobody changes their own roles. The picker shakes, the other fields do not.
    await page.reload();
    await page.locator('tr', { hasText: 'test@example.com' }).locator('[data-row-action="edit"]').click();

    const roles = page.locator('#edit-user-roles');

    await roles.click();
    await page.locator('#edit-user-form label', { hasText: 'Auditor' }).locator('input').check();
    await page.locator('#edit-user-form').getByRole('button', { name: 'OK' }).click();
    await page.click('#edit-user-submit');
    await page.click('#save-modal-button');

    await expect(page.locator('#edit-user-errors')).toContainText('You cannot change your own roles');
    await expect(roles).toHaveAttribute('data-invalid', '');
    await expect(roles).toHaveClass(/field-shake/);
    await expect(page.locator('#edit-user-form [data-invalid]')).toHaveCount(1);

    // An invite refused without a field name still points at the address.
    await page.reload();
    await expect(page.getByRole('cell', { name: 'customer@example.com' })).toBeVisible();
    await page.click('#invite-users');

    const invite = page.locator('#invite-rows [data-field="email"]');

    await invite.fill('test@example.com');
    await page.click('#invite-users-submit');
    await expect(invite).toHaveAttribute('data-invalid', '');
});
