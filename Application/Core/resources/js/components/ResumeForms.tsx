import { Link } from '@inertiajs/react';
import type { Presentation } from './ResumeDocument';

export type Entry = { id: string; text: string };
export type Draft = { resumeId: string; title: string; locale: 'en' | 'de'; version: number; entries: Entry[]; presentation?: Presentation; selectedYoutubeIds?: string[]; selectedArtifactIds?: string[] };
export const language = { en: 'English', de: 'German' };
export const draftPath = (draft: Draft) => `/resumes/${draft.resumeId}/drafts/${draft.locale}`;

export function DraftErrors({ errors, reload, fieldTargets }: { errors: Record<string, string>; reload: string; fieldTargets?: Readonly<Record<string, string>> }) {
    if (Object.keys(errors).length === 0) return null;
    return <div role="alert" className="my-6 space-y-3 text-danger">
        {Object.entries(errors).map(([key, message]) => {
            const target = fieldTargets?.[key];
            if (typeof target !== 'string') return <p key={key}>{message}</p>;
            return <p key={key} id={`${target}-error`}><a href={`#${target}`} className="underline underline-offset-4" onClick={event => {
                const field = document.getElementById(target);
                if (field) {
                    event.preventDefault();
                    field.focus();
                }
            }}>{message}</a></p>;
        })}
        <Link href={reload} className="underline underline-offset-4">Reload saved state</Link>
    </div>;
}

export function EntrySelection({ entries, selected, onChange }: { entries: Entry[]; selected: string[]; onChange: (ids: string[]) => void }) {
    return <fieldset className="space-y-3"><legend className="mb-3 font-semibold">Choose profile entries to copy</legend>
        <p className="text-sm text-muted">Nothing is selected automatically. You can also start with an empty draft.</p>
        {entries.length === 0 && <p className="text-muted">Your profile has no saved entries yet.</p>}
        {entries.map((entry, index) => <label key={entry.id} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-control p-4">
            <input type="checkbox" className="mt-1 h-5 w-5 shrink-0" checked={selected.includes(entry.id)} onChange={event => onChange(event.target.checked ? [...selected, entry.id] : selected.filter(id => id !== entry.id))} />
            <span className="min-w-0 whitespace-pre-wrap break-words"><span className="block text-sm font-medium text-muted">Profile entry {index + 1}</span>{entry.text}</span>
        </label>)}
    </fieldset>;
}

export const primaryButton = 'min-h-11 rounded-md bg-action px-5 py-3 font-semibold text-on-action hover:bg-action-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:opacity-60';
export const textControl = 'mt-2 w-full rounded-md border border-control bg-surface p-3 text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus';
