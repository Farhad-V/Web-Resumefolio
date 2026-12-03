import { Link, useForm } from '@inertiajs/react';
import { DraftErrors, draftPath, language, primaryButton, type Draft } from './ResumeForms';

type SavedPdf = { id: string; artifactId: string; version: number; name: string; available: boolean; current: boolean };
export type UploadedPdf = { current: SavedPdf | null; history: SavedPdf[] };
export type PdfLibrary = { items: { id: string; name: string }[]; previous: string | null; next: string | null };

export default function UploadedDraftPdfs({ draft, saved, library, unsaved }: { draft: Draft; saved: UploadedPdf; library: PdfLibrary; unsaved: boolean }) {
    const form = useForm({ expectedVersion: draft.version, artifactId: saved.current?.artifactId ?? '' });
    const path = draftPath(draft);
    return <section className="mt-12 space-y-4 border-t border-control pt-8" aria-labelledby="uploaded-pdf">
        <h2 id="uploaded-pdf" className="text-xl font-semibold">Uploaded resume PDF</h2>
        <p className="text-muted">Choose an independently prepared {language[draft.locale]} PDF from My Files. Replacing this private selection keeps earlier PDFs intact. It does not publish or change sharing settings.</p>
        <p>{saved.current ? <>Current selection: <span className="break-words font-medium">{saved.current.name}</span></> : 'No uploaded PDF selected for this language.'}</p>
        <Link href="/workspace/media" className="inline-flex min-h-11 items-center underline underline-offset-4">Upload a PDF in My Files</Link>
        <form className="space-y-4" onSubmit={event => { event.preventDefault(); form.put(`${path}/uploaded-pdf`, { preserveScroll: true }); }}>
            <DraftErrors errors={form.errors} reload={path} />
            {unsaved && <p className="font-medium">Save your draft changes before replacing its PDF.</p>}
            <fieldset disabled={unsaved || form.processing} className="space-y-3">
                <legend className="mb-3 font-semibold">Choose a validated {language[draft.locale]} PDF</legend>
                {library.items.length === 0 && <p className="text-muted">No matching uploaded PDFs on this page. Upload with this language label in My Files; another language is never substituted.</p>}
                {library.items.map(pdf => <label key={pdf.id} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-control p-4">
                    <input type="radio" name="uploadedPdf" className="mt-1 h-5 w-5 shrink-0" value={pdf.id} checked={form.data.artifactId === pdf.id} onChange={() => form.setData('artifactId', pdf.id)} />
                    <span className="min-w-0 break-words">{pdf.name}<span className="block text-sm text-muted">{language[draft.locale]} · Private uploaded PDF</span></span>
                </label>)}
                <button className={primaryButton} disabled={!form.data.artifactId || form.data.artifactId === saved.current?.artifactId}>{form.processing ? 'Saving PDF selection…' : saved.current ? 'Replace uploaded PDF' : 'Save uploaded PDF selection'}</button>
            </fieldset>
        </form>
        {(library.previous || library.next) && (unsaved || form.isDirty ? <p className="text-muted">Save your selection before changing PDF pages.</p> : <nav aria-label="Uploaded PDF library pages" className="flex gap-6">{library.previous && <Link className="inline-flex min-h-11 items-center underline" href={library.previous}>Previous PDFs</Link>}{library.next && <Link className="inline-flex min-h-11 items-center underline" href={library.next}>Next PDFs</Link>}</nav>)}
        {saved.history.length > 0 && <ul aria-label="Saved uploaded PDF history" className="space-y-4">{saved.history.map(pdf => <li key={pdf.id} className="space-y-2 border-t border-control pt-4">
            <p className="break-words font-medium">{pdf.name} · Selected at draft version {pdf.version} · {pdf.current ? 'Current selection' : 'Earlier selection'}</p>
            {pdf.available ? <a className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/media/${pdf.artifactId}/content?download=1`}>Download {pdf.current ? 'current' : 'earlier'} uploaded PDF · version {pdf.version}</a> : <p className="text-muted">This retained PDF is unavailable.</p>}
        </li>)}</ul>}
        {saved.history.length === 100 && <p className="text-muted">Showing the latest 100 selections. Older retained files remain in My Files.</p>}
    </section>;
}
