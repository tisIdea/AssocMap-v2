export const initializationTimeout = 20_000;

export async function withDeadline(task, milliseconds, signal) {
    let timer;
    let cancel;
    const deadline = new Promise((_, reject) => {
        timer = setTimeout(() => reject(new DOMException('Scan timed out.', 'TimeoutError')), milliseconds);
        cancel = () => reject(signal.reason);
        if (signal?.aborted) cancel();
        else signal?.addEventListener('abort', cancel, { once: true });
    });
    try {
        return await Promise.race([task, deadline]);
    } finally {
        clearTimeout(timer);
        signal?.removeEventListener('abort', cancel);
    }
}

export async function initializeIdWorker(createWorker, base, signal) {
    // Some Tesseract language and initialization errors only reach errorHandler.
    let fail;
    const failure = new Promise((_, reject) => { fail = reject; });
    const pending = createWorker('eng', 1, {
        workerPath: `${base}/worker.min.js`,
        workerBlobURL: false,
        corePath: `${base}/core`,
        langPath: `${base}/lang`,
        cacheMethod: 'none',
        errorHandler: () => fail(new Error('Could not initialize local ID recognition.')),
    });
    try {
        return await withDeadline(Promise.race([pending, failure]), initializationTimeout, signal);
    } catch (error) {
        // A worker that finishes loading after cancellation must never read the image.
        pending.then(worker => worker.terminate()).catch(() => {});
        throw error;
    }
}
