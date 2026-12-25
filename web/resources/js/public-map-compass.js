export function connectCompass(compass, map, animate = false) {
    const needle = compass.querySelector('[data-compass-needle]');
    const counterclockwise = compass.querySelector('[data-compass-counterclockwise]');
    const clockwise = compass.querySelector('[data-compass-clockwise]');
    let target = map.getBearing();

    function rotateBy(degrees) {
        // Accumulate rapid clicks against the intended bearing, even during an ease.
        target = ((target + degrees) % 360 + 360) % 360;
        map.rotateTo(target, animate ? 220 : 0);
    }

    // Sync the needle after a rotation or a reset from the separate map control.
    map.on('rotate', () => { needle.style.rotate = `${map.getBearing()}deg`; });
    counterclockwise.addEventListener('click', () => rotateBy(-15));
    clockwise.addEventListener('click', () => rotateBy(15));
    compass.hidden = false;

    return () => {
        target = 0;
        map.rotateTo(target, 0);
    };
}
