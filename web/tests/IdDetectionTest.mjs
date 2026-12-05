import assert from 'node:assert/strict';
import { findCard } from '../resources/js/id-detection.js';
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
console.log('Card outlines, estimated corners, blank frames, and cleanup passed.');
