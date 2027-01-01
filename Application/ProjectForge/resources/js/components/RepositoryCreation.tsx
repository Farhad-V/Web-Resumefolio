import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { createRepository, repositoryStatus, type CreationAttempt, type PendingRepository } from '../lib/repositoryCreate';

function RequestStatus({ repository }: { repository: PendingRepository }) {
    const [current, setCurrent] = useState(repository);
    const [checking, setChecking] = useState(false);
    const [outcome, setOutcome] = useState<'confirmed' | 'unknown' | 'denied'>('confirmed');
    const [error, setError] = useState('');
    const controller = useRef<AbortController | null>(null);
    const status = useRef<HTMLParagraphElement>(null);
    const checkedByUser = useRef(false);
    useEffect(() => {
        controller.current?.abort();
        controller.current = null;
        checkedByUser.current = false;
        setCurrent(repository);
        setChecking(false);
        setOutcome('confirmed');
        setError('');
        return () => { controller.current?.abort(); controller.current = null; };
    }, [repository]);
    useEffect(() => {
        if (!checking && checkedByUser.current) {
            checkedByUser.current = false;
            status.current?.focus();
        }
    }, [checking, outcome, current.state]);

    async function check() {
        if (controller.current || outcome === 'denied') return;
        const request = new AbortController(); controller.current = request;
        const timeout = window.setTimeout(() => request.abort(), 12000);
        checkedByUser.current = true;
        setChecking(true); setError('');
        try {
            const result = await repositoryStatus(current.id, request.signal);
            if (controller.current !== request) return;
            setCurrent(result);
            setOutcome('confirmed');
        } catch (failure) {
            if (controller.current !== request) return;
            const denied = failure instanceof Error && failure.message === 'This repository is no longer available to your current session.';
            setOutcome(denied ? 'denied' : 'unknown');
            setError(denied ? failure.message : 'Status could not be confirmed. Try checking again.');
        } finally {
            window.clearTimeout(timeout);
            if (controller.current === request) {
                controller.current = null;
                setChecking(false);
            }
        }
    }

    const statusText = checking ? 'Checking current setup status…'
        : outcome === 'denied' ? 'Reload repositories to check your current access.'
        : outcome === 'unknown' ? 'Current setup status is unconfirmed. Git availability is not confirmed.'
        : current.state === 'active' ? 'Setup confirmed' : 'Setup pending · Git is not available yet';

    return <li className="forge-pending-request">
        <div><h3>{outcome === 'denied' ? 'Repository request unavailable' : current.displayName}</h3>
            <p ref={status} tabIndex={-1} role="status">{statusText}</p>
            {error && <p role="alert" className="forge-request-error">{error}</p>}</div>
        {outcome === 'denied' ? <Link className="forge-secondary" href="/workspace">Reload repositories</Link>
            : outcome === 'confirmed' && current.state === 'active'
                ? <Link className="forge-secondary" href="/workspace">View repositories</Link>
                : <button className="forge-secondary" type="button" disabled={checking} onClick={check}>{checking ? 'Checking…' : 'Check status'}</button>}
    </li>;
}

export default function RepositoryCreation({ pendingRepositories }: { pendingRepositories: PendingRepository[] }) {
    const [name, setName] = useState('');
    const [attempt, setAttempt] = useState<CreationAttempt | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [retryable, setRetryable] = useState(false);
    const [message, setMessage] = useState('');
    const [requests, setRequests] = useState(pendingRepositories);
    const nameInput = useRef<HTMLInputElement>(null);
    const confirmation = useRef<HTMLParagraphElement>(null);
    const controller = useRef<AbortController | null>(null);
    const alive = useRef(true);
    useEffect(() => { setRequests(pendingRepositories); }, [pendingRepositories]);
    useEffect(() => { alive.current = true; return () => { alive.current = false; controller.current?.abort(); }; }, []);
    useEffect(() => { if (message) confirmation.current?.focus(); }, [message]);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) return;
        const normalized = name.trim();
        if (!attempt && (Array.from(normalized).length < 1 || Array.from(normalized).length > 120 || /[\x00-\x1f\x7f]/u.test(normalized))) {
            setError('Enter a repository name using 1–120 characters without control characters.'); nameInput.current?.focus(); return;
        }
        let current: CreationAttempt;
        try { current = attempt ?? Object.freeze({ key: `repository-${crypto.randomUUID()}`, name: normalized }); }
        catch { setError('This browser could not prepare a secure request. Use a current browser over HTTPS or localhost.'); return; }
        setAttempt(current); setBusy(true); setError(''); setMessage(''); setRetryable(false);
        const request = new AbortController(); controller.current = request;
        const timeout = window.setTimeout(() => request.abort(), 12000);
        try {
            const cookie = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='));
            const csrf = decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '');
            const result = await createRepository(current, csrf, request.signal);
            if (!alive.current) return;
            if (result.kind === 'accepted') {
                setRequests(previous => [{ ...result.repository, displayName: current.name }, ...previous.filter(item => item.id !== result.repository.id)]);
                setAttempt(null); setName('');
                setMessage(result.repository.state === 'active' ? 'Repository setup is confirmed.' : 'Request received. Setup is pending; Git is not available yet.');
            } else {
                setError(result.message); setRetryable(result.retryable);
                if (result.editable) setAttempt(null);
            }
        } catch { if (alive.current) { setError('Your request could not be confirmed. Check pending requests or retry this same request.'); setRetryable(true); } }
        finally { window.clearTimeout(timeout); if (alive.current) setBusy(false); }
    }

    return <section className="forge-repository-creation" aria-label="Repository creation and pending requests">
        <details className="forge-create-disclosure">
            <summary className="forge-secondary">Create repository</summary>
            <form onSubmit={submit} className="forge-create-form" aria-busy={busy}>
                <h2>Create a private repository</h2>
                <p id="repository-create-help">Only you have access initially. Git stays unavailable until setup is confirmed.</p>
                <label htmlFor="repository-create-name">Repository name</label>
                <input ref={nameInput} id="repository-create-name" name="displayName" autoComplete="off" required maxLength={240}
                    value={name} onChange={event => setName(event.target.value)} readOnly={attempt !== null} disabled={busy}
                    aria-describedby={`repository-create-help${error ? ' repository-create-error' : ''}`} aria-invalid={Boolean(error) && attempt === null} />
                <p className="forge-request-hint">1–120 characters. Your repository starts private.</p>
                {error && <p id="repository-create-error" role="alert" className="forge-error">{error}</p>}
                <button className="forge-primary" type="submit" disabled={busy || (attempt !== null && !retryable)}>
                    {busy ? 'Submitting request…' : attempt ? 'Retry same request' : 'Request repository'}
                </button>
                {attempt && !busy && retryable && <p className="forge-request-hint">Retry keeps the original name and request. You can also reload this page to check saved pending requests.</p>}
                <p ref={confirmation} tabIndex={-1} role="status" className="forge-create-confirmation">{message}</p>
            </form>
        </details>
        {requests.length > 0 && <section aria-labelledby="forge-pending-heading" className="forge-pending">
            <h2 id="forge-pending-heading">Repository requests</h2>
            <p>These are your requests. Check status to get the latest result.</p>
            <ul>{requests.map(repository => <RequestStatus key={repository.id} repository={repository} />)}</ul>
        </section>}
    </section>;
}