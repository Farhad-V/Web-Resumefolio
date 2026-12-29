import { Head, Link, router, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton, textControl } from '../components/ResumeForms';

type Resume = { id: string; title: string };
type Pages = { previous: string | null; next: string | null };
type Filters = { q: string; status: string; scope: string; view: string };
const statuses = ['preparing', 'ready', 'submitted', 'interview', 'offer', 'rejected', 'withdrawn'];
const statusLabel = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);
const indexPath = '/workspace/applications';
type Item = { id: string; company: string; opportunityTitle: string; resumeTitle: string | null; status: string; nextAction: string | null; followUpDate: string | null; followUpTimezone: string | null; archived: boolean };

export default function ApplicationIndex({ applications: apps }: { applications: Pages & { items: Item[]; filters: Filters; resumes: Pages & { items: Resume[] } } }) {
    const form = useForm({ operationId: crypto.randomUUID(), company: '', opportunityTitle: '', resumeId: null });
    return <><Head title="Applications" /><main className="workspace-library workspace-applications space-y-7">
        <header className="workspace-application-heading space-y-3">
            <h1 className="text-3xl font-semibold">Applications</h1>
            <p className="text-muted">Manage your private opportunities, next actions and application history.</p>
            <a className="workspace-primary" href="#add-application">Add an opportunity</a>
        </header>
        <nav className="workspace-section-nav" aria-label="Application views">
            <Link href={indexPath} aria-current={apps.filters.view === 'all' ? 'page' : undefined} className={apps.filters.view === 'all' ? 'font-semibold underline' : undefined}>All applications</Link>
            <Link href={`${indexPath}?view=followups&scope=active`} aria-current={apps.filters.view === 'followups' ? 'page' : undefined} className={apps.filters.view === 'followups' ? 'font-semibold underline' : undefined}>Follow-ups</Link>
            <Link href="/workspace/applications/trash">Trash</Link>
        </nav>
        <section aria-labelledby="your-applications" className="space-y-4">
            <h2 id="your-applications" tabIndex={-1} className="text-xl font-semibold">{apps.filters.view === 'followups' ? 'Follow-ups' : 'Your opportunities'}</h2>
            <form key={JSON.stringify(apps.filters)} action={indexPath} method="get" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" onSubmit={event => {
                event.preventDefault();
                const data = new FormData(event.currentTarget);
                router.get(indexPath, { q: String(data.get('q') ?? '').trim(), status: String(data.get('status') ?? 'all'), scope: String(data.get('scope') ?? 'all'), view: apps.filters.view });
            }}>
                <input type="hidden" name="view" value={apps.filters.view} />
                <label className="block">Search<input name="q" type="search" className={textControl} maxLength={255} defaultValue={apps.filters.q} placeholder="Company, role, resume or action" /></label>
                <label className="block">Status<select name="status" className={textControl} defaultValue={apps.filters.status}><option value="all">All statuses</option>{statuses.map(value => <option key={value} value={value}>{statusLabel(value)}</option>)}</select></label>
                <label className="block">Scope<select name="scope" className={textControl} defaultValue={apps.filters.scope}><option value="all">All records</option><option value="active">Active</option><option value="archived">Archived</option></select></label>
                <div className="flex flex-wrap items-center gap-4 sm:col-span-2 lg:col-span-3">
                    <button className={primaryButton} type="submit">Apply filters</button>
                    <Link className="inline-flex min-h-11 items-center underline" href={apps.filters.view === 'followups' ? `${indexPath}?view=followups&scope=active` : indexPath}>Reset filters</Link>
                </div>
            </form>
            {apps.items.length === 0 && <p role="status">No matching {apps.filters.view === 'followups' ? 'follow-ups' : 'applications'}. {apps.filters.view === 'all' && <a className="underline" href="#add-application">Add an opportunity</a>}</p>}
            {apps.items.length > 0 && <ul className="workspace-library-list divide-y divide-control">{apps.items.map(item => <li key={item.id} className="space-y-2 py-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Link className="inline-flex min-h-11 min-w-0 items-center break-words text-lg font-semibold underline" href={`/applications/${item.id}`}>{item.company} · {item.opportunityTitle}</Link>
                    <span className="rounded-md border border-control px-2 py-1 text-sm font-medium">{statusLabel(item.status)}{item.archived ? ' · Archived' : ''}</span>
                </div>
                <p className="break-words text-muted">{item.resumeTitle ?? 'No associated resume'}</p>
                {item.nextAction && <p className="whitespace-pre-wrap break-words">Next: {item.nextAction}</p>}
                {item.followUpDate && <p>Follow-up: <time dateTime={item.followUpDate}>{item.followUpDate}</time> · {item.followUpTimezone}</p>}
                {apps.filters.view === 'followups' && !item.followUpDate && <p className="text-muted">No due date</p>}
                <div className="flex flex-wrap gap-x-5">
                    <Link className="inline-flex min-h-11 items-center underline" href={`/applications/${item.id}`}>{item.archived ? 'View details' : 'Edit details and follow-up'}</Link>
                    <Link className="inline-flex min-h-11 items-center underline" href={`/applications/${item.id}/progress`}>Progress and history</Link>
                </div>
            </li>)}</ul>}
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
