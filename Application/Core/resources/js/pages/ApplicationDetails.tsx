import { Head, Link, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton, textControl } from '../components/ResumeForms';
import { ApplicationStatusBadge } from '../components/ApplicationStatusBadge';

type Application = { id: string; resumeId: string | null; company: string; opportunityTitle: string; version: number; status: string; canCapture: boolean; canTrash: boolean; opportunityUrl: string | null; coverLetter: string; nextAction: string | null; followUpDate: string | null; followUpTimezone: string | null };

export default function ApplicationDetails({ application, status }: { application: Application; status?: string }) {
    return <DetailsForm key={`${application.id}/${application.version}`} application={application} status={status} />;
}

function DetailsForm({ application: app, status }: { application: Application; status?: string }) {
    const path = app.resumeId ? `/resumes/${app.resumeId}/submission-contexts/${app.id}` : `/applications/${app.id}`;
    const form = useForm({ expectedVersion: app.version, company: app.company, opportunityTitle: app.opportunityTitle, opportunityUrl: app.opportunityUrl ?? '', coverLetter: app.coverLetter, nextAction: app.nextAction ?? '', followUpDate: app.followUpDate ?? '', followUpTimezone: app.followUpTimezone ?? '' });
    const archive = useForm({ expectedVersion: app.version, archived: app.canCapture });
    const trash = useForm({ expectedVersion: app.version, trashed: true, confirmed: false });
    const busy = form.processing || archive.processing || trash.processing;
    return <><Head title="Application details" /><main className="workspace-library workspace-applications application-tracking space-y-6">
        <nav aria-label="Application navigation" className="workspace-section-nav tracking-nav"><Link className="inline-flex min-h-11 items-center underline" href="/workspace/applications">All applications</Link><Link className="inline-flex min-h-11 items-center underline" href={`/applications/${app.id}/progress`}>Progress and history</Link>{app.resumeId && <Link className="inline-flex min-h-11 items-center underline" href={path}>Actual material</Link>}<Link className="inline-flex min-h-11 items-center underline" href={`/applications/${app.id}/resume`}>{app.resumeId ? 'Change associated resume' : 'Choose a resume for material capture'}</Link></nav>
        <header className="workspace-application-heading space-y-3"><h1 className="text-3xl font-semibold">Application details</h1><div className="tracking-detail-title"><p className="break-words text-xl font-semibold">{app.company} · {app.opportunityTitle}</p><ApplicationStatusBadge status={app.status} archived={!app.canCapture} /></div>
            <p className="text-muted">Keep your current opportunity and authored letter here. Saving does not send an application, change its progress or replace material already recorded as submitted.</p></header>
        <DraftErrors errors={form.errors} reload={`${path}/details`} />
        {status && <p role="status">{status}</p>}
        {!app.canCapture && <p role="status">This application is archived. Restore it before editing.</p>}
        <form className="tracking-details-form space-y-5" onSubmit={event => { event.preventDefault(); form.patch(`${path}/details`); }}>
            <fieldset disabled={!app.canCapture || busy} className="tracking-panel tracking-fields"><legend className="tracking-legend">Opportunity</legend>
                <label className="block">Company<input className={textControl} required maxLength={255} value={form.data.company} onChange={event => form.setData('company', event.target.value)} /></label>
                <label className="block">Opportunity or role<input className={textControl} required maxLength={255} value={form.data.opportunityTitle} onChange={event => form.setData('opportunityTitle', event.target.value)} /></label>
                <label className="block tracking-field-wide">Opportunity URL (optional)<input className={textControl} type="url" maxLength={2048} value={form.data.opportunityUrl} onChange={event => form.setData('opportunityUrl', event.target.value)} /></label>
                <label className="block tracking-field-wide">Authored cover letter (optional)<textarea className={`${textControl} min-h-64`} maxLength={100000} value={form.data.coverLetter} onChange={event => form.setData('coverLetter', event.target.value)} /></label>
            </fieldset>
            <fieldset disabled={!app.canCapture || busy} className="tracking-panel tracking-fields"><legend className="tracking-legend">Next step</legend>
                <label className="block tracking-field-wide">Next action (optional)<textarea className={textControl} maxLength={2048} value={form.data.nextAction} onChange={event => form.setData('nextAction', event.target.value)} /></label>
                <label className="block">Follow-up date (optional)<input className={textControl} type="date" value={form.data.followUpDate} onChange={event => form.setData('followUpDate', event.target.value)} /></label>
                <label className="block">Follow-up timezone<input className={textControl} required={!!form.data.followUpDate} maxLength={64} placeholder="Europe/Berlin" value={form.data.followUpTimezone} onChange={event => form.setData('followUpTimezone', event.target.value)} /></label>
                <p className="text-sm text-muted tracking-field-wide">Enter a timezone with the date, or clear both. This is a date you track manually; saving creates no reminder or calendar event.</p>
            </fieldset>
            <button className={primaryButton} disabled={!app.canCapture || busy}>{form.processing ? 'Saving details…' : 'Save application details'}</button>
        </form>
        <section className="tracking-panel space-y-3" aria-labelledby="archive-heading">
            <h2 id="archive-heading" className="text-xl font-semibold">Application archive</h2>
            <p className="text-muted">{app.canCapture ? 'Archive to remove this application from active follow-ups and prevent further edits. Its details, progress and recorded material history remain available.' : 'Restore this application to edit its details and track its follow-up again. Recorded history remains unchanged.'}</p>
            <DraftErrors errors={archive.errors} reload={`${path}/details`} />
            <form onSubmit={event => { event.preventDefault(); archive.patch(`/applications/${app.id}/archive`); }}>
                {form.isDirty && <p className="mb-3 text-sm text-muted">Save your changes before archiving.</p>}
                <button type="submit" className={primaryButton} disabled={busy || form.isDirty}>{archive.processing ? 'Saving archive state…' : app.canCapture ? 'Archive application' : 'Restore application'}</button>
            </form>
        </section>
        <section className="tracking-panel space-y-3" aria-labelledby="trash-heading">
            <h2 id="trash-heading" className="text-xl font-semibold">Application trash</h2>
            {app.canTrash ? <>
                <p className="text-muted">Move this private application out of your workspace. You can recover it within 30 days. No recorded material is deleted by this action.</p>
                <DraftErrors errors={trash.errors} reload={`${path}/details`} />
                <form className="space-y-3" onSubmit={event => { event.preventDefault(); trash.patch(`/applications/${app.id}/trash`); }}>
                    <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={trash.data.confirmed} disabled={busy || form.isDirty} onChange={event => trash.setData('confirmed', event.target.checked)} />I confirm moving this application to trash.</label>
                    {form.isDirty && <p className="text-sm text-muted">Save your changes before moving to trash.</p>}
                    <button className={primaryButton} disabled={busy || form.isDirty || !trash.data.confirmed}>{trash.processing ? 'Moving to trash…' : 'Move to trash'}</button>
                </form>
            </> : <p className="text-muted">Applications with recorded progress or material captures must use the archive to preserve access to history.</p>}
        </section>
    </main></>;
}
ApplicationDetails.layout = WorkspaceShell;
