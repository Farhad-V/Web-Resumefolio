import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import YoutubeLibrary, { type YoutubeLink } from '../components/YoutubeLibrary';
import { primaryButton, textControl } from '../components/ResumeForms';

type Ticket = { id: string; version: number; category: 'text' | 'image' | 'pdf' | 'audio' | 'video'; state: string; bytes: number; materializedBytes: number };
type Artifact = { id: string; name: string; sizeBytes: number; detectedMime: string; locale: 'en' | 'de' | null; state: string; width: number | null; height: number | null };
type Props = { youtubeLinks: YoutubeLink[]; artifacts: Artifact[]; pending: Ticket[]; pendingCount: number; imageAttempts: Artifact[]; imageAttemptCount: number; retirements: Artifact[]; pagination: { previous: string | null; next: string | null }; textLimitBytes: number; imageLimitBytes: number; pdfLimitBytes: number; audioLimitBytes: number; videoLimitBytes: number; csrfToken: string };
const admissionPath = (category: Ticket['category']) => category === 'audio' || category === 'video' ? '/media/av' : category === 'pdf' ? '/media/pdfs' : category === 'image' ? '/media/images' : '/media/text';
const size = (bytes: number) => bytes < 1024 ? `${bytes} bytes` : `${new Intl.NumberFormat('en', { maximumFractionDigits: 1 }).format(bytes / 1024)} KiB`;

