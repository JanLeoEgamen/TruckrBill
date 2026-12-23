/**
 * The Profile page (ui/profile-form.js): Save is on only when something changed, a field says what is
 * wrong once it has been left, the password form checks before it sends, and a phone gets the same page
 * stacked with full width buttons. Screenshots of both sizes land in test-results/ for a look.
 */
import { expect, signIn, test } from './support/test.js';

test('profile: details are checked as they are typed, and saved', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/profile');

    const save = page.getByRole('button', { name: 'Save changes' });
    const first = page.locator('#first_name');

    // Nothing changed yet: the button is off and says why.
    await expect(save).toBeDisabled();
    await expect(page.getByText('No changes yet.')).toBeVisible();

    // A name with a digit is told off as soon as the field is left.
    await first.fill('Test3');
    await first.blur();
    await expect(page.getByText('Use letters, spaces, dots, apostrophes and hyphens only.')).toBeVisible();
    await expect(save).toBeEnabled();
    await page.screenshot({ path: 'test-results/profile-desktop-error.png', fullPage: true });

    // Pressing Save with it wrong sends nothing and points at the field.
    await save.click();
    await expect(first).toBeFocused();
    await expect(page).toHaveURL(/\/profile$/);

    // Discard puts the saved name back and the page is quiet again.
    await page.getByRole('button', { name: 'Discard changes' }).click();
    await expect(first).toHaveValue('Test');
    await expect(save).toBeDisabled();

    // A bad email is told off; a good change saves with a toast and the card follows.
    const email = page.locator('#email');

    await email.fill('nobody@');
    await email.blur();
    await expect(page.getByText('Enter a valid email address, like name@example.com.')).toBeVisible();

    await email.fill('test@example.com');
    await first.fill('  Tess   ');
    await save.click();
    await expect(page.getByText('Your profile was updated.')).toBeVisible();
    await expect(page.locator('#first_name')).toHaveValue('Tess');

    // Put it back for the other specs.
    await page.locator('#first_name').fill('Test');
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByText('Your profile was updated.').last()).toBeVisible();
});

test('profile: the password form checks before it sends, and the eye shows what is typed', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/profile');

    const current = page.locator('#update_password_current_password');
    const next = page.locator('#update_password_password');
    const again = page.locator('#update_password_password_confirmation');

    await page.getByRole('button', { name: 'Update password' }).click();
    await expect(page.getByText('Enter your current password.')).toBeVisible();
    await expect(current).toBeFocused();
    await expect(page).toHaveURL(/\/profile$/);

    await current.fill('password');
    await next.fill('password');
    await next.blur();
    await expect(page.getByText('Use at least 8 characters with a letter, a number and a special character.')).toBeVisible();

    await next.fill('Password1!');
    await next.blur();
    await expect(page.getByText('Choose a password you are not using now.')).toHaveCount(0);

    await again.fill('Password1?');
    await again.blur();
    await expect(page.getByText('The two new passwords do not match.')).toBeVisible();

    await again.fill('Password1!');
    await expect(page.getByText('The two new passwords do not match.')).toHaveCount(0);

    await page.locator('section', { hasText: 'Update Password' }).getByRole('button', { name: 'Show password' }).nth(1).click();
    await expect(next).toHaveAttribute('type', 'text');
});

test('profile: a phone gets one column with full width buttons and nothing wider than the screen', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 375, height: 760 }, isMobile: true, hasTouch: true });
    const page = await context.newPage();

    await signIn(page, 'test@example.com');
    await page.goto('/profile');

    const save = page.getByRole('button', { name: 'Save changes' });

    await page.locator('#first_name').fill('Zed');
    await expect(save).toBeEnabled();

    const width = (await save.boundingBox()).width;

    expect(width).toBeGreaterThan(280);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: 'test-results/profile-mobile.png', fullPage: true });
    await context.close();
});
