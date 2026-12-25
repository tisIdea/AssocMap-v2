import assert from 'node:assert/strict';
import { test } from 'node:test';
import { emphasizeTerrain, keepLabelsUpright, publicStyles, useStaticSatelliteTiles } from '../resources/js/public-map-styles.js';

test('terrain emphasizes relief and contours while preserving settlement labels', () => {
    const shade = { type: 'fill', 'source-layer': 'hillshade', paint: {} };
    const contour = { type: 'line', 'source-layer': 'contour', paint: {} };
    const road = { type: 'line', 'source-layer': 'road', paint: { 'line-width': 3 } };
    const poi = { type: 'symbol', 'source-layer': 'poi_label', minzoom: 12, paint: {} };
    const town = { type: 'symbol', 'source-layer': 'place_label', paint: {} };
    emphasizeTerrain({ layers: [shade, contour, road, poi, town] });
    assert.equal(shade.paint['fill-color'][0], 'interpolate');
    assert.equal(contour.paint['line-opacity'].at(-1), 0.7);
    assert.deepEqual(road.paint, { 'line-width': 3, 'line-opacity': 0.65 });
    assert.equal(poi.minzoom, 14);
    assert.equal(poi.paint['text-opacity'], 0.6);
    assert.deepEqual(town.paint, {});
});

test('public styles include Outdoors terrain and align map labels to the viewport', () => {
    assert.deepEqual(Object.keys(publicStyles), ['street', 'detailed', 'satellite', 'terrain']);
    assert.equal(publicStyles.terrain, 'outdoors-v12');
    const road = { type: 'line', layout: { 'line-cap': 'round' } };
    const city = { type: 'symbol', layout: { 'text-field': '{name}' } };
    const shield = { type: 'symbol', layout: {
        'text-field': '{ref}', 'icon-image': 'shield', 'symbol-placement': 'line',
        'text-keep-upright': true, 'icon-keep-upright': true,
    } };
    keepLabelsUpright({ layers: [road, city, shield] });
    assert.deepEqual(road.layout, { 'line-cap': 'round' });
    assert.equal(city.layout['text-rotation-alignment'], 'viewport');
    assert.equal(shield.layout['text-rotation-alignment'], 'viewport');
    assert.equal(shield.layout['icon-rotation-alignment'], 'viewport');
    assert.equal(shield.layout['symbol-placement'], 'line');
    assert.equal(shield.layout['text-keep-upright'], undefined);
    assert.equal(shield.layout['icon-keep-upright'], undefined);
});

test('satellite uses 512 px imagery-only tiles and preserves the vector source', () => {
    const vector = { type: 'vector', url: 'mapbox://mapbox.mapbox-streets-v8' };
    const style = { sources: {
        imagery: { type: 'raster', url: 'mapbox://mapbox.satellite' },
        vector,
    } };
    useStaticSatelliteTiles(style, 'test token');
    assert.equal(style.sources.imagery.url, undefined);
    assert.equal(style.sources.imagery.tileSize, 512);
    assert.match(style.sources.imagery.tiles[0], /satellite-v9\/tiles\/512\/\{z\}\/\{x\}\/\{y\}\?access_token=test%20token$/);
    assert.equal(style.sources.vector, vector);
});
