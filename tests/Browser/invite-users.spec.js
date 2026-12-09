/**
 * Users page, Invite modal: the rows are built by users.js and sent as JSON, so only a browser shows it.
 */
import { expect, signIn, test } from './support/test.js';

test('invite two people with their own roles, then resend and cancel', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/users');
    // The page's script has started once the table is filled.
    await expect(page.getByRole('cell', { name: 'customer@example.com' })).toBeVisible();
    await page.click('#invite-users');

    const rows = page.locator('#invite-rows > div');
    const email = (n) => rows.nth(n).locator('[data-field="email"]');

    await expect(rows).toHaveCount(1);
    await expect(rows.first().locator('[data-remove-row]')).toBeHidden();
    await expect(email(0)).toBeFocused();

    // Enter and the button both add a row; a row can be taken out again.
    await email(0).fill('first@example.com');
    await email(0).press('Enter');
    await page.click('#add-invite-row');
    await expect(rows).toHaveCount(3);
    await rows.nth(2).locator('[data-remove-row]').click();
    await email(1).fill('second@example.com');
    await rows.nth(1).locator('select').selectOption({ label: 'Auditor' });

    await page.click('#invite-users-submit');
    await expect(page.getByText('2 invites sent.')).toBeVisible();
    // A closed modal is only transparent: its dialog says it is hidden.
    await expect(page.locator('[role="dialog"]:has(#invite-users-form)')).toHaveAttribute('aria-hidden', 'true');

    await page.click('#invite-users');
    const pending = page.locator('#pending-invites-list li');
    await expect(pending).toHaveCount(2);
    await expect(rows).toHaveCount(1);
    await expect(pending.filter({ hasText: 'second@example.com' })).toContainText('Auditor');

    await pending.filter({ hasText: 'first@example.com' }).getByRole('button', { name: 'Resend' }).click();
    await expect(page.getByText('Invite sent again to first@example.com.')).toBeVisible();

    const second = pending.filter({ hasText: 'second@example.com' });
    await second.getByRole('button', { name: 'Cancel invite' }).click();
    await second.getByRole('button', { name: 'Confirm cancel' }).click();
    await expect(pending).toHaveCount(1);

    // A refusal stays in the modal.
    await email(0).fill('test@example.com');
    await page.click('#invite-users-submit');
    await expect(page.locator('#invite-users-errors')).toContainText('already registered');
});
