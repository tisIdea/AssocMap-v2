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
        for (const pass of [0, 1]) {
            cv.Canny(blurred, edges, pass ? 25 : 50, pass ? 100 : 180);
            if (pass) cv.morphologyEx(edges, edges, cv.MORPH_CLOSE, kernel);
            const contours = new cv.MatVector();
            const hierarchy = new cv.Mat();
            try {
                cv.findContours(edges, contours, hierarchy, cv.RETR_LIST, cv.CHAIN_APPROX_SIMPLE);
                for (let index = 0; index < contours.size(); index++) {
                    const contour = contours.get(index);
                    const polygon = new cv.Mat();
                    try {
                        const area = Math.abs(cv.contourArea(contour));
                        const fraction = area / imageArea;
                        if (fraction < .035 || fraction > .88) continue;
                        cv.approxPolyDP(contour, polygon, .025 * cv.arcLength(contour, true), true);
                        if (polygon.rows < 4 || polygon.rows > 8 || !cv.isContourConvex(polygon)) continue;
                        const corner = tool.getCornerPoints(polygon);
                        const points = [corner.topLeftCorner, corner.topRightCorner, corner.bottomRightCorner, corner.bottomLeftCorner];
                        if (!points.every(Boolean)) continue;
                        const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
                        const width = (distance(points[0], points[1]) + distance(points[3], points[2])) / 2;
                        const height = (distance(points[0], points[3]) + distance(points[1], points[2])) / 2;
                        if (height < 20 || width / height < 1.15 || width / height > 2.4) continue;
                        const estimated = polygon.rows !== 4 || pass === 1;
                        const score = fraction * (estimated ? .85 : 1);
                        if (!best || score > best.score) best = { points, fraction, estimated, score };
                    } finally { polygon.delete(); contour.delete(); }
                }
            } finally { contours.delete(); hierarchy.delete(); }
        }
        // jscanify's full contour pass is a fallback when the stricter polygon pass fails.
        if (!best && typeof tool.findPaperContour === 'function') {
            const contour = tool.findPaperContour(image);
            try {
                if (contour) {
                    const fraction = Math.abs(cv.contourArea(contour)) / imageArea;
                    const corner = tool.getCornerPoints(contour);
                    const points = [corner.topLeftCorner, corner.topRightCorner, corner.bottomRightCorner, corner.bottomLeftCorner];
                    if (fraction >= .08 && fraction <= .88 && points.every(Boolean)) {
                        const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
                        const width = (distance(points[0], points[1]) + distance(points[3], points[2])) / 2;
                        const height = (distance(points[0], points[3]) + distance(points[1], points[2])) / 2;
                        if (height >= 20 && width / height >= 1.15 && width / height <= 2.4 && fraction * imageArea / (width * height) >= .55) {
                            best = { points, fraction, estimated: true, score: fraction * .8 };
                        }
                    }
                }
            } finally { contour?.delete(); }
        }
        return best;
    } finally { image.delete(); gray.delete(); blurred.delete(); edges.delete(); kernel.delete(); }
}

// For nearly level cards, avoid warping slightly inaccurate corners into distorted text.
export function levelCardBounds(points, imageWidth, imageHeight) {
    const [tl, tr, br, bl] = points;
    const left = Math.min(...points.map(point => point.x));
    const right = Math.max(...points.map(point => point.x));
    const top = Math.min(...points.map(point => point.y));
    const bottom = Math.max(...points.map(point => point.y));
    const width = right - left, height = bottom - top;
    if (width <= 0 || height <= 0 || Math.max(Math.abs(tl.y - tr.y), Math.abs(bl.y - br.y)) / height > .10 ||
        Math.max(Math.abs(tl.x - bl.x), Math.abs(tr.x - br.x)) / width > .10) return null;
    const x = Math.max(0, Math.floor(left - width * .035));
    const y = Math.max(0, Math.floor(top - height * .06));
    return { x, y, width: Math.min(imageWidth, Math.ceil(right + width * .035)) - x,
        height: Math.min(imageHeight, Math.ceil(bottom + height * .06)) - y };
}
