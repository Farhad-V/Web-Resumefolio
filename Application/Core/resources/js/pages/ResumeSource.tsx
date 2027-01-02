import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, draftPath, language, type Draft } from '../components/ResumeForms';
import { selectedSourceChanges, sourceChangeKind, sourceResultSize, type SourceChange } from '../lib/sourceComparison';
import './ResumeSource.css';

const labels = { protected: 'Protected independent', unchanged: 'Unchanged', add: 'Add', remove: 'Remove', replace: 'Replace' };

export default function ResumeSource({ draft, sourceVersion, changes }: { draft: Draft; sourceVersion: number; changes: SourceChange[] }) {
    const form = useForm({ expectedVersion: draft.version, expectedSourceVersion: sourceVersion, selectedEntryIds: [] as string[] });
    const [showUnchanged, setShowUnchanged] = useState(false);
    const errorTarget = useRef<HTMLDivElement>(null);
    const path = draftPath(draft);
    const selected = selectedSourceChanges(changes, form.data.selectedEntryIds);
    const selectedIds = selected.map(change => change.id);
    const protectedCount = changes.filter(change => sourceChangeKind(change) === 'protected').length;
    const unchangedCount = changes.filter(change => sourceChangeKind(change) === 'unchanged').length;
    const availableCount = changes.length - protectedCount - unchangedCount;
    const additions = selected.filter(change => sourceChangeKind(change) === 'add').length;
    const removals = selected.filter(change => sourceChangeKind(change) === 'remove').length;
    const overCapacity = sourceResultSize(draft.entries.length, selected) > 100;
    const outdated = form.data.expectedVersion !== draft.version || form.data.expectedSourceVersion !== sourceVersion;
    const blocked = Object.keys(form.errors).length > 0 || outdated;

    useEffect(() => {
        const stop = router.on('before', event => { if (form.processing) event.preventDefault(); });
        const unload = (event: BeforeUnloadEvent) => { if (form.processing) event.preventDefault(); };
        window.addEventListener('beforeunload', unload);
        return () => { stop(); window.removeEventListener('beforeunload', unload); };
    }, [form.processing]);
    function submit(event: FormEvent) {
        event.preventDefault();
        if (form.processing || blocked || overCapacity || selected.length === 0 || selected.length > 100) return;
        form.transform(data => ({ ...data, selectedEntryIds: selectedIds }));
        form.post(`${path}/apply`, { preserveScroll: true, onError: () => requestAnimationFrame(() => errorTarget.current?.focus()) });
    }
    return <>
        <Head title="Review profile changes" />
        <main className="workspace-library source-comparison">
            <header className="workspace-page-heading"><div><h1>Review profile changes</h1><p>{draft.title} · {language[draft.locale]}</p></div><Link href={path} className="source-back">Back to saved draft</Link></header>
            <p className="source-revisions">Draft revision {draft.version} · Profile revision {sourceVersion}</p>
            <p className="source-introduction">Only selected linked entries will change. Independent draft wording is protected from source updates. Unselected entries, other resumes and other languages stay intact.</p>
            <form onSubmit={submit}>
                <div ref={errorTarget} tabIndex={-1} className="source-errors"><DraftErrors errors={form.errors} reload={`${path}/source`} /></div>
                {blocked && <p className="source-reload-note">Reload the saved comparison before applying again. Nothing is retried automatically.</p>}
                <fieldset disabled={form.processing || blocked} className="source-comparison-fields">
                    <legend>Select entries to apply</legend>
                    <div className="source-comparison-summary"><p>{availableCount} {availableCount === 1 ? 'change' : 'changes'} available · {protectedCount} protected · {unchangedCount} unchanged</p><label><input type="checkbox" checked={showUnchanged} onChange={event => setShowUnchanged(event.target.checked)} />Show unchanged entries</label></div>
                    {changes.length === 0 && <p className="source-empty">Both the profile and this draft are empty. There are no entries to compare.</p>}
                    {changes.length > 0 && availableCount === 0 && <p className="source-empty">No applicable profile updates. Independent wording stays protected; unchanged entries need no update.</p>}
                    <div className="source-change-list">{changes.map((change, index) => {
                        const kind = sourceChangeKind(change);
                        if (kind === 'unchanged' && !showUnchanged) return null;
                        const selectable = kind !== 'protected' && kind !== 'unchanged';
                        return <div key={change.id} className="source-change">
                            <label className="source-change-choice"><input type="checkbox" checked={selectedIds.includes(change.id)} disabled={!selectable || (selected.length >= 100 && !selectedIds.includes(change.id))} aria-describedby={`source-change-${change.id}-help`} onChange={event => form.setData('selectedEntryIds', event.target.checked ? [...selectedIds, change.id] : selectedIds.filter(id => id !== change.id))} />{labels[kind]} entry {index + 1}</label>
                            <p id={`source-change-${change.id}-help`} className="source-change-help">{kind === 'protected' ? 'Your draft wording is independent. Edit it directly in the draft; source apply cannot replace or remove it.' : kind === 'unchanged' ? 'The saved wording is identical. No update is needed.' : kind === 'remove' ? 'Selecting this removes the entry from this saved language draft.' : kind === 'add' ? 'Selecting this copies the profile entry into this saved language draft.' : 'Selecting this replaces the linked wording in this saved language draft.'}</p>
                            <div className="source-change-columns"><div><h2>Saved draft</h2><p>{change.draftText ?? 'Not in this draft'}</p></div><div><h2>Current profile</h2><p>{change.sourceText ?? 'Removed from profile — selecting this removes the draft entry.'}</p></div></div>
                        </div>;
                    })}</div>
                </fieldset>
                <footer className="source-applybar"><div><p role="status" aria-live="polite">{selected.length} selected · {additions} to add · {selected.length - additions - removals} to replace · {removals} to remove</p><p className="source-apply-help">Updates the saved private {language[draft.locale]} draft. Copied wording is not translated. It does not publish.</p></div><button type="submit" disabled={form.processing || blocked || overCapacity || selected.length === 0 || selected.length > 100} className="workspace-primary">{form.processing ? 'Applying…' : `Apply ${selected.length} selected ${selected.length === 1 ? 'entry' : 'entries'}`}</button></footer>
                {overCapacity && <p role="alert" className="source-reload-note">A draft can hold up to 100 entries. Deselect additions or include eligible removals.</p>}
                <p className="source-selection-limit">Select up to 100 entries per action. Nothing is selected automatically.</p>
            </form>
        </main>
    </>;
}

ResumeSource.layout = WorkspaceShell;
