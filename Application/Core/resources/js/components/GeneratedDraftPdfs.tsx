import { useForm } from '@inertiajs/react';
import { DraftErrors, draftPath, language, primaryButton, type Draft } from './ResumeForms';

export type DraftPdf = { id: string; sourceVersion: number; locale: 'en' | 'de'; state: 'processing' | 'available' | 'failed'; artifactId: string | null };

export default function GeneratedDraftPdfs({ draft, renditions, unsaved }: { draft: Draft; renditions: DraftPdf[]; unsaved: boolean }) {
    const form = useForm({ expectedVersion: draft.version, operationId: crypto.randomUUID() });
    const processing = renditions.some(pdf => pdf.state === 'processing');
    return <section className="mt-12 space-y-4 border-t border-control pt-8" aria-labelledby="draft-pdfs">
        <h2 id="draft-pdfs" className="text-xl font-semibold">Private draft PDFs</h2>
        <p className="text-muted">Generate a PDF from saved {language[draft.locale]} text, version {draft.version}. It is a draft preview. It does not publish or change sharing settings. Supporting files and videos stay separate.</p>
        <form onSubmit={event => { event.preventDefault(); form.post(`${draftPath(draft)}/pdfs`, { preserveScroll: true }); }} className="space-y-4">
            <DraftErrors errors={form.errors} reload={draftPath(draft)} />
            {unsaved && <p className="font-medium">Save your changes before generating a PDF.</p>}
            {processing && <p role="status">A previous generation outcome is not confirmed. Reload saved results to check its state; it will not be repeated automatically.</p>}
            <button type="submit" className={primaryButton} disabled={unsaved || processing || form.processing}>{form.processing ? 'Generating private PDF…' : 'Generate private draft PDF'}</button>
        </form>
        {renditions.length === 100 && <p className="text-sm text-muted">Showing the latest 100 results. Older saved PDF files remain in <a href="/workspace/media" className="underline underline-offset-4">My Files</a>.</p>}
        {renditions.length === 0 ? <p className="text-muted">No PDFs generated for this language draft.</p> : <ul className="space-y-4" aria-label="Saved draft PDF results">
            {renditions.map(pdf => <li key={pdf.id} className="space-y-2 border-t border-control pt-4">
                <p className="font-medium">{language[pdf.locale]} · Saved version {pdf.sourceVersion}{pdf.sourceVersion !== draft.version ? ' · Earlier version' : ''}</p>
                {pdf.state === 'available' && pdf.artifactId ? <a href={`/media/${pdf.artifactId}/content?download=1`} className="inline-flex min-h-11 items-center underline underline-offset-4">Download private draft PDF · version {pdf.sourceVersion}</a>
                    : <p className="text-muted">{pdf.state === 'failed' ? 'Generation failed. Earlier PDFs are unchanged. Reload before deliberately trying again.' : 'Generation outcome is unconfirmed. This attempt has no available PDF.'}</p>}
            </li>)}
        </ul>}
    </section>;
}
