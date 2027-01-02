import WorkspaceShell from '../components/WorkspaceShell';
import SensitiveActionReview from '../components/SensitiveActionReview';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import './AccountSecurity.css';

type Account = { id: string; email: string; state: string; isAdmin: boolean; version: number; self: boolean };
type Operation = 'state' | 'administrator' | 'revoke_sessions';
type Review = { account: Account; operation: Operation; value: string | boolean | null };

function AccountRow({ account, locked, onReview }: { account: Account; locked: boolean; onReview: (review: Review, origin: HTMLButtonElement) => void }) {
    const [state, setState] = useState(account.state);
    useEffect(() => { setState(account.state); }, [account.id, account.version, account.state]);
    return <li aria-labelledby={`account-${account.id}`}>
        <h3 id={`account-${account.id}`}>{account.email}{account.self ? ' (you)' : ''}</h3>
        <p>{account.state} · {account.isAdmin ? 'Administrator' : 'Ordinary account'}</p>
        {!account.self && <div className="security-actions admin-account-actions">
            <div><label htmlFor={`state-${account.id}`}>Account status</label><select id={`state-${account.id}`} disabled={locked} value={state} onChange={event => setState(event.target.value)}>
                {account.state === 'invited' ? <option value="invited">Invited</option> : <><option value="active">Active</option><option value="suspended">Suspended</option></>}<option value="disabled">Disabled</option>
            </select></div>
            <button type="button" disabled={locked || state === account.state} onClick={event => onReview({ account: { ...account }, operation: 'state', value: state }, event.currentTarget)} className="security-secondary">Review status change</button>
            {account.state === 'active' && <button type="button" disabled={locked} onClick={event => onReview({ account: { ...account }, operation: 'administrator', value: !account.isAdmin }, event.currentTarget)} className="security-text-action">{account.isAdmin ? 'Remove administrator duty' : 'Assign administrator duty'}</button>}
        </div>}
        <button type="button" disabled={locked} onClick={event => onReview({ account: { ...account }, operation: 'revoke_sessions', value: null }, event.currentTarget)} className="security-text-action">Review session revocation</button>
    </li>;
}

export default function AccountAdministration({ accounts, page, hasMore }: { accounts: Account[]; page: number; hasMore: boolean }) {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({});
    const [review, setReview] = useState<Review | null>(null);
    const [uncertain, setUncertain] = useState(false);
    const active = useRef(false), origin = useRef<HTMLButtonElement | null>(null), heading = useRef<HTMLHeadingElement>(null), error = useRef<HTMLDivElement>(null);
    const reload = `/admin/accounts?page=${page}`;
    const current = review ? accounts.find(account => account.id === review.account.id) : null;
    const stale = review !== null && (!current || current.version !== review.account.version || current.email !== review.account.email || current.state !== review.account.state || current.isAdmin !== review.account.isAdmin || current.self !== review.account.self);
    const locked = form.processing || review !== null || uncertain;

    useEffect(() => {
        if (uncertain || Object.keys(form.errors).length > 0) error.current?.focus();
    }, [form.errors, uncertain]);

    useEffect(() => {
        const before = router.on('before', event => { if (form.processing) event.preventDefault(); });
        const unknown = () => { if (active.current) setUncertain(true); };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        const unload = (event: BeforeUnloadEvent) => { if (form.processing) event.preventDefault(); };
        window.addEventListener('beforeunload', unload);
        return () => { before(); network(); http(); window.removeEventListener('beforeunload', unload); };
    }, [form.processing]);

    function cancel() {
        if (active.current) return;
        setReview(null);
        requestAnimationFrame(() => { if (origin.current?.isConnected && !origin.current.disabled) origin.current.focus(); else heading.current?.focus(); });
    }
    function confirm() {
        if (!review || stale || uncertain || active.current || form.processing) return;
        const { account, operation, value } = review;
        active.current = true;
        form.transform(() => operation === 'state' ? { expectedVersion: account.version, state: value } : operation === 'administrator' ? { expectedVersion: account.version, isAdmin: value } : { expectedVersion: account.version });
        form.post(`/admin/accounts/${account.id}/${operation}`, {
            preserveScroll: true,
            onSuccess: () => { setReview(null); requestAnimationFrame(() => heading.current?.focus()); },
            onFinish: () => { active.current = false; },
        });
    }
    const title = review?.operation === 'state' ? 'Change account status?' : review?.operation === 'administrator' ? review.value ? 'Assign administrator duty?' : 'Remove administrator duty?' : 'Revoke all account sessions?';
    const description = !review ? '' : stale ? 'This account changed or is no longer on this page. Cancel and reload the saved accounts before reviewing another action.'
        : `${review.account.email}. ${review.operation === 'state' ? `Account status: ${review.account.state} → ${review.value}.` : review.operation === 'administrator' ? `${review.value ? 'Assign' : 'Remove'} administrator duty. This does not grant access to private profiles or ProjectForge.` : 'Revoke all sessions and pending sign-ins for this account.'} All of this account’s sessions will be revoked.${review.account.self ? ' This includes your current sign-in. You will need to sign in again.' : ' Your current sign-in stays active.'}`;

    return <>
        <Head title="Account administration" />
        <main className="workspace-library account-security account-administration">
            <header className="workspace-page-heading"><div><h1 ref={heading} tabIndex={-1}>Account administration</h1><p>Manage account status and administrator duty.</p></div></header>
            <p className="security-context">Each change revokes that account’s sessions. Administrator duty grants no private-profile or ProjectForge access.</p>
            <p className="admin-account-help">You cannot change your own status or administrator duty. Invited accounts must activate through their invitation.</p>
            {status && <p role="status" className="security-feedback">{status}</p>}
            {(uncertain || Object.keys(form.errors).length > 0) && <div ref={error} tabIndex={-1} role="alert" className="security-error">
                {uncertain ? <p>Could not confirm the outcome. Reload the saved accounts before making another change. Nothing is retried automatically.</p> : Object.entries(form.errors).map(([key, text]) => <p key={key}>{String(text)}</p>)}
                <Link href={reload}>Reload saved accounts</Link>
            </div>}
            {review && <SensitiveActionReview key={`${review.account.id}-${review.account.version}-${review.operation}`} title={title} description={description}
                acknowledgment="I understand this change revokes all sessions for the selected account." confirmLabel={review.operation === 'state' ? 'Confirm status change' : review.operation === 'administrator' ? 'Confirm administrator change' : 'Confirm session revocation'}
                busy={form.processing} disabled={stale || uncertain || Object.keys(form.errors).length > 0} onConfirm={confirm} onCancel={cancel} />}
            <section className="security-section" aria-labelledby="admin-accounts-heading">
                <h2 id="admin-accounts-heading">Accounts</h2><p>{accounts.length} {accounts.length === 1 ? 'account' : 'accounts'} on this page.</p>
                {accounts.length === 0 ? <p className="security-empty">No accounts on this page.</p> : <ul className="admin-account-list">{accounts.map(account => <AccountRow key={account.id} account={account} locked={locked} onReview={(next, button) => { if (active.current || uncertain) return; form.clearErrors(); origin.current = button; setReview(next); }} />)}</ul>}
            </section>
            <nav aria-label="Accounts navigation" className="security-footer">{page > 1 && <Link href={`/admin/accounts?page=${page - 1}`}>Previous accounts</Link>}{hasMore && <Link href={`/admin/accounts?page=${page + 1}`}>Next accounts</Link>}<Link href="/admin/invitations">Invite an account</Link><Link href="/workspace">Back to workspace</Link></nav>
        </main>
    </>;
}
AccountAdministration.layout = WorkspaceShell;