async function request(csrfToken: string, path: string, method: string, body?: BodyInit, contentType = 'application/json') {
    const response = await fetch(path, { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': contentType, 'X-CSRF-TOKEN': csrfToken }, body });
    if (response.redirected || !response.headers.get('Content-Type')?.includes('application/json')) throw new Error('The saved result could not be confirmed. Reload the library and sign in again if required.');
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'The requested change was not confirmed. Reload the library to check its state.');
    return data;
}

const cleanupMessage: Record<string, string> = {
    eligible: 'This interrupted upload can be discarded. Its attributable bytes will be removed.',
    held_reference: 'This upload is protected by saved work and cannot be discarded.',
    held_not_due: 'This upload is not eligible for cleanup yet.',
    held_completed: 'This upload completed. Use its saved file controls or discard the pending upload.',
    held_unproven_payload: 'Ownership of these bytes cannot be confirmed. They remain unavailable and charged.',
    held_unobservable: 'Storage could not be inspected. Capacity remains held.',
    held_cleanup_uncertain: 'Cleanup could not be confirmed. Capacity remains held. Check the saved state before retrying.',
    released: 'This upload has been removed.',
};

function RetirementControls({ artifact, csrfToken, onSaved }: { artifact: Artifact; csrfToken: string; onSaved: (message: string) => void }) {
    const [review, setReview] = useState<{ outcome: string; requestedVersion: number; copies?: number } | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const removalLabel = busy ? 'Checking…' : artifact.state === 'deleting' ? 'Check pending cleanup' : 'Check file removal';
    async function act(apply: boolean) {
        setBusy(true); setError('');
        try {
            const result = await request(csrfToken, `/media/${artifact.id}/retirement`, apply ? 'POST' : 'GET', apply ? JSON.stringify({ expectedVersion: review?.requestedVersion }) : undefined);
            setReview(result);
            if (apply) onSaved(result.outcome === 'deleted' ? 'The file was permanently removed. Its confirmed storage allocation was released.' : 'The file is unavailable while cleanup remains pending. Unconfirmed bytes still count toward your allowance.');
        } catch (failure) { setReview(null); setError(failure instanceof Error ? failure.message : 'The removal result could not be confirmed. Check the saved library state.'); }
        finally { setBusy(false); }
    }
    if (artifact.state === 'deleted') return <p className="mt-3 text-sm text-muted">Removal completed. This file cannot be opened or selected.</p>;
    return <div className="mt-3 space-y-3">
        <button type="button" disabled={busy} onClick={() => void act(false)} className="min-h-11 underline underline-offset-4 disabled:opacity-60" aria-label={`${removalLabel} for ${artifact.name}`}>{removalLabel}</button>
        {error && <div role="alert" className="space-y-3 text-danger"><p>{error}</p><Link href="/workspace/media" className="inline-flex min-h-11 items-center underline underline-offset-4">Reload library</Link></div>}
        {review && <div className="space-y-3 text-sm" role="status">
            {review.outcome === 'held_reference' ? <p>This file is still selected or protected by saved work. Remove eligible draft selections first. Historical and uncertain references remain protected.</p>
                : review.outcome === 'eligible' ? <p>Permanently delete “{artifact.name}” and its original/processed copies ({review.copies} remaining storage {review.copies === 1 ? 'allocation' : 'allocations'})? This cannot be undone. Saved references are checked again before removal.</p>
                : review.outcome === 'cleanup_pending' ? <p>This file is already unavailable. Cleanup has not been confirmed; its remaining allocation stays charged. Retrying uses the same removal request.</p>
                : <p>This file cannot be removed in its current state. Reload to check the saved result.</p>}
            {['eligible', 'cleanup_pending'].includes(review.outcome) && <button type="button" disabled={busy} onClick={() => void act(true)} className="min-h-11 font-medium text-danger underline underline-offset-4 disabled:opacity-60">{review.outcome === 'eligible' ? 'Permanently delete this file' : 'Retry pending cleanup'}</button>}
            <button type="button" disabled={busy} onClick={() => setReview(null)} className="ml-5 min-h-11 underline underline-offset-4">Cancel</button>
        </div>}
    </div>;
}

function PendingUpload({ ticket, onSaved, csrfToken }: { ticket: Ticket; onSaved: (message: string) => void; csrfToken: string }) {
    const [name, setName] = useState('');
    const [locale, setLocale] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [cleanup, setCleanup] = useState<{ outcome: string; reservation: Ticket } | null>(null);
    async function reconcile(apply: boolean) {
        setBusy(true); setError('');
        try {
            const result = await request(csrfToken, `/account/storage-reservations/${ticket.id}/reconciliation`, apply ? 'POST' : 'GET', apply ? JSON.stringify({ version: cleanup?.reservation.version }) : undefined);
            setCleanup(result);
            if (apply) onSaved(cleanupMessage[result.outcome] ?? 'Check the saved cleanup state.');
        } catch (failure) { setCleanup(null); setError(failure instanceof Error ? failure.message : 'Cleanup could not be confirmed. Reload to check the saved state.'); }
        finally { setBusy(false); }
    }
    async function act(event: FormEvent, discard = false) {
        event.preventDefault(); setBusy(true); setError('');
        try {
            if (discard) {
                await request(csrfToken, `/account/storage-reservations/${ticket.id}`, 'DELETE', '{}');
                onSaved('The pending upload was discarded.');
            } else {
                await request(csrfToken, admissionPath(ticket.category), 'POST', JSON.stringify({ reservationId: ticket.id, expectedVersion: ticket.version, name, locale: locale || null }));
                onSaved('The validated file was saved privately.');
            }
        } catch (failure) { setError(failure instanceof Error ? failure.message : 'The result could not be confirmed. Reload to check the library.'); }
        finally { setBusy(false); }
    }
    return <li className="py-6">
        <h3 className="font-medium">Pending {ticket.category} upload · {size(ticket.materializedBytes || ticket.bytes)}</h3>
        <p className="mt-2 text-sm text-muted">{ticket.state === 'finalized' ? 'Bytes received in quarantine. This upload is not yet a usable library file.' : ticket.state === 'receiving' ? 'Receiving bytes. This upload is not usable yet.' : ticket.state === 'reserved' ? 'The upload is incomplete. No usable file has been saved.' : 'The upload needs its saved state checked. It is not usable.'}</p>
        {error && <p role="alert" className="mt-4 text-danger">{error}</p>}
        {ticket.state === 'finalized' && <form className="mt-4 space-y-4" onSubmit={event => void act(event)}><fieldset disabled={busy} className="space-y-4"><legend className="sr-only">Validate pending file</legend>
            <label className="block text-sm font-medium">File name ending in {ticket.category === 'audio' ? '.mp3' : ticket.category === 'video' ? '.mp4 or .webm' : ticket.category === 'pdf' ? '.pdf' : ticket.category === 'image' ? '.jpg, .jpeg, .png or .webp' : '.txt or .md'}<input required maxLength={120} value={name} onChange={event => setName(event.target.value)} className={textControl} /></label>
            <label className="block text-sm font-medium">Content language<select value={locale} onChange={event => setLocale(event.target.value)} className={textControl}><option value="">Not specified</option><option value="en">English</option><option value="de">German</option></select></label>
            <button disabled={busy} className={primaryButton}>{busy ? 'Checking…' : 'Validate and save private file'}</button>
        </fieldset></form>}
        {['reserved', 'finalized'].includes(ticket.state) && <button type="button" disabled={busy} onClick={event => void act(event, true)} className="mt-3 min-h-11 underline underline-offset-4 disabled:opacity-60">Discard pending upload</button>}
        {['receiving', 'uncertain'].includes(ticket.state) && <div className="mt-3 space-y-3"><button type="button" disabled={busy} onClick={() => void reconcile(false)} className="min-h-11 underline underline-offset-4 disabled:opacity-60">Check interrupted upload</button>{cleanup && <div role="status" className="space-y-3"><p className="text-sm text-muted">{cleanupMessage[cleanup.outcome] ?? 'This upload remains unavailable. Its allowance is still held.'}</p>{cleanup.outcome === 'eligible' && <button type="button" disabled={busy} onClick={() => void reconcile(true)} className="min-h-11 text-danger underline underline-offset-4 disabled:opacity-60">Discard interrupted upload</button>}</div>}</div>}
    </li>;
}

export default function MediaLibrary({ youtubeLinks, artifacts, pending, pendingCount, imageAttempts, imageAttemptCount, retirements, pagination, textLimitBytes, imageLimitBytes, pdfLimitBytes, audioLimitBytes, videoLimitBytes, csrfToken }: Props) {
    const [file, setFile] = useState<File | null>(null);
    const [locale, setLocale] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [message, setMessage] = useState('');
    const [phase, setPhase] = useState('');
    const [inputKey, setInputKey] = useState(0);
    function saved(text: string) {
        setMessage(text);
        router.reload({ only: ['artifacts', 'pending', 'pendingCount', 'pagination', 'imageAttempts', 'imageAttemptCount', 'retirements'] });
    }
    async function upload(event: FormEvent) {
        event.preventDefault();
        if (!file || busy || error) return;
        setMessage(''); setError(''); setBusy(true);
        try {
            const category = /\.mp3$/iu.test(file.name) ? 'audio' : /\.(mp4|webm)$/iu.test(file.name) ? 'video' : /\.pdf$/iu.test(file.name) ? 'pdf' : /\.(jpg|jpeg|png|webp)$/iu.test(file.name) ? 'image' : 'text';
            const limit = category === 'audio' ? audioLimitBytes : category === 'video' ? videoLimitBytes : category === 'pdf' ? pdfLimitBytes : category === 'image' ? imageLimitBytes : textLimitBytes;
            if (file.size < 1 || file.size > limit || !/^[^/\\\x00-\x1f\x7f]+\.(txt|md|jpg|jpeg|png|webp|pdf|mp3|mp4|webm)$/iu.test(file.name) || file.name.length > 120) throw new Error('Choose a supported nonempty file: text up to 2 MiB, a static image up to 10 MiB a PDF up to 15 MiB, MP3 up to 50 MiB or MP4/WebM up to 250 MiB. File names can contain up to 120 characters.');
            setPhase('Reserving space…');
            const reserved = await request(csrfToken, '/account/storage-reservations', 'POST', JSON.stringify({ operationId: crypto.randomUUID(), category, bytes: file.size }));
            const ticket = reserved.reservation as Ticket;
            if (ticket.state !== 'reserved') throw new Error('Check the saved upload state before trying another upload.');
            setPhase('Uploading into private quarantine…');
            const received = await request(csrfToken, `/account/storage-reservations/${ticket.id}/content`, 'PUT', file, 'application/octet-stream');
            setPhase(category === 'audio' || category === 'video' ? 'Validating media tracks…' : category === 'pdf' ? 'Validating PDF structure…' : category === 'image' ? 'Validating and normalizing image…' : 'Validating text…');
            await request(csrfToken, admissionPath(category), 'POST', JSON.stringify({ reservationId: ticket.id, expectedVersion: received.reservation.version, name: file.name, locale: locale || null }));
            setFile(null); setInputKey(key => key + 1);
            saved('Your validated file was saved privately. It has not been published or shared.');
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : 'The upload result could not be confirmed.');
            router.reload({ only: ['artifacts', 'pending', 'pendingCount', 'pagination', 'imageAttempts', 'imageAttemptCount', 'retirements'] });
        } finally { setBusy(false); setPhase(''); }
    }
    return <>
        <Head title="My Files" />
        <main className="workspace-library workspace-media">
            <div className="workspace-page-heading"><div><h1>My Files</h1><p>Keep supporting material in your private library. Uploading never publishes or adds it to a resume.</p></div><a className="workspace-primary" href="#upload-text">Add a private file</a></div>
            <nav className="workspace-section-nav" aria-label="Library sections"><a href="#saved-files">Saved files</a><a href="#upload-text">Add a file</a><a href="#youtube-library">YouTube links</a>{pendingCount > 0 && <a href="#pending-files">Pending uploads ({pendingCount})</a>}{imageAttempts.length > 0 && <a href="#image-validation">Unavailable files</a>}{retirements.length > 0 && <a href="#retirement-state">Recent removals</a>}</nav>
            <p className="mt-3 text-sm text-muted">Open or download a saved file here. Markdown opens as plain text. Choose files separately in each <Link href="/workspace/resumes" className="underline underline-offset-4">resume draft</Link>; file links require your current signed-in session.</p>
            {message && <p role="status" className="mt-6">{message}</p>}
            <section aria-labelledby="saved-files" className="workspace-library-section">
                <h2 id="saved-files" tabIndex={-1} className="text-xl font-semibold">Saved private files</h2>
                {artifacts.length === 0 ? <p className="mt-4 text-muted">No validated files on this page.</p> : <ul className="workspace-library-list">{artifacts.map(artifact => <li key={artifact.id} className="py-5"><h3 className="break-words font-medium">{artifact.name}</h3><p className="mt-2 text-sm text-muted">{size(artifact.sizeBytes)} · {artifact.width && artifact.height ? `${artifact.detectedMime.replace('image/', '').toUpperCase()} image · ${artifact.width} × ${artifact.height} pixels` : artifact.detectedMime === 'application/pdf' ? 'PDF document · Download only' : artifact.detectedMime.startsWith('audio/') ? 'MP3 audio' : artifact.detectedMime.startsWith('video/') ? 'Video' : 'Plain UTF-8 text'} · {artifact.locale === 'en' ? 'English' : artifact.locale === 'de' ? 'German' : 'Language not specified'} · Private</p><div className="mt-2 flex flex-wrap gap-x-6">{artifact.detectedMime !== 'application/pdf' && <a href={`/media/${artifact.id}/content`} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center underline underline-offset-4" aria-label={`Open file ${artifact.name}`}>Open file</a>}<a href={`/media/${artifact.id}/content?download=1`} className="inline-flex min-h-11 items-center underline underline-offset-4" aria-label={`Download ${artifact.name}`}>Download</a></div><RetirementControls artifact={artifact} csrfToken={csrfToken} onSaved={saved} /></li>)}</ul>}
                {(pagination.previous || pagination.next) && <nav aria-label="File pages" className="mt-4 flex gap-6">{pagination.previous && <Link className="min-h-11 underline underline-offset-4" href={pagination.previous}>Previous files</Link>}{pagination.next && <Link className="min-h-11 underline underline-offset-4" href={pagination.next}>Next files</Link>}</nav>}
            </section>
            <section aria-labelledby="upload-text" className="workspace-library-section workspace-library-create">
                <h2 id="upload-text" tabIndex={-1} className="text-xl font-semibold">Add a private file</h2>
            <details className="workspace-format-guidance"><summary>Supported file types and limits</summary>
            <p className="mt-3 text-sm text-muted">Accepts plain UTF-8 TXT/Markdown up to 2 MiB, static JPEG/PNG/WebP images up to 10 MiB and 12 megapixels, and non-interactive PDFs up to 15 MiB. Images are decoded and re-encoded; orientation is applied and metadata removed. MP3 audio up to 50 MiB and MP4/WebM video up to 250 MiB are also supported. Save external YouTube links below.</p>
            <p className="mt-3 text-sm text-muted">PDFs are checked for structure and unsupported active features. Encrypted files, forms, automatic actions and embedded attachments are rejected. Validation does not certify that a document is harmless. PDFs retain their original bytes and are download-only here.</p>
            <p className="mt-3 text-sm text-muted">Audio: MP3, mono or stereo, up to 48 kHz and 30 minutes. Video: H.264 with optional AAC in MP4, or VP8/VP9 with optional Opus/Vorbis in WebM; 8-bit, up to 1920 × 1080, 30 fps and 10 minutes. Extra tracks and attachments are unsupported. Processing limits may reject complex files. Original media bytes are retained.</p>
            </details>
                <form onSubmit={event => void upload(event)} className="mt-6 space-y-5"><fieldset disabled={busy} className="space-y-5"><legend className="sr-only">Upload file</legend>
                    <label className="block font-medium">File<input key={inputKey} type="file" accept=".txt,.md,.jpg,.jpeg,.png,.webp,.pdf,.mp3,.mp4,.webm,audio/mpeg,video/mp4,video/webm,text/plain,text/markdown,image/jpeg,image/png,image/webp,application/pdf" required onChange={event => { setFile(event.target.files?.[0] ?? null); setError(''); }} className={`${textControl} text-sm`} /></label>
                    <label className="block font-medium">Content language<select value={locale} onChange={event => setLocale(event.target.value)} className={textControl}><option value="">Not specified</option><option value="en">English</option><option value="de">German</option></select></label>
                    <p className="text-sm text-muted">File names do not prove the file type. Validation inspects the actual bytes. Markdown is kept as text; it is not executed or rendered as HTML.</p>
                    <p className="text-sm text-muted">Image processing reserves additional space. The original upload and its normalized copy both count toward your allowance.</p>
                    <button className={primaryButton} disabled={busy || !file || !!error}>{busy ? phase : 'Upload and validate private file'}</button>
                </fieldset></form>
                {error && <div role="alert" className="mt-5 space-y-3 text-danger"><p>{error}</p><p>Check saved files and pending uploads before another attempt. Pending bytes still count toward your allowance.</p><Link href="/workspace/media" className="inline-flex min-h-11 items-center underline underline-offset-4">Reload library</Link></div>}
            </section>
            <YoutubeLibrary links={youtubeLinks} csrfToken={csrfToken} />
            {imageAttempts.length > 0 && <section aria-labelledby="image-validation" className="mt-12 border-t border-control pt-8"><h2 id="image-validation" tabIndex={-1} className="text-xl font-semibold">Unavailable file validations</h2><p className="mt-3 text-muted">{imageAttemptCount} unavailable. Showing the latest {imageAttempts.length}. These files are not usable. An uncertain validation is not automatically repeated.</p><ul className="mt-4 divide-y divide-control">{imageAttempts.map(image => <li key={image.id} className="py-5"><h3 className="break-words font-medium">{image.name}</h3><p className="mt-2 text-sm text-muted">{image.state === 'failed' ? 'Validation did not complete successfully.' : 'The validation result has not been confirmed.'} This file remains private and unavailable.</p><RetirementControls artifact={image} csrfToken={csrfToken} onSaved={saved} /></li>)}</ul></section>}
            {retirements.length > 0 && <section aria-labelledby="retirement-state" className="mt-12 border-t border-control pt-8"><h2 id="retirement-state" tabIndex={-1} className="text-xl font-semibold">Recent file removals</h2><p className="mt-3 text-muted">Showing the latest {retirements.length}. Pending removal keeps unconfirmed storage charged. Removed files cannot be restored.</p><ul className="mt-4 divide-y divide-control">{retirements.map(artifact => <li key={artifact.id} className="py-5"><h3 className="break-words font-medium">{artifact.name}</h3><RetirementControls artifact={artifact} csrfToken={csrfToken} onSaved={saved} /></li>)}</ul></section>}
            {pendingCount > 0 && <section aria-labelledby="pending-files" className="mt-12 border-t border-control pt-8"><h2 id="pending-files" tabIndex={-1} className="text-xl font-semibold">Pending uploads</h2><p className="mt-3 text-muted">{pendingCount} pending. Showing the latest {pending.length}. These are not usable files. Discarding a pending upload removes its received bytes.</p><ul className="mt-4 divide-y divide-control">{pending.map(ticket => <PendingUpload key={ticket.id} ticket={ticket} onSaved={saved} csrfToken={csrfToken} />)}</ul></section>}
        </main>
    </>;
}

MediaLibrary.layout = WorkspaceShell;
