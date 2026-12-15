/**
 * Quick links (components/ui/quick-links): the list comes from the sidebar, so only a browser shows it.
 */
import { expect, signIn, test } from './support/test.js';

test('typing a page name and pressing Enter opens it', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.fill('#desktop-quick-links', 'audit');

    const list = page.locator('[data-quick-links]:visible a [data-label]');
    await expect(list).toHaveText(['Audit Trail']);

    await page.press('#desktop-quick-links', 'Enter');
    await page.waitForURL('**/audit-logs');
});

test('on a phone the search is an icon in the top bar that opens over it', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 800 });
    await signIn(page, 'test@example.com');

    // Closed: no text box on the page, just the icon.
    await expect(page.locator('#phone-quick-links')).toBeHidden();
    await page.click('[data-quick-links-open]');
    await expect(page.locator('#phone-quick-links')).toBeFocused();

    await page.fill('#phone-quick-links', 'audit');
    await expect(page.locator('[data-quick-links]:visible a [data-label]')).toHaveText(['Audit Trail']);

    await page.press('#phone-quick-links', 'Enter');
    await page.waitForURL('**/audit-logs');
    await expect(page.locator('#phone-quick-links')).toBeHidden();

    // Escape closes it without going anywhere.
    await page.click('[data-quick-links-open]');
    await page.keyboard.press('Escape');
    await expect(page.locator('#phone-quick-links')).toBeHidden();
});

test('the list holds only the pages the person may open', async ({ page }) => {
    await signIn(page, 'manager@example.com');
    await page.fill('#desktop-quick-links', 's');

    await expect(page.locator('[data-quick-links]:visible a [data-label]')).toHaveText(['Dashboard', 'Roles', 'Users']);
});
