import ResumeDocument, { type Presentation } from './ResumeDocument';

export type PublicationSnapshot = { title: string; locale: 'en' | 'de'; resumeId: string; draftVersion: number; downloadMode: string; settingsVersion: number;
    presentation?: Presentation;
    entries: { id: string; text: string }[]; files: { id: string; name: string; purpose: string; position: number; bytes: number; sha256: string }[];
    youtube: { id: string; name: string; url: string }[]; displayName?: string; contactMethod?: string; uploadedPdfState: string; generatedPdfState: string };

export default function PublicationContent({ snapshot, publicationId }: { snapshot: PublicationSnapshot; publicationId?: string }) {
    return <div className="space-y-7">
        <p className="text-muted">{snapshot.locale === 'de' ? 'German' : 'English'} · Saved draft version {snapshot.draftVersion} · PDF choice: {snapshot.downloadMode}</p>
        <ResumeDocument title={snapshot.title} name={snapshot.displayName} contact={snapshot.contactMethod} locale={snapshot.locale} entries={snapshot.entries} presentation={snapshot.presentation} renderMedia={index => {
            const section = snapshot.presentation?.sections.find(item => item.entryId === snapshot.entries[index].id);
            return <>{section?.artifactIds.map(id => { const file = snapshot.files.find(item => item.id === id); return file ? <p key={id}>{publicationId ? <a href={`/resumes/${snapshot.resumeId}/publications/${publicationId}/media/${id}`}>{file.name}</a> : file.name}</p> : null; })}{section?.youtubeIds.map(id => <p key={id}>{snapshot.youtube.find(item => item.id === id)?.name}</p>)}</>;
        }} />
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
