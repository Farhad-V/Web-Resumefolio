import { Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { primaryButton, textControl } from './ResumeForms';

export type YoutubeLink = { id: string; name: string; locale: 'en' | 'de' | null; version: number; state: string; url: string; embedUrl: string };

async function send(csrfToken: string, path: string, body: object) {
    const response = await fetch(path, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }, body: JSON.stringify(body) });
    if (response.redirected || !response.headers.get('Content-Type')?.includes('application/json')) throw new Error('Reload My Files and sign in again before trying to save.');
    const result = await response.json();
    if (!response.ok) throw new Error(result.message || 'The result could not be confirmed. Reload My Files.');
}

function SavedLink({ link, csrfToken }: { link: YoutubeLink; csrfToken: string }) {
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    async function remove() {
        setBusy(true); setError('');
        try { await send(csrfToken, `/media/youtube/${link.id}/retirement`, { expectedVersion: link.version }); router.reload({ only: ['youtubeLinks'] }); }
        catch (failure) { setError(failure instanceof Error ? failure.message : 'Reload My Files to check removal.'); }
        finally { setBusy(false); }
    }
    return <li className="space-y-2 py-5">
        <h3 className="break-words font-medium">{link.name}</h3>
        <p className="text-sm text-muted">YouTube · {link.locale === 'en' ? 'English' : link.locale === 'de' ? 'German' : 'Language not specified'} · Saved privately · External availability not checked</p>
        <div className="flex flex-wrap gap-x-6"><Link href={`/media/youtube/${link.id}`} className="inline-flex min-h-11 items-center underline underline-offset-4" aria-label={`Preview ${link.name}`}>Preview video</Link><button type="button" className="min-h-11 underline underline-offset-4" onClick={() => setConfirm(true)} aria-label={`Remove link ${link.name}`}>Remove link</button></div>
        {confirm && <div className="space-y-2"><p className="text-sm text-muted">Remove this saved link? Selected draft links are retained. The video on YouTube is unaffected. Removed links cannot be saved again.</p><div className="flex gap-6"><button type="button" disabled={busy} onClick={() => void remove()} className="min-h-11 text-danger underline underline-offset-4 disabled:opacity-60">{busy ? 'Removing…' : 'Confirm link removal'}</button><button type="button" disabled={busy} onClick={() => setConfirm(false)} className="min-h-11 underline underline-offset-4">Cancel</button></div></div>}
        {error && <p role="alert" className="text-danger">{error}</p>}
    </li>;
}

export default function YoutubeLibrary({ links, csrfToken }: { links: YoutubeLink[]; csrfToken: string }) {
    const [url, setUrl] = useState('');
    const [name, setName] = useState('');
    const [locale, setLocale] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [saved, setSaved] = useState(false);
    async function submit(event: FormEvent) {
        event.preventDefault(); setBusy(true); setError(''); setSaved(false);
        try { await send(csrfToken, '/media/youtube', { url, name, locale: locale || null }); setUrl(''); setName(''); setSaved(true); router.reload({ only: ['youtubeLinks'] }); }
        catch (failure) { setError(failure instanceof Error ? failure.message : 'Reload My Files to check the saved result.'); }
        finally { setBusy(false); }
    }
    return <section aria-labelledby="youtube-library" className="mt-12 border-t border-control pt-8">
        <h2 id="youtube-library" tabIndex={-1} className="text-xl font-semibold">YouTube links</h2>
        <p className="mt-3 text-muted">Save an external video privately, then choose it separately in a resume draft. Saving does not load YouTube or publish your selection. You can save up to 100 different videos.</p>
        <form className="mt-6 space-y-4" onSubmit={event => void submit(event)}><fieldset disabled={busy} className="space-y-4"><legend className="sr-only">Save a YouTube link</legend>
            <label className="block font-medium">YouTube video URL<input required type="url" maxLength={2048} value={url} onChange={event => setUrl(event.target.value)} className={textControl} placeholder="https://www.youtube.com/watch?v=…" /></label>
            <p className="text-sm text-muted">Use an HTTPS watch, youtu.be share, Shorts or embed link. Playlists are unsupported. Start times and sharing parameters are discarded.</p>
            <label className="block font-medium">Video label<input required maxLength={120} value={name} onChange={event => setName(event.target.value)} className={textControl} /></label>
            <label className="block font-medium">Video language<select value={locale} onChange={event => setLocale(event.target.value)} className={textControl}><option value="">Not specified</option><option value="en">English</option><option value="de">German</option></select></label>
            <button disabled={busy} className={primaryButton}>{busy ? 'Saving link…' : 'Save private YouTube link'}</button>
        </fieldset></form>
        {error && <p role="alert" className="mt-4 text-danger">{error}</p>}
        {saved && <p role="status" className="mt-4">Your YouTube link was saved privately. It has not been added to a resume.</p>}
        {links.length === 0 ? <p className="mt-6 text-muted">No saved YouTube links.</p> : <ul className="mt-6 divide-y divide-control">{links.map(link => <SavedLink key={link.id} link={link} csrfToken={csrfToken} />)}</ul>}
    </section>;
}
