/**
 * Maps (resources/js/ui/map.js, pages/trip-map.js, ui/pin-picker.js): the trip page and the tracking link draw
 * their pins, Master Data's form drops a pin with a click, and the Maps tab of System Configuration saves.
 *
 * The map style is stubbed (a blank background), so the specs need no network and no map server: what is under
 * test is our code and MapLibre starting in a real browser, not OpenFreeMap.
 */
import { expect, fixtures, signIn, test } from './support/test.js';

const blank = { version: 8, sources: {}, layers: [{ id: 'background', type: 'background', paint: { 'background-color': '#dbe4ea' } }] };

const offline = (page) => page.route('https://tiles.openfreemap.org/**', (route) => route.fulfill({
    json: blank,
    headers: { 'access-control-allow-origin': '*' },
}));

test('the trip page draws the depot and the stores that have a pin, and says which have none', async ({ page }) => {
    await offline(page);
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().mapTrip}`);

    const map = page.locator('[data-trip-map]');

    await expect(map.locator('canvas.maplibregl-canvas')).toBeVisible();
    // The depot and two stores; the third store has no pin.
    await expect(map.locator('.map-pin:not(.map-pin--key)')).toHaveCount(3);
    await expect(map.locator('.map-pin--depot:not(.map-pin--key)')).toHaveCount(1);
    await expect(map.locator('.map-pin--pending:not(.map-pin--key)').first()).toHaveText('1');
    await expect(map.getByText('1 store is not on the map yet.')).toBeVisible();

    // A soft visit away and back starts the map again, without a page error (the fixture checks).
    await page.locator('#app-sidebar nav a[href$="/trips"]').first().click();
    await page.waitForURL((url) => url.pathname === '/trips');
    await page.goBack();
    await expect(page.locator('[data-trip-map] .map-pin:not(.map-pin--key)')).toHaveCount(3);
});

test('the tracking link shows the stores but never the depot', async ({ browser, baseURL }) => {
    const guest = await (await browser.newContext({ baseURL, viewport: { width: 390, height: 760 } })).newPage();

    await offline(guest);
    await guest.goto(`/track/${fixtures().mapShare}`);

    const map = guest.locator('[data-trip-map]');

    await expect(map.locator('canvas.maplibregl-canvas')).toBeVisible();
    await expect(map.locator('.map-pin:not(.map-pin--key)')).toHaveCount(2);
    await expect(map.locator('.map-pin--depot:not(.map-pin--key)')).toHaveCount(0);
    expect(await guest.content()).not.toContain('14.23');

    await guest.context().close();
});

test('a click on the map in the store form fills the coordinates, and typing them moves the pin', async ({ page }) => {
    await offline(page);
    await signIn(page, 'test@example.com');
    await page.goto('/stores');

    await page.locator('#create-record').click();

    const picker = page.locator('#create-record-form [data-pin-picker]');
    const lat = page.locator('#create-latitude');
    const lng = page.locator('#create-longitude');

    await expect(picker.locator('canvas.maplibregl-canvas')).toBeVisible();
    await expect(picker.locator('.map-pin--pick')).toHaveCount(0);

    await picker.locator('canvas.maplibregl-canvas').click({ position: { x: 150, y: 100 } });

    await expect(picker.locator('.map-pin--pick')).toHaveCount(1);
    expect(Number(await lat.inputValue())).toBeGreaterThan(-90);
    expect(await lng.inputValue()).not.toBe('');
    await expect(picker.getByRole('button', { name: 'Clear pin' })).toBeVisible();

    // The boxes are the truth: typing a place moves the pin there.
    await lat.fill('14.5176');
    await lng.fill('121.0509');
    await lng.dispatchEvent('change');
    await expect(picker.locator('.map-pin--pick')).toHaveCount(1);

    await picker.getByRole('button', { name: 'Clear pin' }).click();
    await expect(lat).toHaveValue('');
    await expect(lng).toHaveValue('');
    await expect(picker.locator('.map-pin--pick')).toHaveCount(0);
});

test('the Maps tab of System Configuration saves a style and takes it back', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/settings#maps');

    const style = page.locator('#settings-form input[name="maps_style"]');
    const toast = page.locator('#truckrbill-toast-host [role="status"]');

    await expect(style).toBeVisible();

    const save = async (value) => {
        await style.fill(value);
        await page.locator('#settings-form [type="submit"]').click();
        await page.locator('#save-modal-button').click();
        await expect(toast).toBeVisible();
    };

    await save('https://maps.example.com/style.json');
    await page.reload();
    await expect(style).toHaveValue('https://maps.example.com/style.json');

    // A style that is not https is refused where the person is looking, not silently.
    await style.fill('http://insecure.example.com/style.json');
    await page.locator('#settings-form [type="submit"]').click();
    await page.locator('#save-modal-button').click();
    await expect(page.locator('#settings-errors')).toBeVisible();

    // The other specs draw maps from the built-in style.
    await save('');
    await page.reload();
    await expect(style).toHaveValue('');
});

test('the Stores list filters by Map pin and says how many have none', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/stores');

    await expect(page.getByText(/have no map pin yet\./)).toBeVisible();

    const table = page.locator('#masterlist-table');
    const choose = (value) => page.locator('select[data-filter="pin"]').evaluate((select, chosen) => {
        select.value = chosen;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }, value);

    await expect(table).toContainText('Pinned Store One');
    await expect(table).toContainText('Unpinned Store');

    await choose('none');
    await expect(table).toContainText('Unpinned Store');
    await expect(table).not.toContainText('Pinned Store One');

    await choose('manual');
    await expect(table).toContainText('Pinned Store One');
    await expect(table).not.toContainText('Unpinned Store');

    // All again.
    await choose('');
    await expect(table).toContainText('Unpinned Store');
    await expect(table).toContainText('Pinned Store Two');
});

test('the waiting stops map follows the Select boxes of the list, and a pin finds its row', async ({ page }) => {
    await offline(page);
    await signIn(page, 'test@example.com');
    await page.goto('/trips/unassigned');

    const map = page.locator('[data-waiting-map]');
    const pins = map.locator('.map-pin:not(.map-pin--key)');
    const first = page.getByRole('checkbox', { name: 'Choose First Waiting Store' });
    const other = page.getByRole('checkbox', { name: 'Choose Other Depot Store' });

    await expect(map.locator('canvas.maplibregl-canvas')).toBeVisible();
    // Two stores have a pin, the third has none.
    await expect(pins).toHaveCount(2);
    await expect(map.getByText('1 store is not on the map yet.')).toBeVisible();
    await expect(map.getByText('Press a pin to find its stop in the list.')).toBeVisible();

    // Browsing: a pin rings its row.
    await pins.first().click();
    await expect(page.locator('li[data-stop].ring-2')).toHaveCount(1);

    // Selecting: a pin ticks its stop, and the other depot's pin fades with its row.
    await page.getByRole('button', { name: 'Select', exact: true }).click();
    await expect(map.getByText('Press a pin to choose or drop that store.')).toBeVisible();
    await page.locator('.map-pin[aria-label="First Waiting Store"]').click();
    await expect(first).toBeChecked();
    await expect(page.locator('.map-pin--chosen:not(.map-pin--key)')).toHaveText('✓');
    await expect(page.locator('.map-pin--out:not(.map-pin--key)')).toHaveCount(1);
    await expect(other).toBeDisabled();

    // A tick in the list moves the map too, and so does Cancel.
    await first.uncheck();
    await expect(page.locator('.map-pin--chosen:not(.map-pin--key)')).toHaveCount(0);
    await expect(page.locator('.map-pin--out:not(.map-pin--key)')).toHaveCount(0);
    await page.locator('.map-pin[aria-label="First Waiting Store"]').click();
    await expect(first).toBeChecked();
    await page.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(page.locator('.map-pin--chosen:not(.map-pin--key)')).toHaveCount(0);
});
