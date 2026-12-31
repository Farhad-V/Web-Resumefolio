import { Head, Link, usePage } from '@inertiajs/react';
import WorkspaceShell, { type WorkspaceContext } from '../components/WorkspaceShell';

type ProfileSummary = { state: 'empty' | 'ready' | 'unavailable'; entryCount: number | null };
type Followup = { id: string; company: string; opportunityTitle: string; status: string; nextAction: string | null; followUpDate: string | null; followUpTimezone: string | null; reminderCompleted: boolean };
type ApplicationOutcomes = { submitted: number; interview: number; offer: number; rejected: number; responseCount: number; eligibleCount: number; responseRate: number | null };
type ApplicationSummary = { outcomes: ApplicationOutcomes; activeCount: number; archivedCount: number; followupCount: number; followups: Followup[] };
const applications = '/workspace/applications';
const followups = `${applications}?view=followups&scope=active`;
const statusLabel = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

function OutcomeSummary({ outcomes }: { outcomes: ApplicationOutcomes }) {
    const stages = [
        { status: 'submitted', label: 'Submitted', count: outcomes.submitted },
        { status: 'interview', label: 'Interview', count: outcomes.interview },
        { status: 'offer', label: 'Offer', count: outcomes.offer },
        { status: 'rejected', label: 'Rejected', count: outcomes.rejected },
    ];
    return <section className="workspace-dashboard-section workspace-outcomes" aria-labelledby="outcomes-heading">
        <h2 id="outcomes-heading">Application outcomes</h2>
        <p className="workspace-supporting">Current recorded stages, including archived applications. Trashed records are excluded.</p>
        <dl className="workspace-outcome-list">{stages.map(stage => <div key={stage.status}>
            <dt><Link href={`${applications}?status=${stage.status}&scope=all`}>{stage.label}</Link></dt>
            <dd>{stage.count}</dd>
        </div>)}</dl>
        <div className="workspace-response-rate">
            <div><h3>Recorded response rate</h3><p className="workspace-supporting">{outcomes.eligibleCount === 0 ? 'No submitted or response-stage applications yet.' : `${outcomes.responseCount} of ${outcomes.eligibleCount} applications are in a response stage.`}</p></div>
            <strong aria-label={outcomes.responseRate === null ? 'Not available' : `${outcomes.responseRate} percent`}>{outcomes.responseRate === null ? '—' : `${outcomes.responseRate}%`}</strong>
        </div>
        <p className="workspace-dashboard-note">Interview, offer and rejected relative to submitted, interview, offer and rejected. Preparing, ready and withdrawn are excluded. This is a snapshot of manually recorded statuses, not employer email activity.</p>
    </section>;
}

