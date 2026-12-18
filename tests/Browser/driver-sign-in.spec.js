/**
 * The driver's sign in on a phone, in two steps (driver/login.blade.php, inline Alpine): tap the name, then type
 * the PIN. The PIN is made with "Generate" on My Drivers, so this also proves a generated PIN signs a driver in.
 */
import { expect, signIn, test } from './support/test.js';

test('a driver taps their name, then types the PIN', async ({ page, browser, baseURL }) => {
    await signIn(page, 'trucker@example.com');
    await page.goto('/my-drivers');

    await page.getByRole('button', { name: 'Add driver' }).first().click();
    const add = page.getByRole('dialog').filter({ visible: true });
    await add.getByLabel('Name').fill('Rosa Reyes');
    await add.getByRole('button', { name: 'Add driver' }).click();

    const card = page.locator('#page-root li', { hasText: 'Rosa Reyes' });
    await expect(card).toBeVisible();

    if (!(await page.locator('[data-driver-url]').count())) {
        await page.getByRole('button', { name: 'Create link' }).click();
    }

    const link = await page.locator('[data-driver-url]').inputValue();

    await card.getByRole('button', { name: 'Give a PIN' }).click();
    const dialog = page.getByRole('dialog').filter({ visible: true });
    await dialog.getByRole('button', { name: 'Generate' }).click();
    const pin = await dialog.getByLabel('PIN (4 to 6 numbers)').inputValue();
    await dialog.getByRole('button', { name: 'Save PIN' }).click();
    await expect(card.getByText('Can sign in')).toBeVisible();

    const phone = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    const driver = await phone.newPage();
    await driver.goto(link);

    // Step 1: only the names. There is no PIN box yet, so nothing to trip over.
    await expect(driver.getByText('Step 1 of 2')).toBeVisible();
    await expect(driver.locator('#pin')).toHaveCount(0);
    await expect(driver.getByRole('button', { name: /Sign in/ })).toHaveCount(0);

    // Tapping the name goes on to step 2 with the PIN box ready.
    await driver.getByRole('button', { name: 'Rosa R.' }).click();
    await expect(driver.getByText('Step 2 of 2')).toBeVisible();
    await expect(driver.locator('#pin')).toBeFocused();
    await expect(driver.getByText('Step 1 of 2')).toBeHidden();

    // A wrong name can be changed.
    await driver.getByRole('button', { name: 'Not you?' }).click();
    await expect(driver.getByText('Step 1 of 2')).toBeVisible();
    await expect(driver.locator('#pin')).toHaveCount(0);

    // A wrong PIN comes back on step 2 with the same name.
    const wrong = (pin[0] === '7' ? '2' : '7') + pin.slice(1);
    await driver.getByRole('button', { name: 'Rosa R.' }).click();
    await driver.fill('#pin', wrong);
    await driver.getByRole('button', { name: 'Sign in' }).click();
    await expect(driver.getByText('That name and PIN do not match')).toBeVisible();
    await expect(driver.getByText('Step 2 of 2')).toBeVisible();
    await expect(driver.locator('span[x-text="name"]')).toHaveText('Rosa R.');

    // The right one signs in.
    await driver.fill('#pin', pin);
    await driver.getByRole('button', { name: 'Sign in' }).click();
    await expect(driver.getByRole('heading', { name: 'Hi, Rosa Reyes' })).toBeVisible();

    await phone.close();

    // Leave the throwaway database as the other specs expect it.
    await card.getByRole('button', { name: 'Remove' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('Rosa Reyes was removed.')).toBeVisible();
});
