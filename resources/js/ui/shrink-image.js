// A phone photo is several MB and takes long to send; at this size a receipt still reads well.
// Shared by the trip page (stop files) and every upload dialog (ui/work.js).
const PICTURE_SIDE = 2000;
export const SMALL_ENOUGH = 500 * 1024;

// Pictures this function would leave alone anyway: a PDF, or a picture already small.
export const worthShrinking = (file) => file.type.startsWith('image/') && file.size > SMALL_ENOUGH;

// The picture at a smaller size, as a JPEG; the file itself when that is no gain or it cannot be read.
export const shrink = async (file) => {
    if (!worthShrinking(file)) {
        return file;
    }

    try {
        // Turned the way the camera held it, or a portrait photo would arrive on its side.
        const image = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, PICTURE_SIDE / Math.max(image.width, image.height));
        const canvas = document.createElement('canvas');

        canvas.width = Math.round(image.width * scale);
        canvas.height = Math.round(image.height * scale);

        const pen = canvas.getContext('2d');

        // A JPEG has no see-through: without this a transparent PNG turns black.
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, canvas.width, canvas.height);
        pen.drawImage(image, 0, 0, canvas.width, canvas.height);
        image.close();

        const small = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.82));

        return small && small.size < file.size
            ? new File([small], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: file.lastModified })
            : file;
    } catch {
        return file;
    }
};
