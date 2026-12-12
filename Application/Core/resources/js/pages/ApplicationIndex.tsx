import { Head, Link, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton, textControl } from '../components/ResumeForms';

type Resume = { id: string; title: string };
type Pages = { previous: string | null; next: string | null };
type Item = { id: string; company: string; opportunityTitle: string; resumeTitle: string | null; status: string; nextAction: string | null; followUpDate: string | null; followUpTimezone: string | null; archived: boolean };

export default function ApplicationIndex({ applications: apps }: { applications: Pages & { items: Item[]; resumes: Pages & { items: Resume[] } } }) {
    const form = useForm({ operationId: crypto.randomUUID(), company: '', opportunityTitle: '', resumeId: null });
    return <><Head title="Applications" /><main className="workspace-library workspace-applications space-y-7">
        <header className="workspace-application-heading space-y-3"><h1 className="text-3xl font-semibold">Applications</h1><p className="text-muted">Your private opportunities across resumes. Recorded progress is manual; these records do not send material or confirm employer receipt.</p><a className="workspace-primary" href="#add-application">Add an opportunity</a></header><nav className="workspace-section-nav" aria-label="Application sections"><a href="#your-applications">Your opportunities</a><a href="#add-application">Add an opportunity</a></nav>
        <section aria-labelledby="your-applications" className="space-y-4"><h2 id="your-applications" tabIndex={-1} className="text-xl font-semibold">Your opportunities</h2>
            {apps.items.length === 0 && <p>No applications recorded yet. Add an opportunity below, with or without a resume.</p>}
            <ul className="workspace-library-list divide-y divide-control">{apps.items.map(item => <li key={item.id} className="space-y-2 py-5">
                <Link className="inline-flex min-h-11 items-center break-words text-lg font-semibold underline" href={`/applications/${item.id}`}>{item.company} · {item.opportunityTitle}</Link>
                <p className="break-words text-muted">{item.resumeTitle ?? 'No associated resume'} · {item.status}{item.archived ? ' · Archived' : ''}</p>
                {item.nextAction && <p className="whitespace-pre-wrap break-words">Next: {item.nextAction}</p>}
                {item.followUpDate && <p>Follow-up: <time dateTime={item.followUpDate}>{item.followUpDate}</time> · {item.followUpTimezone}</p>}
                <Link className="inline-flex min-h-11 items-center underline" href={`/applications/${item.id}/progress`}>Progress and history</Link>
            </li>)}</ul>
            <nav aria-label="Application pages" className="flex flex-wrap gap-6">{apps.previous && <Link className="inline-flex min-h-11 items-center underline" href={apps.previous}>Previous applications</Link>}{apps.next && <Link className="inline-flex min-h-11 items-center underline" href={apps.next}>More applications</Link>}</nav>
        </section>
        <section aria-labelledby="add-application" className="space-y-4 border-t border-control pt-7"><h2 id="add-application" tabIndex={-1} className="text-xl font-semibold">Add an opportunity</h2><p>You can choose a resume later.</p>
            <DraftErrors errors={form.errors} reload="/workspace/applications" />
            <form className="space-y-5" onSubmit={event => { event.preventDefault(); form.post('/applications'); }}>
                <label className="block">Company<input className={textControl} required maxLength={255} value={form.data.company} onChange={event => form.setData('company', event.target.value)} /></label>
                <label className="block">Opportunity or role<input className={textControl} required maxLength={255} value={form.data.opportunityTitle} onChange={event => form.setData('opportunityTitle', event.target.value)} /></label>
                <button className={primaryButton} disabled={form.processing}>{form.processing ? 'Creating application…' : 'Create application'}</button>
            </form><p>Or start with an active resume:</p>
            {apps.resumes.items.length === 0 && <p>No active resumes on this page. <Link className="underline" href="/workspace/resumes">Open resumes</Link></p>}
            <ul>{apps.resumes.items.map(resume => <li key={resume.id}><Link className="inline-flex min-h-11 items-center break-words underline" href={`/resumes/${resume.id}/submissions`}>{resume.title}</Link></li>)}</ul>
            <nav aria-label="Available resume pages" className="flex flex-wrap gap-6">{apps.resumes.previous && <Link className="inline-flex min-h-11 items-center underline" href={apps.resumes.previous}>Previous resumes</Link>}{apps.resumes.next && <Link className="inline-flex min-h-11 items-center underline" href={apps.resumes.next}>More resumes</Link>}</nav>
        </section>
    </main></>;
}
ApplicationIndex.layout = WorkspaceShell;
