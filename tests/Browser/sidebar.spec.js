/**
 * The circle in the menu collapses the sidebar to icons and expands it again, and the choice stays.
 */
import { test, expect, signIn, sidebar } from './support/test.js';

test('the circle collapses and expands the sidebar, and the browser remembers', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });
    await signIn(page, 'test@example.com');

    const menu = page.locator('#app-sidebar');
    const name = menu.locator('a[data-label="Roles"] .sidebar-label');
    const width = async () => (await menu.boundingBox()).width;

    await expect(name).toBeVisible();
    const open = await width();

    await page.getByRole('button', { name: 'Collapse menu' }).click();
    await expect(name).toBeHidden();
    await expect.poll(width).toBeLessThan(open / 2);

    // Still collapsed after a soft visit and after a full load.
    await sidebar(page, '/roles');
    await page.reload();
    await expect(name).toBeHidden();

    // A page that is not in the menu keeps the button.
    await page.goto('/profile');
    await page.getByRole('button', { name: 'Expand menu' }).click();
    await expect(name).toBeVisible();
    await expect.poll(width).toBe(open);
});

test('the highlight slides to the next page and leaves nothing behind', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });
    await signIn(page, 'test@example.com');
    await sidebar(page, '/roles');

    // Every pill that appears in the menu is counted: it is gone again within half a second.
    await page.evaluate(() => {
        window.pills = 0;
        new MutationObserver((changes) => changes.forEach((change) => change.addedNodes.forEach((node) => {
            window.pills += node.classList?.contains('nav-slide') ? 1 : 0;
        }))).observe(document.querySelector('#app-sidebar nav'), { childList: true });
    });

    await sidebar(page, '/users');

    await expect.poll(() => page.evaluate(() => window.pills)).toBe(1);
    await expect(page.locator('.nav-slide')).toHaveCount(0);
    await expect(page.locator('#app-sidebar [data-arriving]')).toHaveCount(0);
    await expect(page.locator('#app-sidebar a[aria-current="page"]')).toHaveAttribute('data-label', 'Users');
});
