export function streetLevelUrl(point) {
    const { lat, lng } = point ?? {};
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) {
        return null;
    }

    // Google uses latitude,longitude. The public GeoJSON feed sends longitude,latitude.
    const url = new URL('https://www.google.com/maps/@');
    url.search = new URLSearchParams({ api: '1', map_action: 'pano', viewpoint: `${lat},${lng}` });
    return url.href;
}
