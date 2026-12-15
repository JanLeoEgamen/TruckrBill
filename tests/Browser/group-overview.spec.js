/**
 * A sidebar group's title leads to its overview page (cards for the pages of the group); only the chevron
 * folds the group.
 */
import { expect, signIn, test } from './support/test.js';

test('the title opens the overview as a soft visit and a card opens its page', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });
    await signIn(page, 'test@example.com');
    await page.evaluate(() => { window.sameDocument = true; });

    await page.locator('#app-sidebar .nav-group-link[data-label="Operations"]').click();
    await page.waitForURL('**/overview/operations');

    await expect(page.locator('[data-overview-card]')).toHaveCount(5);
    // The title is the page you are on; the group stays open.
    await expect(page.locator('#app-sidebar .nav-group-link[aria-current="page"]')).toHaveCount(1);
    await expect(page.locator('#app-sidebar [data-nav-group="operations"]')).not.toHaveAttribute('data-closed');

    await page.locator('[data-overview-card][href$="/trips"]').click();
    await page.waitForURL((url) => url.pathname === '/trips');

    // The overview is no longer the current page, the trips link is.
    await expect(page.locator('#app-sidebar .nav-group-link[aria-current="page"]')).toHaveCount(0);
    await expect(page.locator('#app-sidebar a.sidebar-link[aria-current="page"]')).toHaveAttribute('data-label', 'Trips');
    expect(await page.evaluate(() => window.sameDocument)).toBe(true);
});

test('the chevron folds the group without leaving the page, and the title still leads to the overview', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });
    await signIn(page, 'test@example.com');

    const group = page.locator('#app-sidebar [data-nav-group="access"]');
    const fold = group.locator('.nav-group-fold');
    const url = page.url();

    await fold.click();
    await expect(group).toHaveAttribute('data-closed', '');
    await expect(fold).toHaveAttribute('aria-expanded', 'false');
    expect(page.url()).toBe(url);

    await fold.click();
    await expect(group).not.toHaveAttribute('data-closed');

    // Folded, its title opens the overview and the group opens with it.
    await fold.click();
    await group.locator('.nav-group-link').click();
    await page.waitForURL('**/overview/access');
    await expect(group).not.toHaveAttribute('data-closed');
});

test('collapsed to icons, a group icon is a link to its overview', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });
    await signIn(page, 'test@example.com');

    await page.getByRole('button', { name: 'Collapse menu' }).click();
    await expect(page.locator('#app-sidebar [data-nav-group="master-data"] .nav-group-fold')).toBeHidden();

    await page.locator('#app-sidebar [data-nav-group="master-data"] .nav-group-link').click();
    await page.waitForURL('**/overview/master-data');
    await expect(page.locator('[data-overview-card]')).toHaveCount(10);
});

test('on a phone the bar has no group titles and the overview does not light a wrong page', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 800 });
    await signIn(page, 'test@example.com');
    await page.goto('/overview/operations');

    await expect(page.locator('#app-sidebar .nav-group-title').first()).toBeHidden();
    await expect(page.locator('[data-overview-card]')).toHaveCount(5);
    // No page of the bar is marked as the current one.
    await expect(page.locator('#app-sidebar a.sidebar-link[aria-current="page"]')).toHaveCount(0);
});
