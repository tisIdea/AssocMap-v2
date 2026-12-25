import assert from 'node:assert/strict';
import { test } from 'node:test';
import { connectCompass } from '../resources/js/public-map-compass.js';

test('the compass arrows rotate in opposite directions and the needle follows', () => {
    const needle = { style: {} };
    const clockwise = new EventTarget();
    const counterclockwise = new EventTarget();
    const controls = {
        '[data-compass-needle]': needle,
        '[data-compass-clockwise]': clockwise,
        '[data-compass-counterclockwise]': counterclockwise,
    };
    const compass = { hidden: true, querySelector: (selector) => controls[selector] };
    let bearing = 0;
    let update;
    const map = {
        on: (event, callback) => { update = callback; },
        getBearing: () => bearing,
        rotateTo: (value) => {
            bearing = value > 180 ? value - 360 : value;
            update();
        },
    };
    const reset = connectCompass(compass, map);
    assert.equal(compass.hidden, false);
    clockwise.dispatchEvent(new Event('click'));
    assert.equal(bearing, 15);
    assert.equal(needle.style.rotate, '15deg');
    counterclockwise.dispatchEvent(new Event('click'));
    counterclockwise.dispatchEvent(new Event('click'));
    assert.equal(bearing, -15);
    assert.equal(needle.style.rotate, '-15deg');
    reset();
    assert.equal(needle.style.rotate, '0deg');
});
