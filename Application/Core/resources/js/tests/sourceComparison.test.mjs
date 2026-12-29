import { test } from 'node:test';
import assert from 'node:assert/strict';
import { sourceChangeKind, selectedSourceChanges, sourceResultSize } from '../lib/sourceComparison.ts';
const change = (id, draftText, sourceText, protectedOverride = false) => ({ id, draftText, sourceText, protectedOverride });
test('independent wording remains protected even when equal or removed from profile', () => {
    assert.equal(sourceChangeKind(change('a', 'Same', 'Same', true)), 'protected');
    assert.equal(sourceChangeKind(change('a', 'Mine', null, true)), 'protected');
});
test('classifies additions, replacements, removals and unchanged wording without treating empty text as absent', () => {
    assert.equal(sourceChangeKind(change('a', null, 'New')), 'add');
    assert.equal(sourceChangeKind(change('a', 'Old', null)), 'remove');
    assert.equal(sourceChangeKind(change('a', 'Old', 'New')), 'replace');
    assert.equal(sourceChangeKind(change('a', '', 'New')), 'replace');
    assert.equal(sourceChangeKind(change('a', 'Same', 'Same')), 'unchanged');
});
test('selected payload excludes protected, unchanged, missing and duplicate identities without mutating input', () => {
    const rows = [change('a', 'Old', 'New'), change('b', 'Mine', 'Source', true), change('c', 'Same', 'Same')];
    const before = structuredClone(rows);
    assert.deepEqual(selectedSourceChanges(rows, ['missing', 'b', 'a', 'a', 'c']).map(item => item.id), ['a']);
    assert.deepEqual(rows, before);
});
test('capacity includes selected removals and additions but not replacements', () => {
    assert.equal(sourceResultSize(100, [change('a', null, 'New')]), 101);
    assert.equal(sourceResultSize(100, [change('a', null, 'New'), change('b', 'Old', null), change('c', 'Old', 'New')]), 100);
});
