import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton, textControl } from '../components/ResumeForms';
import { ApplicationStatusBadge } from '../components/ApplicationStatusBadge';

type Input = { expectedVersion: number; locale: string; resumeMode: string; resumeArtifactId: string; coverLetterKind: string; actualCoverLetter: string; coverLetterArtifactId: string; supportingArtifactIds: string[]; submittedAt: string; submittedTimezone: string; channel: string; contextNote: string; correctsEventId: string; correctionReason: string };
type File = { id: string; name: string; detectedMime: string; locale: string | null };
type Application = { id: string; resumeId: string; company: string; opportunityTitle: string; version: number; status: string; canCapture: boolean; preparation: Partial<Input>; files: File[]; events: { id: string; eventNo: number; submittedAt: string }[]; captures: { id: string; state: string; eventId: string | null; reconciled: boolean; preparation: Partial<Input> | null }[]; filePrevious: string | null; fileNext: string | null; eventPrevious: string | null; eventNext: string | null };

export default function SubmittedMaterials(props: { application: Application; csrfToken: string }) {
    return <CaptureForm key={`${props.application.id}/${props.application.version}`} {...props} />;
}

function CaptureForm({ application: app, csrfToken }: { application: Application; csrfToken: string }) {
    const path = `/resumes/${app.resumeId}/submission-contexts/${app.id}`;
    const [input, setInput] = useState<Input>({ locale: 'en', resumeMode: 'uploaded', resumeArtifactId: '', coverLetterKind: '', actualCoverLetter: '', coverLetterArtifactId: '', supportingArtifactIds: [], submittedAt: '', submittedTimezone: Intl.DateTimeFormat().resolvedOptions().timeZone, channel: 'manual', contextNote: '', correctsEventId: '', correctionReason: '', ...app.preparation, expectedVersion: app.version });
    const [review, setReview] = useState<{ captureReview: string; files: { id: string; name: string; sha256: string }[] } | null>(null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [confirmed, setConfirmed] = useState(false);
    const [operationId, setOperationId] = useState(crypto.randomUUID());
    const [message, setMessage] = useState('');
    const reviewHeading = useRef<HTMLHeadingElement>(null);
    useEffect(() => {
        if (review && reviewHeading.current) {
            reviewHeading.current.focus({ preventScroll: true });
            reviewHeading.current.scrollIntoView({ block: 'start', behavior: 'instant' });
        }
    }, [review]);
    function change<K extends keyof Input>(key: K, value: Input[K]) { setInput(old => ({ ...old, [key]: value })); setReview(null); setConfirmed(false); }
    function payload() {
        const data: Record<string, unknown> = { ...input };
        if (input.coverLetterKind !== 'text') delete data.actualCoverLetter;
        if (input.coverLetterKind !== 'file') delete data.coverLetterArtifactId;
        if (!input.correctsEventId) { delete data.correctsEventId; delete data.correctionReason; }
        for (const key of Object.keys(data)) if (data[key] === '') delete data[key];
        return data;
    }
    async function send(suffix: string, data: unknown, accept: (result: Record<string, any>) => void) {
        setBusy(true); setErrors({}); setMessage('');
        try {
            const response = await fetch(path + suffix, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }, body: JSON.stringify(data) });
            if (response.redirected || !response.headers.get('Content-Type')?.includes('application/json')) throw new Error('Unconfirmed response');
            const result = await response.json();
            if (!response.ok) { setErrors(result.errors ? Object.fromEntries(Object.entries(result.errors as Record<string, string[]>).map(([key, values]) => [key, values[0]])) : { capture: result.message ?? 'The request could not be completed. Reload saved state before trying again.' }); return; }
            accept(result);
        } catch { setErrors({ capture: 'The result could not be confirmed. Reload saved state to check the capture before trying again.' }); }
        finally { setBusy(false); }
    }
    const options = (pdfOnly = false) => app.files.filter(file => !pdfOnly || file.detectedMime === 'application/pdf').map(file => <option key={file.id} value={file.id}>{file.name} · {file.locale ?? 'No language'}</option>);
    return <><Head title="Record actual material" /><main className="workspace-library workspace-applications application-tracking space-y-6">
        <nav aria-label="Application navigation" className="workspace-section-nav tracking-nav"><Link className="inline-flex min-h-11 items-center underline" href="/workspace/applications">All applications</Link><Link className="inline-flex min-h-11 items-center underline" href={`/resumes/${app.resumeId}/submissions`}>Back to opportunities</Link><Link className="inline-flex min-h-11 items-center underline" href={`${path}/details`}>Edit application details</Link><Link className="inline-flex min-h-11 items-center underline" href={`/applications/${app.id}/progress`}>Progress and history</Link></nav>
        <header className="workspace-application-heading space-y-3"><h1 className="text-3xl font-semibold">Record actual material</h1><div className="tracking-detail-title"><p className="break-words text-xl font-semibold">{app.company} · {app.opportunityTitle}</p><ApplicationStatusBadge status={app.status} archived={!app.canCapture} /></div><p className="text-muted">Choose what you actually sent. This creates a private historical record; it does not send material, confirm employer receipt or change progress.</p></header>
        <nav className="tracking-capture-nav" aria-label="Material sections"><Link className="tracking-text-link" href={path}>Reload saved state</Link>{app.canCapture && <a className="tracking-text-link" href="#capture-input">Prepare material</a>}<a className="tracking-text-link" href="#submission-events">Preserved records</a>{app.captures.some(capture => capture.state !== 'complete') && <a className="tracking-text-link" href="#unfinished-captures">Incomplete captures</a>}</nav>
        {message && <p role="status">{message}</p>}<DraftErrors errors={errors} reload={path} />
        {!app.canCapture && <p className="tracking-panel" role="status">This application is archived. Preparation is read-only; preserved records remain available.</p>}
        {app.canCapture && <form id="capture-input" tabIndex={-1} className="space-y-6 tracking-capture-form" aria-busy={busy} onSubmit={event => { event.preventDefault(); setReview(null); setConfirmed(false); void send('/review', payload(), result => { setReview(result.review); setOperationId(crypto.randomUUID()); }); }}>
            <fieldset disabled={busy} className="tracking-panel tracking-fields"><legend className="tracking-legend">Resume and cover letter</legend>
                <label className="block">Language<select className={textControl} value={input.locale} onChange={event => change('locale', event.target.value)}><option value="en">English</option><option value="de">German</option></select></label>
                <label className="block">Resume mode<select className={textControl} value={input.resumeMode} onChange={event => change('resumeMode', event.target.value)}><option value="uploaded">Uploaded PDF</option><option value="generated">Generated PDF</option></select></label>
                <label className="block tracking-field-wide">Exact resume PDF<select className={textControl} value={input.resumeArtifactId} onChange={event => change('resumeArtifactId', event.target.value)}><option value="">Choose a saved PDF</option>{options(true)}</select></label>
                <p className="text-sm text-muted tracking-field-wide">Use My Files to upload and admit a file first, or generate a PDF from the saved resume version. No latest publication is selected automatically.</p>
                <label className="block tracking-field-wide">Cover letter<select className={textControl} value={input.coverLetterKind} onChange={event => change('coverLetterKind', event.target.value)}><option value="">Choose what was sent</option><option value="text">Exact authored text</option><option value="file">Exact saved file</option><option value="none">No cover letter was sent</option></select></label>
                {input.coverLetterKind === 'text' && <label className="block tracking-field-wide">Exact cover-letter text<textarea className={textControl} rows={8} maxLength={100000} value={input.actualCoverLetter} onChange={event => change('actualCoverLetter', event.target.value)} /></label>}
                {input.coverLetterKind === 'file' && <label className="block tracking-field-wide">Cover-letter file<select className={textControl} value={input.coverLetterArtifactId} onChange={event => change('coverLetterArtifactId', event.target.value)}><option value="">Choose a saved file</option>{options()}</select></label>}
            </fieldset>
            <fieldset disabled={busy} className="tracking-panel space-y-3"><legend className="tracking-legend">Supporting files actually sent</legend>{app.files.length === 0 && <p>No saved files on this page.</p>}{app.files.map(file => <label key={file.id} className="flex min-h-11 items-start gap-3 break-words"><input className="mt-1 h-5 w-5 shrink-0" type="checkbox" checked={input.supportingArtifactIds.includes(file.id)} onChange={event => change('supportingArtifactIds', event.target.checked ? [...input.supportingArtifactIds, file.id] : input.supportingArtifactIds.filter(id => id !== file.id))} /><span>{file.name}</span></label>)}
                <p className="text-sm text-muted">Save incomplete preparation before changing file pages to keep your selections.</p><nav aria-label="File pages" className="flex gap-6">{app.filePrevious && <Link className="inline-flex min-h-11 items-center underline" href={app.filePrevious}>Previous files</Link>}{app.fileNext && <Link className="inline-flex min-h-11 items-center underline" href={app.fileNext}>More files</Link>}</nav>
            </fieldset>
            <fieldset disabled={busy} className="tracking-panel tracking-fields"><legend className="tracking-legend">Reported submission context</legend>
                <label className="block">Submission time with UTC offset<input className={textControl} placeholder="2026-12-04T12:00:00+01:00" maxLength={64} value={input.submittedAt} onChange={event => change('submittedAt', event.target.value)} /></label>
                <label className="block">Display timezone<input className={textControl} maxLength={64} value={input.submittedTimezone} onChange={event => change('submittedTimezone', event.target.value)} /></label>
                <label className="block">Channel<select className={textControl} value={input.channel} onChange={event => change('channel', event.target.value)}><option value="manual">Manual</option><option value="email">Email</option><option value="portal">Portal</option><option value="other">Other</option></select></label>
                <label className="block tracking-field-wide">Submission context<textarea className={textControl} rows={3} maxLength={2048} value={input.contextNote} onChange={event => change('contextNote', event.target.value)} /></label>
                <label className="block tracking-field-wide">Correct an earlier record (optional)<select className={textControl} value={input.correctsEventId} onChange={event => change('correctsEventId', event.target.value)}><option value="">New submission record</option>{app.events.map(event => <option key={event.id} value={event.id}>Record {event.eventNo} · {event.submittedAt}</option>)}</select></label>
                {input.correctsEventId && <label className="block tracking-field-wide">Correction reason<textarea className={textControl} rows={3} maxLength={2048} value={input.correctionReason} onChange={event => change('correctionReason', event.target.value)} /></label>}
            </fieldset>
            <div className="tracking-capture-actions"><button type="button" className="tracking-secondary-button" disabled={busy} onClick={() => void send('/preparation', payload(), () => router.reload())}>Save incomplete preparation</button><button className={primaryButton} disabled={busy}>{busy ? 'Checking material…' : 'Review exact material'}</button></div>
        </form>}
        {review && <section className="tracking-panel space-y-5" aria-labelledby="confirm-capture"><h2 ref={reviewHeading} tabIndex={-1} id="confirm-capture" className="text-xl font-semibold">Confirm actual material</h2><p className="text-muted">Review the exact files and context below. Changes to preparation invalidate this review.</p><p>{input.locale === 'de' ? 'German' : 'English'} · {input.resumeMode} PDF · {input.submittedAt} · {input.channel}</p>
            <ul className="tracking-history-list space-y-4">{review.files.map(file => <li key={file.id} className="break-words">{file.name}<p className="break-all text-sm">SHA-256: {file.sha256}</p></li>)}</ul>
            {input.coverLetterKind === 'text' ? <div className="whitespace-pre-wrap break-words">{input.actualCoverLetter}</div> : input.coverLetterKind === 'none' && <p>No cover letter was sent.</p>}
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1 h-5 w-5 shrink-0" checked={confirmed} onChange={event => setConfirmed(event.target.checked)} /><span>I confirm these are the exact materials I actually sent for this opportunity.</span></label>
            <button type="button" className={primaryButton} disabled={busy || !confirmed} onClick={() => void send('/captures', { operationId, captureReview: review.captureReview, confirmedActual: confirmed }, result => { if (result.capture.eventId) router.visit(`${path}/events/${result.capture.eventId}`); else { setMessage('Capture is incomplete. Your saved preparation remains private. Reload saved state to review it.'); setReview(null); } })}>{busy ? 'Recording actual material…' : 'Record confirmed material'}</button>
        </section>}
        <section className="tracking-panel space-y-4" aria-labelledby="submission-events"><h2 id="submission-events" tabIndex={-1} className="text-xl font-semibold">Preserved records</h2>{app.events.length === 0 && <p>No complete actual-material record yet.</p>}<ul>{app.events.map(event => <li key={event.id}><Link className="inline-flex min-h-11 items-center underline" href={`${path}/events/${event.id}`}>Record {event.eventNo} · {event.submittedAt} UTC</Link></li>)}</ul><nav aria-label="History pages" className="flex gap-6">{app.eventPrevious && <Link className="inline-flex min-h-11 items-center underline" href={app.eventPrevious}>Newer records</Link>}{app.eventNext && <Link className="inline-flex min-h-11 items-center underline" href={app.eventNext}>Older records</Link>}</nav></section>
        {app.captures.some(capture => capture.state !== 'complete') && <section className="tracking-panel space-y-4" aria-labelledby="unfinished-captures"><h2 id="unfinished-captures" tabIndex={-1} className="text-xl font-semibold">Incomplete captures</h2><p>Unconfirmed or failed captures have no complete record. Cancel an unconfirmed attempt before trying a new one. Your source files remain private.</p>{app.captures.filter(capture => capture.state !== 'complete').map(capture => <div key={capture.id} className="space-y-3"><p>{capture.state === 'processing' ? 'Outcome unconfirmed' : 'Capture failed'}</p>{!capture.reconciled && <button className={primaryButton} disabled={busy} onClick={() => void send(`/captures/${capture.id}/reconcile`, {}, () => router.reload())}>{capture.state === 'processing' ? 'Cancel unconfirmed capture' : 'Resolve failed capture'}</button>}{capture.preparation && <button className={primaryButton} disabled={busy} onClick={() => { setInput(old => ({ ...old, ...capture.preparation, expectedVersion: app.version })); setReview(null); setConfirmed(false); setMessage('Earlier inputs restored for a new review. Check every selection before recording.'); }}>Restore inputs for a new review</button>}</div>)}</section>}
    </main></>;
}
SubmittedMaterials.layout = WorkspaceShell;
