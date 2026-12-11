/**
 * One trip: the signature pad of the Dispatch card. The drawing is sent as a PNG data URL in the
 * form's hidden `signature` field; the server checks that it really is a PNG.
 */
const start = () => {
    const form = document.querySelector('#page-root [data-signature-form]');

    if (!form) {
        return;
    }

    const canvas = form.querySelector('canvas');
    const field = form.querySelector('input[name="signature"]');
    const clear = form.querySelector('[data-signature-clear]');
    const pen = canvas.getContext('2d');
    let drawing = false;
    let signed = false;

    pen.lineWidth = 2.5;
    pen.lineCap = 'round';
    pen.strokeStyle = '#111827';

    // The canvas is drawn at 600x180 but shown at the width of the screen.
    const point = (event) => {
        const box = canvas.getBoundingClientRect();

        return [(event.clientX - box.left) * (canvas.width / box.width), (event.clientY - box.top) * (canvas.height / box.height)];
    };

    canvas.addEventListener('pointerdown', (event) => {
        drawing = true;
        canvas.setPointerCapture(event.pointerId);
        pen.beginPath();
        pen.moveTo(...point(event));
    });

    canvas.addEventListener('pointermove', (event) => {
        if (!drawing) {
            return;
        }

        pen.lineTo(...point(event));
        pen.stroke();
        signed = true;
    });

    ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { drawing = false; }));

    clear.addEventListener('click', () => {
        pen.clearRect(0, 0, canvas.width, canvas.height);
        signed = false;
    });

    form.addEventListener('submit', () => {
        // Left empty, the server answers "The driver has to sign first."
        field.value = signed ? canvas.toDataURL('image/png') : '';
    });
};

export default start;