export default function Workspace({ profileSummary, applicationSummary }: { profileSummary: ProfileSummary; applicationSummary: ApplicationSummary }) {
    const { workspace } = usePage<{ workspace: WorkspaceContext | null }>().props;
    const forge = workspace?.forge;
    return <>
        <Head title="Your workspace" />
        <main className="workspace-dashboard">
            <div className="workspace-dashboard-heading">
                <div className="workspace-introduction"><h1>Your workspace</h1><p>Keep applications moving and prepare the materials you need next.</p></div>
                <Link className="workspace-primary" href={applications}>Track an application</Link>
            </div>
            <div className="workspace-dashboard-grid">
                <section className="workspace-dashboard-section" aria-labelledby="applications-heading">
                    <h2 id="applications-heading">Applications & follow-up</h2>
                    <div className="workspace-application-summary" aria-label="Application totals">
                        <Link href={`${applications}?scope=active`}><strong>{applicationSummary.activeCount}</strong><span>Active</span></Link>
                        <Link href={followups}><strong>{applicationSummary.followupCount}</strong><span>Follow-ups</span></Link>
                        <Link href={`${applications}?scope=archived`}><strong>{applicationSummary.archivedCount}</strong><span>Archived</span></Link>
                    </div>
                    <h3 className="workspace-followup-heading">Recorded next actions</h3>
                    <p className="workspace-supporting">Follow-up totals include saved actions even when their dated reminder is complete. Pending reminders are listed separately.</p>
                    {applicationSummary.followups.length === 0
                        ? <p className="workspace-supporting">{applicationSummary.activeCount === 0 ? 'No active applications yet. Track an opportunity to get started.' : 'No follow-ups scheduled. Add a next action or follow-up date to an existing application.'}</p>
                        : <ul className="workspace-followup-list" aria-label="Next actions">{applicationSummary.followups.map(item => <li key={item.id}>
                            <Link href={`/applications/${item.id}`}><strong>{item.company} · {item.opportunityTitle}</strong></Link>
                            <span className="workspace-followup-status">{statusLabel(item.status)}</span>
                            {item.reminderCompleted && <p className="workspace-supporting font-semibold">Follow-up completed</p>}
                            {item.nextAction && <p>{item.nextAction}</p>}
                            <p className="workspace-supporting">{item.followUpDate ? <><time dateTime={item.followUpDate}>{item.followUpDate}</time> · {item.followUpTimezone}</> : 'No due date'}</p>
                        </li>)}</ul>}
                    {applicationSummary.followupCount > applicationSummary.followups.length && <p className="workspace-dashboard-note">Showing {applicationSummary.followups.length} of {applicationSummary.followupCount} follow-ups.</p>}
                    <div className="workspace-dashboard-actions"><Link className="workspace-dashboard-link" href={followups}>Open all follow-ups</Link><Link className="workspace-dashboard-link" href={`${applications}?view=reminders&scope=active`}>Open pending reminders</Link><Link className="workspace-dashboard-link" href={applications}>Open applications</Link></div>
                    <p className="workspace-dashboard-note">Recording an application does not send anything to an employer.</p>
                </section>
                <section className="workspace-dashboard-section" aria-labelledby="forge-heading">
                    <h2 id="forge-heading">ProjectForge</h2>
                    <p className="workspace-supporting">{forge?.state === 'available' ? 'Continue to your separate repository workspace.' : forge?.state === 'not_entitled' ? 'ProjectForge access is not enabled for this account.' : 'ProjectForge is currently unavailable. Your Core workspace remains available.'}</p>
                    {forge?.state === 'available' && forge.url
                        ? <a className="workspace-primary" href={forge.url} target="_blank" rel="noopener noreferrer" referrerPolicy="no-referrer">Open ProjectForge <span aria-hidden="true">↗</span><span className="workspace-sr-only"> (opens in a new tab)</span></a>
                        : <Link className="workspace-dashboard-link" href="/workspace/projectforge">View access information</Link>}
                    <p className="workspace-dashboard-note">Repository permissions and Git credentials are checked separately.</p>
                </section>
            </div>
            <OutcomeSummary outcomes={applicationSummary.outcomes} />
            <section className="workspace-sections" aria-labelledby="preparation-heading">
                <h2 id="preparation-heading">Professional materials</h2>
                <p className="workspace-supporting">Prepare private drafts and manage the files you want to use.</p>
                <ul>
                    <li><Link href="/workspace/resumes"><span><strong>Resumes</strong><span>Tailored English and German drafts</span></span><span className="workspace-availability">Open drafts</span></Link></li>
                    <li><Link href="/workspace/media"><span><strong>My Files</strong><span>Your private files and media</span></span><span className="workspace-availability">Open library</span></Link></li>
                </ul>
            </section>
            <section className="workspace-profile" aria-labelledby="profile-heading">
                <div><h2 id="profile-heading">{profileSummary.state === 'empty' ? 'Start with your private profile' : 'Your private profile'}</h2>
                    {profileSummary.state === 'unavailable'
                        ? <p role="alert">Your profile summary is unavailable. Reload the workspace to check again. No profile changes have been made.</p>
                        : profileSummary.state === 'empty'
                            ? <p>Add the experience, achievements and skills you want to reuse. Your entries stay private.</p>
                            : <p>You have {profileSummary.entryCount} saved professional {profileSummary.entryCount === 1 ? 'entry' : 'entries'}. Review them before preparing a tailored resume.</p>}
                </div>
                {profileSummary.state !== 'unavailable' && <Link className="workspace-primary" href="/profile">{profileSummary.state === 'empty' ? 'Build your profile' : 'Open private profile'}</Link>}
                {profileSummary.state === 'unavailable' && <Link className="workspace-primary" href="/workspace">Reload workspace</Link>}
            </section>
            <div className="workspace-footer"><p>English interface. Professional content keeps its own selected language.</p><Link href="/account">Review account & security</Link></div>
        </main>
    </>;
}

Workspace.layout = WorkspaceShell;
