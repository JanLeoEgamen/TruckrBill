import { expect, signIn, test } from './support/test.js';

test('RFP numbers for many bills are pasted as a column and saved together', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/bills');
    // Reached by a soft visit, so the page module has to start without a reload.
    await page.getByRole('link', { name: /^RFP numbers/ }).click();

    const first = page.getByLabel('RFP number of BRW000001');
    const second = page.getByLabel('RFP number of BRW000002');
    const save = page.getByRole('button', { name: 'Save RFP numbers' });

    // Nothing typed: no question, nothing sent.
    await save.click();
    await expect(page.getByText('Type at least one RFP number.')).toBeVisible();

    // One first number, and the rest count up from it.
    await page.getByLabel('First RFP number').fill('RFPJV-20261126-009');
    await page.getByRole('button', { name: 'Fill in sequence' }).click();
    await expect(first).toHaveValue('RFPJV-20261126-009');
    await expect(second).toHaveValue('RFPJV-20261126-010');

    // A column as a spreadsheet copies it.
    await first.evaluate((box) => {
        const data = new DataTransfer();
        data.setData('text/plain', '70001\r\n70002\r\n');
        box.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
    });
    await expect(first).toHaveValue('70001');
    await expect(second).toHaveValue('70002');
    await expect(page.locator('[data-rfp-count]')).toHaveText('2');

    // A search hides rows without losing what was typed in them.
    await page.getByLabel('Search bills').fill('BRW000002');
    await expect(first).toBeHidden();
    await page.getByLabel('Search bills').fill('');
    await expect(first).toHaveValue('70001');

    await save.click();
    await expect(page.getByText('2 bills get their RFP number. 2 of them move to For release.')).toBeVisible();
    await page.getByRole('button', { name: 'Save', exact: true }).click();

    await expect(page.getByText('2 RFP numbers saved.')).toBeVisible();
    await expect(page.getByText('Every bill that needs an RFP number has one.')).toBeVisible();
});
