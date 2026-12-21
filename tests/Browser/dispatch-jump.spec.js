/**
 * "Go to Dispatch" (resources/js/pages/trip.js): a confirmed trip floats a bar at the bottom of the page, the button
 * scrolls to the Dispatch card, and the bar steps aside while the card is on screen.
 */
import { expect, fixtures, signIn, test } from './support/test.js';

test('the floating bar scrolls to the Dispatch card and steps aside', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 600 });
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().confirmedTrip}`);

    const bar = page.locator('[data-action-bar]', { has: page.locator('[data-dispatch-jump]') });

    // On a wide screen the bar is a compact pill in the middle of the page, not a strip across it.
    await page.setViewportSize({ width: 1400, height: 700 });
    // (The bar steps aside when the card is already on screen, so show it by hand to measure it.)
    const wide = await bar.evaluate((node) => { node.hidden = false; return node.getBoundingClientRect().width; });
    expect(wide).toBeGreaterThan(200);
    expect(wide).toBeLessThan(600);
    await page.setViewportSize({ width: 390, height: 600 });
    await page.reload();
    const card = page.locator('[data-dispatch-card]');

    // Near the top of a phone-sized page the Dispatch card is below the fold, so the bar is there.
    await expect(bar).toBeVisible();
    await expect(card).not.toBeInViewport();

    // Reading down the page puts the menu bar away (html.nav-away), and the floating bar comes down into its room.
    // (In rem, so the page's own font size does not matter.)
    const lift = () => bar.evaluate((node) => {
        const moved = getComputedStyle(node).translate;

        return moved === 'none' ? 0 : parseFloat(moved.split(' ')[1]) / parseFloat(getComputedStyle(document.documentElement).fontSize);
    });
    expect(await lift()).toBe(0);
    await page.mouse.wheel(0, 150);
    await expect.poll(lift).toBeCloseTo(5.25, 1);

    // A plain event, not .click(): Playwright first scrolls the button into view, which scrolls the card into view,
    // which hides the bar it is about to click. A person pressing the floating button has no such trouble.
    await page.locator('[data-dispatch-jump]').dispatchEvent('click');

    await expect(card).toBeInViewport({ ratio: 0.25 });
    await expect(bar).toBeHidden();

    // Back up the page, and the bar comes back.
    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(bar).toBeVisible();
});
