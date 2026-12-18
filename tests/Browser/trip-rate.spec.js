/**
 * "Set rate" on the trip page and "Save rate" on a returned bill ask first, naming the amount typed
 * (data-confirm-amount, resources/js/ui/work.js).
 */
import { expect, fixtures, signIn, test } from './support/test.js';

test('setting a trip rate asks first and refuses a slipped key', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().trip}`);

    const field = page.getByLabel('Trip rate (₱)');
    const set = page.getByRole('button', { name: 'Set rate' });
    const question = page.getByRole('alertdialog');
    const before = await field.inputValue();

    // Over the limit: the browser stops it, so nothing is asked.
    await field.fill('3600000');
    await set.click();
    await expect(question).toBeHidden();
    expect(await field.evaluate((input) => input.validity.rangeOverflow)).toBe(true);

    await field.fill('3650');
    await set.click();
    await expect(question).toContainText('to ₱3,650.00.');
    await question.locator('[data-confirm-no]').click();
    await expect(field).toHaveValue('3650');

    // Asked again with what is in the box now, then saved.
    await field.fill('3700');
    await set.click();
    await expect(question).toContainText('₱3,700.00');
    await question.getByRole('button', { name: 'Set rate' }).click();
    await expect(page.getByText('Rate saved.')).toBeVisible();
    expect(await field.inputValue()).not.toBe(before);
});

test('fixing a rate on a returned bill asks first', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto(`/bills/${fixtures().returnedBill}`);

    const field = page.getByRole('spinbutton', { name: 'Rate', exact: true });
    const save = page.getByRole('button', { name: 'Save rate' });
    const question = page.getByRole('alertdialog');

    await field.fill('3600');
    await save.click();
    await expect(question).toContainText('from ₱3,850.00 to ₱3,600.00');
    await question.locator('[data-confirm-no]').click();
    await expect(question).toBeHidden();

    await save.click();
    await question.getByRole('button', { name: 'Save rate' }).click();
    await expect(page.getByText('Rate changed.').first()).toBeVisible();
    await expect(field).toHaveValue(/^3600/);
});
