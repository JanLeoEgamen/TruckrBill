/**
 * The device tier. The head script (layouts/theme-script) puts `data-perf="lite"` on <html> before the first
 * paint for a phone, a tablet or a weak / data saving device, and "full" for a computer. CSS reads the
 * attribute (the "lite" block at the end of app.css); scripts ask here, so a phone is not given animations it
 * paints slowly. Read each time, never cached: the attribute is the one source.
 *
 * `watchFrames()` is the safety net for the devices the head script cannot recognise (an old laptop, a busy
 * browser, a low power mode): it times the frames of a page change and, when two changes in a row were
 * choppy, switches the tier to lite and remembers it (`truckrbill.perf.auto`). Never the other way: a device
 * that was slow once is not promised a heavy page again. A tier chosen by hand (?perf=) is never overridden.
 */
const AUTO = 'truckrbill.perf.auto';
const SLOW_FRAME_MS = 28; // an average above this is below about 35 frames a second
const SAMPLE_MS = 600;
const STRIKES = 2;

export const isLite = () => document.documentElement.getAttribute('data-perf') === 'lite';

let strikes = 0;

const forcedByHand = () => {
    try {
        return Boolean(localStorage.getItem('truckrbill.perf'));
    } catch (error) {
        return false;
    }
};

/** Call as a page change starts. Costs nothing once the page is lite, or when someone chose the tier. */
export const watchFrames = () => {
    if (isLite() || forcedByHand() || document.hidden || !window.requestAnimationFrame) {
        return;
    }

    const started = performance.now();
    let last = started;
    let total = 0;
    let frames = 0;

    const step = (now) => {
        const gap = now - last;

        last = now;

        // A frame of more than a quarter of a second is a paused tab or a dialog, not the page's fault.
        if (document.hidden || gap > 250) {
            return;
        }

        total += gap;
        frames += 1;

        if (now - started < SAMPLE_MS) {
            requestAnimationFrame(step);

            return;
        }

        strikes = total / frames > SLOW_FRAME_MS ? strikes + 1 : 0;

        if (strikes >= STRIKES) {
            document.documentElement.setAttribute('data-perf', 'lite');

            try {
                localStorage.setItem(AUTO, 'lite');
            } catch (error) {
                // Not remembered: the next visit measures again.
            }
        }
    };

    requestAnimationFrame(step);
};
