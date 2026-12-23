/**
 * Stop files by sale type (System Configuration → Stop files, resources/js/pages/trip.js): a Consignment store asks for
 * two Delivery receipts and one Photo. The window has a card per kind with its own add button, and the store can only be
 * marked Served once every kind is full.
 */
import { expect, fixtures, signIn, test } from './support/test.js';

test('a served store needs each kind of file in full, and each file is added as a kind', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().typedTrip}`);
    await page.waitForLoadState('networkidle');

    await page.getByText('Store received it').click();

    const dialog = page.locator('[data-serve-dialog]');
    const file = (name) => ({ name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF\n' + name) });
    const card = (name) => dialog.locator('[data-serve-slots] section', { hasText: name });
    const yes = dialog.getByRole('button', { name: 'Yes, served' });

    // One card per kind, each with its own count and add button: there is no kind to pick and no shared box.
    await expect(dialog).toBeVisible();
    await expect(card('Delivery receipt')).toContainText('0 of 2');
    await expect(card('Photo of the goods')).toContainText('0 of 1');
    await expect(dialog.locator('[data-serve-drop]')).toBeHidden();
    await expect(yes).toBeDisabled();

    await card('Delivery receipt').locator('input[type="file"]').setInputFiles([file('receipt-1.pdf'), file('receipt-2.pdf')]);
    await expect(card('Delivery receipt')).toContainText('2 of 2');
    await expect(card('Delivery receipt').getByText('receipt-2.pdf')).toBeVisible();
    // A full kind has no add button left, and one file is still missing.
    await expect(card('Delivery receipt').locator('input[type="file"]')).toHaveCount(0);
    await expect(yes).toBeDisabled();

    await card('Photo of the goods').locator('input[type="file"]').setInputFiles([file('goods.pdf')]);
    await expect(card('Photo of the goods')).toContainText('1 of 1');
    await expect(yes).toBeEnabled();
    await yes.click();
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('radio', { name: /Served/ })).toBeChecked();

    // It was the only store, so the last answer asks to close the trip; one Yes and it is closed, with no Close trip press.
    await page.getByRole('alertdialog').getByRole('button', { name: 'Close trip' }).click();
    await expect(page.getByText('Every store is answered, so the trip is closed.')).toBeVisible();
    await expect(page.locator('[data-close-trip]')).toHaveCount(0);
});

test('a cancelled store takes any file, not the named ones', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().cancelTrip}`);
    await page.waitForLoadState('networkidle');

    await page.getByText('Nothing delivered').click();

    const dialog = page.locator('[data-serve-dialog]');

    // No card per kind: the shared box takes whatever file there is, and the note says why.
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('[data-serve-slots] section')).toHaveCount(0);
    await expect(dialog.locator('[data-serve-drop]')).toBeVisible();
    await dialog.locator('[data-serve-note]').fill('Shop closed for the day');
    await dialog.locator('[data-serve-drop] input[type="file"]').setInputFiles([{ name: 'closed-shop.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF\n') }]);
    await dialog.getByRole('button', { name: 'Yes, cancelled' }).click();

    // Its note and file are in, and it is the only store: the question to close comes up, and Yes closes it.
    await page.getByRole('alertdialog').getByRole('button', { name: 'Close trip' }).click();
    await expect(page.getByText('Every store is answered, so the trip is closed.')).toBeVisible();
    await expect(page.locator('[data-close-trip]')).toHaveCount(0);
});
