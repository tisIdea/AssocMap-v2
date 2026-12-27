// Copy browser-only scanning assets so images never leave the application for processing.
const fs = require('node:fs');
const path = require('node:path');
const { gunzipSync } = require('node:zlib');
const root = path.resolve(__dirname, '..');
const destination = path.join(root, 'public/vendor/id-processing');
function copy(from, to) {
    const target = path.join(destination, to);
    fs.mkdirSync(path.dirname(target), { recursive: true });
    fs.copyFileSync(path.join(root, 'node_modules', from), target);
}
copy('@techstark/opencv-js/dist/opencv.js', 'opencv.js');
fs.mkdirSync(destination, { recursive: true });
fs.copyFileSync(path.join(root, 'resources/vendor/jscanify/jscanify.js'), path.join(destination, 'jscanify.js'));
fs.copyFileSync(path.join(root, 'resources/vendor/jscanify/LICENSE'), path.join(destination, 'jscanify-LICENSE'));
copy('tesseract.js/dist/worker.min.js', 'worker.min.js');
const model = 'lang/eng.traineddata.gz';
copy('@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', model);
if (!gunzipSync(fs.readFileSync(path.join(destination, model))).length) {
    throw new Error('The local English OCR model is empty.');
}
// Tesseract selects a core at runtime based on browser SIMD support.
for (const variant of ['', '-simd', '-relaxedsimd']) {
    for (const engine of ['', '-lstm']) {
        const name = `tesseract-core${variant}${engine}.wasm.js`;
        copy(`tesseract.js-core/${name}`, `core/${name}`);
    }
}
