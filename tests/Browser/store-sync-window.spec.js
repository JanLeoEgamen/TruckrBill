/**
 * Stores → Sync: the window is a recipe (which stores, what to do with each field, optionally some codes). Opening it
 * reads nothing; the choices are pills, not dropdowns; "Set all" and a skipped row follow the pills; changing a choice
 * keeps Confirm off until Check has run again. The customer database is not set up in the test run, so Check answers
 * with its refusal: that is enough to see the window react.
 */
import { expect, signIn, sidebar, test } from './support/test.js';

test('the sync window is a recipe with pills, and Confirm waits for Check', async ({ page }) => {
    const requests = [];
    page.on('request', (request) => { if (request.url().includes('/stores/sync')) { requests.push(request.url()); } });

    await signIn(page, 'test@example.com');
    await sidebar(page, '/stores');
    await page.locator('#sync-stores').click();

    const form = page.locator('#sync-stores-form');
    await expect(form).toBeVisible();

    // Opening does not read the customer list.
    expect(requests).toEqual([]);
    await expect(page.locator('#sync-stores-submit')).toBeDisabled();
    await expect(page.locator('#sync-stores-summary')).toContainText('Press Check');

    // Every choice is on screen: three cards, and three pills on each of the eight fields.
    await expect(form.locator('input[name="scope"]')).toHaveCount(3);
    await expect(form.locator('input[data-sync-mode]')).toHaveCount(24);
    await expect(form.locator('input[name="modes[city]"][value="update"]')).toBeChecked();
    await expect(form.locator('select')).toHaveCount(0);

    // A pill of one field dims its row; "Set all" moves every field.
    await form.locator('label:has(input[name="modes[city]"][value="skip"])').click();
    await expect(form.locator('[data-sync-row]').filter({ hasText: 'City' })).toHaveAttribute('data-mode', 'skip');
    await form.locator('[data-sync-all="fill"]').click();
    await expect(form.locator('input[data-sync-mode][value="fill"]:checked')).toHaveCount(8);
    await expect(form.locator('[data-sync-row][data-mode="fill"]')).toHaveCount(8);

    // Check reads the list (here: refused, nothing is set up), and a changed choice asks for it again.
    await page.locator('#sync-stores-check').click();
    await expect(page.locator('#sync-stores-errors')).toBeVisible();
    expect(requests.length).toBe(1);
    await form.locator('label:has(input[name="scope"][value="existing"])').click();
    await expect(page.locator('#sync-stores-summary')).toContainText('You changed what to sync');
    await expect(page.locator('#sync-stores-submit')).toBeDisabled();

    // The buttons are not pushed out of the window by the recipe.
    await expect(page.locator('#sync-stores-check')).toBeInViewport();
});
