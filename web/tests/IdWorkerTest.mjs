import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeIdWorker, withDeadline } from '../resources/js/id-worker.js';

const base = 'http://localhost/vendor/id-processing';
const never = new Promise(() => {});

test('initializes English OCR from local assets and clears the timer', async () => {
    const worker = {};
    const result = await initializeIdWorker(async (language, engine, options) => {
        assert.equal(language, 'eng');
        assert.equal(engine, 1);
        assert.equal(options.workerPath, base + '/worker.min.js');
        assert.equal(options.corePath, base + '/core');
        assert.equal(options.langPath, base + '/lang');
        return worker;
    }, base);
    assert.equal(result, worker);
});

test('handles rejected initialization and callback-only language errors', async () => {
    const failure = new Error('Worker unavailable');
    await assert.rejects(initializeIdWorker(() => Promise.reject(failure), base), failure);
    await assert.rejects(initializeIdWorker((language, engine, options) => {
        options.errorHandler('Missing language');
        return never;
    }, base), /initialize local ID recognition/);
});

test('times out at 20 seconds and terminates a worker that arrives late', async t => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    let ready;
    let terminated = false;
    const pending = new Promise(resolve => { ready = resolve; });
    const result = initializeIdWorker(() => pending, base);
    const rejection = assert.rejects(result, { name: 'TimeoutError' });
    t.mock.timers.tick(19_999);
    assert.equal(await Promise.race([result, 'still waiting']), 'still waiting');
    t.mock.timers.tick(1);
    await rejection;
    ready({ terminate: () => { terminated = true; } });
    await pending;
    assert.equal(terminated, true);
});

test('cancellation stops waiting during initialization and recognition', async () => {
    const controller = new AbortController();
    const loading = initializeIdWorker(() => never, base, controller.signal);
    const reading = withDeadline(never, 60_000, controller.signal);
    controller.abort();
    await Promise.all([loading, reading].map(task => assert.rejects(task, { name: 'AbortError' })));
});
