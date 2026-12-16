/**
 * The driver's signature (resources/js/pages/trip.js): drawn in a pad that fills the screen, then
 * fitted into the box of the Dispatch card, which is what is sent. Nothing is dispatched here.
 */
import { expect, fixtures, signIn, test } from './support/test.js';

// How many pixels of a canvas are drawn on.
const ink = (canvas) => canvas.evaluate((node) => node.getContext('2d').getImageData(0, 0, node.width, node.height).data.filter((value, index) => index % 4 === 3 && value > 0).length);

test('a signature drawn in full screen lands in the box of the card', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 760 });
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().confirmedTrip}`);

    const small = page.locator('[data-signature-pad]');
    const large = page.locator('[data-signature-large]');

    await page.getByRole('button', { name: 'Full screen' }).click();

    // It covers the screen, less the margins and the buttons.
    await expect.poll(async () => (await large.boundingBox())?.height).toBeGreaterThan(500);

    const box = await large.boundingBox();

    await page.mouse.move(box.x + 40, box.y + 200);
    await page.mouse.down();
    await page.mouse.move(box.x + 180, box.y + 420, { steps: 10 });
    await page.mouse.move(box.x + 300, box.y + 250, { steps: 10 });
    await page.mouse.up();
    expect(await ink(large)).toBeGreaterThan(0);

    await page.getByRole('button', { name: 'Done' }).click();
    await expect(large).toBeHidden();
    await expect.poll(() => ink(small)).toBeGreaterThan(0);

    // Turned sideways and opened again, the drawing is still there; Esc closes it like Done.
    await page.setViewportSize({ width: 760, height: 390 });
    await page.getByRole('button', { name: 'Full screen' }).click();
    await expect.poll(() => ink(large)).toBeGreaterThan(0);
    await page.keyboard.press('Escape');
    await expect(large).toBeHidden();
    await expect.poll(() => ink(small)).toBeGreaterThan(0);

    // Cleared in full screen is cleared on the card.
    await page.getByRole('button', { name: 'Full screen' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Clear signature' }).click();
    await page.getByRole('button', { name: 'Done' }).click();
    await expect.poll(() => ink(small)).toBe(0);
});
