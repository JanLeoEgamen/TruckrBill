/*
 * The pin picker of Master Data's store and depot forms: a small map under the Latitude and Longitude boxes.
 * Click the map (or drag the pin) and the two boxes are filled; type coordinates and the pin moves; Clear takes
 * the pin away. The boxes stay the truth: the form posts them, the map only helps to fill them.
 *
 * One picker per form (`[data-pin-picker]`, which names its two inputs by id). The form's drawer is hidden
 * until it is opened, and a map cannot be drawn in a box with no size, so the map is made the first time the
 * box has one. The page module calls start() once; `signal` ends every listener and the map.
 */
import { createMap, pin } from './map';

const valid = (lat, lng) => Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180;

const mount = (root, signal) => {
    const form = root.closest('form');
    const latitude = document.getElementById(root.dataset.lat);
    const longitude = document.getElementById(root.dataset.lng);
    const canvas = root.querySelector('[data-map-canvas]');
    const clear = root.querySelector('[data-pin-clear]');
    const note = root.querySelector('[data-pin-note]');

    if (!form || !latitude || !longitude || !canvas) {
        return;
    }

    let map = null;
    let marker = null;

    const read = () => [parseFloat(latitude.value), parseFloat(longitude.value)];

    const set = (lat, lng) => {
        latitude.value = lat.toFixed(7);
        longitude.value = lng.toFixed(7);

        // The same events a person typing would cause: the unsaved-changes guard and the form's own checks hear them.
        latitude.dispatchEvent(new Event('input', { bubbles: true }));
        longitude.dispatchEvent(new Event('input', { bubbles: true }));
    };

    // The pin follows the boxes; with nothing valid in them it is taken off.
    const show = (look = false) => {
        const [lat, lng] = read();
        const has = valid(lat, lng);

        if (note) {
            note.textContent = has ? root.dataset.placed : root.dataset.empty;
        }

        if (clear) {
            clear.hidden = !has;
        }

        if (!map) {
            return;
        }

        if (!has) {
            marker?.remove();
            marker = null;

            return;
        }

        if (!marker) {
            marker = pin(map, [lng, lat], { kind: 'pick', label: '', title: root.dataset.title, draggable: true });
            marker.on('dragend', () => {
                const at = marker.getLngLat();

                set(at.lat, at.lng);
                show();
            });
        } else {
            marker.setLngLat([lng, lat]);
        }

        if (look) {
            map.jumpTo({ center: [lng, lat], zoom: Math.max(map.getZoom(), 14) });
        }
    };

    const build = () => {
        if (map || canvas.clientWidth === 0) {
            return;
        }

        const [lat, lng] = read();
        const has = valid(lat, lng);

        map = createMap(canvas, {
            style: root.dataset.style,
            center: has ? [lng, lat] : [Number(root.dataset.centerLng), Number(root.dataset.centerLat)],
            zoom: has ? 14 : Number(root.dataset.mapZoom),
            failed: root.dataset.failed,
            signal,
        });

        if (!map) {
            return;
        }

        map.on('click', (event) => {
            set(event.lngLat.lat, event.lngLat.lng);
            show();
        });

        show();
    };

    // The drawer opens: the box gets a size, and the map is made then.
    const sizeWatcher = new ResizeObserver(build);

    sizeWatcher.observe(canvas);
    signal.addEventListener('abort', () => sizeWatcher.disconnect(), { once: true });

    for (const input of [latitude, longitude]) {
        input.addEventListener('input', () => show(), { signal });
        // Filled by script (an edit opens with the record's values) or typed and left: move the view too.
        input.addEventListener('change', () => show(true), { signal });
    }

    clear?.addEventListener('click', () => {
        latitude.value = '';
        longitude.value = '';

        for (const input of [latitude, longitude]) {
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }

        show();
    }, { signal });

    // form.reset() (a new record) sets the boxes without any event.
    form.addEventListener('reset', () => setTimeout(() => show(true), 0), { signal });

    show();
};

const start = ({ signal = new AbortController().signal } = {}) => {
    document.querySelectorAll('[data-pin-picker]').forEach((root) => mount(root, signal));
};

export default start;
