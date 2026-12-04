import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton } from '../components/ResumeForms';

type PrivateFile = { id: string; name: string; state: string; version: number };
type Reconciliation = { outcome: string; operationId: string | null; reviewToken: string | null; rendition: { id: string; state: string }; artifact: PrivateFile | null; reservation?: { state: string; materializedBytes: number } };
const explanations: Record<string, string> = {
    eligible_unadmitted: 'This interrupted attempt has no admitted file. Confirm cancellation and safe cleanup of its attributed temporary storage. Space is released only after cleanup is verified.',
    eligible_orphan: 'This attempt left a private file that was never attached to the publication. Confirm cancellation of unfinished processing. The private file stays retained; retirement is a separate reviewed action.',
    cleanup_pending: 'Cancellation was saved, but cleanup has not been confirmed. Resume the same cleanup to check its saved result.',
    released: 'The attempt was cancelled and its attributed temporary storage was released. Saved publications and actual-submission records remain retained.',
    orphan_preserved: 'The interrupted attempt was cancelled. Review the private file separately if you want to retire it.',
    held_history: 'Completed publication PDFs are protected history. No cleanup is available here.',
    held_reference: 'A draft or historical record still uses this file. It stays protected. Historical material cannot be removed through this review.',
    held_producer: 'The producer or saved inputs could not be verified. Keep this attempt preserved for operator review.',
    held_admission: 'File validation or storage attribution is incomplete. Keep this file preserved for operator review.',
    held_unproven_payload: 'The stored file could not be attributed safely. Its bytes and storage allowance remain held for operator review.',
    held_unobservable: 'Private storage could not be verified. Its bytes and storage allowance remain held.',
};

export default function PublicationPdfReconciliation({ reconciliation: result, path, publicationPath, csrfToken }: { reconciliation: Reconciliation; path: string; publicationPath: string; csrfToken: string }) {
    const form = useForm({ operationId: result.operationId ?? '', reviewToken: result.reviewToken ?? '', confirmed: false });
    const { status, errors } = usePage<{ status?: string; errors: Record<string, string> }>().props;
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState('');
    const [retirement, setRetirement] = useState<{ outcome: string; requestedVersion: number } | null>(null);
    const [confirmedRetirement, setConfirmedRetirement] = useState(false);
    const eligible = ['eligible_unadmitted', 'eligible_orphan', 'cleanup_pending'].includes(result.outcome);
    const file = result.artifact;
    async function retirementRequest(apply: boolean) {
        if (!file) return;
        setBusy(true); setFailure('');
        try {
            const response = await fetch(`/media/${file.id}/retirement`, { method: apply ? 'POST' : 'GET', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }, ...(apply ? { body: JSON.stringify({ expectedVersion: retirement?.requestedVersion }) } : {}) });
            if (response.redirected || !response.headers.get('Content-Type')?.includes('application/json')) throw new Error('Unconfirmed response');
            const data = await response.json();
            if (!response.ok) { setFailure(data.message || 'The saved file result could not be confirmed. Reload its saved state.'); return; }
            if (apply) router.reload(); else { setRetirement(data); setConfirmedRetirement(false); }
        } catch { setFailure('The file result could not be confirmed. Reload saved state before trying again.'); }
        finally { setBusy(false); }
    }
    return <><Head title="Review interrupted PDF" /><main className="mx-auto w-full max-w-3xl space-y-7 px-6 py-10 sm:px-8">
        <Link className="inline-flex min-h-11 items-center underline" href={publicationPath}>Back to retained publication</Link><h1 className="text-3xl font-semibold">Review interrupted PDF</h1>
        <p className="break-all text-sm text-muted">Attempt {result.rendition.id}</p>{status && <p role="status">{status}</p>}
        <p>{explanations[result.outcome] ?? 'Cleanup could not be confirmed. Keep the saved attempt preserved.'}</p>
        <DraftErrors errors={{ ...errors, ...form.errors, ...(failure ? { retirement: failure } : {}) }} reload={path} />
        {eligible && result.reviewToken && <form className="space-y-5" onSubmit={event => { event.preventDefault(); form.post(path); }}>
            <p className="text-muted">Active processing or uncertain ownership blocks cleanup. This review does not start a new generation or remove saved historical material.</p>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1 h-5 w-5 shrink-0" checked={form.data.confirmed} onChange={event => form.setData('confirmed', event.target.checked)} /><span>{result.outcome === 'eligible_orphan' ? 'Cancel this unfinished attempt and preserve its private file.' : 'Cancel this attempt and clean up only its verified temporary storage.'}</span></label>
            <button className={primaryButton} disabled={form.processing || !form.data.confirmed}>{form.processing ? 'Checking saved cleanup…' : result.outcome === 'cleanup_pending' ? 'Resume saved cleanup' : result.outcome === 'eligible_orphan' ? 'Cancel attempt and preserve file' : 'Cancel attempt and clean up'}</button>
        </form>}
        {file && <section className="space-y-4 border-t border-control pt-7" aria-labelledby="orphan-file"><h2 id="orphan-file" className="text-xl font-semibold">Private file</h2><p className="break-words">{file.name}</p><p>Saved file state: {file.state}</p>
            {file.state === 'usable' && <a className="inline-flex min-h-11 items-center underline" href={`/media/${file.id}/content?download=1`}>Download private file</a>}
            {result.outcome === 'orphan_preserved' && file.state !== 'deleted' && <><p className="text-muted">Retirement checks current references again. A file used by any draft or historical record stays protected.</p><button className={primaryButton} disabled={busy || form.processing} onClick={() => void retirementRequest(false)}>Review private file retirement</button>
                {retirement && <div className="space-y-4">{['eligible', 'cleanup_pending'].includes(retirement.outcome) ? <><label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1 h-5 w-5 shrink-0" checked={confirmedRetirement} onChange={event => setConfirmedRetirement(event.target.checked)} /><span>Permanently retire this unreferenced private file and release its storage.</span></label><button className={primaryButton} disabled={busy || !confirmedRetirement} onClick={() => void retirementRequest(true)}>{busy ? 'Checking file retirement…' : 'Retire this private file'}</button></> : <p role="status">This file is retained by a reference or uncertain state. Retirement is unavailable.</p>}</div>}
            </>}
        </section>}
        <Link className="inline-flex min-h-11 items-center underline" href={path}>Reload saved review</Link>
    </main></>;
}
PublicationPdfReconciliation.layout = WorkspaceShell;
