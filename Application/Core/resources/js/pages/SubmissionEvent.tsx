import { Head, Link } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';

type File = { id: string; name: string; sha256: string; bytes: number; purpose: string; locale: string | null };
export default function SubmissionEvent({ event, path }: { path: string; event: { id: string; eventNo: number; submittedAt: string; submittedTimezone: string; correctsEventId: string | null; context: { company: string; opportunityTitle: string; channel: string; note: string; correctionReason: string | null }; material: { locale: string; resumeMode: string; coverLetterKind: string; actualCoverLetter: string | null; coverLetterSha256: string | null; files: File[] } } }) {
    return <><Head title={`Actual submission ${event.eventNo}`} /><main className="workspace-library workspace-applications application-tracking space-y-6">
        <nav className="workspace-section-nav tracking-nav" aria-label="Application navigation"><Link className="inline-flex min-h-11 items-center underline" href="/workspace/applications">All applications</Link><Link className="inline-flex min-h-11 items-center underline" href={path}>Back to opportunity and capture</Link></nav>
        <header className="workspace-application-heading space-y-3"><h1 className="text-3xl font-semibold">Actual submission {event.eventNo}</h1>
        <p className="break-words text-xl">{event.context.company} · {event.context.opportunityTitle}</p>
        <p className="text-muted">This private record preserves your reported material. Employer receipt has not been verified. Later edits do not change this record.</p></header>
        <dl className="tracking-panel tracking-fields"><div><dt className="font-semibold">Reported submission time</dt><dd>{event.submittedAt} UTC · display timezone: {event.submittedTimezone}</dd></div><div><dt className="font-semibold">Channel</dt><dd>{event.context.channel}</dd></div><div><dt className="font-semibold">Resume</dt><dd>{event.material.locale === 'de' ? 'German' : 'English'} · {event.material.resumeMode === 'generated' ? 'Generated PDF' : 'Uploaded PDF'}</dd></div></dl>
        {event.context.note && <p className="whitespace-pre-wrap break-words">{event.context.note}</p>}
        {event.correctsEventId && <section className="tracking-panel space-y-3"><h2 className="text-xl font-semibold">Correction</h2><p className="whitespace-pre-wrap break-words">{event.context.correctionReason}</p><Link className="inline-flex min-h-11 items-center underline" href={`${path}/events/${event.correctsEventId}`}>View the preserved earlier record</Link></section>}
        <section className="tracking-panel space-y-4" aria-labelledby="actual-files"><h2 id="actual-files" className="text-xl font-semibold">Exact recorded files</h2>
            <ul className="divide-y divide-control">{event.material.files.map(file => <li key={`${file.purpose}/${file.id}`} className="space-y-2 py-4"><a className="inline-flex min-h-11 items-center break-words underline" href={`${path}/events/${event.id}/files/${file.id}?download=1`}>{file.name}</a><p className="text-sm text-muted">{file.purpose.replaceAll('_', ' ')} · {file.bytes.toLocaleString()} bytes</p><p className="break-all text-sm">SHA-256: {file.sha256}</p></li>)}</ul>
        </section>
        <section className="tracking-panel space-y-4" aria-labelledby="actual-letter"><h2 id="actual-letter" className="text-xl font-semibold">Actual cover letter</h2>
            {event.material.coverLetterKind === 'text' ? <><div className="whitespace-pre-wrap break-words">{event.material.actualCoverLetter}</div><p className="break-all text-sm">SHA-256: {event.material.coverLetterSha256}</p></> : <p>{event.material.coverLetterKind === 'none' ? 'You explicitly recorded that no cover letter was sent.' : 'The exact cover-letter file is available above.'}</p>}
        </section>
    </main></>;
}
SubmissionEvent.layout = WorkspaceShell;
