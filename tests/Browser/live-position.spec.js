/**
 * Live position (resources/js/pages/driver-live.js on the driver's page, pages/trip-map.js for staff, and the
 * switches in System Configuration -> Maps). The phone's location is faked by the browser context.
 *
 * It turns the switches on through the settings page (so that is tested too) and back off at the end, because
 * the other specs expect them off.
 */
import { expect, fixtures, signIn, test, typePin } from './support/test.js';

const blank = { version: 8, sources: {}, layers: [{ id: 'background', type: 'background', paint: { 'background-color': '#dbe4ea' } }] };

const offline = (page) => page.route('https://tiles.openfreemap.org/**', (route) => route.fulfill({
    json: blank,
    headers: { 'access-control-allow-origin': '*' },
}));

// Opens Maps, sets the switches and saves.
// `withStart` also turns Start trip on: with it the trip goes step by step and I arrived waits for it.
const setLive = async (page, on, withStart = false) => {
    await page.goto('/settings#maps');

    const toast = page.locator('#truckrbill-toast-host [role="status"]');
    const live = page.locator('#maps-live');
    const arrived = page.locator('#maps-arrived');
    const started = page.locator('#maps-started');

    await expect(live).toBeAttached();
    await live.setChecked(on, { force: true });
    await arrived.setChecked(on, { force: true });
    await started.setChecked(on && withStart, { force: true });
    await page.locator('#settings-form [type="submit"]').click();
    await page.locator('#save-modal-button').click();
    await expect(toast).toBeVisible();

    await page.reload();
    await expect(page.locator('#maps-live')).toBeChecked({ checked: on });
};

test('a driver starts driving and staff see the truck, the arrival and a stop button', async ({ page, browser, baseURL }) => {
    await offline(page);
    await signIn(page, 'test@example.com');

    // Off until an admin turns it on: the driver's page has no button.
    const phone = await browser.newContext({
        baseURL,
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
        geolocation: { latitude: 14.4, longitude: 121.01 },
        permissions: ['geolocation'],
    });
    const driver = await phone.newPage();

    await driver.goto(`/driver-login/${fixtures().liveLink}`);
    await driver.getByRole('button', { name: /Lito L/ }).click();
    await typePin(driver, '482916');
    await expect(driver.getByRole('heading', { name: 'Hi, Lito Livecruz' })).toBeVisible();
    await expect(driver.getByRole('button', { name: 'Start driving' })).toHaveCount(0);
    await expect(driver.getByRole('button', { name: 'I arrived' })).toHaveCount(0);

    await setLive(page, true);

    // On: the buttons appear. Nothing is sent before the driver presses Start driving.
    await driver.reload();
    const start = driver.getByRole('button', { name: 'Start driving' });
    await expect(start).toBeVisible();
    await expect(driver.getByRole('button', { name: 'Stop' })).toBeHidden();

    await page.goto(`/trips/${fixtures().liveTrip}`);
    await expect(page.locator('[data-trip-map] canvas.maplibregl-canvas')).toBeVisible();
    await expect(page.locator('.map-pin--truck:not(.map-pin--key)')).toHaveCount(0);

    // Start driving: the phone's place is sent at once.
    await start.click();
    await expect(driver.getByText(/Sharing your location\. Last sent/)).toBeVisible();
    await expect(driver.getByRole('button', { name: 'Stop' })).toBeVisible();
    await expect(start).toBeHidden();

    // Staff see the truck, with how old the position is.
    await page.reload();
    await expect(page.locator('.map-pin--truck:not(.map-pin--key)')).toHaveCount(1);
    await expect(page.locator('[data-truck-seen]')).toContainText(/Truck last seen (just now|\d+ min ago)/);

    // I arrived: the form is posted with the place; the page comes back saying so and carries on sharing.
    await driver.getByRole('button', { name: 'I arrived' }).click();
    await expect(driver.getByText(/Have you arrived at/)).toBeVisible();
    await driver.locator('button[data-confirm-yes]').click();
    await expect(driver.getByText(/You arrived at/)).toBeVisible();
    await expect(driver.getByRole('button', { name: 'I arrived' })).toHaveCount(0);
    await expect(driver.getByRole('button', { name: 'Stop' })).toBeVisible();

    await page.reload();
    await expect(page.getByText(/Driver arrived/)).toBeVisible();
    await expect(page.getByRole('link', { name: 'where' })).toBeVisible();

    // Stop: it ends, and a reload does not start it again.
    await driver.getByRole('button', { name: 'Stop' }).click();
    await expect(driver.getByRole('button', { name: 'Start driving' })).toBeVisible();
    await driver.reload();
    await expect(driver.getByRole('button', { name: 'Stop' })).toBeHidden();

    await phone.close();

    // Leave the throwaway database as the other specs expect it.
    await setLive(page, false);
});

