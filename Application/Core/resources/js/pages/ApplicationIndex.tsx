import { Head, Link, router, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton, textControl } from '../components/ResumeForms';
import { ApplicationStatusBadge, applicationStatusLabel } from '../components/ApplicationStatusBadge';
import useApplicationCreationOutcome from '../components/useApplicationCreationOutcome';

const creationFieldTargets = { company: 'application-create-company', opportunityTitle: 'application-create-opportunity-title' };

type Resume = { id: string; title: string };
type Pages = { previous: string | null; next: string | null };
type Filters = { q: string; status: string; scope: string; view: string; dueBy: string };
const statuses = ['preparing', 'ready', 'submitted', 'interview', 'offer', 'rejected', 'withdrawn'];
const indexPath = '/workspace/applications';
const followupsPath = `${indexPath}?view=followups&scope=active`;
const remindersPath = `${indexPath}?view=reminders&scope=active`;
const reminderLabels = { overdue: 'Overdue', today: 'Due today', upcoming: 'Upcoming', completed: 'Completed' };
type Item = { id: string; company: string; opportunityTitle: string; resumeTitle: string | null; status: string; nextAction: string | null; followUpDate: string | null; followUpTimezone: string | null; archived: boolean; reminderState?: keyof typeof reminderLabels | null };

