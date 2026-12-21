export function mapboxTileUrl(token, style, { highDensity = false } = {}) {
    if (!token || !['streets-v12', 'satellite-streets-v12'].includes(style)) return null;
    const size = style === 'satellite-streets-v12' ? 512 : 256;
    const density = highDensity ? '@2x' : '';
    return `https://api.mapbox.com/styles/v1/mapbox/${style}/tiles/${size}/{z}/{x}/{y}${density}?access_token=${encodeURIComponent(token)}`;
}