test('a phone that blocks the location is told how to allow it', async ({ page, browser, baseURL }) => {
    await signIn(page, 'test@example.com');
    await setLive(page, true);

    const phone = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    const driver = await phone.newPage();

    await driver.goto(`/driver-login/${fixtures().liveLink}`);
    await driver.getByRole('button', { name: /Lito L/ }).click();
    await typePin(driver, '482916');
    await expect(driver.getByRole('heading', { name: 'Hi, Lito Livecruz' })).toBeVisible();

    // No permission was given to this context: the phone refuses, and the page says what to do.
    await driver.getByRole('button', { name: 'Start driving' }).click();
    await expect(driver.getByText(/Location is blocked/)).toBeVisible();
    await expect(driver.getByRole('button', { name: 'Start driving' })).toBeVisible();

    await phone.close();
    await setLive(page, false);
});

test('Start trip keeps the time and place and also starts sharing the truck', async ({ page, browser, baseURL }) => {
    await offline(page);
    await signIn(page, 'test@example.com');
    await setLive(page, true, true);

    const phone = await browser.newContext({
        baseURL,
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
        geolocation: { latitude: 14.4, longitude: 121.01 },
        permissions: ['geolocation'],
    });
    const driver = await phone.newPage();

    await driver.goto(`/driver-login/${fixtures().liveLink}`);
    await driver.getByRole('button', { name: /Lito L/ }).click();
    await typePin(driver, '482916');
    await expect(driver.getByRole('heading', { name: 'Hi, Lito Livecruz' })).toBeVisible();

    // Nothing is shared yet.
    await expect(driver.getByRole('button', { name: 'Stop' })).toBeHidden();

    // Step by step: only Start trip first, floating at the bottom, and no store has its button yet.
    await expect(driver.getByText(/Step 1 of/)).toBeVisible();
    await expect(driver.getByRole('button', { name: 'I arrived' })).toHaveCount(0);

    // It asks first. Not yet changes nothing.
    await driver.getByRole('button', { name: 'Start trip' }).click();
    await expect(driver.getByText('Start this trip?')).toBeVisible();
    await driver.locator('button[data-confirm-no]').click();
    await expect(driver.getByRole('button', { name: 'Start trip' })).toBeVisible();

    // One press and a yes: the time and place are kept, and the page carries on sharing without a second press.
    await driver.getByRole('button', { name: 'Start trip' }).click();
    await driver.locator('button[data-confirm-yes]').click();
    await expect(driver.getByText(/You started at/)).toBeVisible();
    await expect(driver.getByRole('button', { name: 'Start trip' })).toHaveCount(0);
    // Step 2: the first store is next and has its button.
    await expect(driver.getByText(/Step 2 of/)).toBeVisible();
    await expect(driver.getByRole('button', { name: 'I arrived' })).toHaveCount(1);
    await expect(driver.getByText(/Sharing your location\. Last sent/)).toBeVisible();
    await expect(driver.getByRole('button', { name: 'Stop' })).toBeVisible();

    // Staff see when and where it started, and the truck.
    await page.goto(`/trips/${fixtures().liveTrip}`);
    await expect(page.getByText(/Driver started the trip/)).toBeVisible();
    await expect(page.getByRole('link', { name: 'where' }).first()).toBeVisible();
    await expect(page.locator('.map-pin--truck:not(.map-pin--key)')).toHaveCount(1);

    await driver.getByRole('button', { name: 'Stop' }).click();
    await phone.close();
    await setLive(page, false);
});
