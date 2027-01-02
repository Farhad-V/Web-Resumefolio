import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { Entry } from './ResumeForms';

type Change = { id: string; draftText: string | null; sourceText: string | null; protectedOverride: boolean };
type Comparison = { draft: { version: number }; sourceVersion: number; changes: Change[] };

export default function ResumeProfileComparison({ path, version, entries, selectedId, busy, onApply, open, onOpenChange }: {
    path: string; version: number; entries: Entry[]; selectedId: string | null; busy: boolean;
    onApply: (change: Change) => void;
    open: boolean; onOpenChange: (open: boolean) => void;
}) {
    const assetVersion = usePage().version;
    const [comparison, setComparison] = useState<Comparison | null>(null);
    const [loading, setLoading] = useState(false);
    const [status, setStatus] = useState('Open this panel to compare current profile wording.');
    const request = useRef<AbortController | null>(null);
    useEffect(() => () => request.current?.abort(), []);
    const change = comparison?.changes.find(change => change.id === selectedId)
        ?? (!selectedId ? comparison?.changes.find(change => change.sourceText !== change.draftText) : undefined);
    const current = entries.find(entry => entry.id === (change?.id ?? selectedId))?.text ?? null;
    const stale = comparison !== null && comparison.draft.version !== version;
    const protectedText = change?.protectedOverride || current !== change?.draftText;
    const applicable = !!change && !protectedText && !stale && current !== change.sourceText;

    async function refresh() {
        request.current?.abort();
        const controller = new AbortController(); request.current = controller;
        setComparison(null); setLoading(true); setStatus('Loading current profile comparison…');
        try {
            const response = await fetch(`${path}/source`, {
                credentials: 'same-origin', signal: controller.signal,
                headers: { 'X-Inertia': 'true', 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html, application/xhtml+xml', ...(assetVersion ? { 'X-Inertia-Version': assetVersion } : {}) },
            });
            if (!response.ok || response.headers.get('X-Inertia') !== 'true') throw new Error('unavailable');
            const page = await response.json();
            if (!Array.isArray(page.props?.changes) || typeof page.props?.sourceVersion !== 'number' || typeof page.props?.draft?.version !== 'number') throw new Error('invalid');
            if (controller.signal.aborted) return;
            setComparison(page.props); setStatus('Comparison refreshed. Applying changes edits this draft only; save separately.');
        } catch {
            if (!controller.signal.aborted) setStatus('Comparison could not be loaded. Refresh and try again, or reopen your signed-in draft.');
        } finally { if (!controller.signal.aborted) setLoading(false); }
    }

    return <details className="operation-panel" open={open} onToggle={event => {
        onOpenChange(event.currentTarget.open);
        if (event.currentTarget.open && !comparison && !loading) void refresh();
    }}>
        <summary>Review profile changes</summary>
        <p>Compare profile wording for the selected section and language. Applying it edits this draft only. It does not save or publish it.</p>
        <div className="source-review">
            <div className="source-review-columns">
                <section aria-labelledby="source-current-heading"><h3 id="source-current-heading">Current draft wording</h3><p id="source-current">{current ?? 'Not in this draft'}</p></section>
                <section aria-labelledby="source-proposed-heading"><h3 id="source-proposed-heading">Proposed profile wording</h3><p id="source-revision" className="helper-text">{comparison ? `Profile revision ${comparison.sourceVersion}` : 'Not loaded'}</p><p id="source-proposed">{change ? change.sourceText ?? 'Removed from profile' : comparison ? 'No profile change for this section.' : 'Profile wording has not been loaded.'}</p></section>
            </div>
            <p id="source-review-status" className="helper-text" role="status" tabIndex={-1}>{stale ? 'The saved draft changed. Reload your draft before applying profile changes.' : change && protectedText ? 'Independent draft wording is protected. Edit it directly in the editor.' : status}</p>
            <div className="section-actions">
                <button id="apply-source-update" type="button" className="secondary-button" aria-describedby="source-review-status" disabled={busy || loading || !applicable} onClick={() => {
                    if (!change || !applicable) return;
                    onApply(change); setStatus('Profile wording applied to this draft. Save your draft to keep this change.');
                }}>Apply to this draft</button>
                <button id="refresh-source-review" type="button" disabled={busy || loading} onClick={() => void refresh()}>Refresh comparison</button>
            </div>
        </div>
    </details>;
}
