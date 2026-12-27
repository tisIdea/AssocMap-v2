// Run after npm run build. Pass --demo to also check the private loopback server.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { gunzipSync } from 'node:zlib';

const model = 'lang/eng.traineddata.gz';
const assets = ['opencv.js', 'jscanify.js', 'worker.min.js', model];
for (const variant of ['', '-simd', '-relaxedsimd']) {
    for (const engine of ['', '-lstm']) {
        assets.push(`core/tesseract-core${variant}${engine}.wasm.js`);
    }
}

for (const asset of assets) {
    const path = '/vendor/id-processing/' + asset;
    const file = readFileSync(new URL('../public' + path, import.meta.url));
    assert.ok(file.length, 'Empty asset ' + asset);
    if (asset === model) {
        const installed = readFileSync(new URL('../node_modules/@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', import.meta.url));
        assert.ok(file.equals(installed), 'English model differs from installed package');
        assert.ok(gunzipSync(file).length, 'Empty English model');
    }
    if (process.argv.includes('--demo')) {
        const response = await fetch('http://127.0.0.1:8017' + path, {
            redirect: 'error', signal: AbortSignal.timeout(20_000),
        });
        assert.equal(response.status, 200, path);
        if (asset === model) assert.equal(response.headers.get('content-type'), 'application/gzip');
        assert.ok(Buffer.from(await response.arrayBuffer()).equals(file), 'HTTP content differs for ' + path);
        console.log(response.status, path, file.length, 'bytes');
    }
}
console.log('Verified', assets.length, 'local ID scanning assets.');
