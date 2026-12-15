/**
 * Master Data -> Import (rates, salary matrix, trucks): download the current list, check the file, confirm.
 * The page module and the wizard only run in a browser; the other lists are reached by their tab, so the
 * module starts again.
 */
import { expect, signIn, test } from './support/test.js';

test('downloaded lists are checked and imported', async ({ page }, testInfo) => {
    await signIn(page, 'test@example.com');
    await page.goto('/rates');

    const modal = page.locator('[data-overlay="import-records-modal"] [role="dialog"]');
    const submit = page.locator('#import-records-submit');
    const toast = page.locator('#truckrbill-toast-host [role="status"]');

    const downloadCurrent = async (records, listed = 'Cavite') => {
        // The table fills once the page module has started.
        await expect(page.locator('#masterlist-table tbody tr').first()).toContainText(listed);
        await page.locator('#import-records').click();
        await expect(modal).toHaveAttribute('aria-hidden', 'false');

        const [download] = await Promise.all([
            page.waitForEvent('download'),
            modal.getByRole('link', { name: `Download current ${records}` }).click(),
        ]);
        const file = testInfo.outputPath(download.suggestedFilename());
        await download.saveAs(file);
        await page.locator('#import-records-next').click();

        return file;
    };

    const rates = await downloadCurrent('rates');

    // Without a file, or with one that is not a workbook, it says so and stays.
    await submit.click();
    await expect(page.locator('#import-records-errors')).toContainText('Choose the Excel file');
    await page.locator('#import-records-file').setInputFiles({ name: 'rates.xlsx', mimeType: 'application/octet-stream', buffer: Buffer.from('not a workbook') });
    await submit.click();
    await expect(page.locator('#import-records-errors')).toContainText('not an Excel');

    const checkAndConfirm = async (file, unchanged) => {
        await page.locator('#import-records-file').setInputFiles(file);
        await submit.click();
        await expect(page.locator('#import-records-summary')).toContainText('Nothing to import.');
        await expect(submit).toHaveText('Confirm import');
        await submit.click();
        await expect(toast.filter({ hasText: unchanged })).toBeVisible();
        await expect(modal).toHaveAttribute('aria-hidden', 'true');
    };

    await checkAndConfirm(rates, '1 rate unchanged');

    await page.locator('[data-tabs="master-data"] a[href$="/salary-rates"]').click();
    await page.waitForURL((url) => url.pathname === '/salary-rates');
    await checkAndConfirm(await downloadCurrent('salary rates'), '1 salary rate unchanged');

    await page.locator('[data-tabs="master-data"] a[href$="/trucks"]').click();
    await page.waitForURL((url) => url.pathname === '/trucks');
    await checkAndConfirm(await downloadCurrent('trucks', 'Browser Trucking'), 'trucks unchanged');
});
