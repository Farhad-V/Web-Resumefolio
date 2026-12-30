import WorkspaceShell from '../components/WorkspaceShell';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import './PrivateProfile.css';

type Entry = { id: string; text: string };
type Profile = { id: string; version: number; entries: Entry[] };

export default function PrivateProfile({ profile }: { profile: Profile }) {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({ expectedVersion: profile.version, entries: profile.entries });
    const errors = form.errors as Record<string, string>;
    const conflict = Boolean(errors.expectedVersion);
    const [announcement, setAnnouncement] = useState('');
    const [uncertain, setUncertain] = useState(false);
    const active = useRef(false);
    const focusTarget = useRef<string | null>(null);
    const addButton = useRef<HTMLButtonElement>(null);
    const errorSummary = useRef<HTMLDivElement>(null);
    const entryId = (id: string) => `profile-entry-${id}`;

    useEffect(() => {
        if (focusTarget.current === 'add') addButton.current?.focus();
        else if (focusTarget.current) document.getElementById(entryId(focusTarget.current))?.focus();
        focusTarget.current = null;
    }, [form.data.entries]);
    useEffect(() => {
        if (uncertain || Object.keys(form.errors).length > 0) errorSummary.current?.focus();
    }, [form.errors, uncertain]);
    useEffect(() => {
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault(); setUncertain(true);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, []);
    useEffect(() => {
        const unload = (event: BeforeUnloadEvent) => { if (form.isDirty || form.processing) event.preventDefault(); };
        const stop = router.on('before', event => {
            if (form.processing) { event.preventDefault(); return; }
            const warning = uncertain ? 'Leave your private profile? The save status is unknown. Your local edits may be lost.' : 'Leave your private profile? Your changes have not been saved.';
            if ((event.detail.visit.method === 'get' || event.detail.visit.url.pathname === '/logout') && form.isDirty
                && !window.confirm(warning)) event.preventDefault();
        });
        window.addEventListener('beforeunload', unload);
        return () => { stop(); window.removeEventListener('beforeunload', unload); };
    }, [form.isDirty, form.processing, uncertain]);

    function submit(event: FormEvent) {
        event.preventDefault();
        if (active.current || form.processing || conflict || uncertain) return;
        active.current = true; form.clearErrors();
        form.patch(`/profiles/${profile.id}`, {
            preserveScroll: true,
            onSuccess: page => {
                const saved = page.props.profile as Profile;
                const data = { expectedVersion: saved.version, entries: saved.entries };
                form.setDefaults(data); form.setData(data); setAnnouncement('');
            },
            onFinish: () => { active.current = false; },
        });
    }
    function add() {
        if (form.processing || form.data.entries.length >= 100) return;
        clearEntryErrors();
        const id = crypto.randomUUID(); focusTarget.current = id;
        form.setData('entries', [...form.data.entries, { id, text: '' }]);
        setAnnouncement(`Professional entry ${form.data.entries.length + 1} added.`);
    }
    function move(index: number, direction: number) {
        const entries = [...form.data.entries], target = index + direction;
        if (form.processing || target < 0 || target >= entries.length) return;
        clearEntryErrors();
        [entries[index], entries[target]] = [entries[target], entries[index]];
        focusTarget.current = entries[target].id; form.setData('entries', entries);
        setAnnouncement(`Entry moved to position ${target + 1}.`);
    }
    function remove(index: number) {
        clearEntryErrors();
        const entries = form.data.entries.filter((_, position) => position !== index);
        focusTarget.current = entries[Math.min(index, entries.length - 1)]?.id ?? 'add';
        form.setData('entries', entries);
        setAnnouncement(`Professional entry ${index + 1} removed from your unsaved profile.`);
    }
    function errorTarget(key: string) {
        const match = /^entries\.(\d+)(?:\.|$)/.exec(key);
        const entry = match ? form.data.entries[Number(match[1])] : null;
        return entry ? `#${entryId(entry.id)}` : '#profile-save';
    }
    function clearEntryErrors() {
        // Index-based validation messages no longer identify the same field after reordering.
        // A version conflict remains until the saved profile is deliberately reloaded.
        for (const key of Object.keys(errors)) if (key === 'entries' || key.startsWith('entries.')) form.clearErrors(key as keyof typeof form.errors);
    }

    return <>
        <Head title="Your private profile" />
        <main className="workspace-library private-profile">
            <header className="workspace-page-heading">
                <div><h1>Your private profile</h1><p>Keep reusable professional entries here. These entries are visible only to you.</p></div>
                <Link href="/workspace/resumes" className="profile-resume-link">Open resume drafts</Link>
            </header>
            <div className="profile-context"><p>{form.data.entries.length} of 100 professional entries</p><p>Saving does not publish or share your profile.</p></div>
            <form onSubmit={submit}>
                {(uncertain || Object.keys(errors).length > 0) && <div ref={errorSummary} tabIndex={-1} role="alert" className="profile-errors">
                    <h2>{uncertain ? 'Save could not be confirmed' : 'Profile was not saved'}</h2>
                    {uncertain ? <p>Your entries are still here and can be edited locally. Reload the saved profile before saving again. Reloading replaces these unsaved entries with the saved version.</p> : <ul>{Object.entries(errors).map(([key, error]) => <li key={key}><a href={errorTarget(key)}>{error}</a></li>)}</ul>}
                    <Link href={`/profiles/${profile.id}`} className="profile-text-action">Reload saved profile</Link>
                </div>}
                <div className="profile-layout">
                    <aside className="profile-outline" aria-labelledby="profile-outline-heading">
                        <h2 id="profile-outline-heading">Your entries</h2><p>Select an entry to jump to its text.</p>
                        {form.data.entries.length > 0 && <ol>{form.data.entries.map((entry, index) => <li key={entry.id}>
                            <button type="button" disabled={form.processing} onClick={() => document.getElementById(entryId(entry.id))?.focus()}>
                                <span>Entry {index + 1}</span><span>{entry.text.trim() || 'New professional entry'}</span>
                            </button>
                        </li>)}</ol>}
                        <button ref={addButton} type="button" onClick={add} disabled={form.processing || form.data.entries.length >= 100} className="profile-add">Add professional entry</button>
                        <p className="profile-limit">Up to 100 entries, with 2,000 characters per entry.</p>
                    </aside>
                    <div className="profile-editor">
                        {form.data.entries.length === 0 && <section className="profile-empty" aria-labelledby="profile-empty-heading">
                            <h2 id="profile-empty-heading">Start with one professional entry</h2><p>Add an experience, achievement or skill you want to reuse.</p><p>You can choose which entries to copy when creating a resume.</p>
                        </section>}
                        <fieldset disabled={form.processing} className="profile-fields">
                            <legend className="workspace-sr-only">Professional entries</legend>
                            {form.data.entries.map((entry, index) => {
                                const id = entryId(entry.id), error = errors[`entries.${index}.text`] ?? errors[`entries.${index}.id`];
                                return <div key={entry.id} className="profile-entry">
                                    <div className="profile-entry-heading"><label id={`${id}-label`} htmlFor={id}>Professional entry {index + 1}</label><span id={`${id}-count`}>{entry.text.length.toLocaleString('en')} / 2,000</span></div>
                                    <textarea id={id} required maxLength={2000} rows={6} value={entry.text} aria-invalid={Boolean(error)} aria-describedby={`${id}-count${error ? ` ${id}-error` : ''}`}
                                        onChange={event => { clearEntryErrors(); form.setData('entries', form.data.entries.map(item => item.id === entry.id ? { ...item, text: event.target.value } : item)); }} />
                                    {error && <p id={`${id}-error`} className="profile-field-error">{error}</p>}
                                    <div className="profile-entry-actions">
                                        <button type="button" disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Move up entry ${index + 1}`}>Move up</button>
                                        <button type="button" disabled={index === form.data.entries.length - 1} onClick={() => move(index, 1)} aria-label={`Move down entry ${index + 1}`}>Move down</button>
                                        <button type="button" onClick={() => remove(index)} aria-label={`Remove entry ${index + 1}`}>Remove</button>
                                    </div>
                                </div>;
                            })}
                        </fieldset>
                    </div>
                </div>
                <footer className="profile-savebar" id="profile-save" tabIndex={-1}>
                    <div><p role="status" aria-live="polite" className="profile-save-state">{form.processing ? 'Saving…' : uncertain ? 'Save status unknown' : Object.keys(errors).length ? 'Changes were not saved' : form.isDirty ? 'Unsaved changes' : `Saved revision ${form.data.expectedVersion}`}</p>
                        <p className="profile-save-help">{!uncertain && !form.isDirty && !Object.keys(errors).length && status ? status : 'Resume drafts keep their own wording.'}</p></div>
                    <button disabled={form.processing || conflict || uncertain || !form.isDirty} className="workspace-primary">Save private profile</button>
                </footer>
                <p className="workspace-sr-only" role="status">{announcement}</p>
            </form>
        </main>
    </>;
}

PrivateProfile.layout = WorkspaceShell;
