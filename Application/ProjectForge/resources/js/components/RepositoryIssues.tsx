import { useEffect, useRef, useState, type FormEvent, type DragEvent } from 'react';

type State = 'todo' | 'in_progress' | 'done';
type Priority = 'low' | 'normal' | 'high';
type Assignee = {
    id: string;
    role: 'reader' | 'writer' | 'owner';
    isSelf: boolean;
};

type Issue = {
    id: string;
    repositoryId: string;
    number: number;
    title: string;
    body: string;
    state: State;
    priority: Priority;
    assigneeId: string | null;
    dueDate: string | null;
    dueTimezone: string | null;
    version: number;
};

type Props = {
    repositoryId: string;
    canWrite: boolean;
    view: 'issues' | 'kanban';
    onNavigationStateChange?: (state: 'clean' | 'dirty' | 'pending') => void;
};

type Draft = {
    id: string | null;
    version: number;
    title: string;
    body: string;
    priority: Priority;
    state: State;
    assigneeId: string;
    dueDate: string;
    dueTimezone: string;
};

type Attempt = {
    url: string;
    method: 'POST' | 'PATCH';
    body: string;
    key: string;
    issueId: string | null;
    kind: 'save' | 'move';
};

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

function validAssignee(value: unknown): value is Assignee {
    if (!value || typeof value !== 'object') return false;
    const member = value as Assignee;
    return typeof member.id === 'string' && uuid.test(member.id)
        && ['reader', 'writer', 'owner'].includes(member.role)
        && typeof member.isSelf === 'boolean';
}

const states: State[] = ['todo', 'in_progress', 'done'];
const priorities: Priority[] = ['low', 'normal', 'high'];

const labels: Record<State, string> = {
    todo: 'To do',
    in_progress: 'In progress',
    done: 'Done',
};

const emptyDraft: Draft = {
    id: null,
    version: 0,
    title: '',
    body: '',
    priority: 'normal',
    state: 'todo',
    assigneeId: '',
    dueDate: '',
    dueTimezone: '',
};

