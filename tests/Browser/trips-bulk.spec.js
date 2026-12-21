/**
 * Trips -> tick Pending trips and confirm them together (resources/js/pages/trips.js).
 */
import { expect, signIn, sidebar, test } from './support/test.js';

test('ticked trips are confirmed together', async ({ page }) => {
    await signIn(page, 'test@example.com');
    // Reached by a soft visit, so the page module has to start without a reload.
    await sidebar(page, '/trips');
    // Only this spec's few trips (the module starts again on the filtered list).
    await page.getByPlaceholder('plate number or trucker').pressSequentially('BRW 1000');
    await expect(page).toHaveURL(/search=BRW/);
    await page.getByRole('navigation', { name: 'Trip status' }).getByRole('link', { name: /^Pending/ }).click();
    await expect(page).toHaveURL(/status=pending/);

    // Another spec may have confirmed one of the trips already: count what is left.
    const picks = page.getByRole('checkbox', { name: /^Choose BRW 1000/ });
    const all = page.getByRole('checkbox', { name: /^Select all/ });
    const send = page.getByRole('button', { name: /^Confirm selected/ });

    // No boxes and no bar until Select is pressed (hidden boxes have no role, so count the markup).
    const boxes = page.locator('[data-pick]');
    const pending = await boxes.count();
    const select = page.getByRole('button', { name: 'Select', exact: true });
    const single = page.locator('form[action$="/confirm"] button[type="submit"]:not([data-pick-send])').first();

    expect(pending).toBeGreaterThanOrEqual(2);
    await expect(send).toBeHidden();
    await expect(picks).toHaveCount(0);

    await select.click();
    await expect(send).toBeDisabled();
    await expect(single).toBeHidden();

    // Pressing a card ticks it instead of opening the trip.
    await page.locator('li:has([data-pick])').first().getByRole('link').click();
    await expect(page).toHaveURL(/status=pending/);
    await expect(picks.first()).toBeChecked();
    await expect(send).toHaveText('Confirm selected (1)');

    // Cancel puts the list back and forgets the ticks.
    await page.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(send).toBeHidden();
    await expect(single).toBeVisible();
    await select.click();
    await expect(send).toHaveText('Confirm selected (0)');

    await all.check();
    await expect(send).toHaveText(`Confirm selected (${pending})`);

    await send.click();
    await expect(page.getByText(/1 of them has no rate yet\./)).toBeVisible();
    await page.getByRole('button', { name: 'Confirm trips' }).last().click();

    await expect(page.getByText(`${pending} trips confirmed.`)).toBeVisible();
    await expect(boxes).toHaveCount(0);
});

test('Select all reaches the trips on other pages', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/trips?search=PGE');
    await expect(page.locator('[data-pick]')).toHaveCount(20);

    const send = page.getByRole('button', { name: /^Confirm selected/ });

    await page.getByRole('button', { name: 'Select', exact: true }).click();
    await page.getByRole('checkbox', { name: /^Select all \(22\)/ }).check();
    await expect(send).toHaveText('Confirm selected (22)');

    await send.click();
    await expect(page.getByText(/2 of them are on other pages\./)).toBeVisible();
    await page.getByRole('button', { name: 'Confirm trips' }).last().click();

    await expect(page.getByText('22 trips confirmed.')).toBeVisible();
    await expect(page.locator('[data-pick]')).toHaveCount(0);
});
