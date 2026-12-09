/**
 * A short table keeps a minimum height (ui/table-toolbar.js).
 */
import { expect, signIn, test } from './support/test.js';

test('an empty table is five rows tall, whatever the page size', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/users');

    const table = page.locator('.dt-container table.dataTable');
    const space = () => table.evaluate((node) => parseFloat(node.style.marginBottom) || 0);

    await expect(table.locator('tbody td.dt-empty')).toHaveCount(0);
    await page.fill('[data-table-search]', 'nobody-has-this-name');
    await expect(table.locator('tbody td.dt-empty')).toHaveCount(1);

    // Five rows of 40 to 75px each (plus the header), whether they are rows or reserved space.
    const height = async () => (await table.boundingBox()).height + await space();

    await expect.poll(height).toBeGreaterThan(250);
    expect(await height()).toBeLessThan(450);

    const five = await height();
    await page.locator('.dt-length select').selectOption('25', { force: true });
    await expect.poll(height).toBe(five);
});
