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

test('the list holds only the pages the person may open', async ({ page }) => {
    await signIn(page, 'manager@example.com');
    await page.fill('#desktop-quick-links', 's');

    await expect(page.locator('[data-quick-links]:visible a [data-label]')).toHaveText(['Dashboard', 'Roles', 'Users']);
});
