/**
 * The filter chips and search box of a work list update the list in place (ui/soft-nav.js, ui/work.js).
 */
import { expect, signIn, test } from './support/test.js';

test('the trips list searches while you type and keeps the cursor', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/trips');
    await page.evaluate(() => { window.stayed = true; });

    // A status with no trips has no tab, so choose one before searching for nothing.
    const tabs = page.locator('[data-chip-row]');
    await tabs.getByRole('link', { name: /Pending/ }).click();
    await expect(page).toHaveURL(/status=pending/);

    const search = page.getByPlaceholder('plate number or trucker');
    const entries = await page.evaluate(() => history.length);

    await search.pressSequentially('abc');
    await expect(page).toHaveURL(/search=abc/);
    await expect(page.getByRole('link', { name: 'Clear all' })).toBeVisible();

    // The box is a new element after the answer, with the cursor still at the end of it.
    await expect(search).toBeFocused();
    await search.pressSequentially('d');
    await expect(page).toHaveURL(/search=abcd/);
    await expect(search).toHaveValue('abcd');

    // No reload, and typing added nothing to the history.
    expect(await page.evaluate(() => window.stayed)).toBe(true);
    expect(await page.evaluate(() => history.length)).toBe(entries);

    await tabs.getByRole('link', { name: /^All/ }).click();
    await expect(page).not.toHaveURL(/status=/);
    await expect(page.locator('#page-root')).toHaveAttribute('data-quiet', '');
    await expect(search).toHaveValue('abcd');
});
