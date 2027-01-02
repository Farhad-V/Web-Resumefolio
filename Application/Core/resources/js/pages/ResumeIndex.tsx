import { Head, Link, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import ResumeDraftTrash from '../components/ResumeDraftTrash';
import { EntrySelection, language, primaryButton, textControl, type Entry } from '../components/ResumeForms';
import { findResumes, type LibraryResume as Resume, type LibraryView } from '../lib/resumeLibrary';
import './ResumeIndex.css';

type Source = { version: number; entries: Entry[] };

function OtherLanguage({ resume, source, uncertainLocales, onUncertain }: { resume: Resume; source: Source; uncertainLocales: ReadonlySet<string>; onUncertain: (key: string) => void }) {
    const existing = [...resume.locales, ...(resume.retainedLocales ?? []), ...(resume.reclaimedLocales ?? [])];
    const locale = existing.includes('en') ? 'de' : 'en';
    const form = useForm({ locale, expectedSourceVersion: source.version, selectedEntryIds: [] as string[] });
    const operationKey = `${resume.id}/${locale}`;
    const uncertain = uncertainLocales.has(operationKey);
    const active = useRef(false), feedback = useRef<HTMLDivElement>(null);
    const feedbackId = `locale-create-${resume.id}-${locale}`;
    useEffect(() => {
        if (uncertain || Object.keys(form.errors).length > 0) feedback.current?.focus();
    }, [form.errors, uncertain]);
    useEffect(() => {
        if (existing.length === 2) return;
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault(); onUncertain(operationKey);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, [existing.length, onUncertain, operationKey]);
    function submit(event: FormEvent) {
        event.preventDefault();
        if (active.current || form.processing || uncertain) return;
        active.current = true; form.clearErrors();
        form.post(`/resumes/${resume.id}/drafts`, { onFinish: () => { active.current = false; } });
    }
    if (existing.length === 2) return null;
    return <form onSubmit={submit} aria-busy={form.processing}>
        {(uncertain || Object.keys(form.errors).length > 0) && <div ref={feedback} id={feedbackId} role="alert" tabIndex={-1} className="my-6 space-y-3 text-danger focus:outline-2 focus:outline-offset-4 focus:outline-focus">
            {uncertain ? <><p>Could not confirm the {language[locale]} draft.</p><p>Check saved resumes before trying again. The draft may already exist. Nothing is retried automatically.</p><a href="/workspace/resumes" className="inline-flex min-h-11 items-center underline underline-offset-4">Check saved resumes</a></> : <>{Object.entries(form.errors).map(([field, message]) => <p key={field}>{String(message)}</p>)}<Link href="/workspace/resumes" className="underline underline-offset-4">Reload saved state</Link></>}
        </div>}
        <button disabled={form.processing || uncertain} className="min-h-11 text-sm underline underline-offset-4 disabled:opacity-60">{form.processing ? 'Creating…' : `Start empty ${language[locale]} draft`}</button>
    </form>;
}

export default function ResumeIndex({ resumes, source }: { resumes: Resume[]; source: Source }) {
    const form = useForm({ title: '', locale: 'en', expectedSourceVersion: source.version, selectedEntryIds: [] as string[] });
    const [view, setView] = useState<LibraryView>({ query: '', language: 'all', state: 'all', sort: 'original' });
    const [busy, setBusy] = useState(false);
    const [uncertain, setUncertain] = useState(false);
    const [uncertainLocales, setUncertainLocales] = useState<Set<string>>(() => new Set());
    const markLocaleUncertain = useCallback((key: string) => setUncertainLocales(current => current.has(key) ? current : new Set([...current, key])), []);
    const [uncertainMoves, setUncertainMoves] = useState<Set<string>>(() => new Set());
    const markMoveUncertain = useCallback((key: string) => setUncertainMoves(current => current.has(key) ? current : new Set([...current, key])), []);
    const active = useRef(false), feedback = useRef<HTMLDivElement>(null);
    const search = useRef<HTMLInputElement>(null);
    const visible = findResumes(resumes, view);
    const changed = Boolean(view.query || view.language !== 'all' || view.state !== 'all' || view.sort !== 'original');
    useEffect(() => {
        const start = router.on('start', () => setBusy(true));
        const finish = router.on('finish', () => setBusy(false));
        return () => { start(); finish(); };
    }, []);
    useEffect(() => {
        if (uncertain || Object.keys(form.errors).length > 0) feedback.current?.focus();
    }, [form.errors, uncertain]);
    useEffect(() => {
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault(); setUncertain(true);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, []);
    function clear() {
        setView({ query: '', language: 'all', state: 'all', sort: 'original' });
        search.current?.focus();
    }
    function submit(event: FormEvent) {
        event.preventDefault();
        if (active.current || form.processing || uncertain || resumes.length >= 100) return;
        active.current = true; form.clearErrors();
        form.post('/resumes', { onFinish: () => { active.current = false; } });
    }
    return <>
        <Head title="Your resume drafts" />
        <main className="workspace-library workspace-resumes">
            <div className="workspace-page-heading"><div><h1>Your resume drafts</h1><p>Make a version for each opportunity. English and German content are written independently, with no automatic translation.</p></div><a className="workspace-primary" href="#new-resume">Create a resume</a></div>
            <nav className="workspace-section-nav" aria-label="Resume sections"><a href="#saved-drafts">Saved resumes ({resumes.length})</a><a href="#new-resume">Create a resume</a><Link href="/workspace/resumes/trash">Draft trash</Link></nav>
            <section aria-labelledby="saved-drafts" className="workspace-library-section">
                <h2 id="saved-drafts" tabIndex={-1} className="text-xl font-semibold">Saved resumes</h2>
                <div role="search" aria-label="Find saved resumes" className="resume-discovery">
                    <fieldset disabled={busy}>
                        <legend className="workspace-sr-only">Find saved resumes</legend>
                        <label className="resume-discovery-query">Search resume names<input ref={search} type="search" maxLength={120} value={view.query} onChange={event => setView({ ...view, query: event.target.value })} className={textControl} aria-controls="saved-resume-results" autoComplete="off" /></label>
                        <label><span id="resume-language-label">Draft language</span><select aria-labelledby="resume-language-label" value={view.language} onChange={event => setView({ ...view, language: event.target.value as LibraryView['language'] })} className={textControl} aria-controls="saved-resume-results"><option value="all">Any language</option><option value="en">English</option><option value="de">German</option></select></label>
                        <label><span id="resume-state-label">Draft status</span><select aria-labelledby="resume-state-label" value={view.state} onChange={event => setView({ ...view, state: event.target.value as LibraryView['state'] })} className={textControl} aria-controls="saved-resume-results"><option value="all">All statuses</option><option value="active">Active drafts</option><option value="retained">Drafts in trash</option><option value="reclaimed">Cleared after expiry</option></select></label>
                        <label><span id="resume-sort-label">Sort resumes</span><select aria-labelledby="resume-sort-label" value={view.sort} onChange={event => setView({ ...view, sort: event.target.value as LibraryView['sort'] })} className={textControl} aria-controls="saved-resume-results"><option value="original">Default order</option><option value="name-asc">Name A–Z</option><option value="name-desc">Name Z–A</option></select></label>
                        <div className="resume-discovery-summary"><p role="status" aria-live="polite" aria-atomic="true">Showing {visible.length} of {resumes.length} saved {resumes.length === 1 ? 'resume' : 'resumes'}</p><button type="button" disabled={!changed} onClick={clear}>Clear search and filters</button></div>
                    </fieldset>
                    <p className="resume-discovery-help">Search names with any letter case or accent. Language and status filters apply together. Open the labeled language draft below.</p>
                </div>
                {resumes.length === 0 && <p className="mt-4 text-muted">No resume drafts yet. Create your first one below.</p>}
                {resumes.length > 0 && visible.length === 0 && <div className="resume-discovery-empty"><h3>No matching resumes</h3><p>Try a different name or clear the search and filters. Your saved resumes have not changed.</p></div>}
                <ul id="saved-resume-results" className="workspace-library-list" hidden={visible.length === 0}>
                    {visible.map(resume => <li key={resume.id} className="py-5">
                        <div className="resume-library-row-heading"><h3 className="break-words text-lg font-medium">{resume.title}</h3><p>{resume.locales.length ? `${resume.locales.length} active ${resume.locales.length === 1 ? 'draft' : 'drafts'}` : 'No active drafts'}</p></div>
                        <div className="workspace-draft-actions">{resume.locales.filter(locale => view.language === 'all' || view.language === locale).map(locale => <Link key={locale} href={`/resumes/${resume.id}/drafts/${locale}`} className="workspace-draft-language" aria-label={`Open ${language[locale]} draft: ${resume.title}`}>Open {language[locale]} draft</Link>)}</div>
                        {!resume.locales.some(locale => view.language === 'all' || view.language === locale) && <p className="resume-library-unavailable">{view.language === 'all' ? 'No active draft is available to edit.' : `No ${language[view.language]} draft is available to edit.`}</p>}
                        {!!resume.retainedLocales?.length && <p className="text-sm text-muted">{resume.retainedLocales.map(locale => language[locale]).join(', ')} draft retained in trash. <Link className="underline" href="/workspace/resumes/trash">Check recovery availability</Link></p>}
                        {!!resume.reclaimedLocales?.length && <p className="text-sm text-muted">{resume.reclaimedLocales.map(locale => language[locale]).join(', ')} draft content was cleared after expiry. Create a new resume for a fresh version.</p>}
                        <OtherLanguage resume={resume} source={source} uncertainLocales={uncertainLocales} onUncertain={markLocaleUncertain} />
                        {resume.drafts?.map(draft => <ResumeDraftTrash key={`${draft.locale}/${draft.version}`} resumeId={resume.id} {...draft} uncertainMoves={uncertainMoves} onUncertain={markMoveUncertain} />)}
                    </li>)}
                </ul>
            </section>
            <section aria-labelledby="new-resume" className="workspace-library-section workspace-library-create">
                <h2 id="new-resume" tabIndex={-1} className="text-xl font-semibold">Create a resume</h2>
                <form onSubmit={submit} className="mt-6 space-y-6">
                    {(uncertain || Object.keys(form.errors).length > 0) && <div ref={feedback} id="resume-create-errors" role="alert" tabIndex={-1} className="my-6 space-y-3 text-danger focus:outline-2 focus:outline-offset-4 focus:outline-focus">
                        {uncertain ? <><p>Could not confirm whether your resume was created.</p><p>Check saved resumes before starting again. A new draft may already exist. Your name, language and entry choices are kept here until you leave this page.</p><a href="/workspace/resumes" className="inline-flex min-h-11 items-center underline underline-offset-4">Check saved resumes</a></> : <>{Object.entries(form.errors).map(([field, message]) => <p id={`resume-create-${field}-error`} key={field}>{String(message)}</p>)}<Link href="/workspace/resumes" className="underline underline-offset-4">Reload saved state</Link></>}
                    </div>}
                    <fieldset disabled={form.processing || uncertain} className="min-w-0 space-y-6 border-0 p-0"><legend className="workspace-sr-only">New resume details</legend>
                    <label className="block font-medium">Resume name<input required maxLength={120} value={form.data.title} onChange={event => form.setData('title', event.target.value)} className={textControl} autoComplete="off" aria-invalid={Boolean(form.errors.title)} aria-describedby={!uncertain && form.errors.title ? 'resume-create-title-error' : undefined} /></label>
                    <label className="block font-medium">Content language<select value={form.data.locale} onChange={event => form.setData('locale', event.target.value)} className={textControl}><option value="en">English</option><option value="de">German</option></select></label>
                    <EntrySelection entries={source.entries} selected={form.data.selectedEntryIds} onChange={ids => form.setData('selectedEntryIds', ids)} />
                    <p className="text-sm text-muted">Copied entries keep their current wording. Review them for the selected language. Creating and saving drafts does not publish or share them. Up to 100 resumes.</p>
                    <button className={primaryButton} disabled={form.processing || uncertain || resumes.length >= 100}>{form.processing ? 'Creating…' : 'Create private draft'}</button>
                    </fieldset>
                </form>
            </section>
        </main>
    </>;
}

ResumeIndex.layout = WorkspaceShell;
