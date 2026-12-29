import WorkspaceShell from '../components/WorkspaceShell';
import SensitiveActionReview from '../components/SensitiveActionReview';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import './AccountSecurity.css';

type Session = { digest: string; current: boolean; lastSeen: number };
type Target = { digest: string | null; current: boolean; label: string };
export default function PrivateAccount({ account, sessions }: { account: { email: string; state: string }; sessions: Session[] }) {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({});
    const [target, setTarget] = useState<Target | null>(null);
    const origin = useRef<HTMLButtonElement | null>(null), heading = useRef<HTMLHeadingElement>(null), error = useRef<HTMLDivElement>(null);
    const missing = target?.digest !== null && target !== null && !sessions.some(session => session.digest === target.digest);
    useEffect(() => {
        const stop = router.on('before', event => { if (form.processing) event.preventDefault(); });
        const unload = (event: BeforeUnloadEvent) => { if (form.processing) event.preventDefault(); };
        window.addEventListener('beforeunload', unload);
        return () => { stop(); window.removeEventListener('beforeunload', unload); };
    }, [form.processing]);
    function cancel() {
        setTarget(null);
        requestAnimationFrame(() => { if (origin.current?.isConnected) origin.current.focus(); else heading.current?.focus(); });
    }
    function revoke() {
        if (!target || missing || form.processing) return;
        const options = { preserveScroll: true, onSuccess: () => { setTarget(null); requestAnimationFrame(() => heading.current?.focus()); }, onError: () => requestAnimationFrame(() => error.current?.focus()) };
        if (target.digest === null) form.delete('/account/sessions', options);
        else form.post(`/account/sessions/${target.digest}/revoke`, options);
    }
    return <>
        <Head title="Your account and sessions" />
        <main className="workspace-library account-security">
            <header className="workspace-page-heading"><div><h1>Your account and sessions</h1><p>{account.email}</p></div><Link href="/security/two-factor" className="security-text-action">Two-factor authentication</Link></header>
            <p className="security-context">Account status: {account.state}</p>
            {status && <p role="status" className="security-feedback">{status}</p>}
            {Object.keys(form.errors).length > 0 && <div ref={error} tabIndex={-1} role="alert" className="security-error">{Object.entries(form.errors).map(([key, text]) => <p key={key}>{String(text)}</p>)}<Link href="/account">Reload saved account</Link></div>}
            {target && <SensitiveActionReview key={target.digest ?? 'all'} title={target.digest === null ? 'Revoke all sessions?' : target.current ? 'Revoke this session?' : 'Revoke the selected session?'}
                description={missing ? 'This session is no longer listed. Cancel and review the current list.' : target.digest === null ? 'This includes your current session and pending sign-in. You will need to sign in again. Password confirmation may be required.' : `${target.label}. ${target.current ? 'This ends your current sign-in. You will need to sign in again.' : 'This session will need to sign in again. Your current session stays signed in.'} Password confirmation may be required.`}
                acknowledgment="I understand the selected sign-in access will be revoked." confirmLabel="Confirm revocation" busy={form.processing} disabled={missing} onConfirm={revoke} onCancel={cancel} />}
            <section aria-labelledby="account-sessions-heading" className="security-section">
                <h2 ref={heading} tabIndex={-1} id="account-sessions-heading">Signed-in sessions</h2><p>{sessions.length} {sessions.length === 1 ? 'session listed' : 'sessions listed'}. Times use this browser’s time zone.</p>
                {sessions.length === 0 ? <p className="security-empty">No sessions are currently listed. Reload your account to check the saved state.</p> : <ul className="security-session-list">{sessions.map((session, index) => {
                    const date = new Date(session.lastSeen * 1000), valid = Number.isFinite(date.getTime());
                    return <li key={session.digest}><div><h3>{session.current ? 'This session' : `Session ${index + 1}`}</h3><p>Last active {valid ? <time dateTime={date.toISOString()}>{date.toLocaleString()}</time> : 'Unavailable'}</p></div><button type="button" disabled={form.processing || target !== null} onClick={event => { origin.current = event.currentTarget; setTarget({ digest: session.digest, current: session.current, label: `${session.current ? 'This session' : `Session ${index + 1}`} · Last active ${valid ? date.toLocaleString() : 'Unavailable'}` }); }} className="security-text-action">{session.current ? 'Revoke this session' : 'Revoke session'}</button></li>;
                })}</ul>}
                <div className="security-revoke-all"><p>Revoking all sessions includes this one and any pending sign-in.</p><button type="button" disabled={form.processing || target !== null || sessions.length === 0} onClick={event => { origin.current = event.currentTarget; setTarget({ digest: null, current: true, label: 'All sessions' }); }} className="security-secondary">Revoke all my sessions</button></div>
            </section>
            <nav aria-label="Account navigation" className="security-footer"><Link href="/workspace">Back to workspace</Link><Link href="/user/confirm-password">Confirm password for sensitive actions</Link></nav>
        </main>
    </>;
}
PrivateAccount.layout = WorkspaceShell;
