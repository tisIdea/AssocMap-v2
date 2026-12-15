import { findCard } from './id-detection.js';

// Guide the applicant with lightweight camera-frame checks; this does not verify identity.
export function createLiveScanner(root, loadScanner) {
    const overlay = root.querySelector('[data-id-live-outline]');
    const guidance = root.querySelector('[data-id-live-guidance]');
    const frame = document.createElement('canvas');
    const context = frame.getContext('2d', { willReadFrequently: true });
    let generation = 0;
    let timer = null;

    function message(text) {
        if (guidance.textContent !== text) guidance.textContent = text;
    }
    function stop() {
        generation++;
        if (timer !== null) clearTimeout(timer);
        timer = null;
        overlay.width = 0;
        overlay.height = 0;
        frame.width = 0;
        frame.height = 0;
    }
    function lighting() {
        const pixels = context.getImageData(0, 0, frame.width, frame.height).data;
        let total = 0, clipped = 0, samples = 0;
        for (let index = 0; index < pixels.length; index += 64) {
            const light = .299*pixels[index] + .587*pixels[index+1] + .114*pixels[index+2];
            total += light; samples++;
            if (light > 248) clipped++;
        }
        return { brightness: total / samples, glare: clipped / samples };
    }
    function draw(points, estimated) {
        overlay.width = frame.width;
        overlay.height = frame.height;
        const ctx = overlay.getContext('2d');
        if (!points) return;
        ctx.strokeStyle = estimated ? '#ffcb57' : '#33efa2'; ctx.lineWidth = Math.max(3, frame.width / 180);
        ctx.beginPath();
        points.forEach((point, index) => index ? ctx.lineTo(point.x, point.y) : ctx.moveTo(point.x, point.y));
        ctx.closePath(); ctx.stroke();
        for (const point of points) { ctx.beginPath(); ctx.arc(point.x, point.y, Math.max(4, frame.width / 100), 0, 2 * Math.PI); ctx.fillStyle = '#fff'; ctx.fill(); ctx.stroke(); }
    }
    function inspectFrame(video, cv, tool) {
        if (!video.videoWidth || !video.videoHeight) return;
        const scale = Math.min(1, 640 / Math.max(video.videoWidth, video.videoHeight));
        frame.width = Math.round(video.videoWidth * scale);
        frame.height = Math.round(video.videoHeight * scale);
        context.drawImage(video, 0, 0, frame.width, frame.height);
        const light = lighting();
        const card = findCard(frame, cv, tool);
        draw(card?.points, card?.estimated);
        showGuidance(light, card);
    }
    function showGuidance(light, card) {
        if (light.brightness < 45) return message('Move to a brighter place and keep all four corners visible.');
        if (light.glare > .60) return message('Reduce glare by changing the angle or moving away from direct light.');
        showCardGuidance(card);
    }
    function showCardGuidance(card) {
        if (!card) return message('Place the entire ID against a plain background with all four corners visible.');
        if (card.fraction < .10) return message('Move the ID closer while keeping all four corners visible.');
        if (card.points.some(touchesFrameEdge)) return message('Move the ID away slightly so all corners fit in view.');
        if (card.estimated) return message('Possible outline. Check all four corners and hold steady.');
        return message('Outline detected. Hold steady and take a clear photo.');
    }
    function touchesFrameEdge({ x, y }) {
        const nearHorizontalEdge = x < 4 || x > frame.width - 5;
        const nearVerticalEdge = y < 4 || y > frame.height - 5;
        return nearHorizontalEdge || nearVerticalEdge;
    }
    async function start(video) {
        stop();
        const current = generation;
        message('Preparing the camera guide…');
        try {
            const { cv, tool } = await loadScanner();
            if (current !== generation) return;
            const tick = () => {
                if (current !== generation) return;
                try {
                    inspectFrame(video, cv, tool);
                } catch (_) {
                    message('Keep the ID well lit and fully visible, then take a photo.');
                }
                timer = setTimeout(tick, 400);
            };
            tick();
        } catch (_) {
            if (current === generation) message('Live outline is unavailable. You can still take a photo or choose an image.');
        }
    }
    return { start, stop };
}


