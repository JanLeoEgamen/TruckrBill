/**
 * The Print / download menu of a row on the Bills list (bills/index.blade.php, ui/work.js): one quiet icon opens
 * a menu, and each choice asks first before a tab or a file is opened.
 */
import { expect, signIn, test } from './support/test.js';

const openMenu = async (page) => {
    await page.getByRole('button', { name: 'Print or download BRW000001' }).click();
};

test('print and download ask first, then open the tab or the file', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/bills');

    // Only the icon is drawn: the menu waits until it is pressed.
    const print = page.getByRole('link', { name: 'Print', exact: true }).first();
    await expect(print).toBeHidden();

    // Print: Cancel opens nothing.
    await openMenu(page);
    await print.click();
    const dialog = page.getByRole('alertdialog');
    await expect(dialog).toBeVisible();
    await expect(dialog).toContainText('Print this bill?');
    await expect(dialog).toContainText('BRW000001');
    let opened = false;
    page.context().on('page', () => { opened = true; });
    await dialog.getByRole('button', { name: 'Cancel' }).first().click();
    await expect(dialog).toBeHidden();
    expect(opened).toBe(false);

    // Yes opens the statement in a new tab.
    await openMenu(page);
    await print.click();
    const [tab] = await Promise.all([
        page.context().waitForEvent('page'),
        dialog.getByRole('button', { name: 'Print', exact: true }).click(),
    ]);
    expect(tab.url()).toContain('/print');
    await tab.close();

    // Download PDF: Yes saves the file, and the list stays where it is.
    await openMenu(page);
    await page.getByRole('link', { name: 'Download PDF' }).first().click();
    await expect(dialog).toContainText('Download this bill?');
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        dialog.getByRole('button', { name: 'Download', exact: true }).click(),
    ]);
    expect(download.suggestedFilename()).toMatch(/\.pdf$/);
    await expect(page).toHaveURL(/\/bills$/);
});
