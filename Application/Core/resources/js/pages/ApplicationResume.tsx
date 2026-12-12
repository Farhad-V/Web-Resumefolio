import { Head, Link, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton } from '../components/ResumeForms';

type Application = { id: string; company: string; opportunityTitle: string; version: number; resumeId: string | null; resumeTitle: string | null; canChange: boolean; resumes: { items: { id: string; title: string }[]; previous: string | null; next: string | null } };

export default function ApplicationResume({ application }: { application: Application }) {
    return <ResumeForm key={`${application.id}/${application.version}/${application.resumes.items.map(item => item.id).join(',')}`} application={application} />;
}
function ResumeForm({ application: app }: { application: Application }) {
    const path = `/applications/${app.id}/resume`;
    const form = useForm({ expectedVersion: app.version, resumeId: app.resumeId ?? '' });
    return <><Head title="Associated resume" /><main className="workspace-library workspace-applications space-y-7">
        <Link className="inline-flex min-h-11 items-center underline" href="/workspace/applications">Back to applications</Link>
        <header className="workspace-application-heading space-y-3"><h1 className="text-3xl font-semibold">Associated resume</h1><p className="break-words text-xl">{app.company} · {app.opportunityTitle}</p></header>
        <p className="break-words">Current resume: {app.resumeTitle ?? 'None'}</p>
        <p className="text-muted">Changing this selection affects current preparation only. Recorded material stays unchanged. Saved preparation remains available, but its file choices need a fresh review. Old resume-scoped URLs become unavailable; open this application from the Applications list.</p>
        <DraftErrors errors={form.errors} reload={path} />
        {!app.canChange && <p role="status">This application is archived and cannot be changed.</p>}
        <form className="space-y-5" onSubmit={event => { event.preventDefault(); form.patch(path); }}>
            <fieldset disabled={!app.canChange || form.processing} className="space-y-3"><legend className="mb-3 text-xl font-semibold">Choose an active resume</legend>
                {app.resumes.items.length === 0 && <p>No active resumes on this page.</p>}
                {app.resumes.items.map(resume => <label key={resume.id} className="flex min-h-11 items-start gap-3 break-words py-2"><input className="mt-1 shrink-0" type="radio" name="resume" value={resume.id} checked={form.data.resumeId === resume.id} onChange={() => form.setData('resumeId', resume.id)} /><span>{resume.title}</span></label>)}
            </fieldset>
            <nav aria-label="Resume choices" className="flex flex-wrap gap-6">{app.resumes.previous && <Link className="inline-flex min-h-11 items-center underline" href={app.resumes.previous}>Previous resumes</Link>}{app.resumes.next && <Link className="inline-flex min-h-11 items-center underline" href={app.resumes.next}>More resumes</Link>}</nav>
            <button className={primaryButton} disabled={!app.canChange || form.processing || !form.data.resumeId || form.data.resumeId === app.resumeId}>{form.processing ? 'Saving resume…' : 'Save associated resume'}</button>
        </form>
    </main></>;
}
ApplicationResume.layout = WorkspaceShell;
