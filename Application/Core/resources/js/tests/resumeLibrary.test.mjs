import { test } from 'node:test';
import assert from 'node:assert/strict';
import { findResumes } from '../lib/resumeLibrary.ts';

const resumes = [
    { id: 'a', title: 'Köln Engineer 10', locales: ['en'], retainedLocales: ['de'] },
    { id: 'b', title: 'Köln Engineer 2', locales: ['de'], reclaimedLocales: ['en'] },
    { id: 'c', title: 'Straße portfolio', locales: [], retainedLocales: ['en'] },
];
const view = { query: '', language: 'all', state: 'all', sort: 'original' };
const ids = result => result.map(resume => resume.id);

test('title search is case/accent insensitive, literal and independent of token order', () => {
    assert.deepEqual(ids(findResumes(resumes, { ...view, query: ' ENGINEER  koln ' })), ['a', 'b']);
    assert.deepEqual(ids(findResumes(resumes, { ...view, query: 'strasse' })), ['c']);
    assert.deepEqual(findResumes(resumes, { ...view, query: '.*' }), []);
    assert.deepEqual(ids(findResumes(resumes, { ...view, query: '  ' })), ['a', 'b', 'c']);
});
test('language and state must match the same draft language', () => {
    assert.deepEqual(ids(findResumes(resumes, { ...view, language: 'de', state: 'active' })), ['b']);
    assert.deepEqual(ids(findResumes(resumes, { ...view, language: 'de', state: 'retained' })), ['a']);
    assert.deepEqual(ids(findResumes(resumes, { ...view, language: 'en', state: 'reclaimed' })), ['b']);
    assert.deepEqual(ids(findResumes(resumes, { ...view, language: 'en', state: 'active' })), ['a']);
});
test('original order and input records are preserved; name ordering is numeric and stable', () => {
    const before = structuredClone(resumes);
    assert.deepEqual(ids(findResumes(resumes, { ...view, sort: 'name-asc' })), ['b', 'a', 'c']);
    assert.deepEqual(ids(findResumes(resumes, { ...view, sort: 'name-desc' })), ['c', 'a', 'b']);
    assert.deepEqual(resumes, before);
    assert.deepEqual(ids(findResumes(resumes, view)), ['a', 'b', 'c']);
    const duplicates = [{ ...resumes[0], id: 'first' }, { ...resumes[0], id: 'second' }];
    assert.deepEqual(ids(findResumes(duplicates, { ...view, sort: 'name-asc' })), ['first', 'second']);
});
test('empty/missing optional states do not invent active or recoverable drafts', () => {
    assert.deepEqual(findResumes([], view), []);
    assert.deepEqual(findResumes([{ id: 'x', title: 'Empty', locales: [] }], { ...view, state: 'retained' }), []);
    assert.deepEqual(ids(findResumes([{ id: 'x', title: 'Empty', locales: [] }], view)), ['x']);
});
