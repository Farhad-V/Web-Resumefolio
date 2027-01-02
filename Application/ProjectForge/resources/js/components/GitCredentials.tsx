import { useEffect, useRef, useState, type FormEvent } from 'react';
import { flushSync } from 'react-dom';
import { CredentialRequestError, credentialCsrf, displayedStatus, issueCredential, listCredentials, revokeCredential,
    type CredentialAccess, type CredentialPage, type GitCredential, type VerifiedIssuance } from '../lib/gitCredentials';

const denyMessage = 'Credential access is no longer available to your current session. Refresh credentials or return to Core and sign in again.';
const issueMessage = 'Issuance could not be confirmed. Refresh credentials and review any unfamiliar credentials before issuing again.';
const revokeMessage = 'Revocation could not be confirmed. Refresh credentials before taking further action.';
type Operation = 'load' | 'issue' | 'revoke';
type Secret = Pick<VerifiedIssuance, 'id' | 'token' | 'expiresAt'>;

function statusLabel(item: GitCredential, now: number): string {
    return { issued: 'Issued (usability unverified)', expired: 'Expired', revoked: 'Revoked' }[displayedStatus(item, now)];
}
const formattedDate = (value: string) => new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
function denied(error: unknown): boolean { return error instanceof CredentialRequestError && error.kind === 'denied'; }

