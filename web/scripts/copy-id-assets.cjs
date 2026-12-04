// Copy browser-only scanning assets so images never leave the application for processing.
const fs = require('node:fs');
const path = require('node:path');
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
copy('@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', 'lang/eng.traineddata.gz');
for (const name of fs.readdirSync(path.join(root, 'node_modules/tesseract.js-core'))) {
    if (/^tesseract-core.*\.wasm\.js$/.test(name)) copy(`tesseract.js-core/${name}`, `core/${name}`);
}
