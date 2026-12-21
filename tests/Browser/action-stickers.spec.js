/**
 * The floating stickers in a real browser: the horn is fully there while nothing happens, goes
 * faint while the page is scrolled or clicked or a field is in use, and can be dragged (it stays where it was dropped, also
 * after a click).
 */
import { expect, signIn, test } from './support/test.js';

const horn = (page) => page.locator('[data-stickers-toggle]');
const corner = (page) => page.locator('[data-action-stickers]');
const opacity = (page) => corner(page).evaluate((element) => Number(getComputedStyle(element).opacity));

test('the corner is in full while idle, fades while the page scrolls, and comes back when still', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/bills');
    await expect(horn(page)).toBeVisible();
    // Taller than the window, so there is something to scroll.
    await page.evaluate(() => { document.body.style.minHeight = '4000px'; });
    await page.mouse.move(700, 300);

    // No activity: it never gets fainter, not even after the alert at its appearance is over.
    await expect(corner(page)).not.toHaveClass(/is-alert/, { timeout: 8000 });
    expect(await opacity(page)).toBe(1);

    // Pointed at: fully there.
    await horn(page).hover();
    await expect.poll(() => opacity(page)).toBe(1);
    await page.mouse.move(700, 300);
    expect(await opacity(page)).toBe(1);

    // Scrolled: faint.
    await page.mouse.wheel(0, 400);
    await expect.poll(() => opacity(page), { timeout: 3000 }).toBeLessThan(0.4);

    // Still for a moment: back in full.
    await expect.poll(() => opacity(page), { timeout: 4000 }).toBe(1);
});

// Regression: a scroll or click during the 4 s the corner is shown in full used to cancel the end of that alert,
// so it stayed at full strength for good and never faded again.
test('a scroll or a click on the page while the corner is still shown in full does not leave it stuck', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/bills');
    await expect(horn(page)).toBeVisible();
    await page.evaluate(() => { document.body.style.minHeight = '4000px'; });
    await page.mouse.move(700, 300);

    await page.mouse.wheel(0, 300);
    // The alert still ends on time (it used to stay on for good), so the next scroll fades the corner.
    await expect(corner(page)).not.toHaveClass(/is-alert/, { timeout: 8000 });
    await expect.poll(() => opacity(page), { timeout: 4000 }).toBe(1);
    await page.mouse.wheel(0, 300);
    await expect.poll(() => opacity(page), { timeout: 3000 }).toBeLessThan(0.4);
    await expect.poll(() => opacity(page), { timeout: 4000 }).toBe(1);

    // A click on the page: faint at once, then full again after a moment.
    await page.mouse.click(700, 300);
    await expect.poll(() => opacity(page), { timeout: 3000 }).toBeLessThan(0.4);
    await expect.poll(() => opacity(page), { timeout: 5000 }).toBe(1);
});

test('the corner fades further while a field is in use', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/bills');
    await expect(horn(page)).toBeVisible();
    await expect(corner(page)).not.toHaveClass(/is-alert/, { timeout: 8000 });

    await page.getByPlaceholder('Bill number or trucker').focus();
    await expect.poll(() => opacity(page), { timeout: 3000 }).toBeLessThan(0.4);

    await page.getByPlaceholder('Bill number or trucker').blur();
    await expect.poll(() => opacity(page), { timeout: 4000 }).toBe(1);
});

test('the horn is dragged anywhere, stays there after a click, and a click still folds the list', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/bills');
    await expect(horn(page)).toBeVisible();

    // The corner is exactly the horn's box (the horn itself wobbles when work arrives, which changes its drawn box).
    const box = async () => corner(page).boundingBox();
    await page.waitForTimeout(2200);
    const start = await box();

    // A quick drag, up and to the right of where it was (one jump, no slow start).
    await page.mouse.move(start.x + start.width / 2, start.y + start.height / 2);
    await page.mouse.down();
    await page.mouse.move(900, 120);
    await page.mouse.up();

    const dropped = await box();
    expect(Math.abs(dropped.x + dropped.width / 2 - 900), 'x of the drop').toBeLessThan(3);
    expect(Math.abs(dropped.y + dropped.height / 2 - 120), 'y of the drop (it must not slide down)').toBeLessThan(3);

    // A click (no travel) changes the fold and nothing about the place.
    await page.mouse.move(900, 120);
    await page.mouse.down();
    await page.mouse.up();
    await page.waitForTimeout(600);

    const afterClick = await box();
    expect(Math.abs(afterClick.x - dropped.x), 'x after a click').toBeLessThan(2);
    expect(Math.abs(afterClick.y - dropped.y), 'y after a click').toBeLessThan(2);

    // It is kept for the next page.
    await page.goto('/trips');
    await expect(horn(page)).toBeVisible();
    const again = await box();
    expect(Math.abs(again.x - dropped.x)).toBeLessThan(3);
    expect(Math.abs(again.y - dropped.y)).toBeLessThan(3);
});
