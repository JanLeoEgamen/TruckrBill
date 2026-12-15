/**
 * The Table / Card switch of a list (ui/table-toolbar.js and the `.dt-cards` rules of app.css).
 */
import { expect, signIn, test } from './support/test.js';

test('a list switches between table and cards, and remembers it per list', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/users');

    const table = page.locator('.dt-container table.dataTable');
    const card = page.locator('[data-view-mode="card"]');
    const rows = page.locator('[data-view-mode="table"]');

    await expect(table.locator('tbody td[data-label="Name"]').first()).toBeVisible();
    await expect(table).not.toHaveClass(/dt-cards/);

    await card.click();
    await expect(card).toHaveAttribute('aria-pressed', 'true');
    await expect(table).toHaveClass(/dt-cards/);

    // The row buttons are still there, at the foot of the card.
    await expect(table.locator('tbody td[data-cell="actions"] [data-row-action]').first()).toBeVisible();

    // Another list keeps its own choice...
    await page.goto('/roles');
    await expect(rows).toHaveAttribute('aria-pressed', 'true');
    await expect(table).not.toHaveClass(/dt-cards/);

    // ...and this one is still on cards.
    await page.goto('/users');
    await expect(table).toHaveClass(/dt-cards/);

    await rows.click();
    await expect(table).not.toHaveClass(/dt-cards/);
});

test('a phone shows cards without the switch, and widening brings the table back', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.setViewportSize({ width: 390, height: 800 });
    await page.goto('/users');

    const table = page.locator('.dt-container table.dataTable');

    await expect(table).toHaveClass(/dt-cards/);
    await expect(page.locator('[data-view-mode="card"]')).toBeHidden();

    await page.setViewportSize({ width: 1280, height: 800 });
    await expect(table).not.toHaveClass(/dt-cards/);
});
