function cardDimensions(points) {
    const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
    return {
        width: (distance(points[0], points[1]) + distance(points[3], points[2])) / 2,
        height: (distance(points[0], points[3]) + distance(points[1], points[2])) / 2,
    };
}

const contourPasses = [
    { low: 50, high: 180, closeGaps: false },
    { low: 25, high: 100, closeGaps: true },
];

// Find card-shaped contours, including edges with small gaps caused by lighting or fingers.
export function findCard(canvas, cv, tool) {
    const image = cv.imread(canvas);
    const gray = new cv.Mat();
    const blurred = new cv.Mat();
    const edges = new cv.Mat();
    const kernel = cv.getStructuringElement(cv.MORPH_RECT, new cv.Size(7, 7));
    const imageArea = canvas.width * canvas.height;
    let best = null;
    try {
        cv.cvtColor(image, gray, cv.COLOR_RGBA2GRAY);
        cv.GaussianBlur(gray, blurred, new cv.Size(3, 3), 0);
        for (const { low, high, closeGaps } of contourPasses) {
            cv.Canny(blurred, edges, low, high);
            if (closeGaps) cv.morphologyEx(edges, edges, cv.MORPH_CLOSE, kernel);
            best = bestContour(edges, cv, tool, { imageArea, closeGaps, best });
        }
        // jscanify's full contour pass is a fallback when the stricter polygon pass fails.
        best ??= fallbackContour(image, cv, tool, imageArea);
        return best;
    } finally { image.delete(); gray.delete(); blurred.delete(); edges.delete(); kernel.delete(); }
}

function bestContour(edges, cv, tool, { imageArea, closeGaps, best }) {
    const contours = new cv.MatVector();
    const hierarchy = new cv.Mat();
    try {
        cv.findContours(edges, contours, hierarchy, cv.RETR_LIST, cv.CHAIN_APPROX_SIMPLE);
        for (let index = 0; index < contours.size(); index++) {
            const contour = contours.get(index);
            const candidate = polygonCandidate(contour, cv, tool, { imageArea, closeGaps });
            if (!candidate) continue;
            if (!best || candidate.score > best.score) best = candidate;
        }
        return best;
    } finally { contours.delete(); hierarchy.delete(); }
}

function polygonCandidate(contour, cv, tool, { imageArea, closeGaps }) {
    const polygon = new cv.Mat();
    try {
        const fraction = Math.abs(cv.contourArea(contour)) / imageArea;
        if (fraction < .035 || fraction > .88) return null;
        cv.approxPolyDP(contour, polygon, .025 * cv.arcLength(contour, true), true);
        if (!isCardPolygon(polygon, cv)) return null;
        const points = orderedCorners(tool.getCornerPoints(polygon));
        if (!points.every(Boolean) || !plausibleCard(cardDimensions(points))) return null;
        const estimated = polygon.rows !== 4 || closeGaps;
        const score = fraction * (estimated ? .85 : 1);
        return { points, fraction, estimated, score };
    } finally { polygon.delete(); contour.delete(); }
}

function isCardPolygon(polygon, cv) {
    if (polygon.rows < 4 || polygon.rows > 8) return false;
    return cv.isContourConvex(polygon);
}

function orderedCorners(corner) {
    return [corner.topLeftCorner, corner.topRightCorner, corner.bottomRightCorner, corner.bottomLeftCorner];
}

function plausibleCard({ width, height }) {
    const ratio = width / height;
    return !(height < 20 || ratio < 1.15 || ratio > 2.4);
}

function fallbackContour(image, cv, tool, imageArea) {
    if (typeof tool.findPaperContour !== 'function') return null;
    const contour = tool.findPaperContour(image);
    try {
        if (!contour) return null;
        const fraction = Math.abs(cv.contourArea(contour)) / imageArea;
        const points = orderedCorners(tool.getCornerPoints(contour));
        if (!fallbackFits(points, fraction, imageArea)) return null;
        return { points, fraction, estimated: true, score: fraction * .8 };
    } finally { contour?.delete(); }
}

function fallbackFits(points, fraction, imageArea) {
    const validFraction = fraction >= .08 && fraction <= .88;
    if (!validFraction || !points.every(Boolean)) return false;
    const { width, height } = cardDimensions(points);
    const ratio = width / height;
    const validRatio = ratio >= 1.15 && ratio <= 2.4;
    return height >= 20 && validRatio && fraction * imageArea / (width * height) >= .55;
}

// For nearly level cards, avoid warping slightly inaccurate corners into distorted text.
export function levelCardBounds(points, imageWidth, imageHeight) {
    const [tl, tr, br, bl] = points;
    const left = Math.min(...points.map(point => point.x));
    const right = Math.max(...points.map(point => point.x));
    const top = Math.min(...points.map(point => point.y));
    const bottom = Math.max(...points.map(point => point.y));
    const width = right - left, height = bottom - top;
    if (width <= 0 || height <= 0) return null;
    const horizontalTilt = Math.max(Math.abs(tl.y - tr.y), Math.abs(bl.y - br.y)) / height;
    const verticalTilt = Math.max(Math.abs(tl.x - bl.x), Math.abs(tr.x - br.x)) / width;
    if (horizontalTilt > .10 || verticalTilt > .10) return null;
    const x = Math.max(0, Math.floor(left - width * .035));
    const y = Math.max(0, Math.floor(top - height * .06));
    return { x, y, width: Math.min(imageWidth, Math.ceil(right + width * .035)) - x,
        height: Math.min(imageHeight, Math.ceil(bottom + height * .06)) - y };
}
