// Checks card detection, fallback outlines, and OpenCV resource cleanup.
import assert from 'node:assert/strict';
import { findCard, levelCardBounds } from '../resources/js/id-detection.js';
function setup(rows) {
    let created = 0, deleted = 0;
    class Mat { constructor() { created++; this.rows = 0; } delete() { deleted++; } }
    class MatVector extends Mat { size() { return rows ? 1 : 0; } get() { const contour = new Mat(); contour.rows = rows; return contour; } }
    const cv = { Mat, MatVector, MORPH_RECT: 1, COLOR_RGBA2GRAY: 2, MORPH_CLOSE: 3, RETR_LIST: 4, CHAIN_APPROX_SIMPLE: 5,
        Size: class { constructor(width,height){this.width=width;this.height=height;} },
        imread: () => new Mat(), getStructuringElement: () => new Mat(), cvtColor(){}, GaussianBlur(){}, Canny(){}, morphologyEx(){}, findContours(){},
        contourArea: () => 20000, arcLength: () => 600, approxPolyDP: (contour, polygon) => {polygon.rows=contour.rows;}, isContourConvex: () => true };
    const tool = {getCornerPoints: () => ({topLeftCorner:{x:50,y:30},topRightCorner:{x:250,y:30},bottomRightCorner:{x:250,y:130},bottomLeftCorner:{x:50,y:130}})};
    return { cv, tool, counts: () => [created, deleted] };
}
for (const rows of [4, 7, 0]) {
    const test = setup(rows);
    const result = findCard({width:400,height:200}, test.cv, test.tool);
    if (rows === 0) assert.equal(result, null);
    else { assert.equal(result.points.length,4); assert.equal(result.estimated,rows===7); }
    assert.deepEqual(test.counts()[0], test.counts()[1], 'all OpenCV objects should be released');
}
const fallback = setup(0);
fallback.tool.findPaperContour = () => new fallback.cv.Mat();
const jscanifyResult = findCard({width:400,height:200}, fallback.cv, fallback.tool);
assert.equal(jscanifyResult.estimated, true, 'use jscanify when the stricter polygon pass finds nothing');
assert.equal(fallback.counts()[0], fallback.counts()[1], 'release the fallback contour');
const bounds = levelCardBounds([{x:20,y:30},{x:450,y:25},{x:455,y:300},{x:10,y:305}], 474, 358);
assert.ok(bounds && bounds.x < 20 && bounds.y < 25 && bounds.width <= 474 && bounds.height <= 358);
assert.equal(levelCardBounds([{x:20,y:90},{x:450,y:25},{x:455,y:300},{x:10,y:305}], 474, 358), null);
console.log('Card outlines, estimated corners, blank frames, and cleanup passed.');