function csrfToken(): string {
    const cookie = document.cookie.split(';').map(value => value.trim())
        .find(value => value.startsWith('XSRF-TOKEN='));

    if (!cookie) throw new Error('Session token unavailable. Sign in again.');

    return decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

function validIssue(value: unknown, repositoryId: string): value is Issue {
    if (!value || typeof value !== 'object') return false;

    const issue = value as Issue;

    return typeof issue.id === 'string'
        && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(issue.id)
        && issue.repositoryId === repositoryId
        && Number.isSafeInteger(issue.number)
        && issue.number > 0
        && Number.isSafeInteger(issue.version)
        && issue.version > 0
        && typeof issue.title === 'string'
        && typeof issue.body === 'string'
        && states.includes(issue.state)
        && priorities.includes(issue.priority)
        && (issue.assigneeId === null || typeof issue.assigneeId === 'string')
        && (issue.dueDate === null || typeof issue.dueDate === 'string')
        && (issue.dueTimezone === null || typeof issue.dueTimezone === 'string');
}

function message(status: number): string {
    const messages: Record<number, string> = {
        401: 'Your session has expired.',
        403: 'You do not have permission for this operation.',
        404: 'This repository or issue is no longer available.',
        409: 'The request conflicts with another change. Refresh the issues before editing again.',
        419: 'Your session token has expired. Sign in again.',
        422: 'Check the issue fields and try again.',
        429: 'Too many requests. Wait before retrying.',
    };

    return messages[status] ?? 'The request could not be confirmed.';
}

export default function RepositoryIssues({
    repositoryId,
    canWrite,
    view,
    onNavigationStateChange,
}: Props) {
    const endpoint = `/workspace/repositories/${encodeURIComponent(repositoryId)}/issues`;

    const [issues, setIssues] = useState<Issue[]>([]);
    const [cursor, setCursor] = useState<string | null>(null);
    const [filter, setFilter] = useState<'all' | 'open' | State>('all');
    const [search, setSearch] = useState('');
    const [priorityFilter, setPriorityFilter] = useState('all');
    const [assigneeFilter, setAssigneeFilter] = useState('all');
    const [loading, setLoading] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [draft, setDraft] = useState<Draft | null>(null);
    const [initialDraft, setInitialDraft] = useState<Draft | null>(null);
    const [attempt, setAttempt] = useState<Attempt | null>(null);
    const [selected, setSelected] = useState<Issue | null>(null);
    const [denied, setDenied] = useState(false);
    const [members, setMembers] = useState<Assignee[]>([]);
    const [membersCursor, setMembersCursor] = useState<string | null>(null);
    const [membersLoading, setMembersLoading] = useState(false);
    const [membersError, setMembersError] = useState('');
    const [draggedIssue, setDraggedIssue] = useState<string | null>(null);
    const [dropTarget, setDropTarget] = useState<State | null>(null);
    const dragId = useRef<string | null>(null);
    const moveFocus = useRef<string | null>(null);
    const issueSection = useRef<HTMLElement | null>(null);
    const refreshButton = useRef<HTMLButtonElement | null>(null);
    const retryButton = useRef<HTMLButtonElement | null>(null);

    const readController = useRef<AbortController | null>(null);
    const writeController = useRef<AbortController | null>(null);
    const writeLock = useRef(false);
    const membersController = useRef<AbortController | null>(null);
    const dirty = draft !== null && JSON.stringify(draft) !== JSON.stringify(initialDraft);

    useEffect(() => {
        onNavigationStateChange?.(saving || attempt ? 'pending' : dirty ? 'dirty' : 'clean');
    }, [saving, attempt, dirty, onNavigationStateChange]);

    function discardDraft() {
        if (dirty && !window.confirm('Discard unsaved issue changes?')) return false;
        setDraft(null);
        return true;
    }

    async function load(nextCursor: string | null = null) {
        readController.current?.abort();

        const controller = new AbortController();
        readController.current = controller;

        setLoading(true);
        setError('');

        const params = new URLSearchParams({ limit: '100' });
        if (nextCursor) params.set('cursor', nextCursor);

        try {
            const response = await fetch(`${endpoint}?${params}`, {
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });

            if (controller.signal.aborted) return;

            if (!response.ok) {
                if ([401, 403, 404].includes(response.status)) {
                    setIssues([]);
                    setCursor(null);
                    setDraft(null);
                    setSelected(null);
                    setDenied(true);
                }

                throw new Error(message(response.status));
            }

            const result = await response.json() as {
                data: unknown[];
                nextCursor: string | null;
            };

            if (!Array.isArray(result.data)
                || !result.data.every(item => validIssue(item, repositoryId))
                || !(result.nextCursor === null || typeof result.nextCursor === 'string')) {
                throw new Error('Unexpected issue response.');
            }

            if (controller.signal.aborted) return;

            const items = result.data as Issue[];

            setIssues(previous => {
                const merged = new Map<string, Issue>();

                if (nextCursor) {
                    previous.forEach(issue => merged.set(issue.id, issue));
                }

                items.forEach(issue => merged.set(issue.id, issue));

                return [...merged.values()].sort((a, b) => a.number - b.number);
            });

            setCursor(result.nextCursor);
            setDenied(false);
        } catch (failure) {
            if (!controller.signal.aborted) {
                setError(failure instanceof Error ? failure.message : 'Issue loading failed.');
            }
        } finally {
            if (!controller.signal.aborted) setLoading(false);
        }
    }

    useEffect(() => {
        void load();

        return () => {
            readController.current?.abort();
            writeController.current?.abort();
        };
    }, [repositoryId]);

    async function loadMembers(nextCursor: string | null = null) {
        membersController.current?.abort();
        const controller = new AbortController();
        membersController.current = controller;
        setMembersLoading(true);
        setMembersError('');
        if (!nextCursor) {
            setMembers([]);
            setMembersCursor(null);
        }
        const params = new URLSearchParams({ limit: '100' });
        if (nextCursor) params.set('cursor', nextCursor);

        try {
            const response = await fetch(
                `/workspace/repositories/${encodeURIComponent(repositoryId)}/issue-assignees?${params}`, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    redirect: 'error',
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                }
            );
            if (controller.signal.aborted) return;
            if (!response.ok) {
                if ([401, 403, 404].includes(response.status)) {
                    readController.current?.abort();
                    setLoading(false);
                    setMembers([]);
                    setMembersCursor(null);
                    setIssues([]);
                    setCursor(null);
                    setSelected(null);
                    setDraft(null);
                    setDenied(true);
                    setError(message(response.status));
                }
                throw new Error(message(response.status));
            }
            const result = await response.json() as { data: unknown; nextCursor: unknown };
            if (!Array.isArray(result.data) || !result.data.every(validAssignee)
                || !(result.nextCursor === null || (typeof result.nextCursor === 'string' && uuid.test(result.nextCursor)))) {
                throw new Error('Unexpected repository member response.');
            }
            if (controller.signal.aborted) return;
            const items: Assignee[] = result.data;
            setMembers(previous => {
                const merged = new Map((nextCursor ? previous : []).map(member => [member.id, member]));
                items.forEach(member => merged.set(member.id, member));
                return [...merged.values()].sort((a, b) => Number(b.isSelf) - Number(a.isSelf) || a.id.localeCompare(b.id));
            });
            setMembersCursor(result.nextCursor);
        } catch (failure) {
            if (!controller.signal.aborted) {
                setMembersError(failure instanceof Error ? failure.message : 'Repository member loading failed.');
            }
        } finally {
            if (!controller.signal.aborted) setMembersLoading(false);
        }
    }

    async function submit(request: Attempt) {
        if (!canWrite || denied || writeLock.current) return;

        writeLock.current = true;
        setSaving(true);
        setError('');
        setNotice('');
        setAttempt(request);

        readController.current?.abort();
        setLoading(false);

        const controller = new AbortController();
        writeController.current = controller;
        const timeout = window.setTimeout(() => controller.abort(), 20000);

        try {
            const response = await fetch(request.url, {
                method: request.method,
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                signal: controller.signal,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': csrfToken(),
                    'Idempotency-Key': request.key,
                },
                body: request.body,
            });

            if (response.status !== (request.method === 'POST' ? 201 : 200)) {
                if ([400, 401, 403, 404, 409, 413, 415, 419, 422].includes(response.status)) {
                    setAttempt(null);

                    if ([401, 403, 404, 419].includes(response.status)) {
                        setIssues([]);
                        setCursor(null);
                        setSelected(null);
                        setDraft(null);
                        setDenied(true);
                    }

                    if (response.status === 409) {
                        setDraft(null);
                        setSelected(null);
                        void load();
                    }

                    if (response.status === 422 && request.kind === 'save') {
                        void loadMembers();
                    }
                    setError(response.status === 422
                        ? 'Check the issue fields and current assignee eligibility. A removed member must be unassigned or replaced.'
                        : message(response.status));
                    return;
                }

                throw new Error(message(response.status));
            }

            const result = await response.json() as { data: unknown };

            if (!validIssue(result.data, repositoryId)
                || (request.issueId !== null && result.data.id !== request.issueId)) {
                throw new Error('The server response could not be confirmed.');
            }

            const updated = result.data;

            setIssues(previous => [
                ...previous.filter(issue => issue.id !== updated.id),
                updated,
            ].sort((a, b) => a.number - b.number));

            setSelected(request.kind === 'move' ? null : updated);
            setDraft(null);
            setAttempt(null);
            setNotice(`Issue #${updated.number} saved.`);
        } catch {
            setError('The operation could not be confirmed. Retry the same request to avoid duplicate changes.');
        } finally {
            window.clearTimeout(timeout);
            writeLock.current = false;
            setSaving(false);
        }
    }

    function save(event: FormEvent) {
        event.preventDefault();

        if (!draft || attempt || !canWrite || denied) return;

        const title = draft.title.trim();

        if (!title || Array.from(title).length > 255
            || Array.from(draft.body).length > 65535) {
            setError('Check the title and description length.');
            return;
        }

        const assignee = draft.assigneeId.trim();
        const zone = draft.dueTimezone.trim();
        if ((assignee && !uuid.test(assignee)) || (draft.dueDate && !zone)) {
            setError('Select an assignee from the repository and enter a timezone for any due date.');
            return;
        }
        const body = {
            title,
            assigneeId: assignee || null,
            dueDate: draft.dueDate || null,
            dueTimezone: draft.dueDate ? zone : null,
            body: draft.body,
            priority: draft.priority,
            ...(draft.id ? {
                expectedVersion: draft.version,
                state: draft.state,
            } : {}),
        };

        void submit({
            url: draft.id ? `${endpoint}/${encodeURIComponent(draft.id)}` : endpoint,
            method: draft.id ? 'PATCH' : 'POST',
            body: JSON.stringify(body),
            key: crypto.randomUUID(),
            issueId: draft.id,
            kind: 'save',
        });
    }

    function move(issue: Issue, state: State, restoreFocus = false) {
        if (!canWrite || denied || attempt || draft || loading || writeLock.current || state === issue.state) return;

        moveFocus.current = restoreFocus ? issue.id : null;
        void submit({
            url: `${endpoint}/${encodeURIComponent(issue.id)}`,
            method: 'PATCH',
            body: JSON.stringify({ expectedVersion: issue.version, state }),
            key: crypto.randomUUID(),
            issueId: issue.id,
            kind: 'move',
        });
    }

    function edit(issue: Issue) {
        const values: Draft = {
            id: issue.id,
            version: issue.version,
            title: issue.title,
            body: issue.body,
            priority: issue.priority,
            state: issue.state,
            assigneeId: issue.assigneeId ?? '',
            dueDate: issue.dueDate ?? '',
            dueTimezone: issue.dueTimezone ?? '',
        };
        setInitialDraft(values);
        setDraft(values);
    }

    const issuePage = draft
        ? (draft.id ? 'edit' : 'create')
        : selected ? 'detail' : 'list';

    const busy = saving || attempt !== null;
    const writable = canWrite && !denied;
    const editing = draft !== null;

    // A card changing columns is remounted. Restore the keyboard location only
    // after the server outcome (and any conflict refresh) has settled.
    useEffect(() => {
        if (!moveFocus.current || saving || loading) return;
        if (view !== 'kanban' || issuePage !== 'list') {
            moveFocus.current = null;
            return;
        }
        if (attempt) {
            retryButton.current?.focus();
            return;
        }

        const target = issueSection.current?.querySelector<HTMLSelectElement>(
            `select[data-move-issue="${moveFocus.current}"]`
        );
        moveFocus.current = null;
        (target && !target.disabled ? target : refreshButton.current)?.focus();
    }, [saving, loading, issuePage, view, attempt]);

    useEffect(() => {
        if (editing && writable) {
            void loadMembers();
        } else {
            setMembers([]);
            setMembersCursor(null);
            setMembersLoading(false);
            setMembersError('');
        }

        return () => membersController.current?.abort();
    }, [repositoryId, editing, writable]);

    const visible = issues.filter(issue => {
        const matchesState = filter === 'all'
            || (filter === 'open' ? issue.state !== 'done' : issue.state === filter);

        const query = search.trim().toLowerCase();

        return matchesState
            && (priorityFilter === 'all' || issue.priority === priorityFilter)
            && (assigneeFilter === 'all' || (assigneeFilter === 'unassigned'
                ? issue.assigneeId === null : issue.assigneeId === assigneeFilter))
            && (!query
            || `${issue.title} ${issue.body} #${issue.number}`.toLowerCase().includes(query));
    });
    const assignees = [...new Set([
        ...issues.flatMap(issue => issue.assigneeId ? [issue.assigneeId] : []),
        ...(!['all', 'unassigned'].includes(assigneeFilter) ? [assigneeFilter] : []),
    ])];

    const canDrag = view === 'kanban' && writable && !busy && !draft && !loading;

    function clearDrag() {
        dragId.current = null;
        setDraggedIssue(null);
        setDropTarget(null);
    }

    function startDrag(event: DragEvent<HTMLElement>, issue: Issue) {
        if (!canDrag) { event.preventDefault(); return; }
        dragId.current = issue.id;
        setDraggedIssue(issue.id);
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', issue.id);
    }

    function dragOver(event: DragEvent<HTMLElement>, state: State) {
        const issue = issues.find(item => item.id === dragId.current);
        if (!canDrag || !issue || issue.state === state) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        setDropTarget(state);
    }

    function dropIssue(event: DragEvent<HTMLElement>, state: State) {
        if (!dragId.current) return;
        event.preventDefault();
        const issue = issues.find(item => item.id === dragId.current);
        clearDrag();
        if (canDrag && issue) move(issue, state);
    }

    function issueCard(issue: Issue) {
        return (
            <article className="pf-issue-card" key={issue.id} data-dragging={draggedIssue === issue.id || undefined}>
                {canDrag && <span className="pf-drag-handle" title="Drag to change status" aria-hidden="true" draggable onDragStart={event => startDrag(event, issue)} onDragEnd={clearDrag}>⠿</span>}
                <span className={`pf-issue-state pf-issue-state-${issue.state}`} aria-hidden="true">
                    {issue.state === 'done' ? '✓' : '○'}
                </span>
                <div className="pf-issue-card-content">
                    <button
                        type="button"
                        className="pf-issue-title"
                        disabled={busy || draft !== null}
                        onClick={() => setSelected(issue)}
                    >
                        {issue.title}
                    </button>
                    <div className="pf-issue-meta">
                        <span>#{issue.number}</span>
                        <span>{labels[issue.state]}</span>
                        <span className={`pf-priority pf-priority-${issue.priority}`}>
                            {issue.priority}
                        </span>
                        {issue.assigneeId && <span title={issue.assigneeId}>Assigned · {issue.assigneeId.slice(0, 8)}…</span>}
                        {issue.dueDate && <span>Due {issue.dueDate}</span>}
                    </div>
                    {view === 'kanban' && writable && (
                        <label className="pf-issue-move">
                            Move to
                            <select
                                value={issue.state}
                                aria-label={`Move to · issue #${issue.number}`}
                                data-move-issue={issue.id}
                                disabled={busy || draft !== null || loading}
                                onChange={event => move(issue, event.target.value as State, true)}
                            >
                                {states.map(state => (
                                    <option key={state} value={state}>{labels[state]}</option>
                                ))}
                            </select>
                        </label>
                    )}
                </div>
            </article>
        );
    }

    return (
        <section ref={issueSection} className="pf-issues" aria-label="Repository issues" aria-busy={loading || saving}>
            <div className="pf-issue-toolbar" hidden={issuePage !== 'list'}>
                <h2>{view === 'kanban' ? 'Project board' : 'Issues'}</h2>

                <button
                    ref={refreshButton}
                    className="forge-secondary"
                    type="button"
                    disabled={loading || busy || draft !== null}
                    onClick={() => {
                        setSelected(null);
                        setNotice('');
                        void load();
                    }}
                >
                    Refresh
                </button>

                {writable && (
                    <button
                        className="forge-primary"
                        type="button"
                        disabled={busy || loading || draft !== null}
                        onClick={() => {
                            setSelected(null);
                            setInitialDraft({ ...emptyDraft });
                            setDraft({ ...emptyDraft });
                        }}
                    >
                        + New issue
                    </button>
                )}
            </div>

            {error && <p className="forge-error" role="alert">{error}</p>}
            {notice && <p role="status">{notice}</p>}

            {attempt && !saving && (
                <button
                    type="button"
                    ref={retryButton}
                    className="forge-primary"
                    onClick={() => void submit(attempt)}
                >
                    Retry same request
                </button>
            )}

            {!canWrite && <p className="pf-issue-meta">Read-only repository access.</p>}

            {draft && writable && (
                <form className="pf-issue-editor pf-issue-compose-page" onSubmit={save}>
                                        <div className="pf-issue-page-heading">
                        <button
                            type="button"
                            className="forge-secondary"
                            disabled={busy}
                            onClick={() => { if (discardDraft()) setSelected(null); }}
                        >
                            Back to {view === 'kanban' ? 'board' : 'issues'}
                        </button>
                        <h2>{draft.id ? 'Edit issue' : 'Create a new issue'}</h2>
                        <p>Provide a clear title and a detailed description.</p>
                    </div>
                    <fieldset disabled={busy}>
                        <label>
                            Title
                            <input
                                required
                                maxLength={255}
                                value={draft.title}
                                onChange={event => setDraft({ ...draft, title: event.target.value })}
                            />
                        </label>
                        <label>
                            Description
                            <textarea
                                rows={8}
                                maxLength={65535}
                                value={draft.body}
                                onChange={event => setDraft({ ...draft, body: event.target.value })}
                            />
                        </label>
                        <label>
                            Priority
                            <select
                                value={draft.priority}
                                onChange={event => setDraft({ ...draft, priority: event.target.value as Priority })}
                            >
                                {priorities.map(priority => (
                                    <option key={priority} value={priority}>{priority}</option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Assignee (optional)
                            <select
                                value={draft.assigneeId}
                                onChange={event => setDraft({ ...draft, assigneeId: event.target.value })}
                                aria-describedby="pf-assignee-help"
                            >
                                <option value="">Unassigned</option>
                                {draft.assigneeId && !members.some(member => member.id === draft.assigneeId) && (
                                    <option value={draft.assigneeId}>Current assignee (not in loaded members) · {draft.assigneeId}</option>
                                )}
                                {members.map(member => (
                                    <option key={member.id} value={member.id}>
                                        {member.isSelf ? `You (${member.role})` : `${member.role} · ${member.id}`}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <p id="pf-assignee-help" className="pf-issue-meta">
                            Active repository members are identified by their Forge role and actor ID.
                        </p>
                        {membersLoading && <p role="status">Loading repository members…</p>}
                        {membersError && <p role="alert" className="forge-error">{membersError}</p>}
                        {(membersError || membersCursor) && <div className="pf-issue-actions">
                            {membersError && <button type="button" className="forge-secondary" disabled={membersLoading} onClick={() => void loadMembers()}>Retry members</button>}
                            {membersCursor && <button type="button" className="forge-secondary" disabled={membersLoading} onClick={() => void loadMembers(membersCursor)}>Load more members</button>}
                        </div>}
                        <label>
                            Due date (optional)
                            <input type="date" min="1000-01-01" max="9999-12-31" value={draft.dueDate} onChange={event => setDraft({ ...draft, dueDate: event.target.value, dueTimezone: event.target.value ? (draft.dueTimezone || Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC') : '' })} />
                        </label>
                        {draft.dueDate && <label>
                            Due timezone (IANA)
                            <input required maxLength={64} value={draft.dueTimezone} placeholder="Europe/Berlin" onChange={event => setDraft({ ...draft, dueTimezone: event.target.value })} />
                        </label>}
                        {draft.id && (
                            <label>
                                Status
                                <select
                                    value={draft.state}
                                    onChange={event => setDraft({ ...draft, state: event.target.value as State })}
                                >
                                    {states.map(state => (
                                        <option key={state} value={state}>{labels[state]}</option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <div className="pf-issue-actions">
                            <button type="submit" className="forge-primary">
                                {draft.id ? 'Save changes' : 'Create issue'}
                            </button>
                            <button
                                type="button"
                                className="forge-secondary"
                                onClick={discardDraft}
                            >
                                Cancel
                            </button>
                        </div>
                    </fieldset>
                </form>
            )}

            {selected && !draft && !denied && (
                <section className="pf-issue-detail-page" aria-label={`Issue ${selected.number}`}>
                    <div className="pf-issue-page-heading">
                        <button
                            type="button"
                            className="forge-secondary"
                            disabled={busy}
                            onClick={() => setSelected(null)}
                        >
                            Back to {view === 'kanban' ? 'board' : 'issues'}
                        </button>
                        <h2>{selected.title} <small>#{selected.number}</small></h2>
                    </div>
                    <p className="pf-issue-meta">
                        {labels[selected.state]} · {selected.priority} priority
                    </p>
                    <article className="pf-issue-description pf-issue-reading-surface">
                        <h3>Description</h3>
                        <div className="pf-issue-document">
                            {selected.body || 'No description provided.'}
                        </div>
                    </article>
                    {selected.assigneeId && <p>Assignee: {selected.assigneeId}</p>}
                    {selected.dueDate && <p>Due: {selected.dueDate} ({selected.dueTimezone})</p>}
                    <div className="pf-issue-actions">
                        {writable && (
                            <button
                                type="button"
                                className="forge-primary"
                                disabled={busy || loading}
                                onClick={() => edit(selected)}
                            >
                                Edit issue
                            </button>
                        )}
                        <button
                            type="button"
                            className="forge-secondary"
                            onClick={() => setSelected(null)}
                        >
                            Back to list
                        </button>
                    </div>
                </section>
            )}

            {!denied && issuePage === 'list' && (
                <>
                    <div className="pf-issue-filters">
                        <input
                            type="search"
                            aria-label="Search loaded issues"
                            placeholder="Search loaded issues"
                            value={search}
                            onChange={event => setSearch(event.target.value)}
                        />
                            <select
                                aria-label="Filter loaded issues by status"
                                value={filter}
                                onChange={event => setFilter(event.target.value as typeof filter)}
                            >
                                <option value="all">All issues</option>
                                <option value="open">Open issues</option>
                                <option value="todo">To do</option>
                                <option value="in_progress">In progress</option>
                                <option value="done">Closed issues</option>
                            </select>
                        <select aria-label="Filter loaded issues by priority" value={priorityFilter}
                            onChange={event => setPriorityFilter(event.target.value)}>
                            <option value="all">All priorities</option>
                            {priorities.map(priority => <option key={priority} value={priority}>{priority}</option>)}
                        </select>
                        <select aria-label="Filter loaded issues by assignee" value={assigneeFilter}
                            onChange={event => setAssigneeFilter(event.target.value)}>
                            <option value="all">All assignees</option>
                            <option value="unassigned">Unassigned</option>
                            {assignees.map(id => <option key={id} value={id}>{id}</option>)}
                        </select>
                        <button className="forge-secondary" type="button" onClick={() => {
                            setSearch(''); setFilter('all'); setPriorityFilter('all'); setAssigneeFilter('all');
                        }}>Clear filters</button>
                    </div>

                    <p className="pf-issue-meta">
                        Showing {visible.length} of {issues.length} loaded issues
                        {cursor ? ' — additional issues available' : ''}
                    </p>

                    {view === 'issues' ? (
                        <div className="pf-issue-list">
                            <div className="pf-issue-list-header">
                                {issues.filter(issue => issue.state !== 'done').length} open
                                {' / '}
                                {issues.filter(issue => issue.state === 'done').length} closed
                            </div>
                            {visible.map(issueCard)}
                            {!visible.length && !loading && (
                                <p className="pf-explorer-empty">No matching issues.</p>
                            )}
                        </div>
                    ) : (
                        <div className="pf-kanban" aria-label="Issue status board">
                            {states.map(state => {
                                const cards = visible.filter(issue => issue.state === state);

                                return (
                                    <section className="pf-kanban-column" key={state}
                                        data-drop-target={dropTarget === state || undefined}
                                        onDragOver={event => dragOver(event, state)}
                                        onDragLeave={event => {
                                            if (!(event.relatedTarget instanceof Node) || !event.currentTarget.contains(event.relatedTarget)) {
                                                setDropTarget(current => current === state ? null : current);
                                            }
                                        }}
                                        onDrop={event => dropIssue(event, state)}>
                                        <h3>{labels[state]} <span>{cards.length}</span></h3>
                                        {cards.map(issueCard)}
                                        {!cards.length && <p className="pf-issue-meta">No issues</p>}
                                    </section>
                                );
                            })}
                        </div>
                    )}

                    {loading && <p role="status">Loading issues...</p>}

                    {cursor && (
                        <button
                            type="button"
                            className="forge-secondary"
                            disabled={loading || busy || draft !== null}
                            onClick={() => void load(cursor)}
                        >
                            Load more issues
                        </button>
                    )}
                </>
            )}
        </section>
    );
}
