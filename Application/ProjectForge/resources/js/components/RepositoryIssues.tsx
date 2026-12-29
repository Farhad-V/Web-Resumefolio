import { useEffect, useRef, useState, type FormEvent } from 'react';

type State = 'todo' | 'in_progress' | 'done';
type Priority = 'low' | 'normal' | 'high';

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
    dueDate: string;
    dueTimezone: string;
};

type Attempt = {
    url: string;
    method: 'POST' | 'PATCH';
    body: string;
    key: string;
    issueId: string | null;
};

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

    const readController = useRef<AbortController | null>(null);
    const writeController = useRef<AbortController | null>(null);
    const writeLock = useRef(false);
    const dirty = draft !== null && JSON.stringify(draft) !== JSON.stringify(initialDraft);

    useEffect(() => {
        onNavigationStateChange?.(saving || attempt ? 'pending' : dirty ? 'dirty' : 'clean');
    }, [saving, attempt, dirty, onNavigationStateChange]);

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

                    setError(message(response.status));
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

            setSelected(updated);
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

        const body = {
            title,
            body: draft.body,
            priority: draft.priority,
            dueDate: draft.dueDate || null,
            dueTimezone: draft.dueTimezone || null,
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
        });
    }

    function move(issue: Issue, state: State) {
        if (!canWrite || denied || attempt || draft || state === issue.state) return;

        void submit({
            url: `${endpoint}/${encodeURIComponent(issue.id)}`,
            method: 'PATCH',
            body: JSON.stringify({ expectedVersion: issue.version, state }),
            key: crypto.randomUUID(),
            issueId: issue.id,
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
            dueDate: issue.dueDate ?? '',
            dueTimezone: issue.dueTimezone ?? '',
        };
        setInitialDraft(values);
        setDraft(values);
    }

    const busy = saving || attempt !== null;
    const writable = canWrite && !denied;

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
    const assignees = [...new Set(issues.flatMap(issue => issue.assigneeId ? [issue.assigneeId] : []))];

    function issueCard(issue: Issue) {
        return (
            <article className="pf-issue-card" key={issue.id}>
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
                        {issue.dueDate && <span>Due {issue.dueDate} ({issue.dueTimezone})</span>}
                    </div>
                    {view === 'kanban' && writable && (
                        <label className="pf-issue-move">
                            Move to
                            <select
                                value={issue.state}
                                disabled={busy || draft !== null || loading}
                                onChange={event => move(issue, event.target.value as State)}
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
        <section className="pf-issues" aria-label="Repository issues" aria-busy={loading || saving}>
            <div className="pf-issue-toolbar">
                <h2>{view === 'kanban' ? 'Project board' : 'Issues'}</h2>

                <button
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
                        New issue
                    </button>
                )}
            </div>

            {error && <p className="forge-error" role="alert">{error}</p>}
            {notice && <p role="status">{notice}</p>}

            {attempt && !saving && (
                <button
                    type="button"
                    className="forge-primary"
                    onClick={() => void submit(attempt)}
                >
                    Retry same request
                </button>
            )}

            {!canWrite && <p className="pf-issue-meta">Read-only repository access.</p>}

            {draft && writable && (
                <form className="pf-issue-editor" onSubmit={save}>
                    <h3>{draft.id ? 'Edit issue' : 'New issue'}</h3>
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
                        <label>
                            Due date
                            <input
                                type="date"
                                min="1000-01-01"
                                max="9999-12-31"
                                value={draft.dueDate}
                                required={Boolean(draft.dueTimezone)}
                                onChange={event => setDraft({ ...draft, dueDate: event.target.value })}
                                aria-describedby="pf-due-help"
                            />
                        </label>
                        <label>
                            Due timezone
                            <input
                                value={draft.dueTimezone}
                                maxLength={64}
                                required={Boolean(draft.dueDate)}
                                placeholder="Europe/Berlin"
                                list="pf-due-zones"
                                onChange={event => setDraft({ ...draft, dueTimezone: event.target.value })}
                                aria-describedby="pf-due-help"
                            />
                        </label>
                        <datalist id="pf-due-zones">
                            {['UTC', 'Europe/Berlin', 'Europe/London', 'America/New_York', 'Asia/Tehran'].map(zone => <option key={zone} value={zone} />)}
                        </datalist>
                        <p id="pf-due-help">Set both a date and an IANA timezone, or clear both to remove the due date.</p>
                        <div className="pf-issue-actions">
                            <button type="submit" className="forge-primary">
                                {draft.id ? 'Save changes' : 'Create issue'}
                            </button>
                            <button
                                type="button"
                                className="forge-secondary"
                                onClick={() => {
                                    if (!dirty || window.confirm('Discard unsaved issue changes?')) setDraft(null);
                                }}
                            >
                                Cancel
                            </button>
                        </div>
                    </fieldset>
                </form>
            )}

            {selected && !draft && !denied && (
                <section className="pf-issue-editor" aria-label={`Issue ${selected.number}`}>
                    <h3>{selected.title} <small>#{selected.number}</small></h3>
                    <p className="pf-issue-meta">
                        {labels[selected.state]} · {selected.priority} priority
                    </p>
                    <div className="pf-issue-description">
                        {selected.body || 'No description provided.'}
                    </div>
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
                            Close details
                        </button>
                    </div>
                </section>
            )}

            {!denied && (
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
                        <select
                            aria-label="Filter loaded issues by priority"
                            value={priorityFilter}
                            onChange={event => setPriorityFilter(event.target.value)}
                        >
                            <option value="all">All priorities</option>
                            {priorities.map(priority => <option key={priority} value={priority}>{priority}</option>)}
                        </select>
                        <select
                            aria-label="Filter loaded issues by assignee"
                            value={assigneeFilter}
                            onChange={event => setAssigneeFilter(event.target.value)}
                        >
                            <option value="all">All assignees</option>
                            <option value="unassigned">Unassigned</option>
                            {assignees.map(id => <option key={id} value={id}>{id}</option>)}
                        </select>
                        <button className="forge-secondary" type="button" onClick={() => {
                            setSearch(''); setFilter('all'); setPriorityFilter('all'); setAssigneeFilter('all');
                        }}>Clear filters</button>
                    </div>

                    <p className="pf-issue-meta" role="status">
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
                        <div className="pf-kanban">
                            {states.map(state => {
                                const cards = visible.filter(issue => issue.state === state);

                                return (
                                    <section className="pf-kanban-column" key={state}>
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