export default function ApplicationIndex({ applications: apps }: { applications: Pages & { items: Item[]; filters: Filters; resumes: Pages & { items: Resume[] } } }) {
    const form = useForm({ operationId: crypto.randomUUID(), company: '', opportunityTitle: '', resumeId: null });
    const creation = useApplicationCreationOutcome(form.processing, form.errors);
    const isFollowups = apps.filters.view === 'followups';
    const isReminders = apps.filters.view === 'reminders';
    const resetPath = isReminders ? remindersPath : isFollowups ? followupsPath : indexPath;
    const activeFilters = Boolean(apps.filters.q || apps.filters.dueBy || apps.filters.status !== 'all' || apps.filters.scope !== (isFollowups || isReminders ? 'active' : 'all'));
    return <><Head title="Applications" /><main className="workspace-library workspace-applications application-tracking space-y-6">
        <header className="workspace-page-heading tracking-heading">
            <div><h1>Applications</h1><p>Track opportunities, plan your next action and review application history.</p></div>
            <a className="workspace-primary" href="#add-application">Add an opportunity</a>
        </header>
        <nav className="workspace-section-nav tracking-nav" aria-label="Application views">
            <Link preserveState href={indexPath} aria-current={!isFollowups && !isReminders ? 'page' : undefined}>All applications</Link>
            <Link preserveState href={followupsPath} aria-current={isFollowups ? 'page' : undefined}>Follow-ups</Link>
            <Link preserveState href={remindersPath} aria-current={isReminders ? 'page' : undefined}>Reminders</Link>
            <Link href="/workspace/applications/trash">Trash</Link>
        </nav>
        <section aria-labelledby="your-applications" className="tracking-panel">
            <div className="tracking-section-heading"><div>
                <h2 id="your-applications" tabIndex={-1}>{isReminders ? 'Follow-up reminders' : isFollowups ? 'Follow-ups' : 'Your opportunities'}</h2>
                <p>{isReminders ? 'Pending dated follow-ups, earliest date first; overdue and due-today labels use each saved timezone. Open details to mark a follow-up complete. No external notifications are sent.' : isFollowups ? 'Dated follow-ups appear first, earliest date first. Undated next actions appear afterwards.' : 'Find an application by company, role, resume or next action.'}</p>
            </div></div>
            <form key={JSON.stringify(apps.filters)} action={indexPath} method="get" className="tracking-filters" onSubmit={event => {
                event.preventDefault();
                const data = new FormData(event.currentTarget);
                router.get(indexPath, { q: String(data.get('q') ?? '').trim(), status: String(data.get('status') ?? 'all'), scope: String(data.get('scope') ?? 'all'), view: apps.filters.view, dueBy: String(data.get('dueBy') ?? '') }, { preserveState: true });
            }}>
                <input type="hidden" name="view" value={apps.filters.view} />
                <label className="tracking-search">Search<input name="q" type="search" className={textControl} maxLength={255} defaultValue={apps.filters.q} placeholder="Company, role, resume or action" /></label>
                <label>Status<select name="status" className={textControl} defaultValue={apps.filters.status}><option value="all">All statuses</option>{statuses.map(value => <option key={value} value={value}>{applicationStatusLabel(value)}</option>)}</select></label>
                <label>Scope<select name="scope" disabled={isReminders} className={textControl} defaultValue={apps.filters.scope}><option value="all">All records</option><option value="active">Active</option><option value="archived">Archived</option></select></label>
                <div><label>Follow-up due by<input name="dueBy" type="date" className={textControl} min="1000-01-01" max="9999-12-31" defaultValue={apps.filters.dueBy} aria-describedby="followup-date-help" /></label><small id="followup-date-help">Includes this date; excludes undated records.</small></div>
                <div className="tracking-filter-actions">
                    <button className={primaryButton} type="submit">Apply filters</button>
                    <Link preserveState className="tracking-text-link" href={resetPath}>Reset filters</Link>
                </div>
            </form>
            <div className="tracking-results" role="status">
                <strong>{apps.items.length} {apps.items.length === 1 ? 'record' : 'records'} on this page</strong>
                {apps.next && <span>More records available</span>}
                {activeFilters && <span>Filters applied</span>}
                {isReminders && (['overdue', 'today', 'upcoming'] as const).map(state => <span key={state}>{apps.items.filter(item => item.reminderState === state).length} {reminderLabels[state].toLowerCase()}</span>)}
            </div>
            {apps.items.length === 0 ? <div className="tracking-empty">
                <h3>No matching {isReminders ? 'reminders' : isFollowups ? 'follow-ups' : 'applications'}.</h3>
                <p>{activeFilters ? 'Try another search or reset the filters.' : isReminders ? 'Add a follow-up date to an active application to see its reminder here.' : isFollowups ? 'Add a next action or follow-up date to an existing application. This is manual tracking, not a calendar reminder.' : 'Start tracking an opportunity when you find a role you want to pursue.'}</p>
                {activeFilters ? <Link preserveState className="tracking-text-link" href={resetPath}>Reset filters</Link> : isFollowups || isReminders ? <Link preserveState className="tracking-text-link" href={indexPath}>Open all applications</Link> : <a className="tracking-text-link" href="#add-application">Add an opportunity</a>}
            </div> : <div className="tracking-table">
                <div className="tracking-row tracking-columns" aria-hidden="true"><span>Company / Role</span><span>Status</span><span>Resume</span><span>Next action &amp; follow-up</span></div>
                <ul role="list" aria-label={isReminders ? 'Reminders on this page' : isFollowups ? 'Follow-ups on this page' : 'Applications on this page'}>
                    {apps.items.map(item => <li key={item.id} className="tracking-row tracking-record">
                        <div className="tracking-opportunity">
                            <Link className="tracking-company" href={`/applications/${item.id}`} aria-label={`${item.company} · ${item.opportunityTitle}`}><strong>{item.company}</strong><span>{item.opportunityTitle}</span></Link>
                            <div className="tracking-record-actions">
                                <Link className="tracking-text-link" href={`/applications/${item.id}`}>{item.archived ? 'View details' : 'Edit details and follow-up'}</Link>
                                <Link className="tracking-text-link" href={`/applications/${item.id}/progress`}>Progress and history</Link>
                            </div>
                        </div>
                        <div className="tracking-state"><span className="tracking-mobile-label">Status</span><ApplicationStatusBadge status={item.status} archived={item.archived} /></div>
                        <div className="tracking-resume"><span className="tracking-mobile-label">Resume</span>{item.resumeTitle ?? 'No associated resume'}</div>
                        <div className="tracking-next"><span className="tracking-mobile-label">Next action &amp; follow-up</span>
                            {item.reminderState && <strong className={item.reminderState === 'overdue' ? 'text-danger' : 'text-ink'}>{reminderLabels[item.reminderState]}</strong>}
                            <p>{item.nextAction || 'No next action recorded'}</p>
                            {item.followUpDate ? <p className="tracking-date"><time dateTime={item.followUpDate}>{item.followUpDate}</time>{item.followUpTimezone ? ` · ${item.followUpTimezone}` : ''}</p> : <p className="tracking-date">No due date</p>}
                        </div>
                    </li>)}
                </ul>
            </div>}
            {(apps.previous || apps.next) && <nav aria-label="Application pages" className="tracking-pagination">{apps.previous && <Link preserveState href={apps.previous}>Previous applications</Link>}{apps.next && <Link preserveState href={apps.next}>More applications</Link>}</nav>}
        </section>
        <section aria-labelledby="add-application" className="tracking-panel tracking-create">
            <div className="tracking-section-heading"><div><h2 id="add-application" tabIndex={-1}>Add an opportunity</h2><p>Saving creates a private tracking record. It does not send anything to an employer. You can choose a resume later.</p></div></div>
            {(creation.uncertain || Object.keys(form.errors).length > 0) && <div ref={creation.feedback} tabIndex={-1} className="focus:outline-2 focus:outline-offset-4 focus:outline-focus">
                {creation.uncertain ? <div role="alert" className="space-y-3 text-danger"><h3 className="font-semibold">Application creation could not be confirmed</h3><p>This opportunity may already be saved. Check saved applications before creating another record. Your company and role remain here until you leave; nothing is retried automatically.</p><a className="tracking-text-link" href={indexPath}>Check saved applications</a></div> : <DraftErrors errors={form.errors} reload={indexPath} fieldTargets={creationFieldTargets} />}
            </div>}
            <form className="tracking-create-fields" aria-busy={form.processing} onSubmit={event => { event.preventDefault(); if (!creation.begin()) return; form.clearErrors(); form.post('/applications', { onCancel: creation.onCancel, onFinish: creation.onFinish }); }}>
                <label>Company<input id={creationFieldTargets.company} className={textControl} disabled={form.processing || creation.uncertain} required maxLength={255} aria-invalid={!creation.uncertain && form.errors.company ? true : undefined} aria-describedby={!creation.uncertain && form.errors.company ? `${creationFieldTargets.company}-error` : undefined} value={form.data.company} onChange={event => form.setData('company', event.target.value)} /></label>
                <label>Opportunity or role<input id={creationFieldTargets.opportunityTitle} className={textControl} disabled={form.processing || creation.uncertain} required maxLength={255} aria-invalid={!creation.uncertain && form.errors.opportunityTitle ? true : undefined} aria-describedby={!creation.uncertain && form.errors.opportunityTitle ? `${creationFieldTargets.opportunityTitle}-error` : undefined} value={form.data.opportunityTitle} onChange={event => form.setData('opportunityTitle', event.target.value)} /></label>
                <button className={primaryButton} disabled={form.processing || creation.uncertain}>{form.processing ? 'Creating application…' : 'Create application'}</button>
            </form>
            <div className="tracking-resume-choices"><h3>Or start with an active resume</h3>
                {apps.resumes.items.length === 0 && <p>No active resumes on this page. <Link className="tracking-text-link" href="/workspace/resumes">Open resumes</Link></p>}
                <ul>{apps.resumes.items.map(resume => <li key={resume.id}><Link className="tracking-text-link" href={`/resumes/${resume.id}/submissions`}>{resume.title}</Link></li>)}</ul>
                <nav aria-label="Available resume pages" className="tracking-pagination">{apps.resumes.previous && <Link preserveState href={apps.resumes.previous}>Previous resumes</Link>}{apps.resumes.next && <Link preserveState href={apps.resumes.next}>More resumes</Link>}</nav>
            </div>
        </section>
    </main></>;
}
ApplicationIndex.layout = WorkspaceShell;
