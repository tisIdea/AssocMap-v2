import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const registrationSource = readFileSync(new URL('../../resources/js/pwa.js', import.meta.url), 'utf8');

async function loadRegistration({ hasController }) {
    const windowListeners = new Map();
    const workerListeners = new Map();
    const registrationListeners = new Map();
    const postedMessages = [];
    const appendedElements = [];
    const timers = new Map();
    let reloadCount = 0;

    const waitingWorker = { postMessage: message => postedMessages.push(message) };
    const registration = {
        waiting: waitingWorker,
        addEventListener: (type, callback) => registrationListeners.set(type, callback),
    };
    const serviceWorker = {
        controller: hasController ? { state: 'activated' } : null,
        register: async () => registration,
        addEventListener: (type, callback) => workerListeners.set(type, callback),
    };
    const document = {
        querySelector: selector => selector === '.pwa-update-notice'
            ? appendedElements.find(element => element.className === 'pwa-update-notice')
            : null,
        createElement: tag => ({
            tag,
            children: [],
            listeners: new Map(),
            setAttribute() {},
            addEventListener(type, callback) { this.listeners.set(type, callback); },
            append(...children) { this.children.push(...children); },
        }),
        body: {
            classList: { contains: () => false },
            dataset: { serviceWorkerUrl: 'https://assocmap.test/sw.js' },
            append: element => appendedElements.push(element),
        },
    };
    const window = {
        isSecureContext: true,
        addEventListener: (type, callback) => windowListeners.set(type, callback),
        location: { protocol: 'https:', reload: () => { reloadCount += 1; } },
    };

    vm.runInNewContext(registrationSource, {
        window,
        document,
        navigator: { serviceWorker },
        setTimeout: callback => { const id = timers.size + 1; timers.set(id, callback); return id; },
        clearTimeout: id => timers.delete(id),
        console,
        URL,
    }, { filename: 'pwa.js' });
    await Promise.resolve();
    await Promise.resolve();

    return {
        windowListeners,
        workerListeners,
        registrationListeners,
        appendedElements,
        postedMessages,
        registration,
        serviceWorker,
        timers,
        get reloadCount() { return reloadCount; },
    };
}

test('a waiting update asks before reloading an open form', async () => {
    const page = await loadRegistration({ hasController: true });

    const notice = page.appendedElements[0];
    assert.equal(notice.className, 'pwa-update-notice');
    assert.match(notice.children[0].textContent, /Save your work/);

    page.workerListeners.get('controllerchange')?.();
    assert.equal(page.reloadCount, 0);

    notice.children[1].listeners.get('click')();
    assert.equal(page.postedMessages.length, 1);
    assert.equal(page.postedMessages[0].type, 'SKIP_WAITING');
    page.workerListeners.get('controllerchange')?.();
    assert.equal(page.reloadCount, 1);
});

test('first installation does not prompt or reload', async () => {
    const page = await loadRegistration({ hasController: false });
    page.workerListeners.get('controllerchange')?.();

    assert.equal(page.appendedElements.length, 0);
    assert.equal(page.reloadCount, 0);
});

test('reload uses the latest waiting worker if another update replaced it', async () => {
    const page = await loadRegistration({ hasController: true });
    const messages = [];
    page.registration.waiting = { postMessage: message => messages.push(message) };

    page.appendedElements[0].children[1].listeners.get('click')();
    assert.equal(page.postedMessages.length, 0);
    assert.equal(messages[0].type, 'SKIP_WAITING');
});

test('reload works when another tab has already activated the update', async () => {
    const page = await loadRegistration({ hasController: true });
    page.registration.waiting = null;

    page.appendedElements[0].children[1].listeners.get('click')();
    assert.equal(page.reloadCount, 1);
});

test('an activation timeout lets the user retry', async () => {
    const page = await loadRegistration({ hasController: true });
    const notice = page.appendedElements[0];
    const reload = notice.children[1];

    reload.listeners.get('click')();
    assert.equal(reload.disabled, true);
    [...page.timers.values()][0]();
    assert.equal(reload.disabled, false);
    assert.match(notice.children[0].textContent, /try again/i);
    reload.listeners.get('click')();
    assert.equal(page.postedMessages.length, 2);
});
