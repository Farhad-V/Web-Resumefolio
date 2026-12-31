import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton, textControl } from '../components/ResumeForms';
import { ApplicationStatusBadge } from '../components/ApplicationStatusBadge';

type Application = { id: string; resumeId: string | null; company: string; opportunityTitle: string; version: number; status: string; canCapture: boolean; canTrash: boolean; opportunityUrl: string | null; coverLetter: string; nextAction: string | null; followUpDate: string | null; followUpTimezone: string | null; reminderState?: 'overdue' | 'today' | 'upcoming' | 'completed' | null };

export default function ApplicationDetails({ application, status }: { application: Application; status?: string }) {
    return <DetailsForm key={`${application.id}/${application.version}`} application={application} status={status} />;
}

function DetailsForm({ application: app, status }: { application: Application; status?: string }) {
    const path = app.resumeId ? `/resumes/${app.resumeId}/submission-contexts/${app.id}` : `/applications/${app.id}`;
    const form = useForm({ expectedVersion: app.version, company: app.company, opportunityTitle: app.opportunityTitle, opportunityUrl: app.opportunityUrl ?? '', coverLetter: app.coverLetter, nextAction: app.nextAction ?? '', followUpDate: app.followUpDate ?? '', followUpTimezone: app.followUpTimezone ?? '' });
    const archive = useForm({ expectedVersion: app.version, archived: app.canCapture });
    const trash = useForm({ expectedVersion: app.version, trashed: true, confirmed: false });
    const reminder = useForm({ expectedVersion: app.version, confirmed: false });
    const reminderPending = app.reminderState === 'overdue' || app.reminderState === 'today' || app.reminderState === 'upcoming';
    type Mutation = 'details' | 'archive' | 'trash' | 'reminder';
    const busy = form.processing || archive.processing || trash.processing || reminder.processing;
    const active = useRef<Mutation | null>(null), feedback = useRef<HTMLDivElement>(null);
    const [uncertain, setUncertain] = useState<Mutation | null>(null);
    const conflict = Boolean((form.errors as Record<string, string>).details || (reminder.errors as Record<string, string>).reminder);
    const blocked = uncertain !== null || conflict;
    useEffect(() => {
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault();
            setUncertain(active.current);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, []);
    useEffect(() => { if (blocked) feedback.current?.focus(); }, [blocked, uncertain]);
    useEffect(() => {
        const stop = router.on('before', event => { if (busy) event.preventDefault(); });
        const unload = (event: BeforeUnloadEvent) => { if (busy) event.preventDefault(); };
        window.addEventListener('beforeunload', unload);
        return () => { stop(); window.removeEventListener('beforeunload', unload); };
    }, [busy]);
    function submit(event: FormEvent, kind: Mutation) {
        event.preventDefault();
        if (active.current || busy || blocked) return;
        if (kind === 'details' && !app.canCapture) return;
        if (kind !== 'details' && form.isDirty) return;
        if (kind === 'trash' && (!app.canTrash || !trash.data.confirmed)) return;
        if (kind === 'reminder' && (!reminderPending || !reminder.data.confirmed)) return;
        active.current = kind;
        const options = { preserveScroll: true, onCancel: () => setUncertain(kind), onFinish: () => { active.current = null; } };
        if (kind === 'details') { form.clearErrors(); form.patch(`${path}/details`, options); }
        else if (kind === 'archive') { archive.clearErrors(); archive.patch(`/applications/${app.id}/archive`, options); }
        else if (kind === 'reminder') { reminder.clearErrors(); reminder.patch(`/applications/${app.id}/reminder`, options); }
        else { trash.clearErrors(); trash.patch(`/applications/${app.id}/trash`, options); }
    }

    return <><Head title="Application details" /><main className="workspace-library workspace-applications application-tracking space-y-6">
        <nav aria-label="Application navigation" className="workspace-section-nav tracking-nav"><Link className="inline-flex min-h-11 items-center underline" href="/workspace/applications">All applications</Link><Link className="inline-flex min-h-11 items-center underline" href={`/applications/${app.id}/progress`}>Progress and history</Link>{app.resumeId && <Link className="inline-flex min-h-11 items-center underline" href={path}>Actual material</Link>}<Link className="inline-flex min-h-11 items-center underline" href={`/applications/${app.id}/resume`}>{app.resumeId ? 'Change associated resume' : 'Choose a resume for material capture'}</Link></nav>
        <header className="workspace-application-heading space-y-3"><h1 className="text-3xl font-semibold">Application details</h1><div className="tracking-detail-title"><p className="break-words text-xl font-semibold">{app.company} · {app.opportunityTitle}</p><ApplicationStatusBadge status={app.status} archived={!app.canCapture} /></div>
            <p className="text-muted">Keep your current opportunity and authored letter here. Saving does not send an application, change its progress or replace material already recorded as submitted.</p></header>
        {blocked ? <div ref={feedback} tabIndex={-1} role="alert" className="tracking-panel space-y-3 text-danger focus:outline-2 focus:outline-offset-4 focus:outline-focus">
            {uncertain ? <><h2 className="text-xl font-semibold">Application change could not be confirmed</h2><p>{uncertain === 'details' ? 'Your details may already be saved.' : uncertain === 'archive' ? 'The archive state may already have changed.' : uncertain === 'reminder' ? 'The follow-up may already be marked complete.' : 'The application may already be in trash.'} Check the saved state before making another change. Your current inputs are kept here until you leave; nothing is retried automatically.</p></> : <><h2 className="text-xl font-semibold">Application details changed</h2><p>{(form.errors as Record<string, string>).details || (reminder.errors as Record<string, string>).reminder}</p><p>Check saved details before trying another change.</p></>}
            {uncertain === 'trash' ? <div className="flex flex-wrap gap-4"><a className="tracking-text-link" href="/workspace/applications/trash">Check application trash</a><a className="tracking-text-link" href="/workspace/applications">Check saved applications</a></div> : <a className="tracking-text-link" href={`/applications/${app.id}`}>Check saved application</a>}
        </div> : <DraftErrors errors={form.errors} reload={`${path}/details`} />}
        {status && !blocked && <p role="status">{status}</p>}
        {!app.canCapture && <p role="status">This application is archived. Restore it before editing.</p>}
        <form className="tracking-details-form space-y-5" aria-busy={form.processing} onSubmit={event => submit(event, 'details')}>
            <fieldset disabled={!app.canCapture || busy || blocked} className="tracking-panel tracking-fields"><legend className="tracking-legend">Opportunity</legend>
                <label className="block">Company<input className={textControl} required maxLength={255} value={form.data.company} onChange={event => form.setData('company', event.target.value)} /></label>
                <label className="block">Opportunity or role<input className={textControl} required maxLength={255} value={form.data.opportunityTitle} onChange={event => form.setData('opportunityTitle', event.target.value)} /></label>
                <label className="block tracking-field-wide">Opportunity URL (optional)<input className={textControl} type="url" maxLength={2048} value={form.data.opportunityUrl} onChange={event => form.setData('opportunityUrl', event.target.value)} /></label>
                <label className="block tracking-field-wide">Authored cover letter (optional)<textarea className={`${textControl} min-h-64`} maxLength={100000} value={form.data.coverLetter} onChange={event => form.setData('coverLetter', event.target.value)} /></label>
            </fieldset>
            <fieldset disabled={!app.canCapture || busy || blocked} className="tracking-panel tracking-fields"><legend className="tracking-legend">Next step</legend>
                <label className="block tracking-field-wide">Next action (optional)<textarea className={textControl} maxLength={2048} value={form.data.nextAction} onChange={event => form.setData('nextAction', event.target.value)} /></label>
                <label className="block">Follow-up date (optional)<input className={textControl} type="date" value={form.data.followUpDate} onChange={event => form.setData('followUpDate', event.target.value)} /></label>
                <label className="block">Follow-up timezone<input className={textControl} required={!!form.data.followUpDate} maxLength={64} placeholder="Europe/Berlin" value={form.data.followUpTimezone} onChange={event => form.setData('followUpTimezone', event.target.value)} /></label>
                <p className="text-sm text-muted tracking-field-wide">Enter a timezone with the date, or clear both. A dated active follow-up appears in Reminders. Changing its date, timezone or next action reopens it. No calendar event or external notification is created.</p>
            </fieldset>
            <button className={primaryButton} disabled={!app.canCapture || busy || blocked}>{form.processing ? 'Saving details…' : 'Save application details'}</button>
        </form>
        {(reminderPending || app.reminderState === 'completed') && <section className="tracking-panel space-y-3" aria-labelledby="reminder-heading">
            <h2 id="reminder-heading" className="text-xl font-semibold">Follow-up reminder</h2>
            <p role="status">{app.reminderState === 'completed' ? 'Follow-up completed' : app.reminderState === 'overdue' ? 'Overdue' : app.reminderState === 'today' ? 'Due today' : 'Upcoming'} · {app.followUpDate} · {app.followUpTimezone}</p>
            {reminderPending && <><p className="text-muted">Mark this follow-up complete when you have done the action. Its date, action, application status and recorded history remain unchanged.</p>
                <DraftErrors errors={reminder.errors} reload={`${path}/details`} />
                <form className="space-y-3" aria-busy={reminder.processing} onSubmit={event => submit(event, 'reminder')}>
                    <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={reminder.data.confirmed} disabled={busy || blocked || form.isDirty} onChange={event => reminder.setData('confirmed', event.target.checked)} />I confirm completing this follow-up.</label>
                    <button className={primaryButton} disabled={busy || blocked || form.isDirty || !reminder.data.confirmed}>{reminder.processing ? 'Saving completion…' : 'Mark follow-up complete'}</button>
                </form></>}
        </section>}
        <section className="tracking-panel space-y-3" aria-labelledby="archive-heading">
            <h2 id="archive-heading" className="text-xl font-semibold">Application archive</h2>
            <p className="text-muted">{app.canCapture ? 'Archive to remove this application from active follow-ups and prevent further edits. Its details, progress and recorded material history remain available.' : 'Restore this application to edit its details and track its follow-up again. Recorded history remains unchanged.'}</p>
            <DraftErrors errors={archive.errors} reload={`${path}/details`} />
            <form aria-busy={archive.processing} onSubmit={event => submit(event, 'archive')}>
                {form.isDirty && <p className="mb-3 text-sm text-muted">Save your changes before archiving.</p>}
                <button type="submit" className={primaryButton} disabled={busy || blocked || form.isDirty}>{archive.processing ? 'Saving archive state…' : app.canCapture ? 'Archive application' : 'Restore application'}</button>
            </form>
        </section>
        <section className="tracking-panel space-y-3" aria-labelledby="trash-heading">
            <h2 id="trash-heading" className="text-xl font-semibold">Application trash</h2>
            {app.canTrash ? <>
                <p className="text-muted">Move this private application out of your workspace. You can recover it within 30 days. No recorded material is deleted by this action.</p>
                <DraftErrors errors={trash.errors} reload={`${path}/details`} />
                <form className="space-y-3" aria-busy={trash.processing} onSubmit={event => submit(event, 'trash')}>
                    <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={trash.data.confirmed} disabled={busy || blocked || form.isDirty} onChange={event => trash.setData('confirmed', event.target.checked)} />I confirm moving this application to trash.</label>
                    {form.isDirty && <p className="text-sm text-muted">Save your changes before moving to trash.</p>}
                    <button className={primaryButton} disabled={busy || blocked || form.isDirty || !trash.data.confirmed}>{trash.processing ? 'Moving to trash…' : 'Move to trash'}</button>
                </form>
            </> : <p className="text-muted">Applications with recorded progress or material captures must use the archive to preserve access to history.</p>}
        </section>
    </main></>;
}
ApplicationDetails.layout = WorkspaceShell;
