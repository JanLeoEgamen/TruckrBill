/**
 * Add trip: the Stores boxes suggest stores from the server while typed in (trip-create.js). Only a
 * browser shows the list opening, the keys and the click, and that a hand typed code is still kept.
 */
import { expect, signIn, test } from './support/test.js';

test('a store box suggests stores and a typed code is still taken', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/trips/new');

    const root = page.locator('#trip-stores[data-ready="true"]');
    const boxes = root.locator('[data-field="store"]');
    const options = root.getByRole('option');
    const hidden = root.locator('input[name="store_codes"]');

    // Focus opens the list (the first stores by name).
    await boxes.first().click();
    await expect(options.first()).toBeVisible();

    // Typing narrows it by name; the arrow keys and Enter pick, and the code lands in the box.
    await boxes.first().fill('browser st');
    await expect(options).toHaveCount(1);
    await expect(options.first()).toContainText('BRW1');
    await boxes.first().press('ArrowDown');
    await boxes.first().press('Enter');
    await expect(boxes.first()).toHaveValue('BRW1');
    await expect(hidden).toHaveValue('BRW1');
    await expect(boxes).toHaveCount(1);
    await expect(options).toHaveCount(0);

    // Enter with nothing highlighted still starts the next box, as before.
    await boxes.first().press('Enter');
    await expect(boxes).toHaveCount(2);

    // A store already in another box is not offered again; a click picks.
    await boxes.nth(1).fill('browser');
    await expect(root.getByText('No store matches')).toBeVisible();
    await boxes.nth(1).fill('other depot');
    await options.first().click();
    await expect(boxes.nth(1)).toHaveValue('OTH1');
    await expect(hidden).toHaveValue('BRW1\nOTH1');

    // The picked store's name stays under its box.
    await expect(root.locator('[data-store-name]').first()).toContainText('Browser St');

    // A code that is in no list is kept, and Escape puts the list away.
    await boxes.nth(1).fill('99999999');
    await expect(root.getByText('No store matches')).toBeVisible();
    await boxes.nth(1).press('Escape');
    await expect(root.getByText('No store matches')).toBeHidden();
    await expect(hidden).toHaveValue('BRW1\n99999999');
});
