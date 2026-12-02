import { Head, Link, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, draftPath, language, primaryButton, type Draft } from '../components/ResumeForms';

type Change = { id: string; draftText: string | null; sourceText: string | null; protectedOverride: boolean };

export default function ResumeSource({ draft, sourceVersion, changes }: { draft: Draft; sourceVersion: number; changes: Change[] }) {
    const form = useForm({ expectedVersion: draft.version, expectedSourceVersion: sourceVersion, selectedEntryIds: [] as string[] });
    const path = draftPath(draft);
    return <>
        <Head title="Review profile changes" />
        <main className="mx-auto w-full max-w-4xl px-6 py-10 sm:px-8 sm:py-14">
            <Link href={path} className="inline-flex min-h-11 items-center underline underline-offset-4">Back to saved draft</Link>
            <h1 className="mt-4 text-3xl font-semibold">Review profile changes</h1>
            <p className="mt-4 break-words font-medium">{draft.title} · {language[draft.locale]}</p>
            <p className="mt-3 max-w-prose text-muted">Only selected linked entries will change. Independent draft wording is protected from source updates. Unselected entries, other resumes and other languages stay intact.</p>
            <form className="mt-8" onSubmit={event => { event.preventDefault(); form.post(`${path}/apply`); }}>
                <DraftErrors errors={form.errors} reload={`${path}/source`} />
                <fieldset disabled={form.processing}><legend className="font-semibold">Select entries to apply</legend>
                    {changes.length === 0 && <p className="mt-4 text-muted">Both the profile and this draft are empty. There are no entries to compare.</p>}
                    <div className="mt-4 space-y-6">{changes.map((change, index) => <div key={change.id} className="rounded-md border border-control p-4 sm:p-5">
                        <label className="flex min-h-11 cursor-pointer items-center gap-3 font-medium">
                            <input type="checkbox" disabled={change.protectedOverride} className="h-5 w-5 shrink-0" checked={form.data.selectedEntryIds.includes(change.id)} onChange={event => form.setData('selectedEntryIds', event.target.checked ? [...form.data.selectedEntryIds, change.id] : form.data.selectedEntryIds.filter(id => id !== change.id))} />
                            {change.protectedOverride ? 'Protected independent' : change.sourceText === null ? 'Remove' : change.draftText === null ? 'Add' : 'Replace'} entry {index + 1}{change.draftText === change.sourceText ? ' (same wording)' : ''}
                        </label>
                        {change.protectedOverride && <p className="mt-2 text-sm text-muted">Your draft wording is independent. Edit it directly in the draft; source apply cannot replace or remove it.</p>}
                        <div className="mt-3 grid gap-5 md:grid-cols-2">
                            <div><h2 className="text-sm font-semibold text-muted">Saved draft</h2><p className="mt-2 whitespace-pre-wrap break-words">{change.draftText ?? 'Not in this draft'}</p></div>
                            <div><h2 className="text-sm font-semibold text-muted">Current profile</h2><p className="mt-2 whitespace-pre-wrap break-words">{change.sourceText ?? 'Removed from profile — selecting this removes the draft entry.'}</p></div>
                        </div>
                    </div>)}</div>
                </fieldset>
                <p className="mt-7 text-sm text-muted">Copied wording is not translated. This action updates only the private {language[draft.locale]} draft. It does not publish.</p>
                <button disabled={form.processing || form.data.selectedEntryIds.length === 0} className={`${primaryButton} mt-5`}>{form.processing ? 'Applying…' : `Apply ${form.data.selectedEntryIds.length} selected ${form.data.selectedEntryIds.length === 1 ? 'entry' : 'entries'}`}</button>
            </form>
        </main>
    </>;
}

ResumeSource.layout = WorkspaceShell;
