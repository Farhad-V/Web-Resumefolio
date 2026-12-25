import { useEffect, useRef, useState, type FormEvent } from 'react';

type Role = 'reader' | 'writer' | 'owner';
type Member = { id: string; role: Role; active: boolean; isSelf: boolean };
type MemberPage = { repositoryId: string; version: number; data: Member[]; nextCursor: string | null };
type PageRequest = { cursor: string | null; version: number | null; sequence: number };

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
const validVersion = (value: number) => Number.isSafeInteger(value) && value >= 1;
const initialRequest = { cursor: null, version: null, sequence: 0 };

function validMember(member: Member): boolean {
    return !!member && typeof member.id === 'string' && uuid.test(member.id)
        && ['reader', 'writer', 'owner'].includes(member.role)
        && typeof member.active === 'boolean' && typeof member.isSelf === 'boolean';
}

export default function RepositoryMembers({ repositoryId }: { repositoryId: string }) {
    const endpoint = `/workspace/repositories/${encodeURIComponent(repositoryId)}/members`;
    const [request, setRequest] = useState<PageRequest>(initialRequest);
    const [data, setData] = useState<MemberPage | null>(null);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [denied, setDenied] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [memberId, setMemberId] = useState('');
    const [selectedMember, setSelectedMember] = useState<Member | null>(null);
    const [role, setRole] = useState<'reader' | 'writer' | 'remove'>('reader');
    const [confirmed, setConfirmed] = useState(false);
    const write = useRef<AbortController | null>(null);
    const roleInput = useRef<HTMLSelectElement | null>(null);

    useEffect(() => () => write.current?.abort(), []);
    useEffect(() => {
        if (selectedMember) roleInput.current?.focus();
    }, [selectedMember]);

    function resetDraft() {
        setMemberId('');
        setSelectedMember(null);
        setRole('reader');
        setConfirmed(false);
    }

    function refresh(cursor: string | null = null, version: number | null = null) {
        setData(null);
        setLoading(true);
        resetDraft();
        setRequest(previous => ({ cursor, version, sequence: previous.sequence + 1 }));
    }

    useEffect(() => {
        const controller = new AbortController();
        const params = request.cursor && request.version
            ? '?' + new URLSearchParams({ cursor: request.cursor, version: String(request.version) })
            : '';
        setLoading(true);
        setData(null);
        async function load() {
            try {
                const response = await fetch(endpoint + params, {
                    credentials: 'same-origin', headers: { Accept: 'application/json' },
                    cache: 'no-store', signal: controller.signal,
                });
                if (controller.signal.aborted) return;
                if ([401, 403, 404].includes(response.status)) {
                    setDenied(true);
                    resetDraft();
                    setError('Membership access is no longer available.');
                    setNotice('');
                    return;
                }
                if (response.status === 409) {
                    setNotice('');
                    setError('Membership changed. Reload the first page before making changes.');
                    return;
                }
                if (!response.ok) throw new Error('Membership could not be loaded. Reload to try again.');
                const page = await response.json() as MemberPage;
                if (page.repositoryId !== repositoryId || !validVersion(page.version)
                    || !Array.isArray(page.data) || page.data.length > 100 || !page.data.every(validMember)
                    || new Set(page.data.map(member => member.id)).size !== page.data.length
                    || (request.version !== null && request.version !== page.version)
                    || !(page.nextCursor === null || (uuid.test(page.nextCursor) && page.nextCursor === page.data.at(-1)?.id))) {
                    throw new Error('Membership response could not be verified.');
                }
                if (!controller.signal.aborted) {
                    setDenied(false);
                    setData(page);
                }
            } catch (failure) {
                if (!controller.signal.aborted) {
                    setError(failure instanceof Error ? failure.message : 'Membership could not be loaded.');
                }
            } finally {
                if (!controller.signal.aborted) setLoading(false);
            }
        }
        void load();
        return () => controller.abort();
    }, [endpoint, repositoryId, request]);

    const canSave = data !== null && !loading && !busy && !denied && uuid.test(memberId)
        && (role !== 'remove' || (selectedMember !== null && confirmed))
        && (!selectedMember || selectedMember.active || role === 'remove');

    async function save(event: FormEvent) {
        event.preventDefault();
        if (!canSave || !data || write.current) return;
        const controller = new AbortController();
        write.current = controller;
        setBusy(true);
        setError('');
        setNotice('');
        const nextRole = role === 'remove' ? null : role;
        try {
            const cookie = document.cookie.split(';').map(value => value.trim()).find(value => value.startsWith('XSRF-TOKEN='));
            if (!cookie) throw new Error('Session token unavailable. Sign in again.');
            const response = await fetch(endpoint + '/' + encodeURIComponent(memberId), {
                method: 'PATCH', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) },
                body: JSON.stringify({ role: nextRole, expectedVersion: data.version }),
            });
            if (controller.signal.aborted) return;
            if ([401, 403, 404, 419].includes(response.status)) {
                setDenied(true);
                setData(null);
                resetDraft();
                setError('Membership change denied. Reload the repository or sign in again.');
                return;
            }
            if (response.status === 409) {
                setError('Membership changed elsewhere. Review the refreshed list before trying again.');
                refresh();
                return;
            }
            if (response.status === 422) {
                setError('The actor ID or role is not eligible. Verify the ID and current local access.');
                return;
            }
            if (!response.ok) throw new Error('The change could not be confirmed. Review the refreshed list.');
            const result = await response.json();
            if (result.data?.repositoryId !== repositoryId || result.data?.memberId !== memberId
                || result.data?.role !== nextRole || !validVersion(result.data?.version)
                || ![data.version, data.version + 1].includes(result.data.version)) {
                throw new Error('The change could not be confirmed. Review the refreshed list.');
            }
            if (controller.signal.aborted) return;
            setNotice(nextRole === null ? 'Access removed.' : 'Access saved.');
            refresh();
        } catch (failure) {
            if (!controller.signal.aborted) {
                setError(failure instanceof Error ? failure.message : 'The change could not be confirmed.');
                refresh();
            }
        } finally {
            if (!controller.signal.aborted) {
                setBusy(false);
                write.current = null;
            }
        }
    }

    function edit(member: Member) {
        if (member.role === 'owner') return;
        setSelectedMember(member);
        setMemberId(member.id);
        setRole(member.active ? member.role : 'remove');
        setConfirmed(false);
        setError('');
        setNotice('');
    }

    return <section className="pf-members" aria-labelledby="membership-heading">
        <div className="pf-members-heading">
            <h2 id="membership-heading">Repository access</h2>
            <button type="button" className="forge-secondary" disabled={busy || loading || denied} onClick={() => { setError(''); setNotice(''); refresh(); }}>Reload members</button>
        </div>
        <p>Reader allows repository and issue reads. Writer also allows issue changes and Git writes with a valid write credential. Core access is checked independently. Owner access cannot be changed here.</p>
        {error && <p role="alert" className="pf-members-error">{error}</p>}
        {notice && <p role="status">{notice}</p>}
        {loading && <p role="status">Loading members…</p>}
        {data && !denied && <>
            <ul className="pf-members-list" aria-label="Repository members">
                {data.data.map(member => <li key={member.id}>
                    <div>{member.isSelf && <strong>You</strong>}
                        <code>{member.id}</code>
                        {!member.active && <span>Inactive local actor</span>}
                    </div>
                    <div className="pf-member-actions"><span className="forge-role">{member.role}</span>
                        {member.role !== 'owner' && <button className="forge-secondary" type="button" disabled={busy}
                            aria-label={`Edit access for ${member.id}`} onClick={() => edit(member)}>Edit access</button>}
                    </div>
                </li>)}
            </ul>
            {data.data.length === 0 && <p>No members on this page.</p>}
            {(request.cursor || data.nextCursor) && <nav className="forge-pagination" aria-label="Member pages">
                <button type="button" className="forge-secondary" disabled={busy || !request.cursor} onClick={() => { setError(''); refresh(); }}>First page</button>
                <button type="button" className="forge-secondary" disabled={busy || !data.nextCursor} onClick={() => { setError(''); refresh(data.nextCursor, data.version); }}>Next page</button>
            </nav>}
            <form className="pf-members-form" onSubmit={save} aria-labelledby="member-form-title">
                <h3 id="member-form-title">{selectedMember ? 'Change member access' : 'Add or update access'}</h3>
                <p>Use the exact ProjectForge actor ID shared by a collaborator who has signed in to ProjectForge.</p>
                <fieldset disabled={busy}>
                    <label htmlFor="member-actor-id">ProjectForge actor ID</label>
                    <input id="member-actor-id" value={memberId} required maxLength={36} readOnly={selectedMember !== null}
                        onChange={event => setMemberId(event.target.value)} autoComplete="off" spellCheck={false} />
                    <label htmlFor="member-role">Access role</label>
                    <select id="member-role" ref={roleInput} value={role} onChange={event => { setRole(event.target.value as typeof role); setConfirmed(false); }}>
                        <option value="reader" disabled={selectedMember?.active === false}>Reader</option>
                        <option value="writer" disabled={selectedMember?.active === false}>Writer</option>
                        {selectedMember && <option value="remove">Remove access</option>}
                    </select>
                    {role === 'remove' && <label className="pf-member-confirm">
                        <input type="checkbox" checked={confirmed} onChange={event => setConfirmed(event.target.checked)} />
                        Confirm removal of this repository grant
                    </label>}
                    <div className="pf-member-actions">
                        <button className="forge-primary" type="submit" disabled={!canSave}>{busy ? 'Saving…' : role === 'remove' ? 'Remove access' : 'Save access'}</button>
                        {selectedMember && <button className="forge-secondary" type="button" onClick={resetDraft}>Cancel edit</button>}
                    </div>
                </fieldset>
            </form>
        </>}
    </section>;
}
