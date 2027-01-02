import { Link } from '@inertiajs/react';
import { useState } from 'react';

type Material = { id: string; name: string; state: string; detectedMime: string };
type Video = { id: string; name: string };
export type MediaChoice = { id: string; kind: 'file' | 'youtube' };

export default function ResumeSupportingMedia({ files, videos, selectedFiles, selectedVideos, associatedFiles, associatedVideos, hasSection, busy, unsaved, previous, next, onAssociate, onRemoveAssociation, onRemove, onMove, open, onOpenChange }: {
    files: Material[]; videos: Video[]; selectedFiles: string[]; selectedVideos: string[]; associatedFiles: string[]; associatedVideos: string[];
    hasSection: boolean; busy: boolean; unsaved: boolean; previous: string | null; next: string | null;
    onAssociate: (choice: MediaChoice) => void; onRemoveAssociation: (choice: MediaChoice) => void;
    onRemove: (choice: MediaChoice) => void; onMove: (index: number, direction: number) => void;
    open: boolean; onOpenChange: (open: boolean) => void;
}) {
    const [value, setValue] = useState('');
    const [message, setMessage] = useState('');
    const choices = [
        ...files.map(file => ({ id: file.id, kind: 'file' as const, label: `${file.name} · ${file.detectedMime}${file.state !== 'usable' ? ' · Unavailable' : ''}`, ready: file.state === 'usable' })),
        ...videos.map(video => ({ id: video.id, kind: 'youtube' as const, label: `${video.name} · YouTube`, ready: true })),
        ...selectedFiles.filter(id => !files.some(file => file.id === id)).map(id => ({ id, kind: 'file' as const, label: 'Unavailable selected file', ready: false })),
        ...selectedVideos.filter(id => !videos.some(video => video.id === id)).map(id => ({ id, kind: 'youtube' as const, label: 'Unavailable selected video', ready: false })),
    ];
    const choice = choices.find(choice => `${choice.kind}:${choice.id}` === value);
    const selected = !!choice && (choice.kind === 'file' ? selectedFiles : selectedVideos).includes(choice.id);
    const associated = !!choice && (choice.kind === 'file' ? associatedFiles : associatedVideos).includes(choice.id);
    const full = selectedFiles.length + selectedVideos.length >= 20;
    const fileIndex = choice?.kind === 'file' ? selectedFiles.indexOf(choice.id) : -1;

    return <details className="operation-panel" open={open} onToggle={event => onOpenChange(event.currentTarget.open)}><summary>Supporting media</summary>
        <div className="operation-controls">
            <div className="field"><label htmlFor="supporting-media">Ready material from My Files</label><select id="supporting-media" aria-describedby="media-status" value={value} disabled={busy} onChange={event => { setValue(event.target.value); setMessage(''); }}><option value="">Choose material</option>{choices.map(choice => <option key={`${choice.kind}:${choice.id}`} value={`${choice.kind}:${choice.id}`}>{choice.label}</option>)}</select></div>
            <div className="section-actions">
                <button id="attach-media" type="button" className="primary-button" disabled={busy || !hasSection || !choice?.ready || associated || (!selected && full)} onClick={() => { if (!choice) return; onAssociate(choice); setMessage('Associated with the selected section. Save your draft to keep this change.'); }}>Associate with selected section</button>
                <button id="remove-media" type="button" className="secondary-button" disabled={busy || !hasSection || !associated} onClick={() => { if (!choice) return; onRemoveAssociation(choice); setMessage('Section association removed. Other sections are unchanged. Save separately.'); }}>Remove section association</button>
            </div>
            {selected && choice && <div className="section-actions">
                {choice.kind === 'file' && <><button type="button" disabled={busy || fileIndex <= 0} onClick={() => onMove(fileIndex, -1)}>Move selected file up</button><button type="button" disabled={busy || fileIndex < 0 || fileIndex === selectedFiles.length - 1} onClick={() => onMove(fileIndex, 1)}>Move selected file down</button></>}
                <button type="button" className="danger-button" disabled={busy} onClick={() => { onRemove(choice); setMessage('Removed from this draft and its section associations. The library file is unchanged. Save separately.'); }}>Remove from this draft</button>
            </div>}
            <p id="media-status" role="status">{message || (!hasSection ? 'Select a section before associating material.' : full && !selected ? '20 media items selected. Remove a draft selection before adding another.' : `${selectedFiles.length + selectedVideos.length} of 20 media items selected. ${associated ? 'This material is associated with the selected section.' : 'Only ready material can be associated.'}`)}</p>
            {(previous || next) && (unsaved ? <p className="helper-text">Save your draft before changing file pages.</p> : <nav aria-label="Library file pages">{previous && <Link href={previous}>Previous files</Link>}{' '}{next && <Link href={next}>Next files</Link>}</nav>)}
        </div>
        <p>Attach supporting files to selected sections. Only private files matching this language, language-neutral files and saved YouTube links are offered. Association changes this draft only; save separately. External players are not loaded automatically.</p>
        <p><Link href="/workspace/media">Open My Files</Link> to upload material or save a YouTube link.</p>
    </details>;
}
