import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import './ResumeEditor.css';
import ResumeSupportingMedia from '../components/ResumeSupportingMedia';
import ResumePdfOperations from '../components/ResumePdfOperations';
import ResumeProfileComparison from '../components/ResumeProfileComparison';
import { sectionKinds, templates, type ResumeSection, type SectionKind } from '../components/ResumeDocument';
import type { DraftPdf } from '../components/GeneratedDraftPdfs';
import type { PdfDownloads } from '../components/PdfDownloadChoices';
import type { UploadedPdf, PdfLibrary } from '../components/UploadedDraftPdfs';
import type { YoutubeLink } from '../components/YoutubeLibrary';
import { DraftErrors, draftPath, language, type Draft } from '../components/ResumeForms';
import { moveEntry, presentationForSave, validateEntries } from '../lib/resumeEditor';

type PrivateFile = { id: string; name: string; detectedMime: string; state: string };
type Media = { items: PrivateFile[]; selected: PrivateFile[]; previous: string | null; next: string | null };
type EditorNavigation = { sourceVersion: number; drafts: { resumeId: string; title: string; locale: 'en' | 'de' }[] };
type EditorProps = { draft: Draft; editorNavigation?: EditorNavigation; canTrash?: boolean; media: Media; youtubeLinks: YoutubeLink[]; renditions: DraftPdf[]; uploadedPdf: UploadedPdf; pdfLibrary: PdfLibrary; pdfDownloads: PdfDownloads };
type EditorData = ReturnType<typeof dataFor>;
const workingDrafts = new Map<string, { version: number; data: EditorData; selectedId: string | null }>();
const workingPanels = new Map<string, string[]>();
let workingOwner: string | undefined;
const builderSectionKinds = ['summary', 'experience', 'education', 'skills', 'projects', 'languages', 'certificates', 'custom', 'interests'].map(id => {
    const kind = sectionKinds.find(kind => kind.id === id)!;
    const names: Partial<Record<SectionKind, string>> = { summary: 'Professional summary', experience: 'Work experience', skills: 'Technical skills', certificates: 'Certificates' };
    return { ...kind, name: names[kind.id] ?? kind.name };
});

function dataFor(draft: Draft) {
    return { expectedVersion: draft.version, entries: draft.entries, selectedArtifactIds: draft.selectedArtifactIds ?? [], selectedYoutubeIds: draft.selectedYoutubeIds ?? [], presentation: draft.presentation ?? { template: 'formal' as const, sections: [] } };
}

export default function ResumeEditor(props: EditorProps) {
    const owner = usePage<{ workspace?: { accountLabel: string } }>().props.workspace?.accountLabel;
    if (owner !== workingOwner) { workingDrafts.clear(); workingPanels.clear(); workingOwner = owner; }
    return <Editor key={`${props.draft.resumeId}/${props.draft.locale}/${props.draft.version}`} {...props} />;
}

