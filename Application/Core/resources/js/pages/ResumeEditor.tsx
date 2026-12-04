import { Head, Link, useForm, usePage } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import GeneratedDraftPdfs, { type DraftPdf } from '../components/GeneratedDraftPdfs';
import PdfDownloadChoices, { type PdfDownloads } from '../components/PdfDownloadChoices';
import UploadedDraftPdfs, { type UploadedPdf, type PdfLibrary } from '../components/UploadedDraftPdfs';
import type { YoutubeLink } from '../components/YoutubeLibrary';
import { DraftErrors, draftPath, language, primaryButton, textControl, type Draft } from '../components/ResumeForms';

type PrivateFile = { id: string; name: string; detectedMime: string; state: string };
type Media = { items: PrivateFile[]; selected: PrivateFile[]; previous: string | null; next: string | null };

type EditorProps = { draft: Draft; media: Media; youtubeLinks: YoutubeLink[]; renditions: DraftPdf[]; uploadedPdf: UploadedPdf; pdfLibrary: PdfLibrary; pdfDownloads: PdfDownloads };

export default function ResumeEditor(props: EditorProps) {
    const { draft } = props;
    // Keying by resource keeps unsaved content local to one resume/language.
    return <Editor key={`${draft.resumeId}/${draft.locale}/${draft.version}`} {...props} />;
}

