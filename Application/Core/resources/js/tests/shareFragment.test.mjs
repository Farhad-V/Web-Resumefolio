import assert from 'node:assert/strict';
import test from 'node:test';
import { bindShareFragment } from '../shareFragment.ts';

function browser(fragment = '') {
    const listeners = new Set();
    const source = {
        location: { hash: fragment, pathname: '/shared', search: '?view=text' },
        history: { state: { page: 'retained-inertia-state' }, replaceState(state, unused, path) { this.state = state; this.path = path; source.location.hash = ''; } },
        addEventListener(event, listener) { assert.equal(event, 'hashchange'); listeners.add(listener); },
        removeEventListener(event, listener) { assert.equal(event, 'hashchange'); listeners.delete(listener); },
        navigate(fragment) { this.location.hash = fragment; for (const listener of listeners) listener(); },
    };
    return source;
}

test('captures initial link and clears fragment without discarding history state', () => {
    const source = browser('#' + 'a'.repeat(64));
    const state = source.history.state;
    const tokens = [];
    const cleanup = bindShareFragment(source, token => tokens.push(token));
    assert.deepEqual(tokens, ['a'.repeat(64)]);
    assert.equal(source.location.hash, '');
    assert.equal(source.history.path, '/shared?view=text');
    assert.equal(source.history.state, state);
    cleanup();
});

test('generic gate accepts fragment-only navigation and replaces an earlier link', () => {
    const source = browser();
    const tokens = [];
    const cleanup = bindShareFragment(source, token => tokens.push(token));
    assert.deepEqual(tokens, []);
    source.navigate('#' + 'a'.repeat(64));
    source.navigate('#' + 'b'.repeat(64));
    assert.deepEqual(tokens, ['a'.repeat(64), 'b'.repeat(64)]);
    assert.equal(source.location.hash, '');
    cleanup();
});

test('invalid or removed fragments clear an earlier credential and unmount removes listener', () => {
    const source = browser('#' + 'a'.repeat(64));
    const tokens = [];
    const cleanup = bindShareFragment(source, token => tokens.push(token));
    source.navigate('#invalid');
    source.navigate('');
    assert.deepEqual(tokens, ['a'.repeat(64), '', '']);
    assert.equal(source.location.hash, '');
    cleanup();
    source.navigate('#' + 'b'.repeat(64));
    assert.equal(tokens.length, 3);
});
