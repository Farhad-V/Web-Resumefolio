import { Head, Link, useForm, usePage } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import './ResumeEditor.css';
import ResumeDocument, { sectionKinds, templates, type ResumeSection, type SectionKind } from '../components/ResumeDocument';
import GeneratedDraftPdfs, { type DraftPdf } from '../components/GeneratedDraftPdfs';
import PdfDownloadChoices, { type PdfDownloads } from '../components/PdfDownloadChoices';
import UploadedDraftPdfs, { type UploadedPdf, type PdfLibrary } from '../components/UploadedDraftPdfs';
import type { YoutubeLink } from '../components/YoutubeLibrary';
import { DraftErrors, draftPath, language, primaryButton, textControl, type Draft } from '../components/ResumeForms';

type PrivateFile = { id: string; name: string; detectedMime: string; state: string };
type Media = { items: PrivateFile[]; selected: PrivateFile[]; previous: string | null; next: string | null };

type EditorProps = { draft: Draft; canTrash?: boolean; media: Media; youtubeLinks: YoutubeLink[]; renditions: DraftPdf[]; uploadedPdf: UploadedPdf; pdfLibrary: PdfLibrary; pdfDownloads: PdfDownloads };

export default function ResumeEditor(props: EditorProps) {
    const { draft } = props;
    // Keying by resource keeps unsaved content local to one resume/language.
    return <Editor key={`${draft.resumeId}/${draft.locale}/${draft.version}`} {...props} />;
}