function Editor({ draft, media, youtubeLinks, renditions, uploadedPdf, pdfLibrary, pdfDownloads }: EditorProps) {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({ expectedVersion: draft.version, entries: draft.entries, selectedArtifactIds: draft.selectedArtifactIds ?? [], selectedYoutubeIds: draft.selectedYoutubeIds ?? [] });
    const path = draftPath(draft);
    const files = new Map([...media.selected, ...media.items].map(file => [file.id, file]));
    function moveFile(index: number, direction: number) {
        const ids = [...form.data.selectedArtifactIds];
        [ids[index], ids[index + direction]] = [ids[index + direction], ids[index]];
        form.setData('selectedArtifactIds', ids);
    }
    function move(index: number, direction: number) {
        const entries = [...form.data.entries];
        [entries[index], entries[index + direction]] = [entries[index + direction], entries[index]];
        form.setData('entries', entries);
    }
    return <>
        <Head title={`${draft.title} — ${language[draft.locale]} draft`} />
        <main className="mx-auto w-full max-w-3xl px-6 py-10 sm:px-8 sm:py-14">
            <Link href="/workspace/resumes" className="inline-flex min-h-11 items-center underline underline-offset-4">All resume drafts</Link>
            <h1 className="mt-4 break-words text-3xl font-semibold">{draft.title}</h1>
            <p className="mt-3 font-medium">{language[draft.locale]} · Private draft</p>
            <p className="mt-3 text-muted">Tailor these entries freely. Your profile, other resumes and other language drafts keep their own content.</p>
            {status && <p role="status" className="mt-6">{status}</p>}
            <form className="mt-8 space-y-7" onSubmit={event => {
                event.preventDefault();
                form.patch(path, { onSuccess: page => { const saved = page.props.draft as Draft; const data = { expectedVersion: saved.version, entries: saved.entries, selectedArtifactIds: saved.selectedArtifactIds ?? [], selectedYoutubeIds: saved.selectedYoutubeIds ?? [] }; form.setData(data); form.setDefaults(data); } });
            }}>
                <fieldset disabled={form.processing} className="space-y-7"><legend className="sr-only">Edit draft entries</legend>
                <DraftErrors errors={form.errors} reload={path} />
                {form.data.entries.length === 0 && <p className="text-muted">This draft is empty. Add your own entry, or review saved profile entries below.</p>}
                {form.data.entries.map((entry, index) => <div key={entry.id}>
                    <label htmlFor={`draft-${entry.id}`} className="font-medium">Draft entry {index + 1}</label>
                    <textarea id={`draft-${entry.id}`} required maxLength={2000} rows={5} value={entry.text} className={textControl} onChange={event => form.setData('entries', form.data.entries.map(item => item.id === entry.id ? { ...item, text: event.target.value } : item))} />
                    <div className="flex flex-wrap gap-x-5">
                        <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Move draft entry ${index + 1} up`}>Move up</button>
                        <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={index === form.data.entries.length - 1} onClick={() => move(index, 1)} aria-label={`Move draft entry ${index + 1} down`}>Move down</button>
                        <button type="button" className="min-h-11 underline underline-offset-4" onClick={() => form.setData('entries', form.data.entries.filter(item => item.id !== entry.id))} aria-label={`Remove draft entry ${index + 1}`}>Remove</button>
                    </div>
                </div>)}
                <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={form.data.entries.length >= 100} onClick={() => form.setData('entries', [...form.data.entries, { id: crypto.randomUUID(), text: '' }])}>Add draft entry</button>
                <p className="text-sm text-muted">Up to 100 entries, with 2,000 characters per entry. Saving keeps this draft private. Review and confirm publication separately; employer sharing is not enabled.</p>
                <section aria-labelledby="draft-files" className="border-t border-control pt-8">
                    <h2 id="draft-files" className="text-xl font-semibold">Files for this draft</h2>
                    <p className="mt-3 text-muted">Choose up to 20 private files for this language draft. Nothing is selected automatically. Saving does not publish or share them.</p>
                    <p className="mt-3 text-sm text-muted">{form.data.selectedArtifactIds.length} of 20 selected. Only language-neutral files and files matching {language[draft.locale]} are offered.</p>
                    {form.data.selectedArtifactIds.length === 0 ? <p className="mt-4 text-muted">No files selected.</p> : <ol className="mt-4 divide-y divide-control">{form.data.selectedArtifactIds.map((id, index) => {
                        const file = files.get(id);
                        return <li key={id} className="py-4"><p className="break-words font-medium">{index + 1}. {file?.name ?? 'Unavailable private file'}</p>
                            {file?.state !== 'usable' && <p className="mt-2 text-sm text-danger">This file is unavailable. Remove it before saving this selection.</p>}
                            <div className="mt-2 flex flex-wrap gap-x-5">
                                <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={index === 0} onClick={() => moveFile(index, -1)} aria-label={`Move selected file ${index + 1} up`}>Move up</button>
                                <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={index === form.data.selectedArtifactIds.length - 1} onClick={() => moveFile(index, 1)} aria-label={`Move selected file ${index + 1} down`}>Move down</button>
                                <button type="button" className="min-h-11 underline underline-offset-4" onClick={() => form.setData('selectedArtifactIds', form.data.selectedArtifactIds.filter(value => value !== id))} aria-label={`Remove selected file ${index + 1}`}>Remove</button>
                                {draft.selectedArtifactIds?.includes(id) && file?.state === 'usable' && <a className="inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/media/${id}/content`} target="_blank" rel="noopener noreferrer">{file.detectedMime === 'application/pdf' ? 'Download saved PDF' : 'Open saved file'}</a>}
                            </div>
                        </li>;
                    })}</ol>}
                    <fieldset className="mt-6 space-y-3"><legend className="mb-3 font-semibold">Choose from My Files</legend>
                        {media.items.length === 0 && <p className="text-muted">No eligible files on this page. <Link href="/workspace/media" className="underline underline-offset-4">Open My Files</Link> to upload a file.</p>}
                        {media.items.map(file => <label key={file.id} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-control p-4">
                            <input type="checkbox" className="mt-1 h-5 w-5 shrink-0" checked={form.data.selectedArtifactIds.includes(file.id)} disabled={!form.data.selectedArtifactIds.includes(file.id) && form.data.selectedArtifactIds.length + form.data.selectedYoutubeIds.length >= 20} onChange={event => form.setData('selectedArtifactIds', event.target.checked ? [...form.data.selectedArtifactIds, file.id] : form.data.selectedArtifactIds.filter(id => id !== file.id))} />
                            <span className="min-w-0 break-words">{file.name}<span className="mt-1 block text-sm text-muted">{file.detectedMime} · Private</span></span>
                        </label>)}
                    </fieldset>
                    {(media.previous || media.next) && (form.isDirty ? <p className="mt-4 text-sm text-muted">Save your draft before changing file pages.</p> : <nav aria-label="Library file pages" className="mt-4 flex gap-6">{media.previous && <Link href={media.previous} className="inline-flex min-h-11 items-center underline underline-offset-4">Previous files</Link>}{media.next && <Link href={media.next} className="inline-flex min-h-11 items-center underline underline-offset-4">Next files</Link>}</nav>)}
                </section>
                <section aria-labelledby="draft-youtube" className="space-y-4 border-t border-control pt-6">
                    <h2 id="draft-youtube" className="text-xl font-semibold">Selected YouTube links</h2>
                    <p className="text-sm text-muted">Choose external videos independently for this language draft. Files and YouTube links share a limit of 20 selections. Saving does not publish or load the external player.</p>
                    {youtubeLinks.length === 0 && <p className="text-muted">No matching saved links. <Link href="/workspace/media#youtube-library" className="underline underline-offset-4">Open My Files</Link> to save a YouTube link.</p>}
                    {youtubeLinks.map(link => <div key={link.id} className="space-y-2"><label className="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-control p-4">
                        <input type="checkbox" className="mt-1 h-5 w-5 shrink-0" checked={form.data.selectedYoutubeIds.includes(link.id)} disabled={!form.data.selectedYoutubeIds.includes(link.id) && form.data.selectedArtifactIds.length + form.data.selectedYoutubeIds.length >= 20} onChange={event => form.setData('selectedYoutubeIds', event.target.checked ? [...form.data.selectedYoutubeIds, link.id] : form.data.selectedYoutubeIds.filter(id => id !== link.id))} />
                        <span className="min-w-0 break-words">{link.name}<span className="mt-1 block text-sm text-muted">YouTube · External · Private selection</span></span>
                    </label>{draft.selectedYoutubeIds?.includes(link.id) && <Link href={`${path}/youtube/${link.id}`} className="inline-flex min-h-11 items-center underline underline-offset-4">Preview saved selection: {link.name}</Link>}</div>)}
                </section>                <button disabled={form.processing} className={primaryButton}>{form.processing ? 'Saving…' : 'Save private draft'}</button>
                </fieldset>
            </form>
            <GeneratedDraftPdfs key={draft.version} draft={draft} renditions={renditions} unsaved={form.isDirty} />
            <UploadedDraftPdfs draft={draft} saved={uploadedPdf} library={pdfLibrary} unsaved={form.isDirty} />
            <PdfDownloadChoices key={`${draft.version}/${pdfDownloads.version}`} draft={draft} saved={pdfDownloads} unsaved={form.isDirty} />
            <section className="mt-12 space-y-4 border-t border-control pt-8" aria-labelledby="publication-review"><h2 id="publication-review" className="text-xl font-semibold">Publish a reviewed version</h2>
                <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/resumes/${draft.resumeId}/submissions`}>Record actual submitted material and view history</Link>
                <p className="text-muted">Publication retains one exact saved version and selected material. Later edits stay in the private draft until you publish again.</p>
                {form.isDirty ? <p className="font-medium">Save your draft edits before reviewing publication.</p> : <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/publication`}>Review selected version for publication</Link>}
            </section>
            <section className="mt-12 border-t border-control pt-8" aria-labelledby="source-review">
                <h2 id="source-review" className="text-xl font-semibold">Review profile changes</h2>
                <p className="mt-3 text-muted">Compare saved profile entries with this saved draft, then choose which linked entries to update. Independent draft wording stays protected.</p>
                {form.isDirty ? <p className="mt-4 font-medium">Save your draft before comparing profile changes.</p> : <Link className="mt-4 inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/source`}>Preview profile changes</Link>}
            </section>
        </main>
    </>;
}

ResumeEditor.layout = WorkspaceShell;
