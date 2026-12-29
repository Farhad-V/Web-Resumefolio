import WorkspaceShell from '../components/WorkspaceShell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import SensitiveActionReview from '../components/SensitiveActionReview';
import './AccountSecurity.css';

export default function TwoFactorSetup({ enabled, mandatory, secret, qr }: { enabled: boolean; mandatory: boolean; secret: string | null; qr: string | null }) {
    const form = useForm({});
    const [code, setCode] = useState('');
    const [codes, setCodes] = useState<string[] | null>(null);
    const [error, setError] = useState('');
    const [pending, setPending] = useState(false);
    const [review, setReview] = useState<'rotate' | 'disable' | null>(null);
    const heading = useRef<HTMLHeadingElement>(null), origin = useRef<HTMLButtonElement | null>(null);
    const busy = pending || form.processing;
    useEffect(() => {
        const stop = router.on('before', event => { if (busy) event.preventDefault(); });
        const unload = (event: BeforeUnloadEvent) => { if (busy) event.preventDefault(); };
        window.addEventListener('beforeunload', unload);
        return () => { stop(); window.removeEventListener('beforeunload', unload); };
    }, [busy]);
    useEffect(() => { if (codes) heading.current?.focus(); }, [codes]);
    function cancelReview() { setReview(null); requestAnimationFrame(() => origin.current?.focus()); }

    async function showCodes(path: string) {
        if (busy) return;
        setPending(true);
        setError('');
        try {
            const csrf = document.cookie.split('; ').find(item => item.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
            const response = await fetch(path, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': decodeURIComponent(csrf ?? '') }, body: JSON.stringify({ code }) });
            if (response.status === 423) throw new Error('Confirm your password again before continuing.');
            if (!response.ok) throw new Error('Could not verify this action. Check the code or sign in again.');
            const data = await response.json();
            if (!Array.isArray(data.recovery_codes) || data.recovery_codes.length === 0 || data.recovery_codes.length > 32 || !data.recovery_codes.every((value: unknown) => typeof value === 'string' && value.length > 0 && value.length <= 128)) throw new Error('Could not confirm the response. Check your account before repeating this action.');
            setReview(null); setCodes(data.recovery_codes);
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : 'Could not complete this action. Try again.');
        } finally { setCode(''); setPending(false); }
    }

    function confirm(event: FormEvent) { event.preventDefault(); void showCodes('/user/confirmed-two-factor-authentication'); }
    return <>
        <Head title="Two-factor authentication"><meta name="referrer" content="no-referrer" /></Head>
        <main className="workspace-library account-security">
            <div className="workspace-page-heading"><div><h1 ref={heading} tabIndex={-1}>{codes ? 'Save your recovery codes' : 'Two-factor authentication'}</h1></div></div>
            <div className="security-setup">
                {codes ? <>
                    <p className="mt-4 text-muted">These codes are shown once. Store them securely outside this browser. Each works for one sign-in if you lose your authenticator.</p>
                    <ul className="mt-6 grid grid-cols-1 gap-3 font-mono sm:grid-cols-2" aria-label="One-use recovery codes">{codes.map(value => <li key={value}>{value}</li>)}</ul>
                    <button className="mt-8 w-full rounded-md bg-action px-4 py-3 font-semibold text-on-action hover:bg-action-hover" onClick={() => window.location.replace('/workspace')}>I saved my codes — continue</button>
                </> : <>
                    <p className="mt-4 text-muted">{enabled ? 'Your authenticator is enabled. Keep your recovery codes in a safe place.' : mandatory ? 'Administrators must set up an authenticator before accessing the workspace or managing invitations.' : 'Add an authenticator for an extra layer of account protection.'}</p>
                    {(error || Object.keys(form.errors).length > 0) && <div id="security-errors" role="alert" className="security-error">{error && <p>{error}</p>}{Object.entries(form.errors).map(([key, text]) => <p key={key}>{String(text)}</p>)}<Link href="/user/confirm-password" className="underline underline-offset-4">Confirm password</Link></div>}
                    {!enabled && !secret && <button disabled={form.processing} className="mt-8 w-full rounded-md bg-action px-4 py-3 font-semibold text-on-action hover:bg-action-hover disabled:opacity-60" onClick={() => form.post('/user/two-factor-authentication')}>{form.processing ? 'Preparing…' : 'Set up authenticator'}</button>}
                    {!enabled && secret && <>
                        <p className="mt-6">Scan this QR code with your authenticator, or enter the setup key manually.</p>
                        {qr && <div className="authenticator-qr mt-6 [&_svg]:max-w-full" role="img" aria-label="Authenticator setup QR code" dangerouslySetInnerHTML={{ __html: qr }} />}
                        <p className="mt-4 break-all font-mono" aria-label="Authenticator setup key">{secret}</p>
                        <form onSubmit={confirm} className="mt-8 space-y-4">
                            <label htmlFor="code" className="block font-medium">Authenticator code</label>
                            <input id="code" type="text" inputMode="numeric" pattern="[0-9]{6}" autoComplete="one-time-code" required maxLength={6} disabled={busy} aria-invalid={Boolean(error)} aria-describedby={error ? 'security-errors' : undefined} value={code} onChange={e => setCode(e.target.value)} className="w-full rounded-md border border-control p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus" />
                            <button disabled={busy} className="w-full rounded-md bg-action px-4 py-3 font-semibold text-on-action hover:bg-action-hover disabled:opacity-60">{pending ? 'Verifying…' : 'Verify and show recovery codes'}</button>
                        </form>
                    </>}
                    {enabled && <div className="mt-8 space-y-4">
                        <p className="text-muted">Generating new recovery codes invalidates the previous set.</p>
                        <button disabled={busy || review !== null} className="w-full rounded-md bg-action px-4 py-3 font-semibold text-on-action hover:bg-action-hover disabled:opacity-60" onClick={event => { origin.current = event.currentTarget; setReview('rotate'); }}>Generate new recovery codes</button>
                        {!mandatory && <button disabled={busy || review !== null} className="security-text-action" onClick={event => { origin.current = event.currentTarget; setReview('disable'); }}>Disable two-factor authentication</button>}
                        {review && <SensitiveActionReview key={review} title={review === 'rotate' ? 'Replace recovery codes?' : 'Disable your authenticator?'} description={review === 'rotate' ? 'Generating new codes invalidates the previous set. The new codes are shown once.' : 'Your sign-in will no longer require your authenticator. Password confirmation may be required.'} acknowledgment="I understand the effect of this security change." confirmLabel={review === 'rotate' ? 'Confirm new recovery codes' : 'Confirm disabling authenticator'} busy={busy} onCancel={cancelReview} onConfirm={() => { if (review === 'rotate') void showCodes('/user/two-factor-recovery-codes'); else form.delete('/user/two-factor-authentication', { onSuccess: () => setReview(null) }); }} />}
                    </div>}
                    {(!mandatory || enabled) && <Link className="mt-8 inline-block underline underline-offset-4" href="/workspace">Back to workspace</Link>}
                    <button disabled={busy} className="mt-8 block underline underline-offset-4" onClick={() => router.post('/logout')}>Sign out</button>
                </>}
            </div>
        </main>
    </>;
}

TwoFactorSetup.layout = WorkspaceShell;
