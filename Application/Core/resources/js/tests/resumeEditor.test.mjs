import { test } from 'node:test';
import assert from 'node:assert/strict';
import { presentationForSave, moveEntry, validateEntries } from '../lib/resumeEditor.ts';

test('section movement retains entry identities and does not mutate the source', () => {
    const entries = [{ id: 'a', text: 'First' }, { id: 'b', text: 'Second' }];
    assert.deepEqual(moveEntry(entries, 0, 1).map(entry => entry.id), ['b', 'a']);
    assert.deepEqual(entries.map(entry => entry.id), ['a', 'b']);
    assert.equal(moveEntry(entries, 0, -1), entries);
    assert.equal(moveEntry(entries, 1, 1), entries);
});

test('saving follows visible section order and removes only deselected or deleted references', () => {
    const original = { template: 'formal', sections: [
        { entryId: 'a', heading: 'Summary', kind: 'summary', artifactIds: ['kept', 'removed'], youtubeIds: ['video'] },
        { entryId: 'b', heading: 'Experience', kind: 'experience', artifactIds: [], youtubeIds: [] },
        { entryId: 'deleted', heading: 'Deleted', kind: 'custom', artifactIds: [], youtubeIds: [] },
    ] };
    const saved = presentationForSave([{ id: 'b', text: 'Experience' }, { id: 'a', text: 'Summary' }], original, ['kept'], []);
    assert.deepEqual(saved.sections.map(section => section.entryId), ['b', 'a']);
    assert.deepEqual(saved.sections[1].artifactIds, ['kept']);
    assert.deepEqual(saved.sections[1].youtubeIds, []);
    assert.equal(original.sections.length, 3);
    assert.equal(original.sections[0].artifactIds.length, 2);
});

test('validation identifies the exact invalid section while accepting an empty draft', () => {
    assert.equal(validateEntries([]), null);
    assert.equal(validateEntries([{ id: 'a', text: 'Valid content' }]), null);
    assert.equal(validateEntries([{ id: 'a', text: 'Valid' }, { id: 'b', text: '  ' }]).index, 1);
    assert.equal(validateEntries([{ id: 'a', text: 'x'.repeat(2001) }]).index, 0);
    assert.equal(validateEntries([{ id: 'a', text: '🧑'.repeat(2000) }]), null);
});
