export const publicStyles = {
    street: 'light-v11',
    detailed: 'streets-v12',
    satellite: 'satellite-streets-v12',
    terrain: 'outdoors-v12',
};

export function emphasizeTerrain(style) {
    const reliefColors = (shadow, highlight) => ['match', ['get', 'class'], 'shadow', shadow, highlight];
    for (const layer of style.layers) {
        const source = layer['source-layer'];
        if (source === 'hillshade' && layer.type === 'fill') {
            // Extend relief contrast into the regional view while keeping detail visible at street zoom.
            layer.paint['fill-color'] = ['interpolate', ['linear'], ['zoom'],
                9, reliefColors('rgba(54, 77, 45, 0.34)', 'rgba(245, 242, 213, 0.30)'),
                15, reliefColors('rgba(54, 77, 45, 0.26)', 'rgba(245, 242, 213, 0.22)'),
                17, reliefColors('rgba(54, 77, 45, 0.12)', 'rgba(245, 242, 213, 0.10)')];
        } else if (source === 'contour' && layer.type === 'line') {
            layer.paint['line-color'] = '#66553c';
            layer.paint['line-opacity'] = ['match', ['get', 'index'], [1, 2], 0.43, 0.7];
            layer.paint['line-width'] = ['match', ['get', 'index'], [1, 2], 0.6, 1.1];
        } else if (source === 'road' && layer.type === 'line') {
            layer.paint['line-opacity'] = 0.65;
        } else if (source === 'poi_label' && layer.type === 'symbol') {
            layer.minzoom = Math.max(layer.minzoom ?? 0, 14);
            layer.paint['text-opacity'] = 0.6;
        }
    }
}

export function useStaticSatelliteTiles(style, token) {
    for (const [name, source] of Object.entries(style.sources)) {
        if (source.type !== 'raster' || source.url !== 'mapbox://mapbox.satellite') continue;
        // The limited-access token supports Static Tiles. Use an imagery-only style
        // here so the vector labels from Satellite Streets stay independently readable.
        const { url, ...options } = source;
        style.sources[name] = {
            ...options,
            tileSize: 512,
            tiles: [`https://api.mapbox.com/styles/v1/mapbox/satellite-v9/tiles/512/{z}/{x}/{y}?access_token=${encodeURIComponent(token)}`],
            attribution: '© <a href="https://www.maxar.com/">Maxar</a>',
        };
    }
}

export function keepLabelsUpright(style) {
    for (const layer of style.layers) {
        if (layer.type !== 'symbol' || !layer.layout) continue;
        const layout = layer.layout;
        if (layout['text-field'] !== undefined) {
            layout['text-rotation-alignment'] = 'viewport';
            layout['text-rotate'] = 0;
            delete layout['text-keep-upright'];
        }
        if (layout['icon-image'] !== undefined) {
            layout['icon-rotation-alignment'] = 'viewport';
            layout['icon-rotate'] = 0;
            delete layout['icon-keep-upright'];
        }
    }
    return style;
}
