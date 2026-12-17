import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

const processor = readFileSync(new URL('../resources/js/id-processor.js', import.meta.url), 'utf8')
    .replace(/^import .*;$/gm, '');

function scanFeedback(local) {
    const listeners = {};
    const status = { dataset: {} };
    const root = {
        dataset: { idSide: 'front' },
        hasAttribute: name => local && name === 'data-id-debug',
        querySelector: selector => selector === '[data-id-status]' ? status : {},
    };
    const diagnostics = [];
    const pending = [];
    const canvas = () => ({ getContext: () => ({ drawImage() {} }) });

    vm.runInNewContext(processor, {
        document: {
            querySelector: selector => selector === '[data-id-capture]' ? root : { value: "Driver's license" },
            createElement: tag => tag === 'canvas' ? canvas() : {},
            head: { append: script => script.onload() },
        },
        window: {
            cv: { Mat: class {} },
            jscanify: class {},
            addEventListener: (event, handler) => { listeners[event] = handler; },
            dispatchEvent: event => {
                if (event.type === 'id-processing-result' && event.detail.state === 'pending') pending.push(status.textContent);
            },
        },
        CustomEvent: class {
            constructor(type, options) { this.type = type; this.detail = options?.detail; }
        },
        Image: class {
            naturalWidth = 1000;
            naturalHeight = 630;
            set src(_url) { this.onload(); }
        },
        URL: { createObjectURL: () => 'blob:test', revokeObjectURL() {} },
        location: { origin: 'http://localhost' },
        console: { debug: message => diagnostics.push(message) },
        createLiveScanner: () => ({}),
        createIdFieldState: () => ({ clear() {}, snapshot() {}, apply: () => 4 }),
        findCard: () => null,
        createWorker: async () => ({ terminate: async () => {} }),
        inspectIdType: async () => ({}),
        compareIdType: () => 'match',
        readNationalId: async () => ({ values: { first_name: 'ANA REYES' }, conflicts: [] }),
    });

    return { run: () => listeners['id-capture-image']({ detail: { side: 'front', blob: {} } }), status, diagnostics, pending };
}

test('an outline fallback gives friendly feedback and logs only local diagnostics', async () => {
    for (const local of [true, false]) {
        const { run, status, diagnostics, pending } = scanFeedback(local);
        await run();
        assert.deepEqual(pending, ['Checking your ID photo…', 'Reading your ID details…']);
        assert.equal(status.textContent, 'We added some details from your ID. Please check them before continuing.');
        assert.equal(status.dataset.state, 'ready');
        assert.deepEqual(diagnostics, local ? ['ID card corners could not be detected. Using the original photo.'] : []);
    }
});
