import { Head, Link, useForm, usePage } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton } from '../components/ResumeForms';

type Share = { id: string; generation: number; state: string; url: string; includeFiles: boolean; includeYoutube: boolean };
const input = 'mt-2 w-full rounded-md border border-control p-3';

function ShareControls({ share, path }: { share: Share; path: string }) {
    const form = useForm({ action: 'password', expectedGeneration: share.generation, password: '', password_confirmation: '' });
    const disable = useForm({ action: 'disable', expectedGeneration: share.generation });
    return <section className="space-y-5 border-t border-control pt-6" aria-label="Active sharing link">
        <label className="block">Sharing link<input readOnly value={typeof window === 'undefined' ? share.url : new URL(share.url, window.location.origin).href} className={input} onFocus={event => event.target.select()} /></label>
        <p className="text-sm text-muted">Text{share.includeFiles ? ', selected files and enabled PDFs' : ''}{share.includeYoutube ? ', and selected YouTube videos' : ''}. Treat this link as private. Send its password separately. It stays tied to this retained publication.</p>
        <DraftErrors errors={{ ...form.errors, ...disable.errors }} reload={`${path}/sharing`} />
        <form className="space-y-4" onSubmit={event => { event.preventDefault(); form.patch(`${path}/shares/${share.id}`, { onSuccess: () => form.reset('password', 'password_confirmation') }); }}>
            <label className="block">New sharing password<input className={input} type="password" autoComplete="new-password" minLength={15} maxLength={128} required value={form.data.password} onChange={event => form.setData('password', event.target.value)} /></label>
            <label className="block">Confirm new password<input className={input} type="password" autoComplete="new-password" required value={form.data.password_confirmation} onChange={event => form.setData('password_confirmation', event.target.value)} /></label>
            <button className={primaryButton} disabled={form.processing || disable.processing}>Change password and revoke viewer sessions</button>
        </form>
        <form onSubmit={event => { event.preventDefault(); disable.patch(`${path}/shares/${share.id}`); }}><button className={primaryButton} disabled={disable.processing || form.processing}>Disable link and revoke viewer sessions</button></form>
    </section>;
}

export default function PublicationSharing({ sharing }: { sharing: { resumeId: string; publicationId: string; revision: number; locale: string; withdrawn: boolean; shares: Share[] } }) {
    const path = `/resumes/${sharing.resumeId}/publications/${sharing.publicationId}`;
    const form = useForm({ operationId: crypto.randomUUID(), password: '', password_confirmation: '', includeFiles: false, includeYoutube: false });
    const { status, errors } = usePage<{ status?: string; errors: Record<string, string> }>().props;
    if (sharing.withdrawn) return <><Head title="Publication withdrawn" /><main className="mx-auto w-full max-w-3xl space-y-7 px-6 py-10 sm:px-8">
        <Link className="inline-flex min-h-11 items-center underline" href={path}>Back to retained publication</Link><h1 className="text-3xl font-semibold">Publication {sharing.revision} is withdrawn</h1>
        <p>Its links cannot admit viewers, including previously admitted viewer sessions. Your private files and actual-submission history remain preserved. Publish a new reviewed version to share again.</p>
    </main></>;
    return <><Head title="Publication sharing" /><main className="mx-auto w-full max-w-3xl space-y-7 px-6 py-10 sm:px-8">
        <Link className="inline-flex min-h-11 items-center underline" href={path}>Back to retained publication</Link>
        <h1 className="text-3xl font-semibold">Share publication {sharing.revision}</h1><p className="text-muted">{sharing.locale === 'de' ? 'German' : 'English'} · Share this retained version’s text and confirmed contact details. Choose separately whether to include its files, enabled PDFs or selected YouTube videos. Later drafts or publications do not change this link.</p>
        {status && <p role="status">{status}</p>}<DraftErrors errors={{ ...errors, ...form.errors }} reload={`${path}/sharing`} />
        <form className="space-y-4" onSubmit={event => { event.preventDefault(); form.post(`${path}/shares`, { onSuccess: () => { form.reset('password', 'password_confirmation'); form.setData('operationId', crypto.randomUUID()); } }); }}>
            <p>Choose a unique sharing passphrase of 15–128 characters. Viewers need the link and this password, without an account.</p>
            <label className="block">Sharing password<input className={input} type="password" autoComplete="new-password" required minLength={15} maxLength={128} value={form.data.password} onChange={event => form.setData('password', event.target.value)} /></label>
            <label className="block">Confirm password<input className={input} type="password" autoComplete="new-password" required value={form.data.password_confirmation} onChange={event => form.setData('password_confirmation', event.target.value)} /></label>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1" checked={form.data.includeFiles} onChange={event => form.setData('includeFiles', event.target.checked)} /><span>Include this publication’s selected files and enabled PDFs. Viewers can retain copies they receive.</span></label>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1" checked={form.data.includeYoutube} onChange={event => form.setData('includeYoutube', event.target.checked)} /><span>Include this publication’s selected YouTube videos. Viewers choose whether to connect to YouTube; its public video URLs cannot be recalled.</span></label>
            <button className={primaryButton} disabled={form.processing}>{form.processing ? 'Creating private link…' : form.data.includeYoutube ? 'Create sharing link with selected videos' : form.data.includeFiles ? 'Create text and file sharing link' : 'Create text sharing link'}</button>
        </form>
        <h2 className="text-xl font-semibold">Active links</h2>{sharing.shares.length === 0 && <p>No active links for this publication.</p>}
        {sharing.shares.map(share => <ShareControls key={`${share.id}/${share.generation}`} share={share} path={path} />)}
        <p className="text-sm text-muted">Password changes and disabling deny subsequent requests, including previously admitted viewers. Already received copies cannot be recalled.</p>
    </main></>;
}
PublicationSharing.layout = WorkspaceShell;
