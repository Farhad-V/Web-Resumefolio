import { Head, Link, useForm, usePage } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import PublicationContent, { type PublicationSnapshot } from '../components/PublicationContent';
import { DraftErrors, primaryButton } from '../components/ResumeForms';

type PdfAttempt = { id: string; state: string; artifactId: string | null; recoverySupported: boolean };
export default function PublicationShow({ publication }: { publication: { id: string; resumeId: string; revision: number; locale: string; withdrawn: boolean; liveVersion: number; snapshot: PublicationSnapshot; generatedPdf: PdfAttempt | null; pdfAttempts: PdfAttempt[]; pdfAttemptPrevious: string | null; pdfAttemptNext: string | null } }) {
    const { status, errors } = usePage<{ status?: string; errors: Record<string, string> }>().props;
    const form = useForm({ operationId: crypto.randomUUID() });
    const recovery = useForm({});
    const withdrawal = useForm({ operationId: crypto.randomUUID(), expectedLiveVersion: publication.liveVersion, confirmed: false });
    const path = `/resumes/${publication.resumeId}/publications/${publication.id}`;
    const enabled = ['generated', 'both'].includes(publication.snapshot.downloadMode);
    const pdf = publication.generatedPdf;
    return <><Head title={`Publication ${publication.revision}`} /><main className="mx-auto w-full max-w-3xl space-y-8 px-6 py-10 sm:px-8">
        <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/resumes/${publication.resumeId}/drafts/${publication.locale}/publication`}>Review draft and publication history</Link>
        <div className="space-y-3"><h1 className="text-3xl font-semibold">Publication {publication.revision}</h1><p className="break-words text-xl">{publication.snapshot.title}</p>
            {status && <p role="status">{status}</p>}<p className="text-muted">This retained version stays separate from later draft changes. You are viewing it as the owner.</p>{publication.withdrawn ? <p role="status">Withdrawn. Viewer access is denied; your private history remains available.</p> : <Link className="inline-flex min-h-11 items-center underline" href={`${path}/sharing`}>Manage protected text sharing</Link>}</div>
        <PublicationContent snapshot={publication.snapshot} publicationId={publication.id} />
        <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/resumes/${publication.resumeId}/submissions`}>Record exact material actually sent for an opportunity</Link>
        <section className="space-y-4 border-t border-control pt-7" aria-labelledby="publication-pdf"><h2 id="publication-pdf" className="text-xl font-semibold">Publication PDF</h2>
            <p className="text-muted">Generated from this retained version’s confirmed name, contact details and resume entries. Later draft edits do not change it. Supporting files and videos stay separate.</p>
            <DraftErrors errors={{ ...errors, ...form.errors, ...recovery.errors }} reload={path} />
            {!enabled ? <p className="text-muted">Generated PDF downloads were not selected for this publication. Publish a new reviewed version to change that choice.</p>
                : pdf?.state === 'available' && pdf.artifactId ? <a className="inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/media/${pdf.artifactId}?download=1`}>Download publication {publication.revision} PDF</a>
                    : publication.withdrawn ? <p className="text-muted">No new PDF can be attached to a withdrawn publication. Existing private files and interrupted attempts remain preserved.</p>
                    : pdf?.state === 'processing' ? <div className="space-y-4"><p role="status">Generation outcome is unconfirmed. This attempt has no available PDF.</p>
                        {pdf.recoverySupported ? <form className="space-y-4" onSubmit={event => { event.preventDefault(); recovery.post(`${path}/pdfs/${pdf.id}/recovery`, { onSuccess: () => form.setData('operationId', crypto.randomUUID()) }); }}>
                            <p className="text-muted">Recovery checks that no generator is active, then marks an interrupted attempt failed. Existing files and storage charges stay preserved. A new generation is a separate action.</p>
                            <button className={primaryButton} disabled={recovery.processing}>{recovery.processing ? 'Checking interrupted attempt…' : 'Recover interrupted attempt'}</button>
                        </form> : <p className="text-muted">This attempt needs a separate reviewed reconciliation. Open its review in the attempt history below.</p>}
                    </div>
                        : <form onSubmit={event => { event.preventDefault(); form.post(`${path}/pdfs`, { onSuccess: () => form.setData('operationId', crypto.randomUUID()) }); }} className="space-y-4">
                            <p className="text-muted">{pdf?.state === 'failed' ? 'The last attempt failed. The publication remains unchanged. You may deliberately try again.' : 'No PDF has been generated for this publication.'}</p>
                            <button className={primaryButton} disabled={form.processing}>{form.processing ? 'Generating publication PDF…' : pdf?.state === 'failed' ? 'Try publication PDF again' : 'Generate publication PDF'}</button>
                        </form>}
        </section>
        <section className="space-y-4 border-t border-control pt-7" aria-labelledby="pdf-attempt-history"><h2 id="pdf-attempt-history" className="text-xl font-semibold">PDF attempt history</h2>
            <p className="text-muted">Review interrupted or failed attempts individually. Historical files stay protected; a new generation is a separate action.</p>
            {publication.pdfAttempts.length === 0 && <p>No PDF attempts for this publication.</p>}
            <ul className="divide-y divide-control">{publication.pdfAttempts.map(attempt => <li key={attempt.id} className="space-y-2 py-4"><p>{attempt.state === 'processing' ? 'Outcome unconfirmed' : attempt.state === 'available' ? 'Available private PDF' : 'Failed attempt'}</p><p className="break-all text-sm text-muted">Attempt {attempt.id}</p>{attempt.state !== 'available' && <Link className="inline-flex min-h-11 items-center underline" href={`${path}/pdfs/${attempt.id}/reconciliation`}>Review this interrupted attempt</Link>}</li>)}</ul>
            <nav aria-label="PDF attempt pages" className="flex gap-6">{publication.pdfAttemptPrevious && <Link className="inline-flex min-h-11 items-center underline" href={publication.pdfAttemptPrevious}>Newer attempts</Link>}{publication.pdfAttemptNext && <Link className="inline-flex min-h-11 items-center underline" href={publication.pdfAttemptNext}>Older attempts</Link>}</nav>
        </section>
        {!publication.withdrawn && <section className="space-y-4 border-t border-control pt-7" aria-labelledby="withdraw-publication"><h2 id="withdraw-publication" className="text-xl font-semibold">Withdraw this publication</h2>
            <p className="text-muted">Deny subsequent viewer requests for this version, including existing viewer sessions. Private files and actual-submission history remain preserved. Already received copies cannot be recalled. To share again, publish a new reviewed version.</p>
            <DraftErrors errors={withdrawal.errors} reload={path} />
            <form className="space-y-4" onSubmit={event => { event.preventDefault(); withdrawal.post(`${path}/withdrawal`); }}>
                <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1 h-5 w-5 shrink-0" checked={withdrawal.data.confirmed} onChange={event => withdrawal.setData('confirmed', event.target.checked)} /><span>Withdraw publication {publication.revision} and deny its viewer access.</span></label>
                <button className={primaryButton} disabled={withdrawal.processing || !withdrawal.data.confirmed}>{withdrawal.processing ? 'Withdrawing publication…' : 'Withdraw this publication'}</button>
            </form>
        </section>}
    </main></>;
}
PublicationShow.layout = WorkspaceShell;