function Editor({ draft, editorNavigation, media, youtubeLinks, renditions, uploadedPdf, pdfLibrary, pdfDownloads }: EditorProps) {
    const { status, errors: serverErrors } = usePage<{ status?: string; errors?: Record<string, string> }>().props;
    const cacheKey = `${draft.resumeId}/${draft.locale}`;
    const cached = workingDrafts.get(cacheKey);
    const [requestError, setRequestError] = useState<string | null>(null);
    const [openPanels, setOpenPanels] = useState<string[]>(workingPanels.get(cacheKey) ?? []);
    function panelOpen(id: string, open: boolean) {
        setOpenPanels(current => {
            if (current.includes(id) === open) return current;
            const next = open ? [...current, id] : current.filter(value => value !== id);
            workingPanels.set(cacheKey, next);
            return next;
        });
    }
    const savedData = dataFor(draft);
    const retainOnError = Object.keys(serverErrors ?? {}).length > 0;
    const form = useForm(cached && (cached.version === draft.version || retainOnError) ? structuredClone(cached.data) : savedData);
    const [selectedId, setSelectedId] = useState<string | null>(cached?.selectedId && form.data.entries.some(entry => entry.id === cached.selectedId) ? cached.selectedId : form.data.entries[0]?.id ?? null);
    const [activePanel, setActivePanel] = useState('sections-panel');
    const [theme, setTheme] = useState<'light' | 'dark'>(() => document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light');
    const headingInput = useRef<HTMLInputElement>(null);
    const contentInput = useRef<HTMLTextAreaElement>(null);
    const focusNew = useRef(false);
    const path = draftPath(draft);
    const create = useForm({ title: '', startingContent: 'copy' });
    const files = new Map([...media.selected, ...media.items].map(file => [file.id, file]));
    const selectedIndex = form.data.entries.findIndex(entry => entry.id === selectedId);
    const selectedEntry = form.data.entries[selectedIndex];
    const errors = form.errors as Record<string, string>;
    const choices = editorNavigation?.drafts ?? [{ resumeId: draft.resumeId, title: draft.title, locale: draft.locale }];
    const busy = form.processing || create.processing;

    useEffect(() => {
        form.setDefaults(savedData);
        if (serverErrors && Object.keys(serverErrors).length) form.setError(serverErrors as typeof form.errors);
    }, []);
    useEffect(() => { workingDrafts.set(cacheKey, { version: form.data.expectedVersion, data: structuredClone(form.data), selectedId }); }, [cacheKey, form.data, selectedId]);
    useEffect(() => {
        if (focusNew.current) { headingInput.current?.focus(); focusNew.current = false; }
    }, [selectedId]);
    useEffect(() => {
        const unload = (event: BeforeUnloadEvent) => { if (form.isDirty) event.preventDefault(); };
        window.addEventListener('beforeunload', unload);
        const clearRequestError = router.on('start', () => setRequestError(null));
        const showRequestError = router.on('httpException', event => {
            if (event.detail.response.status !== 429) return;
            event.preventDefault();
            const retryAfter = Number(event.detail.response.headers['retry-after']);
            const wait = Number.isFinite(retryAfter) && retryAfter > 0 ? `Wait ${Math.ceil(retryAfter)} seconds` : 'Wait a moment';
            setRequestError(`Too many requests. ${wait}, then deliberately retry. This action was not accepted. Your draft edits are kept; nothing is retried automatically.`);
            requestAnimationFrame(() => document.getElementById('request-error')?.focus());
        });
        const stop = router.on('before', event => {
            if (event.detail.visit.method === 'get' && form.isDirty && !/^\/resumes\/[^/]+\/drafts\/(en|de)$/.test(event.detail.visit.url.pathname)) {
                if (!window.confirm('Leave this editor? Your changes have not been saved.')) event.preventDefault();
            }
        });
        return () => { window.removeEventListener('beforeunload', unload); stop(); clearRequestError(); showRequestError(); };
    }, [form.isDirty]);

    function sectionFor(id: string): ResumeSection {
        return form.data.presentation.sections.find(section => section.entryId === id) ?? { entryId: id, heading: '', kind: 'custom', artifactIds: [], youtubeIds: [] };
    }
    function updateSection(id: string, patch: Partial<ResumeSection>) {
        const section = { ...sectionFor(id), ...patch };
        const sections = form.data.presentation.sections;
        form.setData('presentation', { ...form.data.presentation, sections: sections.some(item => item.entryId === id) ? sections.map(item => item.entryId === id ? section : item) : [...sections, section] });
    }
    function selectedPresentation() { return presentationForSave(form.data.entries, form.data.presentation, form.data.selectedArtifactIds, form.data.selectedYoutubeIds); }
    function activatePanel(id: string) {
        setActivePanel(id);
        if (matchMedia('(max-width: 760px)').matches) requestAnimationFrame(() => {
            document.querySelector<HTMLElement>(`#${id} h2`)?.focus();
        });
    }
    function moveFile(index: number, direction: number) { const ids = [...form.data.selectedArtifactIds]; [ids[index], ids[index + direction]] = [ids[index + direction], ids[index]]; form.setData('selectedArtifactIds', ids); }
    function addSection() {
        const id = crypto.randomUUID();
        form.setData({ ...form.data, entries: [...form.data.entries, { id, text: '' }], presentation: { ...form.data.presentation, sections: [...form.data.presentation.sections, { entryId: id, heading: 'New section', kind: 'custom', artifactIds: [], youtubeIds: [] }] } });
        focusNew.current = true; setSelectedId(id); setActivePanel('editor-panel');
    }
    function removeSection() {
        if (!selectedEntry || !window.confirm(`Remove "${sectionFor(selectedEntry.id).heading || 'this section'}" from this draft? This change is saved only when you save the draft.`)) return;
        const entries = form.data.entries.filter(entry => entry.id !== selectedEntry.id);
        form.setData({ ...form.data, entries, presentation: { ...form.data.presentation, sections: form.data.presentation.sections.filter(section => section.entryId !== selectedEntry.id) } });
        setSelectedId(entries[Math.min(selectedIndex, entries.length - 1)]?.id ?? null);
        if (!entries.length) setActivePanel('sections-panel');
    }
    function save(event: FormEvent) {
        event.preventDefault(); form.clearErrors();
        const invalid = validateEntries(form.data.entries);
        if (invalid) {
            form.setError({ [`entries.${invalid.index}.text`]: invalid.message } as typeof form.errors);
            setSelectedId(form.data.entries[invalid.index].id); setActivePanel('editor-panel');
            requestAnimationFrame(() => contentInput.current?.focus()); return;
        }
        form.transform(data => ({ ...data, presentation: selectedPresentation() }));
        form.patch(path, { preserveScroll: true, onSuccess: page => {
            const saved = page.props.draft as Draft; const data = dataFor(saved);
            workingDrafts.set(cacheKey, { version: saved.version, data: structuredClone(data), selectedId });
            form.setData(data); form.setDefaults(data);
        }, onError: messages => {
            const key = Object.keys(messages).find(key => /^entries\.\d+\./.test(key));
            if (key) { setSelectedId(form.data.entries[Number(key.split('.')[1])]?.id ?? null); setActivePanel('editor-panel'); }
        } });
    }
    function toggleTheme() {
        const value = theme === 'light' ? 'dark' : 'light'; setTheme(value);
        document.documentElement.dataset.theme = value; document.documentElement.style.colorScheme = value;
        try { localStorage.setItem('resumefolio-core-theme', value); } catch { /* The current page still supports appearance changes. */ }
        window.dispatchEvent(new Event('appearancechange'));
    }

    return <div className="resume-builder" data-theme={theme}>
        <Head title={`${draft.title} — ${language[draft.locale]} draft`} />
        <a className="skip-link" href="#main-content">Skip to main content</a>
        <header className="app-header">
            <div className="brand"><Link className="brand-name" href="/workspace/resumes">Resumefolio</Link><span className="brand-context">Resume Builder</span></div>
            <div className="toolbar">
                <a href="#publication-actions">Review publication and sharing</a>
                <button type="button" id="theme-toggle" aria-pressed={theme === 'dark'} onClick={toggleTheme}>{theme === 'light' ? 'Dark mode' : 'Light mode'}</button>
                <span id="save-status" role="status" aria-live="polite" data-state={Object.keys(form.errors).length ? 'error' : form.isDirty ? 'dirty' : 'saved'}>{busy ? 'Saving…' : Object.keys(form.errors).length ? 'Changes were not saved' : form.isDirty ? 'Unsaved changes' : `Saved revision ${draft.version} · ${draft.locale.toUpperCase()}`}</span>
                <button type="submit" form="resume-draft-form" className="primary-button" id="save-draft" aria-describedby="save-status" disabled={busy || !form.isDirty}>{form.processing ? 'Saving…' : 'Save private draft'}</button>
            </div>
        </header>
        <main id="main-content" className="workspace">
            <aside className="prototype-notice" aria-label="Draft privacy"><strong>Private draft</strong><p>Your edits stay in this draft. Saving does not publish or share your content. Other resumes and language drafts keep their own wording.</p></aside>
            <section className="document-header" aria-labelledby="resume-title">
                <div><p className="eyebrow">Private draft</p><h1 id="resume-title">{draft.title}</h1><p id="resume-context">{language[draft.locale]} · Saved revision {draft.version}</p></div>
                <div className="template-control resume-picker">
                    <label htmlFor="resume-choice">Resume draft</label>
                    <select id="resume-choice" value={`${draft.resumeId}:${draft.locale}`} disabled={busy} onChange={event => { const [id, locale] = event.target.value.split(':'); router.visit(`/resumes/${id}/drafts/${locale}`); }}>{choices.map(choice => <option key={`${choice.resumeId}:${choice.locale}`} value={`${choice.resumeId}:${choice.locale}`}>{choice.title} · {choice.locale.toUpperCase()}</option>)}</select>
                    <details className="create-resume-disclosure"><summary>Create an independent resume</summary>
                        <form id="create-resume" onSubmit={event => { event.preventDefault(); create.transform(data => ({ title: data.title, locale: draft.locale, expectedSourceVersion: editorNavigation?.sourceVersion ?? 0, selectedEntryIds: [], ...(data.startingContent === 'copy' ? { copyFrom: { resumeId: draft.resumeId, locale: draft.locale, expectedVersion: draft.version } } : {}) })); create.post('/resumes'); }}>
                            <label htmlFor="new-resume-title">New independent resume title</label><input id="new-resume-title" maxLength={100} required value={create.data.title} disabled={busy || !editorNavigation} onChange={event => create.setData('title', event.target.value)} />
                            <label htmlFor="new-resume-source">Starting content</label><select id="new-resume-source" value={create.data.startingContent} onChange={event => create.setData('startingContent', event.target.value)}><option value="copy">Copy current saved sections</option><option value="empty">Start with no sections</option></select>
                            <DraftErrors errors={create.errors} reload={path} /><button type="submit" disabled={busy || !editorNavigation}>Create independent draft</button>
                        </form>
                    </details>
                </div>
                <div className="template-control language-control"><label htmlFor="draft-language">Resume language</label><select id="draft-language" value={draft.locale} disabled={busy} onChange={event => router.visit(`/resumes/${draft.resumeId}/drafts/${event.target.value}`)}>{(['en', 'de'] as const).map(locale => <option key={locale} value={locale} disabled={!choices.some(choice => choice.resumeId === draft.resumeId && choice.locale === locale)}>{locale === 'de' ? 'Deutsch' : 'English'}</option>)}</select><p className="helper-text">Separate drafts; switching keeps edits until reload.</p>
                </div>
                <div className="template-control"><label htmlFor="template-select">Resume template</label><select id="template-select" value={form.data.presentation.template} disabled={busy} onChange={event => form.setData('presentation', { ...form.data.presentation, template: event.target.value as typeof form.data.presentation.template })}>{templates.map(template => <option key={template.id} value={template.id}>{template.name}</option>)}</select></div>
            </section>
            {status && <p role="status">{status}</p>}
            {requestError && <p id="request-error" className="error-message" role="alert" tabIndex={-1}>{requestError}</p>}
            <DraftErrors errors={form.errors} reload={path} />
            <nav className="workspace-navigation" aria-label="Resume workspace panels">{[['sections-panel', 'Sections'], ['editor-panel', 'Editor'], ['preview-panel', 'Preview']].map(([id, label]) => <button key={id} type="button" aria-controls={id} aria-pressed={activePanel === id} onClick={() => activatePanel(id)}>{label}</button>)}</nav>
            <form id="resume-draft-form" className="builder-layout" data-active-panel={activePanel} onSubmit={save} noValidate aria-label="Edit draft entries">
                <section id="sections-panel" className={`panel sections-panel ${activePanel === 'sections-panel' ? 'is-mobile-active' : ''}`} aria-labelledby="sections-heading">
                    <div className="panel-heading"><h2 id="sections-heading" tabIndex={-1}>Resume sections</h2><span id="section-count">{form.data.entries.length} sections</span></div><p className="helper-text">Select a section to edit its content.</p>
                    <ol id="section-list" className="section-list">{form.data.entries.length === 0 && <li>No sections yet.</li>}{form.data.entries.map((entry, index) => <li key={entry.id}><button type="button" aria-pressed={entry.id === selectedId} disabled={busy} onClick={() => { setSelectedId(entry.id); setActivePanel('editor-panel'); }}>{index + 1}. {sectionFor(entry.id).heading || builderSectionKinds.find(kind => kind.id === sectionFor(entry.id).kind)?.name || 'Custom section'}</button></li>)}</ol>
                    <button type="button" id="add-section" className="secondary-button" disabled={busy || form.data.entries.length >= 100} onClick={addSection}>+ Add section</button>
                </section>
                <section id="editor-panel" className={`panel editor-panel ${activePanel === 'editor-panel' ? 'is-mobile-active' : ''}`} aria-labelledby="editor-heading">
                    <h2 id="editor-heading" tabIndex={-1}>Edit section</h2>
                    {!selectedEntry ? <p id="editor-empty">Select or add a section to begin.</p> : <div id="editor-fields">
                        <div className="field"><label htmlFor="section-kind">Section type</label><select id="section-kind" value={sectionFor(selectedEntry.id).kind} disabled={busy} onChange={event => updateSection(selectedEntry.id, { kind: event.target.value as SectionKind })}>{builderSectionKinds.filter(kind => kind.id !== 'interests' || sectionFor(selectedEntry.id).kind === 'interests').map(kind => <option key={kind.id} value={kind.id}>{kind.name}</option>)}</select></div>
                        <div className="field"><label htmlFor="section-heading">Heading</label><input ref={headingInput} id="section-heading" maxLength={120} autoComplete="off" value={sectionFor(selectedEntry.id).heading} disabled={busy} onChange={event => updateSection(selectedEntry.id, { heading: event.target.value })} /></div>
                        <div className="field"><label htmlFor="section-content">Content</label>{errors[`entries.${selectedIndex}.text`] && <p className="error-message" role="alert" id="section-content-error">{errors[`entries.${selectedIndex}.text`]}</p>}<textarea ref={contentInput} id="section-content" rows={10} maxLength={2000} required disabled={busy} aria-invalid={!!errors[`entries.${selectedIndex}.text`]} aria-describedby={`content-count${errors[`entries.${selectedIndex}.text`] ? ' section-content-error' : ''}`} value={selectedEntry.text} onChange={event => { form.clearErrors(); form.setData('entries', form.data.entries.map(entry => entry.id === selectedEntry.id ? { ...entry, text: event.target.value } : entry)); }} /><p id="content-count" className="helper-text">{[...selectedEntry.text].length} / 2000 characters</p></div>
                        <div className="section-actions"><button type="button" id="move-up" disabled={busy || selectedIndex <= 0} onClick={() => form.setData('entries', moveEntry(form.data.entries, selectedIndex, -1))}>Move up</button><button type="button" id="move-down" disabled={busy || selectedIndex === form.data.entries.length - 1} onClick={() => form.setData('entries', moveEntry(form.data.entries, selectedIndex, 1))}>Move down</button><button type="button" id="remove-section" className="danger-button" disabled={busy} onClick={removeSection}>Remove section</button></div>
                    </div>}
                </section>
                <section id="preview-panel" className={`panel preview-panel ${activePanel === 'preview-panel' ? 'is-mobile-active' : ''}`} aria-labelledby="preview-heading"><h2 id="preview-heading" tabIndex={-1}>Live preview</h2><p id="preview-status" className="helper-text">{form.isDirty ? 'Unsaved draft preview' : 'Saved draft preview'}</p>
                    <article id="resume-preview" lang={draft.locale} className="resume-paper" data-template={form.data.presentation.template === 'sidebar' ? 'two-column' : form.data.presentation.template} aria-label="Resume document preview"><header><h3>{draft.title}</h3></header>{form.data.entries.length === 0 && <p>Add a section to begin.</p>}{form.data.entries.map((entry, index) => <section key={entry.id}><h3>{sectionFor(entry.id).heading || builderSectionKinds.find(kind => kind.id === sectionFor(entry.id).kind)?.name}</h3><p>{entry.text}</p>{(() => { const section = sectionFor(entry.id); return <>{section.artifactIds.filter(id => form.data.selectedArtifactIds.includes(id)).map(id => {
                        const file = files.get(id);
                        const url = draft.selectedArtifactIds?.includes(id) && file?.state === 'usable' ? `${path}/media/${id}/content` : null;
                        return <div key={id}>{url ? <><a href={url} target="_blank" rel="noopener noreferrer">{file?.name}</a>{file?.detectedMime.startsWith('image/') && <img src={url} alt={file.name} loading="lazy" />}{file?.detectedMime.startsWith('audio/') && <audio src={url} controls preload="none" aria-label={file.name} />}{file?.detectedMime.startsWith('video/') && <video src={url} controls preload="none" aria-label={file.name} />}</> : <p>{file?.name ?? 'Unavailable file'} · Save your selection to preview</p>}</div>;
                    })}{section.youtubeIds.filter(id => form.data.selectedYoutubeIds.includes(id)).map(id => <p key={id}>{draft.selectedYoutubeIds?.includes(id) ? <a href={`${path}/youtube/${id}`} target="_blank" rel="noopener noreferrer">{youtubeLinks.find(link => link.id === id)?.name ?? 'Selected video'}</a> : 'Save your selection to open this video'}</p>)}</>; })()}</section>)}</article>
                </section>
            </form>
            <section className="secondary-operations" aria-labelledby="operations-heading"><h2 id="operations-heading">Additional actions</h2>
                <ResumeSupportingMedia open={openPanels.includes('media')} onOpenChange={open => panelOpen('media', open)} files={[...files.values()]} videos={youtubeLinks} selectedFiles={form.data.selectedArtifactIds} selectedVideos={form.data.selectedYoutubeIds} associatedFiles={selectedEntry ? sectionFor(selectedEntry.id).artifactIds : []} associatedVideos={selectedEntry ? sectionFor(selectedEntry.id).youtubeIds : []} hasSection={!!selectedEntry} busy={busy} unsaved={form.isDirty} previous={media.previous} next={media.next} onMove={moveFile}
                    onAssociate={choice => {
                        if (!selectedEntry) return;
                        const field = choice.kind === 'file' ? 'selectedArtifactIds' : 'selectedYoutubeIds';
                        const sectionField = choice.kind === 'file' ? 'artifactIds' : 'youtubeIds';
                        const section = sectionFor(selectedEntry.id);
                        const updated = { ...section, [sectionField]: [...section[sectionField].filter(id => id !== choice.id), choice.id] };
                        form.setData({ ...form.data, [field]: form.data[field].includes(choice.id) ? form.data[field] : [...form.data[field], choice.id], presentation: { ...form.data.presentation, sections: [...form.data.presentation.sections.filter(item => item.entryId !== selectedEntry.id), updated] } });
                    }}
                    onRemoveAssociation={choice => { if (selectedEntry) { const field = choice.kind === 'file' ? 'artifactIds' : 'youtubeIds'; updateSection(selectedEntry.id, { [field]: sectionFor(selectedEntry.id)[field].filter(id => id !== choice.id) }); } }}
                    onRemove={choice => {
                        const field = choice.kind === 'file' ? 'selectedArtifactIds' : 'selectedYoutubeIds';
                        const sectionField = choice.kind === 'file' ? 'artifactIds' : 'youtubeIds';
                        form.setData({ ...form.data, [field]: form.data[field].filter(id => id !== choice.id), presentation: { ...form.data.presentation, sections: form.data.presentation.sections.map(section => ({ ...section, [sectionField]: section[sectionField].filter(id => id !== choice.id) })) } });
                    }} />
                <ResumePdfOperations open={openPanels.includes('pdf')} onOpenChange={open => panelOpen('pdf', open)} key={`${draft.version}/${pdfDownloads.version}`} draft={draft} renditions={renditions} uploaded={uploadedPdf} library={pdfLibrary} downloads={pdfDownloads} unsaved={form.isDirty} />
                <details id="publication-actions" className="operation-panel" open={openPanels.includes('publication')} onToggle={event => panelOpen('publication', event.currentTarget.open)}><summary>Review publication</summary><div className="operation-content">                <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/resumes/${draft.resumeId}/submissions`}>Record actual submitted material and view history</Link>
                <p className="text-muted">Publication retains one exact saved version and selected material. Later edits stay in the private draft until you publish again.</p>
                {form.isDirty ? <p className="font-medium">Save your draft edits before reviewing publication.</p> : <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`${path}/publication`}>Review selected version for publication</Link>}
            </div></details>
                <ResumeProfileComparison open={openPanels.includes('profile')} onOpenChange={open => panelOpen('profile', open)} path={path} version={draft.version} entries={form.data.entries} selectedId={selectedId} busy={busy} onApply={change => {
                    const entries = change.sourceText === null ? form.data.entries.filter(entry => entry.id !== change.id)
                        : form.data.entries.some(entry => entry.id === change.id) ? form.data.entries.map(entry => entry.id === change.id ? { ...entry, text: change.sourceText! } : entry)
                        : [...form.data.entries, { id: change.id, text: change.sourceText }];
                    const presentation = { ...form.data.presentation, sections: form.data.presentation.sections.filter(section => entries.some(entry => entry.id === section.entryId)) };
                    form.setData({ ...form.data, entries, presentation });
                    setSelectedId(change.sourceText === null ? entries[0]?.id ?? null : change.id);
                }} />
            </section>
        </main>
        <footer className="app-footer"><Link href="/workspace/resumes">All resume drafts</Link> · Private workspace</footer>
    </div>;
}
