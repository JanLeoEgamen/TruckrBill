/*
 * The map of a trip: on the trip page and on the public tracking link. The view (components/trip-map.blade.php)
 * hands over the pins as JSON in `data-pins`: a number, a name, a place, the result, and the depot where the
 * viewer may see it. Nothing else reaches the map, so there is nothing to leak from here.
 */
import { brandColour, createMap, fitTo, pin } from '../ui/map';

const kinds = { served: 'served', backload: 'backload' };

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

            pin(map, at, { kind: 'depot', label: '', title: data.depot.name });
            places.push(at);
        }

        for (const stop of data.stops) {
            const at = [stop.lng, stop.lat];

            // The pin says its result by its colour AND its mark: a check or a cross, so colour alone never carries it.
            const mark = stop.result === 'served' ? '✓' : stop.result === 'backload' ? '✕' : String(stop.n);
            const title = stop.n + '. ' + stop.name + (stop.rough ? ' (' + root.dataset.rough + ')' : '');

            pin(map, at, { kind: kinds[stop.result] ?? 'pending', label: mark, title, rough: stop.rough });
            places.push(at);
        }

        // The route as it was planned: the depot, then the stores in order. Straight lines, not roads.
        const line = places;

        map.on('load', () => {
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

            fitTo(map, places);
        });

        // Before the style is ready too, so the first picture is already in the right place.
        fitTo(map, places);
    });
};

export default start;
