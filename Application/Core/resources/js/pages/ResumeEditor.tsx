import { Head, Link, useForm, usePage } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, draftPath, language, primaryButton, textControl, type Draft } from '../components/ResumeForms';

export default function ResumeEditor({ draft }: { draft: Draft }) {
    // Keying by resource keeps unsaved content local to one resume/language.
    return <Editor key={`${draft.resumeId}/${draft.locale}`} draft={draft} />;
}

function Editor({ draft }: { draft: Draft }) {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({ expectedVersion: draft.version, entries: draft.entries });
    const path = draftPath(draft);
    function move(index: number, direction: number) {
        const entries = [...form.data.entries];
        [entries[index], entries[index + direction]] = [entries[index + direction], entries[index]];
        form.setData('entries', entries);
    }
    return <>
        <Head title={`${draft.title} — ${language[draft.locale]} draft`} />
        <main className="mx-auto w-full max-w-3xl px-6 py-10 sm:px-8 sm:py-14">
            <Link href="/workspace/resumes" className="inline-flex min-h-11 items-center underline underline-offset-4">All resume drafts</Link>
            <h1 className="mt-4 break-words text-3xl font-semibold">{draft.title}</h1>
            <p className="mt-3 font-medium">{language[draft.locale]} · Private draft</p>
            <p className="mt-3 text-muted">Tailor these entries freely. Your profile, other resumes and other language drafts keep their own content.</p>
            {status && <p role="status" className="mt-6">{status}</p>}
            <form className="mt-8 space-y-7" onSubmit={event => {
                event.preventDefault();
                form.patch(path, { onSuccess: page => { const saved = page.props.draft as Draft; form.setData({ expectedVersion: saved.version, entries: saved.entries }); form.setDefaults({ expectedVersion: saved.version, entries: saved.entries }); } });
            }}>
                <fieldset disabled={form.processing} className="space-y-7"><legend className="sr-only">Edit draft entries</legend>
                <DraftErrors errors={form.errors} reload={path} />
                {form.data.entries.length === 0 && <p className="text-muted">This draft is empty. Add your own entry, or review saved profile entries below.</p>}
                {form.data.entries.map((entry, index) => <div key={entry.id}>
                    <label htmlFor={`draft-${entry.id}`} className="font-medium">Draft entry {index + 1}</label>
                    <textarea id={`draft-${entry.id}`} required maxLength={2000} rows={5} value={entry.text} className={textControl} onChange={event => form.setData('entries', form.data.entries.map(item => item.id === entry.id ? { ...item, text: event.target.value } : item))} />
                    <div className="flex flex-wrap gap-x-5">
                        <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Move draft entry ${index + 1} up`}>Move up</button>
                        <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={index === form.data.entries.length - 1} onClick={() => move(index, 1)} aria-label={`Move draft entry ${index + 1} down`}>Move down</button>
                        <button type="button" className="min-h-11 underline underline-offset-4" onClick={() => form.setData('entries', form.data.entries.filter(item => item.id !== entry.id))} aria-label={`Remove draft entry ${index + 1}`}>Remove</button>
                    </div>
                </div>)}
                <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={form.data.entries.length >= 100} onClick={() => form.setData('entries', [...form.data.entries, { id: crypto.randomUUID(), text: '' }])}>Add draft entry</button>
                <p className="text-sm text-muted">Up to 100 entries, with 2,000 characters per entry. Saving keeps this draft private. Publication and sharing are not available here.</p>
                <button disabled={form.processing} className={primaryButton}>{form.processing ? 'Saving…' : 'Save private draft'}</button>
                </fieldset>
            </form>
            <section className="mt-12 border-t border-control pt-8" aria-labelledby="source-review">
                <h2 id="source-review" className="text-xl font-semibold">Review profile changes</h2>
                <p className="mt-3 text-muted">Compare saved profile entries with this saved draft, then choose which linked entries to update. Independent draft wording stays protected.</p>
                {form.isDirty ? <p className="mt-4 font-medium">Save your draft before comparing profile changes.</p> : <Link className="mt-4 inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/source`}>Preview profile changes</Link>}
            </section>
        </main>
    </>;
}

ResumeEditor.layout = WorkspaceShell;
