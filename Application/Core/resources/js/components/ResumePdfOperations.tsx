import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { DraftErrors, draftPath, language, type Draft } from './ResumeForms';
import type { DraftPdf } from './GeneratedDraftPdfs';
import type { PdfDownloads } from './PdfDownloadChoices';
import type { PdfLibrary, UploadedPdf } from './UploadedDraftPdfs';

export default function ResumePdfOperations({ draft, renditions, uploaded, library, downloads, unsaved, open, onOpenChange }: {
    draft: Draft; renditions: DraftPdf[]; uploaded: UploadedPdf; library: PdfLibrary; downloads: PdfDownloads; unsaved: boolean;
    open: boolean; onOpenChange: (open: boolean) => void;
}) {
    const path = draftPath(draft);
    const [kind, setKind] = useState<'generated' | 'uploaded'>('generated');
    const [selectedId, setSelectedId] = useState('');
    const generate = useForm({ expectedVersion: draft.version, operationId: crypto.randomUUID() });
    const associate = useForm({ expectedVersion: draft.version, artifactId: uploaded.current?.artifactId ?? '' });
    const choice = useForm({ expectedVersion: downloads.version, expectedDraftVersion: draft.version, mode: downloads.mode });
    const processing = renditions.some(pdf => pdf.state === 'processing');
    const busy = generate.processing || associate.processing || choice.processing;
    const variants = kind === 'generated'
        ? renditions.map(pdf => ({ id: pdf.id, label: `${language[pdf.locale]} · Saved version ${pdf.sourceVersion} · ${pdf.state}${pdf.sourceVersion !== draft.version ? ' · Earlier version' : ''}`, available: pdf.state === 'available' && !!pdf.artifactId, artifactId: pdf.artifactId }))
        : uploaded.history.map(pdf => ({ id: pdf.id, label: `${pdf.name} · Selected at draft version ${pdf.version} · ${pdf.current ? 'Current selection' : 'Earlier selection'}${!pdf.available ? ' · Unavailable' : ''}`, available: pdf.available, artifactId: pdf.artifactId }));
    const selected = variants.find(pdf => pdf.id === selectedId);
    const state = downloads[kind].state;
    const states = { disabled: 'Disabled by your saved choice.', missing: 'No matching PDF is available.', stale: 'Generate a PDF from the current saved draft. Earlier previews are not substituted.', processing: 'Generation outcome is unconfirmed.', failed: 'Generation failed. No PDF is available for this saved version.', available: 'Available for this saved language draft.' };

    return <details className="operation-panel" open={open} onToggle={event => onOpenChange(event.currentTarget.open)}>
        <summary>PDF versions and downloads</summary>
        <div className="operation-controls">
            <div className="field"><label htmlFor="pdf-kind">PDF variant</label><select id="pdf-kind" value={kind} disabled={busy} onChange={event => { setKind(event.target.value as typeof kind); setSelectedId(''); }}><option value="generated">Generated PDF</option><option value="uploaded">Uploaded PDF association</option></select></div>
            <div className="field"><label htmlFor="pdf-language">PDF language</label><select id="pdf-language" value={draft.locale} disabled><option value={draft.locale}>{language[draft.locale]}</option></select></div>
            {kind === 'uploaded' && <form onSubmit={event => { event.preventDefault(); associate.put(`${path}/uploaded-pdf`, { preserveScroll: true }); }}>
                <DraftErrors errors={associate.errors} reload={path} />
                <div className="field"><label htmlFor="uploaded-pdf-artifact">Ready PDF from My Files</label><select id="uploaded-pdf-artifact" aria-describedby="pdf-status" value={associate.data.artifactId} disabled={busy || unsaved} onChange={event => associate.setData('artifactId', event.target.value)}><option value="">Choose a PDF</option>{library.items.map(pdf => <option key={pdf.id} value={pdf.id}>{pdf.name}</option>)}</select></div>
                <div className="section-actions"><button id="associate-pdf" className="secondary-button" disabled={busy || unsaved || !associate.data.artifactId || associate.data.artifactId === uploaded.current?.artifactId}>{associate.processing ? 'Saving PDF association…' : uploaded.current ? 'Replace uploaded PDF' : 'Associate uploaded PDF'}</button></div>
                <p className="helper-text">{uploaded.current ? `Current association: ${uploaded.current.name}. Earlier selections remain available below.` : 'No uploaded PDF associated with this language draft.'}</p>
                {library.items.length === 0 && <p className="helper-text">No matching uploaded PDFs on this page.</p>}
                <p><Link href="/workspace/media">Upload a PDF in My Files</Link></p>
                {(library.previous || library.next) && (unsaved || associate.isDirty ? <p className="helper-text">Save your selection before changing PDF pages.</p> : <nav aria-label="Uploaded PDF library pages">{library.previous && <Link href={library.previous}>Previous PDFs</Link>}{' '}{library.next && <Link href={library.next}>Next PDFs</Link>}</nav>)}
            </form>}
            <div className="field"><label htmlFor="pdf-artifact">Exact variant</label><select id="pdf-artifact" aria-describedby="pdf-status" value={selectedId} onChange={event => setSelectedId(event.target.value)}><option value="">Select a variant</option>{variants.map(pdf => <option key={pdf.id} value={pdf.id}>{pdf.label}</option>)}</select></div>
            <div className="section-actions">{selected?.available && selected.artifactId ? <a id="download-pdf" className="secondary-button" href={`/media/${selected.artifactId}/content?download=1`}>Download selected private PDF</a> : <button id="download-pdf" className="secondary-button" disabled>Download selected private PDF</button>}</div>
            <p id="pdf-status" role="status">{unsaved ? 'Save draft edits before generating, associating or changing PDF download choices.' : selected ? selected.available ? 'Ready private PDF. Downloading does not publish or grant access.' : 'This exact variant is unavailable; no other PDF is substituted.' : 'Select an exact saved PDF. Files are private; generation and download choices are separate.'}</p>
            <form onSubmit={event => { event.preventDefault(); choice.put(`${path}/pdf-downloads`, { preserveScroll: true }); }}>
                <DraftErrors errors={choice.errors} reload={path} />
                <div className="field"><label htmlFor="pdf-download-mode">Permitted PDF variants</label><select id="pdf-download-mode" value={choice.data.mode} disabled={busy || unsaved} onChange={event => choice.setData('mode', event.target.value as PdfDownloads['mode'])}><option value="neither">Neither PDF</option><option value="generated">Generated PDF only</option><option value="uploaded">Uploaded PDF only</option><option value="both">Both PDFs</option></select></div>
                <div className="section-actions"><button id="select-pdf" className="primary-button" disabled={busy || unsaved || !choice.isDirty}>{choice.processing ? 'Saving choices…' : 'Save PDF download choices'}</button></div>
            </form>
            <p role="status">{kind === 'generated' ? 'Generated PDF' : 'Uploaded PDF'}: {states[state]}</p>
            {state === 'available' && downloads[kind].artifactId && <p><a href={`${path}/pdf-downloads/${kind}/${downloads[kind].artifactId}`}>Download permitted {kind} PDF</a></p>}
        </div>
        <p>Prepare a PDF from the last saved revision of this language draft. Supporting media stays separate. Generating, associating or downloading a PDF does not publish it.</p>
        <div className="source-review">
            <form onSubmit={event => { event.preventDefault(); generate.post(`${path}/pdfs`, { preserveScroll: true }); }}>
                <DraftErrors errors={generate.errors} reload={path} />
                <div className="section-actions"><button id="prepare-preview-receipt" className="secondary-button" disabled={busy || unsaved || processing}>{generate.processing ? 'Generating private PDF…' : 'Generate private draft PDF'}</button></div>
                <p id="preview-receipt-status" className="helper-text" role="status">{processing ? 'A previous generation outcome is unconfirmed. Reload saved results; it will not be repeated automatically.' : `Saved ${language[draft.locale]} revision ${draft.version}. Unsaved edits are excluded.`}</p>
            </form>
            {(renditions.length === 100 || uploaded.history.length === 100) && <p className="helper-text">Showing the latest 100 results per variant. Older retained files remain in <Link href="/workspace/media">My Files</Link>.</p>}
        </div>
    </details>;
}
