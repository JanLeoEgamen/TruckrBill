/*
 * The map of the waiting stops. One pin per store (the view hands over `data-pins`: a name, a place, a depot
 * and the ids of the store's stop rows, nothing else). Browsing, a press on a pin finds its row in the list.
 * Selecting (pages/waiting-stops.js announces `waiting:pick` on #page-root), a press ticks or drops every
 * stop of that store, so the map and the list's boxes are one choice; a pin that cannot be ticked now (another
 * depot than the chosen one, or a depot with no open trip) fades like its row.
 */
import { createMap, fitTo, pin } from '../ui/map';

const start = ({ signal }) => {
    const root = document.querySelector('#page-root');
    const section = root?.querySelector('[data-waiting-map]');
    const canvas = section?.querySelector('[data-map-canvas]');

    if (!canvas || canvas.dataset.started) {
        return;
    }

    canvas.dataset.started = '1';

    let data;

    try {
        data = JSON.parse(section.dataset.pins);
    } catch (error) {
        return;
    }

    const map = createMap(canvas, {
        style: section.dataset.style,
        center: [Number(section.dataset.lng), Number(section.dataset.lat)],
        zoom: Number(section.dataset.mapZoom),
        failed: section.dataset.failed,
        signal,
    });

    if (!map) {
        return;
    }

    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const timers = new Set();
    const places = [];
    const pins = [];

    // Browsing: bring the store's first row into view and ring it for a moment.
    const find = (ids) => {
        const row = root.querySelector(`[data-stop="${ids[0]}"]`);

        if (!row) {
            return;
        }

        row.scrollIntoView({ block: 'center', behavior: reduced.matches ? 'auto' : 'smooth' });
        row.classList.add('ring-2', 'ring-indigo-500');

        const timer = setTimeout(() => {
            row.classList.remove('ring-2', 'ring-indigo-500');
            timers.delete(timer);
        }, 1600);

        timers.add(timer);
    };

    let picking = false;

    for (const store of data) {
        const at = [store.lng, store.lat];
        const many = store.ids.length > 1;
        const label = store.backload ? '✕' : many ? String(store.ids.length) : '';
        const title = store.name + (many ? ' (' + store.ids.length + ')' : '') + (store.rough ? ' (' + section.dataset.rough + ')' : '');
        const marker = pin(map, at, { kind: store.backload ? 'backload' : 'pending', label, title, rough: store.rough, popup: false });
        const element = marker.getElement();
        // The tick boxes of this store's stops: only a depot with an open trip has them.
        const boxes = store.ids.map((id) => root.querySelector(`[data-pick][value="${id}"]`)).filter(Boolean);

        element.addEventListener('click', () => {
            if (!picking) {
                find(store.ids);

                return;
            }

            const free = boxes.filter((box) => !box.disabled);

            if (free.length === 0) {
                return;
            }

            const on = free.some((box) => !box.checked);

            free.forEach((box) => { box.checked = on; });
            free[0].dispatchEvent(new Event('change', { bubbles: true }));
        });

        pins.push({ element, store, boxes, label });
        places.push(at);
    }

    // The same look as the list: chosen = solid with a tick, the rest of another depot fades.
    const follow = ({ picking: on, depot, chosen }) => {
        picking = on;

        pins.forEach(({ element, store, boxes, label }) => {
            const mine = boxes.some((box) => box.checked);
            const out = on && !mine && (boxes.length === 0 || (chosen > 0 && depot !== null && String(store.depot) !== String(depot)));

            element.classList.toggle('map-pin--chosen', mine);
            element.classList.toggle('map-pin--out', out);
            element.textContent = mine ? '✓' : label;
        });
    };

    root.addEventListener('waiting:pick', (event) => follow(event.detail), { signal });
    signal?.addEventListener('abort', () => timers.forEach((timer) => clearTimeout(timer)));

    map.on('load', () => fitTo(map, places));
    fitTo(map, places);
};

export default start;
