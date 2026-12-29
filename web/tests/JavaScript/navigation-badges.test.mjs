import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/workspace.js', import.meta.url), 'utf8');
const badges = source.slice(source.indexOf('function initNavigationBadges()'), source.indexOf('function initAreaManagement()'));

function load(initial, status = 200) {
    const state = { requests: 0, now: 0 };
    const badge = { dataset: { navBadge: 'claims' }, closest: () => ({ title: 'Requests', setAttribute() {} }) };
    const navigation = { dataset: { navBadgeUrl: '/badges' }, querySelectorAll: () => [badge] };
    const attention = initial === undefined ? null : {
        dataset: { initialClaims: String(initial), otherAttentionCount: '0' },
        hasAttribute: name => name === 'data-initial-claims',
        querySelector: () => ({ classList: { toggle() {} } }),
    };
    const document = {
        hidden: false,
        querySelector: selector => selector === '[data-nav-badge-url]' ? navigation : attention,
        addEventListener: (_, callback) => { state.visibility = callback; },
        removeEventListener: () => { state.visibility = null; },
    };
    const window = {
        setTimeout: (callback, delay) => { state.timer = { callback, delay }; },
        clearTimeout: () => { state.timer = null; },
    };
    vm.runInNewContext(badges, {
        document, window, AbortSignal, Date: { now: () => state.now },
        fetch: async () => {
            state.requests++;
            return { status, ok: status === 200, json: async () => ({ claims: 4 }) };
        },
    });

    return { badge, document, state };
}

test('dashboard uses the rendered count and refreshes once when overdue after a hidden tab', async () => {
    const { badge, document, state } = load(3);
    assert.equal(badge.textContent, '3');
    assert.equal(state.timer.delay, 45000);
    assert.equal(state.requests, 0);
    document.hidden = true;
    state.visibility();
    assert.equal(state.timer, null);
    document.hidden = false;
    state.now = 60000;
    state.visibility();
    assert.equal(state.timer.delay, 0);
    const refresh = state.timer.callback();
    state.visibility();
    assert.equal(state.timer, null);
    await refresh;
    assert.equal(state.requests, 1);
    assert.equal(badge.textContent, '4');
    assert.equal(state.timer.delay, 45000);
});

test('other admin pages load immediately and stop polling after access is denied', async () => {
    const { badge, state } = load(undefined, 403);
    assert.equal(state.timer.delay, 0);
    await state.timer.callback();
    assert.equal(state.requests, 1);
    assert.equal(badge.hidden, true);
    assert.equal(state.visibility, null);
});
