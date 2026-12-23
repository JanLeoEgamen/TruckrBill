/*
 * The map of a trip: on the trip page and on the public tracking link. The view (components/trip-map.blade.php)
 * hands over the pins as JSON in `data-pins`: a number, a name, a place, the result, the depot where the
 * viewer may see it and, when live position is on for that viewer, the truck and the route it drove. Nothing
 * else reaches the map, so there is nothing to leak from here.
 *
 * With `data-router` (a setting: System Configuration, Maps) the planned route is asked of a routing server and drawn along
 * the roads; it only ever receives the coordinates of the stops. A refusal, a timeout or too many stops leave the straight
 * dashed line, so the map is never worse for it.
 *
 * With `data-live-url` (the trip page, while the trip is on the road) the truck is asked for again every interval
 * and the pin moves; the "last seen" line says how old the position is, so a phone that went quiet shows as old
 * instead of as live. The timers stop by themselves when the page is left.
 */
import { brandColour, createMap, fitTo, pin } from '../ui/map';

const kinds = { served: 'served', backload: 'backload', cancelled: 'cancelled' };

// "just now", "5 min ago", "2 h ago" from the texts the view printed (so they are translated).
const ago = (root, at) => {
    const minutes = Math.max(0, Math.round((Date.now() - new Date(at).getTime()) / 60000));

    if (minutes < 1) {
        return root.dataset.seenNow;
    }

    return minutes < 60
        ? root.dataset.seenMin.replace(':count', String(minutes))
        : root.dataset.seenHour.replace(':count', String(Math.floor(minutes / 60)));
};

// OSRM allows about 100 points on its public server; a trip has a handful of stores, so this is only a guard.
const MAX_WAYPOINTS = 25;

