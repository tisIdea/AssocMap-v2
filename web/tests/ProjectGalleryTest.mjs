import assert from 'node:assert/strict';
import test from 'node:test';
import { checkPhoto } from '../resources/js/project-photo-manager.js';

const jpeg = [255, 216, 255];
const png = [137, 80, 78, 71, 13, 10, 26, 10];

function photo(name, type, header, size = header.length) {
    const file = new Blob([Uint8Array.from(header)], { type });
    Object.defineProperties(file, { name: { value: name }, size: { value: size } });
    return file;
}

test('gallery rejects unsupported types, mismatched signatures and oversized images before decoding', async () => {
    for (const extension of ['gif', 'webp', 'pdf', 'heic', 'svg']) {
        await assert.rejects(checkPhoto(photo('capture.' + extension, 'image/jpeg', jpeg)), /Choose a JPG/);
    }
    await assert.rejects(checkPhoto(photo('capture.jpg', 'image/png', png)), /Choose a JPG/);
    await assert.rejects(checkPhoto(photo('capture.png', 'image/png', jpeg)), /does not match/);
    await assert.rejects(checkPhoto(photo('capture.jpeg', 'image/jpeg', jpeg, 8388609)), /8 MB/);
});

test('gallery checks the decoded dimensions and permits exactly eight MiB', async t => {
    class Preview {
        naturalWidth = 4000;
        naturalHeight = 3000;
        async decode() {}
    }
    globalThis.Image = Preview;
    t.after(() => { delete globalThis.Image; });
    const valid = photo('capture.JPEG', 'image/jpeg', jpeg, 8388608);
    assert.ok(await checkPhoto(valid) instanceof Preview);
    assert.ok(await checkPhoto(photo('capture.png', 'image/png', png)) instanceof Preview);
    Preview.prototype.decode = function () { this.naturalHeight++; };
    await assert.rejects(checkPhoto(valid), /12 million/);
    Preview.prototype.decode = () => Promise.reject(Error());
    await assert.rejects(checkPhoto(valid), /readable/);
});
