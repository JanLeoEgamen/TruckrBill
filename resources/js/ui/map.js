/*
 * Maps: one small wrapper over MapLibre GL, used by the trip map (pages/trip-map.js) and the pin picker of
 * Master Data (ui/pin-picker.js). MapLibre is a big library, so only those two import this file and it is
 * downloaded lazily, as part of their chunk, on a page that has a map.
 *
 * What a view hands over in data attributes (never typed here): the style address (a setting: System
 * Configuration, Maps), where an empty map looks first, and the words of the messages.
 *
 * The page's colours come from the theme (CSS variables), never a hex. In dark mode the picture is darkened by
 * a CSS filter on the canvas (app.css, "Maps"), so every style works and the pins keep their own colours.
 */
import { LngLatBounds, Map as MapLibreMap, Marker, NavigationControl, Popup, setWorkerUrl } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
// MapLibre looks for its worker next to its own file, with an address it builds at run time, which Vite cannot
// see: the worker never reached /build and every map died with "Worker failed to load". Naming it here makes
// Vite copy it, untouched (it is already minified: letting Vite bundle it again broke it), and hand over its
// address. vite.config.js gives that file a .js name, so no web server has to know what .mjs is.
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url';

setWorkerUrl(workerUrl);

// The theme colour as CSS, for the line drawn between the stops. `--brand-600` holds "r g b".
export const brandColour = (shade = 600) => {
    const parts = getComputedStyle(document.documentElement).getPropertyValue('--brand-' + shade).trim().split(/\s+/);

    return parts.length === 3 ? 'rgb(' + parts.join(',') + ')' : '#4f46e5';
};

/**
 * Draw a map in `container`. `options.center` is [lng, lat]. Nothing is drawn when the browser cannot do WebGL
 * or the style cannot be fetched: the container then shows `options.failed` instead of a grey box.
 * Returns the map, or null when it could not even start.
 */
export const createMap = (container, { style, center, zoom, failed = '', signal = null }) => {
    let map;

    // A banner over the map, not instead of it: the pins still say where things are on a blank background.
    const fail = (alone = false) => {
        const note = document.createElement('p');

        note.className = 'map-failed' + (alone ? ' map-failed--alone' : '');
        note.textContent = failed;
        container.appendChild(note);
    };

    try {
        map = new MapLibreMap({
            container,
            style,
            center,
            zoom,
            // A page that scrolls must not be caught by the map under a thumb: two fingers move the map.
            cooperativeGestures: true,
            attributionControl: { compact: true },
        });
    } catch (error) {
        // No WebGL, most likely: there is no map to put pins on.
        fail(true);

        return null;
    }

    map.addControl(new NavigationControl({ showCompass: false }), 'top-right');

    // The style address is wrong or the server is down: say so once.
    let told = false;

    map.on('error', (event) => {
        console.warn('Map error:', event?.error?.message ?? event);

        if (!told && !map.isStyleLoaded() && event?.error) {
            told = true;
            fail();
        }
    });

    // A map in a card that changes size (a drawer opening, a phone turning) has to redraw to the new size.
    const watcher = new ResizeObserver(() => map.resize());

    watcher.observe(container);

    const stop = () => {
        watcher.disconnect();
        map.remove();
    };

    // The page was left (soft navigation): free the WebGL context, or a few visits would run out of them.
    signal?.addEventListener('abort', stop, { once: true });

    return map;
};

/** Show every coordinate ([lng, lat]) at once; one place zooms in to a street level, none keeps the view. */
// More room at the bottom: the attribution sits there and must not hide a pin.
export const fitTo = (map, coordinates, { maxZoom = 15, padding = { top: 48, right: 48, bottom: 72, left: 48 } } = {}) => {
    if (coordinates.length === 0) {
        return;
    }

    if (coordinates.length === 1) {
        map.jumpTo({ center: coordinates[0], zoom: Math.min(maxZoom, 13) });

        return;
    }

    const bounds = coordinates.reduce((box, point) => box.extend(point), new LngLatBounds(coordinates[0], coordinates[0]));

    // No flight: the map opens already looking at the stops, so there is no motion to switch off for anyone.
    map.fitBounds(bounds, { padding, maxZoom, animate: false });
};

/**
 * A round pin. `kind` is a class suffix of app.css (served, backload, pending, depot, pick), `label` is what
 * is written in it, `title` is read aloud and shown on hover. Text goes in as text, never as HTML: a store's
 * name is typed by people.
 */
export const pin = (map, lngLat, { kind, label = '', title = '', rough = false, draggable = false, popup = true }) => {
    const element = document.createElement('div');

    element.className = 'map-pin map-pin--' + kind + (rough ? ' map-pin--rough' : '');
    element.textContent = label;

    if (title) {
        element.setAttribute('aria-label', title);
        element.title = title;
    }

    const marker = new Marker({ element, draggable }).setLngLat(lngLat).addTo(map);

    if (title && !draggable && popup) {
        marker.setPopup(new Popup({ offset: 18, closeButton: false }).setText(title));
    }

    return marker;
};
