import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import ResumeDraftTrash from '../components/ResumeDraftTrash';
import { DraftErrors, EntrySelection, language, primaryButton, textControl, type Entry } from '../components/ResumeForms';

type Resume = { id: string; title: string; locales: ('en' | 'de')[]; drafts?: { locale: 'en' | 'de'; version: number; canTrash: boolean }[]; retainedLocales?: ('en' | 'de')[]; reclaimedLocales?: ('en' | 'de')[] };
type Source = { version: number; entries: Entry[] };

function OtherLanguage({ resume, source }: { resume: Resume; source: Source }) {
    const existing = [...resume.locales, ...(resume.retainedLocales ?? []), ...(resume.reclaimedLocales ?? [])];
    const locale = existing.includes('en') ? 'de' : 'en';
    const form = useForm({ locale, expectedSourceVersion: source.version, selectedEntryIds: [] as string[] });
    if (existing.length === 2) return null;
    return <form onSubmit={event => { event.preventDefault(); form.post(`/resumes/${resume.id}/drafts`); }}>
        <DraftErrors errors={form.errors} reload="/workspace/resumes" />
        <button disabled={form.processing} className="min-h-11 text-sm underline underline-offset-4 disabled:opacity-60">{form.processing ? 'Creating…' : `Start empty ${language[locale]} draft`}</button>
    </form>;
}

export default function ResumeIndex({ resumes, source }: { resumes: Resume[]; source: Source }) {
    const form = useForm({ title: '', locale: 'en', expectedSourceVersion: source.version, selectedEntryIds: [] as string[] });
    function submit(event: FormEvent) { event.preventDefault(); form.post('/resumes'); }
    return <>
        <Head title="Your resume drafts" />
        <main className="workspace-library workspace-resumes">
            <div className="workspace-page-heading"><div><h1>Your resume drafts</h1><p>Make a version for each opportunity. English and German content are written independently, with no automatic translation.</p></div><a className="workspace-primary" href="#new-resume">Create a resume</a></div>
            <nav className="workspace-section-nav" aria-label="Resume sections"><a href="#saved-drafts">Saved resumes ({resumes.length})</a><a href="#new-resume">Create a resume</a><Link href="/workspace/resumes/trash">Draft trash</Link></nav>
            <section aria-labelledby="saved-drafts" className="workspace-library-section">
                <h2 id="saved-drafts" tabIndex={-1} className="text-xl font-semibold">Saved resumes</h2>
                {resumes.length === 0 ? <p className="mt-4 text-muted">No resume drafts yet. Create your first one below.</p> : <ul className="workspace-library-list">
                    {resumes.map(resume => <li key={resume.id} className="py-5">
                        <h3 className="break-words text-lg font-medium">{resume.title}</h3>
                        <div className="workspace-draft-actions">{resume.locales.map(locale => <Link key={locale} href={`/resumes/${resume.id}/drafts/${locale}`} className="workspace-draft-language">Open {language[locale]} draft</Link>)}</div>
                        {!!resume.retainedLocales?.length && <p className="text-sm text-muted">{resume.retainedLocales.map(locale => language[locale]).join(', ')} draft retained in trash. <Link className="underline" href="/workspace/resumes/trash">Check recovery availability</Link></p>}
                        {!!resume.reclaimedLocales?.length && <p className="text-sm text-muted">{resume.reclaimedLocales.map(locale => language[locale]).join(', ')} draft content was cleared after expiry. Create a new resume for a fresh version.</p>}
                        <OtherLanguage resume={resume} source={source} />
                        {resume.drafts?.map(draft => <ResumeDraftTrash key={`${draft.locale}/${draft.version}`} resumeId={resume.id} {...draft} />)}
                    </li>)}
                </ul>}
            </section>
            <section aria-labelledby="new-resume" className="workspace-library-section workspace-library-create">
                <h2 id="new-resume" tabIndex={-1} className="text-xl font-semibold">Create a resume</h2>
                <form onSubmit={submit} className="mt-6 space-y-6">
                    <DraftErrors errors={form.errors} reload="/workspace/resumes" />
                    <label className="block font-medium">Resume name<input required maxLength={120} value={form.data.title} onChange={event => form.setData('title', event.target.value)} className={textControl} autoComplete="off" /></label>
                    <label className="block font-medium">Content language<select value={form.data.locale} onChange={event => form.setData('locale', event.target.value)} className={textControl}><option value="en">English</option><option value="de">German</option></select></label>
                    <EntrySelection entries={source.entries} selected={form.data.selectedEntryIds} onChange={ids => form.setData('selectedEntryIds', ids)} />
                    <p className="text-sm text-muted">Copied entries keep their current wording. Review them for the selected language. Creating and saving drafts does not publish or share them. Up to 100 resumes.</p>
                    <button className={primaryButton} disabled={form.processing || resumes.length >= 100}>{form.processing ? 'Creating…' : 'Create private draft'}</button>
                </form>
            </section>
        </main>
    </>;
}

ResumeIndex.layout = WorkspaceShell;
