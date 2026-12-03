import { useForm } from '@inertiajs/react';
import { DraftErrors, draftPath, language, primaryButton, type Draft } from './ResumeForms';

type Variant = { state: 'disabled' | 'missing' | 'stale' | 'processing' | 'failed' | 'available'; artifactId: string | null };
export type PdfDownloads = { version: number; mode: 'neither' | 'generated' | 'uploaded' | 'both'; generated: Variant; uploaded: Variant };
const labels = { neither: 'Neither PDF', generated: 'Generated PDF only', uploaded: 'Uploaded PDF only', both: 'Both PDFs' };
const states = { disabled: 'Disabled by your saved choice.', missing: 'No matching PDF is available.', stale: 'Generate a PDF from the current saved draft. Earlier previews are not substituted.', processing: 'Generation outcome is unconfirmed.', failed: 'Generation failed. No PDF is available for this saved version.', available: 'Available for this saved language draft.' };

export default function PdfDownloadChoices({ draft, saved, unsaved }: { draft: Draft; saved: PdfDownloads; unsaved: boolean }) {
    const form = useForm({ expectedVersion: saved.version, expectedDraftVersion: draft.version, mode: saved.mode });
    const path = draftPath(draft);
    return <section className="mt-12 space-y-4 border-t border-control pt-8" aria-labelledby="pdf-download-choices">
        <h2 id="pdf-download-choices" className="text-xl font-semibold">PDF download choices</h2>
        <p className="text-muted">Choose PDFs separately for this resume’s {language[draft.locale]} version. This private preview applies your saved choice. Saving does not publish or grant employer access.</p>
        <p>Saved choice: <strong>{labels[saved.mode]}</strong></p>
        <form className="space-y-4" onSubmit={event => { event.preventDefault(); form.put(`${path}/pdf-downloads`, { preserveScroll: true }); }}>
            <DraftErrors errors={form.errors} reload={path} />
            {unsaved && <p className="font-medium">Save your draft edits before changing download choices.</p>}
            <fieldset disabled={unsaved || form.processing} className="space-y-3"><legend className="mb-3 font-semibold">Permitted PDF variants</legend>
                {(Object.entries(labels) as [PdfDownloads['mode'], string][]).map(([mode, label]) => <label key={mode} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-control p-4">
                    <input type="radio" name="pdfDownloadMode" value={mode} className="mt-1 h-5 w-5 shrink-0" checked={form.data.mode === mode} onChange={() => form.setData('mode', mode)} /><span>{label}</span>
                </label>)}
                <button className={primaryButton} disabled={!form.isDirty}>{form.processing ? 'Saving choices…' : 'Save PDF download choices'}</button>
            </fieldset>
        </form>
        <ul aria-label="Saved PDF download availability" className="space-y-4">{(['generated', 'uploaded'] as const).map(variant => <li key={variant} className="space-y-2 border-t border-control pt-4">
            <p className="font-medium">{variant === 'generated' ? 'Generated PDF' : 'Uploaded PDF'}</p><p className="text-muted">{states[saved[variant].state]}</p>
            {saved[variant].state === 'available' && saved[variant].artifactId && <a className="inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/pdf-downloads/${variant}/${saved[variant].artifactId}`}>Download permitted {variant} PDF</a>}
        </li>)}</ul>
        <p className="text-sm text-muted">Missing languages and older generated versions are never substituted. Your private library and retained-history downloads stay available to you independently.</p>
    </section>;
}