// The road line through `places` ([lng, lat] each, in order) as GeoJSON coordinates, or null. Remembered for the visit
// (sessionStorage) so a refresh or the next trip page does not ask again for the same stops.
const roadRoute = async (router, places, signal) => {
    if (places.length < 2 || places.length > MAX_WAYPOINTS) {
        return null;
    }

    // Six decimals is about 10 cm: more than the pin was placed with.
    const path = places.map(([lng, lat]) => Number(lng).toFixed(6) + ',' + Number(lat).toFixed(6)).join(';');
    const key = 'road-route:' + router + ':' + path;

    try {
        const kept = sessionStorage.getItem(key);

        if (kept) {
            return JSON.parse(kept);
        }
    } catch (error) {
        // Storage can be off (private mode): ask the server.
    }

    const timeout = new AbortController();
    const timer = setTimeout(() => timeout.abort(), 10000);
    const stop = () => timeout.abort();

    signal?.addEventListener('abort', stop, { once: true });

    try {
        const response = await fetch(router + '/' + path + '?overview=full&geometries=geojson&continue_straight=false', {
            signal: timeout.signal,
            credentials: 'omit',
            referrerPolicy: 'no-referrer',
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            return null;
        }

        const body = await response.json();
        const line = body?.routes?.[0]?.geometry?.coordinates;

        if (body?.code !== 'Ok' || !Array.isArray(line) || line.length < 2) {
            return null;
        }

        try {
            sessionStorage.setItem(key, JSON.stringify(line));
        } catch (error) {
            // Full or off: it is only a cache.
        }

        return line;
    } catch (error) {
        return null;
    } finally {
        clearTimeout(timer);
        signal?.removeEventListener('abort', stop);
    }
};

const start = ({ signal }) => {
    document.querySelectorAll('[data-trip-map]').forEach((root) => {
        const canvas = root.querySelector('[data-map-canvas]');

        if (!canvas || canvas.dataset.started) {
            return;
        }

        canvas.dataset.started = '1';

        let data;

        try {
            data = JSON.parse(root.dataset.pins);
        } catch (error) {
            return;
        }

        const map = createMap(canvas, {
            style: root.dataset.style,
            center: [Number(root.dataset.lng), Number(root.dataset.lat)],
            zoom: Number(root.dataset.mapZoom),
            failed: root.dataset.failed,
            signal,
        });

        if (!map) {
            return;
        }

        const places = [];

        if (data.depot) {
            const at = [data.depot.lng, data.depot.lat];

            pin(map, at, { kind: 'depot', label: '', title: root.dataset.start + ': ' + data.depot.name });
            places.push(at);
        }

        for (const stop of data.stops) {
            const at = [stop.lng, stop.lat];

            // The pin says its result by its colour AND its mark: a check or a cross, so colour alone never carries it.
            const mark = stop.result === 'served' ? '✓' : stop.result === 'backload' ? '✕' : stop.result === 'cancelled' ? '–' : String(stop.n);
            const title = stop.n + '. ' + stop.name + (stop.rough ? ' (' + root.dataset.rough + ')' : '');

            pin(map, at, { kind: kinds[stop.result] ?? 'pending', label: mark, title, rough: stop.rough });
            places.push(at);
        }

        // The planned route: the depot, then the stores in order. Straight lines first; the roads replace them when the
        // route server answers (below).
        const line = [...places];

        /* ---- the truck, and the route it drove ---- */
        const seen = root.querySelector('[data-truck-seen]');
        let truck = null;
        let truckAt = null;
        let trail = data.trail ?? [];
        let ready = false;

        const showSeen = () => {
            if (seen) {
                seen.textContent = truckAt ? root.dataset.seen.replace(':ago', ago(root, truckAt)) : '';
            }
        };

        const drawTrail = () => {
            const source = map.getSource('trail');

            if (source) {
                source.setData({ type: 'Feature', geometry: { type: 'LineString', coordinates: trail.length > 1 ? trail : [] } });
            }
        };

        const place = (position) => {
            if (!position) {
                truck?.remove();
                truck = null;
                truckAt = null;
                showSeen();

                return;
            }

            const at = [position.lng, position.lat];

            if (truck) {
                truck.setLngLat(at);
            } else {
                truck = pin(map, at, { kind: 'truck', label: '', title: root.dataset.seen.replace(':ago', ago(root, position.at)) });
            }

            truckAt = position.at;
            showSeen();
        };

        if (data.truck) {
            place(data.truck);
            places.push([data.truck.lng, data.truck.lat]);
        }

        map.on('load', () => {
            ready = true;

            if (line.length > 1) {
                map.addSource('route', { type: 'geojson', data: { type: 'Feature', geometry: { type: 'LineString', coordinates: line } } });
                map.addLayer({
                    id: 'route',
                    type: 'line',
                    source: 'route',
                    layout: { 'line-cap': 'round', 'line-join': 'round' },
                    paint: { 'line-color': brandColour(600), 'line-width': 2.5, 'line-opacity': 0.55, 'line-dasharray': [2, 2] },
                });
            }

            // What the truck actually drove: a solid line over the planned one.
            map.addSource('trail', { type: 'geojson', data: { type: 'Feature', geometry: { type: 'LineString', coordinates: trail.length > 1 ? trail : [] } } });
            map.addLayer({
                id: 'trail',
                type: 'line',
                source: 'trail',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: { 'line-color': brandColour(900), 'line-width': 3.5, 'line-opacity': 0.85 },
            });

            fitTo(map, places);

            // The same stops along the roads. Drawn under the truck's trail, and the dashed guess goes away once it is there.
            if (root.dataset.router && line.length > 1) {
                roadRoute(root.dataset.router, line, signal).then((road) => {
                    if (!road || signal?.aborted || !map.getStyle()) {
                        return;
                    }

                    map.addSource('road', { type: 'geojson', data: { type: 'Feature', geometry: { type: 'LineString', coordinates: road } } });
                    map.addLayer({
                        id: 'road',
                        type: 'line',
                        source: 'road',
                        layout: { 'line-cap': 'round', 'line-join': 'round' },
                        paint: { 'line-color': brandColour(600), 'line-width': 4, 'line-opacity': 0.8 },
                    }, 'trail');

                    if (map.getLayer('route')) {
                        map.removeLayer('route');
                        map.removeSource('route');
                    }
                });
            }
        });

        // Before the style is ready too, so the first picture is already in the right place.
        fitTo(map, places);

        /* ---- asking again while the trip is on the road ---- */
        const timers = [];

        // The "x min ago" text goes on counting between answers.
        timers.push(setInterval(showSeen, 20000));

        if (root.dataset.liveUrl) {
            let first = places.length === 0;
            const ask = async () => {
                if (document.hidden) {
                    return;
                }

                try {
                    const response = await fetch(root.dataset.liveUrl, {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });

                    if (!response.ok) {
                        return;
                    }

                    const body = await response.json();

                    place(body.truck);
                    trail = body.trail ?? [];

                    if (ready) {
                        drawTrail();
                    }

                    // The first truck on a map with nothing else on it: look there.
                    if (first && body.truck) {
                        first = false;
                        map.jumpTo({ center: [body.truck.lng, body.truck.lat], zoom: 12 });
                    }

                    if (!body.onRoad) {
                        // The trip is no longer on the road: nothing more to ask.
                        timers.forEach(clearInterval);
                    }
                } catch (error) {
                    // A dropped connection: the next tick asks again.
                }
            };

            timers.push(setInterval(ask, Math.max(30, Number(root.dataset.liveEvery)) * 1000));
        }

        signal?.addEventListener('abort', () => timers.forEach(clearInterval));
    });
};

export default start;