function Editor({ draft, canTrash, media, youtubeLinks, renditions, uploadedPdf, pdfLibrary, pdfDownloads }: EditorProps) {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({ expectedVersion: draft.version, entries: draft.entries, selectedArtifactIds: draft.selectedArtifactIds ?? [], selectedYoutubeIds: draft.selectedYoutubeIds ?? [], presentation: draft.presentation ?? { template: 'formal' as const, sections: [] } });
    const path = draftPath(draft);
    const trash = useForm({ expectedVersion: draft.version, trashed: true, confirmed: false });
    const files = new Map([...media.selected, ...media.items].map(file => [file.id, file]));
    function sectionFor(id: string): ResumeSection {
        return form.data.presentation.sections.find(section => section.entryId === id) ?? { entryId: id, heading: '', kind: 'custom', artifactIds: [], youtubeIds: [] };
    }
    function updateSection(id: string, patch: Partial<ResumeSection>) {
        const section = { ...sectionFor(id), ...patch };
        const sections = form.data.presentation.sections;
        form.setData('presentation', { ...form.data.presentation, sections: sections.some(item => item.entryId === id)
            ? sections.map(item => item.entryId === id ? section : item)
            : [...sections, section] });
    }
    function selectedPresentation() {
        return { ...form.data.presentation, sections: form.data.presentation.sections.filter(section => form.data.entries.some(entry => entry.id === section.entryId)).map(section => ({ ...section,
            artifactIds: section.artifactIds.filter(id => form.data.selectedArtifactIds.includes(id)), youtubeIds: section.youtubeIds.filter(id => form.data.selectedYoutubeIds.includes(id)),
        })) };
    }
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
        <main className="resume-editor mx-auto w-full max-w-5xl px-4 py-8 sm:px-8 sm:py-12">
            <Link href="/workspace/resumes" className="inline-flex min-h-11 items-center underline underline-offset-4">All resume drafts</Link>
            <h1 className="mt-4 break-words text-3xl font-semibold">{draft.title}</h1>
            <p className="mt-3 font-medium">{language[draft.locale]} · Private draft</p>
            <p className="mt-3 text-muted">Tailor these entries freely. Your profile, other resumes and other language drafts keep their own content.</p>
            <nav className="resume-editor-nav" aria-label="Resume editor sections"><a href="#resume-template">Template</a><a href="#resume-sections">Content sections</a><a href="#draft-files">Supporting media</a><a href="#resume-live-preview">Preview</a></nav>
            {status && <p role="status" className="mt-6">{status}</p>}
            <form className="mt-8 space-y-7" onSubmit={event => {
                event.preventDefault();
                form.transform(data => ({ ...data, presentation: selectedPresentation() }));
                form.patch(path, { onSuccess: page => { const saved = page.props.draft as Draft; const data = { expectedVersion: saved.version, entries: saved.entries, selectedArtifactIds: saved.selectedArtifactIds ?? [], selectedYoutubeIds: saved.selectedYoutubeIds ?? [], presentation: saved.presentation ?? { template: 'formal' as const, sections: [] } }; form.setData(data); form.setDefaults(data); } });
            }}>
                <fieldset disabled={form.processing || trash.processing} className="space-y-7"><legend className="sr-only">Edit draft entries</legend>
                <DraftErrors errors={form.errors} reload={path} />
                <fieldset id="resume-template" data-stage="template" className="resume-stage space-y-4"><legend className="text-xl font-semibold">1. Choose a template</legend>
                    <p className="text-muted">The template changes the layout, not your wording, language or selected files.</p>
                    <div className="grid gap-3 sm:grid-cols-3">{templates.map(template => <label key={template.id} className="flex min-w-0 cursor-pointer items-start gap-3 rounded-md border border-control bg-surface p-4">
                        <input type="radio" name="resume-template" value={template.id} className="mt-1 shrink-0" checked={form.data.presentation.template === template.id} onChange={() => form.setData('presentation', { ...form.data.presentation, template: template.id })} />
                        <span className="min-w-0"><span className="block font-semibold">{template.name}</span><span className="mt-2 block text-sm text-muted">{template.description}</span></span>
                    </label>)}</div>
                    <a href="#resume-live-preview" className="inline-flex min-h-11 items-center underline">View your live preview</a>
                </fieldset>
                <section id="resume-sections" data-stage="content" className="resume-stage" aria-labelledby="resume-sections-title">
                <h2 id="resume-sections-title" className="resume-stage-title">2. Content sections</h2>
                <p className="resume-stage-intro">Each card is one resume section. Give it a heading, write the content, then add related media or change its position.</p>
                {form.data.entries.length === 0 && <p className="text-muted">This draft is empty. Add your own entry, or review saved profile entries below.</p>}
                {form.data.entries.map((entry, index) => <fieldset key={entry.id} data-section-kind={sectionFor(entry.id).kind} className="resume-section-card"><legend>Section {index + 1}{sectionFor(entry.id).heading ? ` · ${sectionFor(entry.id).heading}` : ''}</legend>
                    <div className="mb-4 grid gap-4 sm:grid-cols-2">
                        <label className="block font-medium">Section type<select className={textControl} value={sectionFor(entry.id).kind} onChange={event => updateSection(entry.id, { kind: event.target.value as SectionKind })}>{sectionKinds.map(kind => <option key={kind.id} value={kind.id}>{kind.name}</option>)}</select></label>
                        <label className="block font-medium">Section heading<input className={textControl} maxLength={120} value={sectionFor(entry.id).heading} placeholder="For example: Product designer · Studio North" onChange={event => updateSection(entry.id, { heading: event.target.value })} /></label>
                    </div>
                    <label htmlFor={`draft-${entry.id}`} className="font-medium">Section content</label>
                    <textarea id={`draft-${entry.id}`} required maxLength={2000} rows={5} value={entry.text} className={textControl} onChange={event => form.setData('entries', form.data.entries.map(item => item.id === entry.id ? { ...item, text: event.target.value } : item))} />
                    <details className="mt-3 rounded-md border border-control p-4"><summary className="cursor-pointer font-medium">Related photos, audio, video and PDFs</summary>
                        <p className="mt-3 text-sm text-muted">Choose files for this draft below, then attach them here. An evidence PDF explicitly attached to a section can be downloaded when you include files in the protected share. Uploaded resume PDF choices remain separate.</p>
                        {form.data.selectedArtifactIds.map(id => <label key={id} className="mt-3 flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1" checked={sectionFor(entry.id).artifactIds.includes(id)} onChange={event => updateSection(entry.id, { artifactIds: event.target.checked ? [...sectionFor(entry.id).artifactIds, id] : sectionFor(entry.id).artifactIds.filter(value => value !== id) })} /><span className="min-w-0 break-words">{files.get(id)?.name ?? 'Unavailable selected file'}</span></label>)}
                        {form.data.selectedYoutubeIds.map(id => <label key={id} className="mt-3 flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1" checked={sectionFor(entry.id).youtubeIds.includes(id)} onChange={event => updateSection(entry.id, { youtubeIds: event.target.checked ? [...sectionFor(entry.id).youtubeIds, id] : sectionFor(entry.id).youtubeIds.filter(value => value !== id) })} /><span className="min-w-0 break-words">{youtubeLinks.find(link => link.id === id)?.name ?? 'Selected YouTube video'}</span></label>)}
                        {form.data.selectedArtifactIds.length + form.data.selectedYoutubeIds.length === 0 && <p className="mt-3 text-muted">No media selected yet. Choose from My Files below.</p>}
                    </details>
                    <div className="resume-section-actions flex flex-wrap gap-x-5">
                        <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Move draft entry ${index + 1} up`}>Move up</button>
                        <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={index === form.data.entries.length - 1} onClick={() => move(index, 1)} aria-label={`Move draft entry ${index + 1} down`}>Move down</button>
                        <button type="button" className="min-h-11 underline underline-offset-4" onClick={() => form.setData('entries', form.data.entries.filter(item => item.id !== entry.id))} aria-label={`Remove draft entry ${index + 1}`}>Remove</button>
                    </div>
                </fieldset>)}
                <button type="button" className="min-h-11 underline underline-offset-4 disabled:opacity-40" disabled={form.data.entries.length >= 100} onClick={() => form.setData('entries', [...form.data.entries, { id: crypto.randomUUID(), text: '' }])}>Add draft entry</button>
                <p className="text-sm text-muted">Up to 100 entries, with 2,000 characters per entry. Saving keeps this draft private. Review and confirm publication separately, then create a password-protected share for the recruiter.</p>
                </section>
                <section data-stage="media" className="resume-stage" aria-labelledby="resume-media-title"><h2 id="resume-media-title" className="resume-stage-title">3. Supporting media</h2><p className="resume-stage-intro">Select files and videos for this resume. Attach them to the relevant content card above.</p>
                <section aria-labelledby="draft-files" className="border-t border-control pt-8">
                    <h2 id="draft-files" className="text-xl font-semibold">Files for this draft</h2>
                    <p className="mt-3 text-muted">Choose up to 20 private files and YouTube links in total for this language draft. Nothing is selected automatically. Saving does not publish or share them.</p>
                    <p className="mt-3 text-sm text-muted">{form.data.selectedArtifactIds.length + form.data.selectedYoutubeIds.length} of 20 media items selected ({form.data.selectedArtifactIds.length} files, {form.data.selectedYoutubeIds.length} YouTube links). Only language-neutral files and files matching {language[draft.locale]} are offered.</p>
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
                </section>
                </section>
                <div className="resume-savebar"><button disabled={form.processing || trash.processing} className={primaryButton}>{form.processing ? 'Saving…' : 'Save private draft'}</button><p className="text-sm text-muted">Saves your content, template and media choices. Recruiter access stays separate.</p></div>
                </fieldset>
            </form>
            <section id="resume-live-preview" data-stage="preview" className="resume-stage mt-12 scroll-mt-6 space-y-4" aria-labelledby="resume-preview-title">
                <h2 id="resume-preview-title" className="resume-stage-title">4. Preview your resume</h2>
                <p className="text-muted">{form.isDirty ? 'Unsaved preview. Save before generating a PDF or publishing.' : 'Saved draft preview. Publishing and password sharing are separate steps.'} Media plays in the website; PDFs retain headings and refer readers to the protected website for media.</p>
                <ResumeDocument title={draft.title} locale={draft.locale} entries={form.data.entries} presentation={selectedPresentation()} renderMedia={index => {
                    const section = sectionFor(form.data.entries[index].id);
                    return <>{section.artifactIds.filter(id => form.data.selectedArtifactIds.includes(id)).map(id => {
                        const file = files.get(id);
                        const url = draft.selectedArtifactIds?.includes(id) && file?.state === 'usable' ? `${path}/media/${id}/content` : null;
                        return <div key={id}>{url ? <><a href={url} target="_blank" rel="noopener noreferrer">{file?.name}</a>{file?.detectedMime.startsWith('image/') && <img src={url} alt={file.name} loading="lazy" />}{file?.detectedMime.startsWith('audio/') && <audio src={url} controls preload="none" aria-label={file.name} />}{file?.detectedMime.startsWith('video/') && <video src={url} controls preload="none" aria-label={file.name} />}</> : <p>{file?.name ?? 'Unavailable file'} · Save your selection to preview</p>}</div>;
                    })}{section.youtubeIds.filter(id => form.data.selectedYoutubeIds.includes(id)).map(id => <p key={id}>{draft.selectedYoutubeIds?.includes(id) ? <a href={`${path}/youtube/${id}`} target="_blank" rel="noopener noreferrer">{youtubeLinks.find(link => link.id === id)?.name ?? 'Selected video'}</a> : 'Save your selection to open this video'}</p>)}</>;
                }} />
            </section>
            <section data-stage="pdf" className="resume-stage resume-pdf-group mt-12" aria-labelledby="resume-pdf-title"><h2 id="resume-pdf-title" className="resume-stage-title">5. PDF versions and downloads</h2>
            <GeneratedDraftPdfs key={draft.version} draft={draft} renditions={renditions} unsaved={form.isDirty || trash.processing} />
            <UploadedDraftPdfs draft={draft} saved={uploadedPdf} library={pdfLibrary} unsaved={form.isDirty || trash.processing} />
            <PdfDownloadChoices key={`${draft.version}/${pdfDownloads.version}`} draft={draft} saved={pdfDownloads} unsaved={form.isDirty || trash.processing} />
            </section>
            <section data-stage="publish" className="resume-stage mt-12 space-y-4" aria-labelledby="publication-review"><h2 id="publication-review" className="resume-stage-title">6. Publish a reviewed version</h2>
                <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/resumes/${draft.resumeId}/submissions`}>Record actual submitted material and view history</Link>
                <p className="text-muted">Publication retains one exact saved version and selected material. Later edits stay in the private draft until you publish again.</p>
                {form.isDirty ? <p className="font-medium">Save your draft edits before reviewing publication.</p> : <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/publication`}>Review selected version for publication</Link>}
            </section>
            <section className="resume-stage mt-12" aria-labelledby="source-review">
                <h2 id="source-review" className="text-xl font-semibold">Review profile changes</h2>
                <p className="mt-3 text-muted">Compare saved profile entries with this saved draft, then choose which linked entries to update. Independent draft wording stays protected.</p>
                {form.isDirty ? <p className="mt-4 font-medium">Save your draft before comparing profile changes.</p> : <Link className="mt-4 inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/source`}>Preview profile changes</Link>}
            </section>
            <section className="resume-stage mt-12 space-y-4" aria-labelledby="draft-trash-heading">
                <h2 id="draft-trash-heading" className="text-xl font-semibold">Private draft trash</h2>
                {canTrash ? <>
                    <p className="text-muted">Move this language draft to trash. Recover it within 30 days. Other language drafts and saved library files are not changed.</p>
                    <DraftErrors errors={trash.errors} reload={path} />
                    <form className="space-y-3" onSubmit={event => { event.preventDefault(); trash.patch(`${path}/trash`); }}>
                        <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="h-5 w-5 shrink-0" checked={trash.data.confirmed} disabled={form.processing || form.isDirty || trash.processing} onChange={event => trash.setData('confirmed', event.target.checked)} />I confirm moving this draft to trash.</label>
                        {form.isDirty && <p className="text-sm text-muted">Save your changes before moving to trash.</p>}
                        <button className={primaryButton} disabled={form.processing || form.isDirty || trash.processing || !trash.data.confirmed}>{trash.processing ? 'Moving to trash…' : 'Move draft to trash'}</button>
                    </form>
                </> : <p className="text-muted">Drafts with publication or application references, or unfinished PDF generation, cannot be moved to trash.</p>}
            </section>
        </main>
    </>;
}

ResumeEditor.layout = WorkspaceShell;
