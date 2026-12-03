export type PublicationSnapshot = { title: string; locale: 'en' | 'de'; resumeId: string; draftVersion: number; downloadMode: string; settingsVersion: number;
    entries: { id: string; text: string }[]; files: { id: string; name: string; purpose: string; position: number; bytes: number; sha256: string }[];
    youtube: { id: string; name: string; url: string }[]; displayName?: string; contactMethod?: string; uploadedPdfState: string; generatedPdfState: string };

export default function PublicationContent({ snapshot, publicationId }: { snapshot: PublicationSnapshot; publicationId?: string }) {
    return <div className="space-y-7">
        <p className="text-muted">{snapshot.locale === 'de' ? 'German' : 'English'} · Saved draft version {snapshot.draftVersion} · PDF choice: {snapshot.downloadMode}</p>
        {snapshot.displayName && <div><h2 className="break-words text-xl font-semibold">{snapshot.displayName}</h2><p className="whitespace-pre-wrap break-words">{snapshot.contactMethod}</p></div>}
        <section className="space-y-4" aria-label="Selected resume content"><h2 className="text-xl font-semibold">Resume entries</h2>
            {snapshot.entries.length ? snapshot.entries.map(entry => <p key={entry.id} className="whitespace-pre-wrap break-words">{entry.text}</p>) : <p className="text-danger">No meaningful saved content. Return to your draft before publishing.</p>}
        </section>
        <section className="space-y-4" aria-label="Selected publication files"><h2 className="text-xl font-semibold">Selected files</h2>
            {snapshot.files.length === 0 && <p className="text-muted">No files in this selection.</p>}
            {snapshot.files.map(file => <div key={`${file.purpose}/${file.id}`} className="border-t border-control pt-4"><p className="break-words font-medium">{file.name}</p><p className="text-sm text-muted">{file.purpose === 'uploaded_pdf' ? 'Uploaded resume PDF' : 'Supporting file'} · {file.bytes.toLocaleString()} bytes</p>
                {publicationId && <a className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/resumes/${snapshot.resumeId}/publications/${publicationId}/media/${file.id}?download=1`}>Download retained file</a>}
            </div>)}
            <p className="text-sm text-muted">Uploaded PDF: {snapshot.uploadedPdfState}. {publicationId ? 'Publication PDF generation and its saved result are shown below.' : 'A publication PDF can be generated after confirmation if included in this PDF choice.'} Draft previews remain separate.</p>
        </section>
        <section className="space-y-3" aria-label="Selected publication YouTube links"><h2 className="text-xl font-semibold">Selected YouTube links</h2>
            {snapshot.youtube.length === 0 && <p className="text-muted">No YouTube links selected.</p>}
            {snapshot.youtube.map(link => <p key={link.id} className="break-words">{link.name}<span className="block text-sm text-muted">{link.url}</span></p>)}
            <p className="text-sm text-muted">External availability is not guaranteed. No player is loaded here.</p>
        </section>
    </div>;
}
