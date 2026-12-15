/**
 * Waiting stops -> Select, tick several and put them on one trip (resources/js/pages/waiting-stops.js).
 */
import { expect, signIn, sidebar, test } from './support/test.js';

test('ticked waiting stops are put on one trip together', async ({ page }) => {
    await signIn(page, 'test@example.com');
    // Reached by soft visits, so the page module has to start without a reload.
    await sidebar(page, '/trips');
    await page.getByRole('link', { name: 'Waiting stops' }).first().click();
    await expect(page).toHaveURL(/trips\/unassigned/);

    const boxes = page.locator('[data-pick]');
    const first = page.getByRole('checkbox', { name: 'Choose First Waiting Store' });
    const other = page.getByRole('checkbox', { name: 'Choose Other Depot Store' });
    const all = page.getByRole('checkbox', { name: /^Select all/ });
    const send = page.getByRole('button', { name: /^Assign selected/ });
    const select = page.getByRole('button', { name: 'Select', exact: true });
    const single = page.getByRole('button', { name: 'Assign', exact: true });

    // No boxes and no bar until Select is pressed.
    await expect(boxes).toHaveCount(3);
    await expect(send).toBeHidden();
    await expect(first).toBeHidden();

    await select.click();
    await expect(send).toBeDisabled();
    await expect(single).toHaveCount(0);
    // Two depots: "Select all" waits to know which.
    await expect(all).toBeDisabled();

    // Pressing a row ticks it, and the other depot's row can no longer be.
    await page.getByText('First Waiting Store').click();
    await expect(first).toBeChecked();
    await expect(other).toBeDisabled();
    await expect(send).toHaveText('Assign selected (1)');

    // Cancel puts the list back and forgets the ticks.
    await page.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(send).toBeHidden();
    await expect(single).toHaveCount(3);
    await select.click();
    await expect(send).toHaveText('Assign selected (0)');

    await first.check();
    await all.check();
    await expect(send).toHaveText('Assign selected (2)');

    await send.click();
    await expect(page.getByText(/2 stops go on BLK 3000/)).toBeVisible();
    await page.getByRole('button', { name: 'Assign stops' }).last().click();

    await expect(page.getByText('2 stops put on the trip.')).toBeVisible();
    await expect(boxes).toHaveCount(1);
});