export default function GitCredentials({ actorId }: { actorId: string }) {
    const [page, setPage] = useState<CredentialPage | null>(null);
    const [cursor, setCursor] = useState<string | null>(null);
    const [access, setAccess] = useState<CredentialAccess>('read');
    const [busy, setBusy] = useState<Operation | null>('load');
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [secret, setSecret] = useState<Secret | null>(null);
    const [selected, setSelected] = useState<GitCredential | null>(null);
    const [blocked, setBlocked] = useState(true);
    const [reviewReady, setReviewReady] = useState(false);
    const [reviewed, setReviewed] = useState(false);
    const [now, setNow] = useState(Date.now);
    const controller = useRef<AbortController | null>(null);
    const operation = useRef<Operation | null>(null);
    const alive = useRef(true);
    const secretInput = useRef<HTMLInputElement>(null);
    const secretHeading = useRef<HTMLHeadingElement>(null);
    const confirmButton = useRef<HTMLButtonElement>(null);
    const errorAlert = useRef<HTMLParagraphElement>(null);
    const issueButton = useRef<HTMLButtonElement>(null);
    const status = useRef<HTMLParagraphElement>(null);

    function clearSecret() {
        // Also remove any already-rendered value synchronously before browser history caching.
        if (secretInput.current) {
            secretInput.current.value = '';
            secretInput.current.setAttribute('value', '');
        }
        setSecret(null);
    }

    function start(kind: Operation) {
        if (controller.current !== null) return null;
        const request = new AbortController();
        controller.current = request; operation.current = kind;
        const timeout = window.setTimeout(() => request.abort(), 15000);
        setBusy(kind); setError(''); setNotice('');
        return { request, timeout };
    }
    function isCurrent(request: AbortController): boolean { return alive.current && controller.current === request; }
    function finish(request: AbortController, timeout: number) {
        window.clearTimeout(timeout);
        if (isCurrent(request)) { controller.current = null; operation.current = null; setBusy(null); }
    }

    async function load(target: string | null, explicitRefresh = false, initial = false) {
        const current = start('load'); if (!current) return;
        const { request, timeout } = current;
        clearSecret(); setSelected(null); setPage(null); setReviewed(false);
        if (explicitRefresh) setReviewReady(false);
        try {
            const result = await listCredentials(actorId, target, request.signal);
            if (!isCurrent(request)) return;
            if (request.signal.aborted) throw new CredentialRequestError('unconfirmed');
            setPage(result); setCursor(target); setNow(Date.now());
            if (explicitRefresh || initial) setReviewReady(true);
            if (explicitRefresh) setNotice('Credentials refreshed.');
        } catch (failure) {
            if (isCurrent(request)) {
                setPage(null); setReviewReady(false);
                setError(denied(failure) ? denyMessage : 'Credential information could not be verified. Refresh credentials to try again.');
            }
        } finally { finish(request, timeout); }
    }

    useEffect(() => {
        alive.current = true;
        void load(null, false, true);
        const discard = () => {
            const interrupted = operation.current;
            controller.current?.abort(); controller.current = null; operation.current = null;
            // Do not silently repeat an issuance after navigation, bfcache or a lost response.
            flushSync(() => {
                clearSecret(); setSelected(null); setPage(null); setBusy(null); setReviewed(false); setReviewReady(false);
                setBlocked(true);
                setNotice('');
                setError(interrupted === 'issue' ? issueMessage : interrupted === 'revoke' ? revokeMessage : 'Refresh credentials to check current account access.');
            });
        };
        const visibilityChanged = () => {
            if (document.visibilityState === 'hidden') discard();
        };
        window.addEventListener('pagehide', discard);
        document.addEventListener('visibilitychange', visibilityChanged);
        return () => {
            alive.current = false;
            controller.current?.abort(); controller.current = null; operation.current = null;
            if (secretInput.current) { secretInput.current.value = ''; secretInput.current.setAttribute('value', ''); }
            window.removeEventListener('pagehide', discard);
            document.removeEventListener('visibilitychange', visibilityChanged);
        };
        // Workspace keys the component by actor, so identity changes remount it.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [actorId]);

    useEffect(() => { if (secret) secretHeading.current?.focus(); }, [secret]);
    useEffect(() => { if (selected) confirmButton.current?.focus(); }, [selected]);
    useEffect(() => {
        if (busy === null && !secret) { if (error) errorAlert.current?.focus(); else if (notice) status.current?.focus(); }
    }, [busy, error, notice, secret]);
    useEffect(() => {
        const expires = [...(page?.data ?? []).filter(row => row.status === 'issued').map(row => Date.parse(row.expiresAt)),
            ...(secret ? [Date.parse(secret.expiresAt)] : [])].filter(value => value > now);
        const timeout = expires.length ? window.setTimeout(() => setNow(Date.now()), Math.min(2147483647, Math.max(100, Math.min(...expires) - Date.now() + 100))) : null;
        return () => { if (timeout !== null) window.clearTimeout(timeout); };
    }, [page, secret, now]);
    useEffect(() => {
        if (secret && Date.parse(secret.expiresAt) <= now) { clearSecret(); setNotice('The credential expiry has passed. Refresh metadata.'); }
        if (selected && displayedStatus(selected, now) !== 'issued') setSelected(null);
    }, [now, selected, secret]);

    async function issue(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!page || busy !== null || blocked || secret || selected) return;
        const current = start('issue'); if (!current) return;
        const { request, timeout } = current;
        setBlocked(true); setReviewReady(false); setReviewed(false);
        setPage(null);
        try {
            const result = await issueCredential(actorId, access, credentialCsrf(), request.signal);
            if (!isCurrent(request)) return;
            if (request.signal.aborted || document.visibilityState === 'hidden') throw new CredentialRequestError('unconfirmed');
            setPage(result.page); setCursor(null); setNow(Date.now());
            setSecret({ id: result.id, token: result.token, expiresAt: result.expiresAt });
            setBlocked(false);
            setNotice('Credential issued. This is the only time its plaintext is displayed. Issuance does not confirm Git access.');
        } catch (failure) {
            if (isCurrent(request)) {
                clearSecret(); setPage(null); setReviewReady(false);
                setError(denied(failure) ? denyMessage + ' ' + issueMessage : issueMessage);
            }
        } finally { finish(request, timeout); }
    }

    async function revoke() {
        if (!page || busy !== null || !selected || displayedStatus(selected) !== 'issued' || secret) return;
        if (!page.data.some(row => row.id === selected.id)) return;
        const current = start('revoke'); if (!current) return;
        const { request, timeout } = current;
        const target = selected;
        setSelected(null); clearSecret(); setPage(null); setReviewed(false);
        try {
            await revokeCredential(actorId, target, cursor, credentialCsrf(), request.signal);
            if (!isCurrent(request)) return;
            if (request.signal.aborted) throw new CredentialRequestError('unconfirmed');
            // Verify actor again and discard any stale list. The revoked row can appear on
            // an older page, so verify the relevant page before presenting confirmation.
            const verifiedPage = await listCredentials(actorId, cursor, request.signal);
            const revoked = verifiedPage.data.find(row => row.id === target.id);
            if (!revoked || revoked.status !== 'revoked') throw new CredentialRequestError('unconfirmed');
            if (!isCurrent(request)) return;
            if (request.signal.aborted) throw new CredentialRequestError('unconfirmed');
            setPage(verifiedPage); setNow(Date.now()); setNotice('Credential revoked. Revocation is confirmed in the account metadata.');
        } catch (failure) {
            if (isCurrent(request)) {
                setPage(null); setReviewReady(false);
                setError(denied(failure) ? denyMessage + ' ' + revokeMessage : revokeMessage);
            }
        } finally { finish(request, timeout); }
    }

    async function copyCredential() {
        if (!secret || Date.parse(secret.expiresAt) <= Date.now()) return;
        try {
            await navigator.clipboard.writeText(secret.token);
            if (secretInput.current?.value) setNotice('Credential copied. Protect your clipboard and store it securely.');
        } catch {
            if (secretInput.current?.value) setNotice('Copy failed. Select the credential and copy it manually.');
        }
    }

    function hideCredential() {
        flushSync(() => { clearSecret(); setNotice('The one-time credential is hidden and cannot be displayed again.'); });
        issueButton.current?.focus();
    }
    function allowAnotherIssuance() {
        if (!page || !blocked || !reviewReady || !reviewed || busy !== null) return;
        flushSync(() => {
            setBlocked(false); setReviewed(false); setReviewReady(false);
            setNotice('Review recorded. You may explicitly issue another credential.');
        });
        issueButton.current?.focus();
    }
    function cancelRevocation() {
        const id = selected?.id; flushSync(() => setSelected(null));
        if (id) document.getElementById('revoke-' + id)?.focus();
    }

    return <section id="git-credentials" className="pf-git-credentials" aria-labelledby="git-credentials-heading" aria-busy={busy !== null}>
        <header className="pf-credential-heading">
            <div>
                <h2 id="git-credentials-heading">Git credentials</h2>
                <p>Manage your account-level credentials. They are separate from repository grants and browser sessions.</p>
            </div>
            <button type="button" className="forge-secondary" disabled={busy !== null}
                onClick={() => void load(null, true)}>Refresh credentials</button>
        </header>
        <p>Read credentials allow only permitted reads. Write credentials set a higher ceiling, but writes still require a current Writer or Owner grant. Issuing a credential does not confirm it can be used or that Git is available. Signing out of ProjectForge does not revoke these credentials.</p>
        <p ref={status} role="status" tabIndex={-1} className="pf-credential-status">{busy === 'load' ? 'Loading credential metadata…'
            : busy === 'issue' ? 'Verifying issuance…' : busy === 'revoke' ? 'Checking revocation…' : notice}</p>
        {error && <p ref={errorAlert} tabIndex={-1} role="alert" className="forge-error">{error}</p>}
        {blocked && <div className="pf-credential-review">
            <h3>Review credentials before issuing</h3>
            <p>Review existing metadata before issuing. If a previous issuance was uncertain, do not retry it: refresh metadata and review unfamiliar credentials, including additional pages if necessary. Revoke unknown credentials if appropriate.</p>
            <label className="pf-credential-check"><input type="checkbox" checked={reviewed} disabled={!reviewReady || !page || busy !== null}
                onChange={event => setReviewed(event.target.checked)} /> I reviewed unfamiliar credentials</label>
            <button type="button" className="forge-secondary" disabled={!reviewReady || !reviewed || !page || busy !== null}
                onClick={allowAnotherIssuance}>Confirm review</button>
        </div>}
        <form className="pf-credential-form" onSubmit={issue}>
            <div><label htmlFor="git-credential-access">Credential access</label>
                <select id="git-credential-access" value={access} disabled={!page || Boolean(busy || secret || selected) || blocked}
                    onChange={event => setAccess(event.target.value === 'write' ? 'write' : 'read')}>
                    <option value="read">Read</option><option value="write">Write</option>
                </select>
            </div>
            <button type="submit" className="forge-primary" ref={issueButton} disabled={!page || Boolean(busy || secret || selected) || blocked}>Issue credential</button>
        </form>
        {secret && <section className="pf-credential-secret" aria-labelledby="git-credential-secret-heading">
            <h3 id="git-credential-secret-heading" ref={secretHeading} tabIndex={-1}>One-time credential</h3>
            <p>Store this secret in your trusted credential manager. It cannot be recovered here. Do not put it in a repository URL, command history or shared message.</p>
            <label htmlFor="git-credential-plaintext">One-time credential</label>
            <input id="git-credential-plaintext" ref={secretInput} type="text" readOnly value={secret.token}
                autoComplete="off" spellCheck={false} autoCorrect="off" autoCapitalize="none" />
            <p className="pf-credential-metadata">Expires {formattedDate(secret.expiresAt)} · ID <code>{secret.id}</code></p>
            <div className="pf-credential-actions">
                <button type="button" className="forge-secondary" onClick={() => { secretInput.current?.focus(); secretInput.current?.select(); }}>Select credential</button>
                <button type="button" className="forge-secondary" onClick={() => void copyCredential()}>Copy credential</button>
                <button type="button" className="forge-primary" onClick={hideCredential}>Hide credential</button>
            </div>
        </section>}
        {page && <>
            <h3 className="pf-credential-list-heading">Current credential metadata</h3>
            {page.data.length === 0 ? <p>No credentials on this page.</p> : <ul className="pf-credential-list">
                {page.data.map(item => <li key={item.id} aria-label={'Credential ' + item.id}>
                    <div className="pf-credential-row-main">
                        <span className="forge-role">{item.access === 'write' ? 'Write' : 'Read'}</span>
                        <strong>{statusLabel(item, now)}</strong>
                    </div>
                    <code className="pf-credential-id">{item.id}</code>
                    <dl className="pf-credential-dates">
                        <div><dt>Created</dt><dd>{formattedDate(item.createdAt)}</dd></div>
                        <div><dt>Expires</dt><dd>{formattedDate(item.expiresAt)}</dd></div>
                        {item.revokedAt && <div><dt>Revoked</dt><dd>{formattedDate(item.revokedAt)}</dd></div>}
                    </dl>
                    {displayedStatus(item, now) === 'issued' && <button type="button" id={'revoke-' + item.id}
                        className="forge-secondary" disabled={busy !== null || Boolean(secret || selected)}
                        onClick={() => setSelected(item)}>Revoke credential</button>}
                    {selected?.id === item.id && <div className="pf-credential-confirm">
                        <p>Revoke this credential? ID <code>{item.id}</code>. This cannot be undone.</p>
                        <div className="pf-credential-actions">
                            <button type="button" className="forge-primary" ref={confirmButton} onClick={() => void revoke()}
                                disabled={busy !== null || displayedStatus(item, now) !== 'issued'}>Confirm revocation</button>
                            <button type="button" className="forge-secondary" onClick={cancelRevocation}>Cancel revocation</button>
                        </div>
                    </div>}
                </li>)}
            </ul>}
            {(cursor !== null || page.nextCursor !== null) && <nav aria-label="Credential pages" className="pf-credential-actions">
                {cursor !== null && <button className="forge-secondary" type="button" disabled={busy !== null || Boolean(secret || selected)} onClick={() => void load(null)}>Newest credentials</button>}
                {page.nextCursor !== null && <button className="forge-secondary" type="button" disabled={busy !== null || Boolean(secret || selected)} onClick={() => void load(page.nextCursor)}>Next page</button>}
            </nav>}
            <p className="pf-credential-metadata">Issued status describes expiry/revocation metadata only. Current account authority and repository grants are checked separately.</p>
        </>}
    </section>;
}
