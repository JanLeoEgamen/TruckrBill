/**
 * Give a PIN on My Drivers: "Generate" fills the field with a random 6 digit PIN that the server would never
 * refuse as too easy, and the driver can then sign in with it. (pages/my-drivers.js)
 */
import { expect, signIn, test } from './support/test.js';

test.use({ viewport: { width: 390, height: 760 } });

// The same easy PINs as DriverPass::weak.
const weak = (pin) => /^(\d)\1+$/.test(pin) || '0123456789'.includes(pin) || '9876543210'.includes(pin) || /^(\d{2,3})\1$/.test(pin) || /^(\d{2})\1\1$/.test(pin);

test('Generate fills in a random PIN that is saved as it is', async ({ page }) => {
    await signIn(page, 'trucker@example.com');
    await page.goto('/my-drivers');

    await page.getByRole('button', { name: 'Add driver' }).first().click();
    const add = page.getByRole('dialog').filter({ visible: true });
    await add.getByLabel('Name').fill('Gina Generated');
    await add.getByRole('button', { name: 'Add driver' }).click();

    const card = page.locator('#page-root li', { hasText: 'Gina Generated' });
    await expect(card).toBeVisible();

    await card.getByRole('button', { name: 'Give a PIN' }).click();
    const dialog = page.getByRole('dialog').filter({ visible: true });
    const field = dialog.getByLabel('PIN (6 numbers)');

    // Every press makes six digits, never an easy one, and not always the same one.
    const seen = new Set();

    for (let i = 0; i < 25; i++) {
        await dialog.getByRole('button', { name: 'Generate' }).click();
        const pin = await field.inputValue();

        expect(pin).toMatch(/^\d{6}$/);
        expect(weak(pin), pin + ' is too easy').toBe(false);
        seen.add(pin);
    }

    expect(seen.size).toBeGreaterThan(10);

    // The server takes what was generated.
    await dialog.getByRole('button', { name: 'Save PIN' }).click();
    await expect(card.getByText('Can sign in')).toBeVisible();

    // Leave the throwaway database as the other specs expect it.
    await card.getByRole('button', { name: 'Remove' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('No drivers yet. Add the first one.')).toBeVisible();
});
