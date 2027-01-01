import { Head, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import ForgeShell from '../components/ForgeShell';
import RepositoryIssues from '../components/RepositoryIssues';
import RepositoryMembers from '../components/RepositoryMembers';
import RepositoryDocument from '../components/RepositoryDocument';

type RepositoryTab = 'files' | 'history' | 'issues' | 'kanban' | 'members';

type Entry = {
    path: string;
    name: string;
    kind: 'file' | 'directory' | 'symlink' | 'submodule';
    objectId: string;
    sizeBytes?: number;
    text?: string | null;
    contentState?: string;
};

function RepositoryEntryIcon({ kind }: { kind: Entry['kind'] }) {
    return (
        <svg
            className={`pf-entry-icon pf-entry-icon-${kind}`}
            width="20"
            height="20"
            viewBox="0 0 24 24"
            stroke="currentColor"
            strokeWidth="1.6"
            strokeLinecap="round"
            strokeLinejoin="round"
            fill="none"
            aria-hidden="true"
            focusable="false"
        >
            {kind === 'directory' ? (
                <path
                    d="M3 6a2 2 0 0 1 2-2h5l3 3h6a2 2 0 0 1 2 2v10H3z"
                    fill="currentColor"
                    fillOpacity=".15"
                />
            ) : kind === 'symlink' ? (
                <>
                    <path d="M10 13a4 4 0 0 0 6 0l4-4a4 4 0 0 0-6-6l-2 2" />
                    <path d="M14 11a4 4 0 0 0-6 0l-4 4a4 4 0 0 0 6 6l2-2" />
                </>
            ) : kind === 'submodule' ? (
                <>
                    <rect x="3" y="5" width="18" height="14" rx="2" />
                    <path d="m9 9 3 3-3 3m5 0h3" />
                </>
            ) : (
                <>
                    <path d="M5 3h9l5 5v13H5z" />
                    <path d="M14 3v5h5M8 13h8m-8 4h6" />
                </>
            )}
        </svg>
    );
}

type Commit = {
    id: string;
    parentIds: string[];
    subject: string;
    authoredAt: string;
};

type Content = {
    repositoryId: string;
    revision: string;
    path?: string;
    kind?: 'file' | 'directory';
    entries?: Entry[];
    commits?: Commit[];
};

type References = {
    repositoryId: string;
    defaultBranch: string | null;
    defaultRevision: string | null;
    branches: { name: string; revision: string }[];
    tags: { name: string; objectId: string; revision: string | null }[];
};

type Props = {
    appName: string;
    coreUrl: string;
    repository: {
        id: string;
        displayName: string;
        role: 'reader' | 'writer' | 'owner';
    };
    repositoryReadEnabled: boolean;
    gitCredentialsEnabled?: boolean;
};

export default function RepositoryDetail({
    appName,
    coreUrl,
    repository,
    repositoryReadEnabled,
    gitCredentialsEnabled = false,
}: Props) {
    const [tab, setTab] = useState<RepositoryTab>('files');
    const [input, setInput] = useState('');
    const [fileQuery, setFileQuery] = useState('');
    const fileFilter = useRef<HTMLInputElement>(null);
    const [references, setReferences] = useState<References | null>(null);
    const [referencesLoading, setReferencesLoading] = useState(false);
    const [referencesError, setReferencesError] = useState('');
    const [accessUnavailable, setAccessUnavailable] = useState(false);
    const [selectedRef, setSelectedRef] = useState('');
    const [refsRequest, setRefsRequest] = useState(0);
    const [revision, setRevision] = useState('');
    const [path, setPath] = useState('');
    const [data, setData] = useState<Content | null>(null);
    const [cursor, setCursor] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [restartRequired, setRestartRequired] = useState(false);
    const [requestId, setRequestId] = useState(0);
    const [pageCursor, setPageCursor] = useState<string | null>(null);
    const [historyCursors, setHistoryCursors] = useState<(string | null)[]>([]);
    const [issueNavigation, setIssueNavigation] = useState<'clean' | 'dirty' | 'pending'>('clean');
    const [navigationNotice, setNavigationNotice] = useState('');
    const signedOut = useRef(false);

    const confirmLeave = useCallback(() => {
        if (signedOut.current) return true;
        if (issueNavigation === 'pending') {
            setNavigationNotice('Resolve the pending issue request before leaving. Retry the same request if its outcome is unknown.');
            return false;
        }
        return issueNavigation !== 'dirty' || window.confirm('Discard unsaved issue changes?');
    }, [issueNavigation]);

    useEffect(() => {
        if (issueNavigation !== 'pending') setNavigationNotice('');
        if (issueNavigation === 'clean') return;
        const unload = (event: BeforeUnloadEvent) => {
            if (signedOut.current) return;
            event.preventDefault();
            event.returnValue = '';
        };
        const linkClick = (event: MouseEvent) => {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
            if (issueNavigation !== 'pending' || !link || event.ctrlKey || event.metaKey
                || event.shiftKey || event.altKey || link.getAttribute('target') === '_blank'
                || link.getAttribute('href')?.startsWith('#')) return;
            if (!confirmLeave()) {
                event.preventDefault();
                event.stopPropagation();
            }
        };
        window.addEventListener('beforeunload', unload);
        document.addEventListener('click', linkClick, true);
        const unsubscribe = router.on('before', event => {
            if (!confirmLeave()) event.preventDefault();
        });
        return () => {
            window.removeEventListener('beforeunload', unload);
            document.removeEventListener('click', linkClick, true);
            unsubscribe();
        };
    }, [issueNavigation, confirmLeave]);


    useEffect(() => {
        if (!repositoryReadEnabled) return;

        const controller = new AbortController();

        setReferencesLoading(true);
        setReferencesError('');
        setAccessUnavailable(true);
        setRestartRequired(false);
        setReferences(null);
        setFileQuery('');
        setSelectedRef('');
        setRevision('');
        setInput('');
        setPath('');
        setData(null);
        setCursor(null);
        setPageCursor(null);
        setHistoryCursors([]);
        setLoading(false);
        setError('');

        async function loadReferences() {
            try {
                const response = await fetch(
                    `/workspace/repositories/${encodeURIComponent(repository.id)}/content/refs`,
                    {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                        cache: 'no-store',
                        signal: controller.signal,
                    }
                );

                if (!response.ok) {
                    throw new Error(
                        response.status === 401
                            ? 'Your session has expired.'
                            : response.status === 403
                                ? 'Access denied.'
                                : 'Repository references could not be loaded.'
                    );
                }

                const result = await response.json() as {
                    data: References;
                    nextCursor: null;
                };

                const refs = result.data;

                if (
                    !refs ||
                    refs.repositoryId !== repository.id ||
                    !Array.isArray(refs.branches) ||
                    !Array.isArray(refs.tags) ||
                    result.nextCursor !== null
                ) {
                    throw new Error('Unexpected reference response.');
                }

                if (controller.signal.aborted) return;

                setReferences(refs);
                setAccessUnavailable(false);

                if (refs.defaultRevision) {
                    setRevision(refs.defaultRevision);
                    setInput(refs.defaultRevision);

                    if (refs.defaultBranch !== null) {
                        setSelectedRef(`branch:${refs.defaultBranch}`);
                    }
                }
            } catch (failure) {
                if (!controller.signal.aborted) {
                    setReferencesError(
                        failure instanceof Error
                            ? failure.message
                            : 'Reference discovery failed.'
                    );
                }
            } finally {
                if (!controller.signal.aborted) {
                    setReferencesLoading(false);
                }
            }
        }

        void loadReferences();

        return () => controller.abort();
    }, [repository.id, repositoryReadEnabled, refsRequest]);

    useEffect(() => {
        if (!repositoryReadEnabled || !revision || (tab !== 'files' && tab !== 'history')) return;

        const controller = new AbortController();
        const params = new URLSearchParams({ revision, limit: '25' });

        if (tab === 'files') params.set('path', path);
        if (pageCursor) params.set('cursor', pageCursor);

        const endpoint =
            `/workspace/repositories/${encodeURIComponent(repository.id)}` +
            `/content/${tab}?${params.toString()}`;

        setLoading(true);
        setError('');

        async function load() {
            try {
                const response = await fetch(endpoint, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                    cache: 'no-store',
                });

                if (controller.signal.aborted) return;

                if (!response.ok) {
                    const messages: Record<number, string> = {
                        401: 'Your session has expired.',
                        403: 'Access denied.',
                        404: 'Repository content not found.',
                        409: 'The pagination cursor is no longer valid.',
                        422: 'Invalid revision, path or unsupported content.',
                        429: 'Too many requests. Try again later.',
                        503: 'Repository storage is currently unavailable.',
                    };

                    if ([401, 403, 404, 503].includes(response.status)) {
                        setAccessUnavailable(true);
                        setReferences(null);
                        setSelectedRef('');
                        setRevision('');
                        setInput('');
                        setPath('');
                        setData(null);
                        setCursor(null);
                        setPageCursor(null);
                        setHistoryCursors([]);
                        setFileQuery('');
                        setRestartRequired(false);
                        setError(messages[response.status]);
                        return;
                    }

                    throw new Error(
                        messages[response.status] ??
                        'Repository content could not be loaded.'
                    );
                }

                const result = await response.json() as {
                    data: Content;
                    nextCursor: string | null;
                };

                if (
                    !result.data ||
                    result.data.repositoryId !== repository.id ||
                    result.data.revision !== revision ||
                    (result.nextCursor !== null && typeof result.nextCursor !== 'string') ||
                    (tab === 'files' && (
                        result.data.path !== path ||
                        (result.data.kind !== 'file' && result.data.kind !== 'directory') ||
                        !Array.isArray(result.data.entries) ||
                        (result.data.kind === 'file' && (
                            result.data.entries.length !== 1 || result.data.entries[0]?.path !== path
                        ))
                    )) ||
                    (tab === 'history' && !Array.isArray(result.data.commits))
                ) {
                    throw new Error('Unexpected repository response.');
                }

                if (controller.signal.aborted) return;

                setData(previous => {
                    if (tab === 'history' || !pageCursor || !previous) return result.data;

                    return {
                        ...result.data,
                        entries: [
                            ...(previous.entries ?? []),
                            ...(result.data.entries ?? []),
                        ],
                        commits: [
                            ...(previous.commits ?? []),
                            ...(result.data.commits ?? []),
                        ],
                    };
                });

                setCursor(result.nextCursor);
                setRestartRequired(false);
            } catch (failure) {
                if (!controller.signal.aborted) {
                    setData(null);
                    setCursor(null);
                    setHistoryCursors([]);
                    setRestartRequired(true);
                    setError(
                        failure instanceof Error
                            ? failure.message
                            : 'Repository request failed.'
                    );
                }
            } finally {
                if (!controller.signal.aborted) setLoading(false);
            }
        }

        void load();

        return () => controller.abort();
    }, [
        repository.id,
        repositoryReadEnabled,
        revision,
        tab,
        path,
        pageCursor,
        requestId,
    ]);

    function resetPage() {
        setRestartRequired(false);
        setFileQuery('');
        setData(null);
        setCursor(null);
        setPageCursor(null);
        setHistoryCursors([]);
        setError('');
    }

    function selectReference(value: string) {
        if (!references) return;

        const branch = references.branches.find(
            item => `branch:${item.name}` === value
        );

        const tag = references.tags.find(
            item => `tag:${item.name}` === value
        );

        const nextRevision = branch?.revision ?? tag?.revision;

        if (!nextRevision) return;

        resetPage();
        setSelectedRef(value);
        setRevision(nextRevision);
        setInput(nextRevision);
        setPath('');
        setRequestId(previous => previous + 1);
    }

    function openRevision(event: FormEvent) {
        event.preventDefault();
        if (accessUnavailable) return;

        const value = input.trim().toLowerCase();

        if (!/^(?:[a-f0-9]{40}|[a-f0-9]{64})$/.test(value)) {
            setError('Enter a complete 40- or 64-character Git commit hash.');
            return;
        }

        resetPage();
        setPath('');
        setSelectedRef('');
        setRevision(value);
        setRequestId(previous => previous + 1);
    }

    function navigate(nextPath: string) {
        resetPage();
        setPath(nextPath);
        setRequestId(previous => previous + 1);
    }

    function selectTab(nextTab: RepositoryTab) {
        if (tab === nextTab) return;
        const leavingIssues = (tab === 'issues' || tab === 'kanban')
            && nextTab !== 'issues' && nextTab !== 'kanban';
        if (leavingIssues && !confirmLeave()) return;
        if (leavingIssues) setIssueNavigation('clean');

        resetPage();
        setTab(nextTab);
    }

    const loadedEntries = data?.kind === 'directory' ? (data.entries ?? []) : [];
    const normalizedFileQuery = fileQuery.trim().toLowerCase();
    const matchingEntries = loadedEntries.filter(entry =>
        entry.name.toLowerCase().includes(normalizedFileQuery)
    );

    const repositoryNavigation = (
        <section
            className="pf-repository-navigation"
            aria-label="Repository workspace"
        >
            <div className="pf-repository-breadcrumb">
                <svg
                    width="22"
                    height="22"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.7"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    aria-hidden="true"
                >
                    <path d="M5 4h14v16H5zM8 4v16M11 8h5" />
                </svg>

                <a href="/workspace">Repositories</a>
                <span aria-hidden="true">/</span>
                <strong>{repository.displayName}</strong>

                <span className="forge-role">
                    {repository.role}
                </span>
            </div>

            <nav
                className="pf-explorer-tabs pf-repository-tabs"
                aria-label="Repository navigation"
            >
                <button
                    type="button"
                    aria-pressed={tab === 'files'}
                    onClick={() => selectTab('files')}
                >
                    <svg width="19" height="19" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" strokeWidth="1.7"
                        strokeLinecap="round" strokeLinejoin="round"
                        aria-hidden="true">
                        <path d="m8 6-6 6 6 6m8-12 6 6-6 6" />
                    </svg>
                    Code
                </button>

                <button
                    type="button"
                    aria-pressed={tab === 'issues'}
                    onClick={() => selectTab('issues')}
                >
                    <svg width="19" height="19" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" strokeWidth="1.7"
                        strokeLinecap="round"
                        aria-hidden="true">
                        <circle cx="12" cy="12" r="9" />
                        <path d="M12 7v5m0 4h.01" />
                    </svg>
                    Issues
                </button>

                <button
                    type="button"
                    aria-pressed={tab === 'kanban'}
                    onClick={() => selectTab('kanban')}
                >
                    <svg width="19" height="19" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" strokeWidth="1.7"
                        strokeLinejoin="round"
                        aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2" />
                        <path d="M9 4v16m6-16v16" />
                    </svg>
                    Projects
                </button>

                <button
                    type="button"
                    aria-pressed={tab === 'history'}
                    onClick={() => selectTab('history')}
                >
                    <svg width="19" height="19" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" strokeWidth="1.7"
                        strokeLinecap="round"
                        aria-hidden="true">
                        <path d="M2 12h5m10 0h5" />
                        <circle cx="12" cy="12" r="5" />
                    </svg>
                    Commits
                </button>
                {repository.role === 'owner' && <button type="button" aria-pressed={tab === 'members'} onClick={() => selectTab('members')}>
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
                        <circle cx="9" cy="8" r="3" /><path d="M3 19v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 5" />
                    </svg>
                    Access
                </button>}
            </nav>
        </section>
    );

    return (
        <ForgeShell
            appName={appName}
            coreUrl={coreUrl}
            signedIn
            repositoryNavigation={repositoryNavigation}
            beforeLeave={confirmLeave}
            onSignedOut={() => { signedOut.current = true; }}
        >
            <Head title={repository.displayName} />
            {navigationNotice && <p role="alert" className="forge-error">{navigationNotice}</p>}

            <div className="pf-repository-content-heading">
                <div className="pf-repository-title">
                    <svg width="26" height="26" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor"
                        strokeWidth="1.7" strokeLinecap="round"
                        strokeLinejoin="round" aria-hidden="true">
                        <path d="M5 4h14v16H5zM8 4v16M11 8h5" />
                    </svg>
                    <h1>{repository.displayName}</h1>
                </div>

                <span className="forge-role">
                    {repository.role}
                </span>
            </div>

            {gitCredentialsEnabled === true && <aside className="pf-credential-guidance" aria-label="Git credential guidance">
                <h2>Git credentials</h2>
                <p>Manage account-level credentials in the <a className="forge-text-link" href="/workspace#git-credentials">Git credentials section</a>. A credential does not grant repository access. Your current repository role is {repository.role}; the credential access ceiling and current grant are checked separately. Credential issuance does not confirm that Git is available.</p>
            </aside>}
            <div className={tab === 'files'
                ? 'pf-repository-content-grid'
                : 'pf-repository-content-single'}>

                <div className="pf-explorer">


                {tab === 'members' && repository.role === 'owner' ? (
                    <RepositoryMembers key={repository.id} repositoryId={repository.id} />
                ) : tab === 'issues' || tab === 'kanban' ? (
                    <RepositoryIssues
                        key={repository.id}
                        repositoryId={repository.id}
                        canWrite={repository.role !== 'reader'}
                        view={tab}
                        onNavigationStateChange={setIssueNavigation}
                    />
                ) : !repositoryReadEnabled ? (
                    <div className="pf-explorer-empty">
                        Repository content access is disabled.
                    </div>
                ) : (
                    <>
                        {tab === 'history' && <h2 className="pf-history-heading">Commits</h2>}

                        <div className="pf-reference-toolbar">
                            <label htmlFor="pf-reference">Branch or tag</label>

                            <select
                                id="pf-reference"
                                value={selectedRef}
                                disabled={referencesLoading || !references}
                                onChange={event => selectReference(event.target.value)}
                            >
                                <option value="">
                                    {referencesLoading
                                        ? 'Loading references...'
                                        : 'Select branch or tag'}
                                </option>

                                <optgroup label="Branches">
                                    {references?.branches.map(branch => (
                                        <option
                                            key={branch.name}
                                            value={`branch:${branch.name}`}
                                        >
                                            {branch.name}
                                            {branch.name === references.defaultBranch
                                                ? ' (default)'
                                                : ''}
                                        </option>
                                    ))}
                                </optgroup>

                                <optgroup label="Tags">
                                    {references?.tags.map(tag => (
                                        <option
                                            key={tag.name}
                                            value={`tag:${tag.name}`}
                                            disabled={tag.revision === null}
                                        >
                                            {tag.name}
                                        </option>
                                    ))}
                                </optgroup>
                            </select>

                            <button
                                type="button"
                                className="forge-secondary"
                                disabled={referencesLoading}
                                onClick={() => setRefsRequest(previous => previous + 1)}
                            >
                                Refresh
                            </button>

                            {references && (
                                <small>
                                    {references.branches.length} branches
                                    {' / '}
                                    {references.tags.length} tags
                                </small>
                            )}
                        </div>

                        {referencesError && (
                            <p role="alert" className="forge-error">
                                {referencesError}
                            </p>
                        )}

                        <form className="pf-explorer-revision" onSubmit={openRevision}>
                            <label htmlFor="pf-revision">Git revision</label>
                            <input
                                id="pf-revision"
                                value={input}
                                onChange={event => setInput(event.target.value)}
                                placeholder="Full commit hash"
                                maxLength={64}
                                spellCheck={false}
                                disabled={referencesLoading || accessUnavailable}
                                required
                            />
                            <button className="forge-primary" type="submit" disabled={referencesLoading || accessUnavailable}>
                                Browse
                            </button>
                        </form>

                        {error && <p role="alert" className="forge-error">{error}</p>}

                        {!revision && (
                            <div className="pf-explorer-empty" role="status">
                                {referencesLoading
                                    ? 'Discovering repository references...'
                                    : accessUnavailable
                                        ? 'Repository access could not be confirmed. Refresh references to check access again.'
                                    : references &&
                                      !references.defaultRevision &&
                                      references.branches.length === 0 &&
                                      references.tags.length === 0
                                        ? 'This repository has no commits yet.'
                                        : 'Select a branch, tag or enter a commit hash.'}
                            </div>
                        )}

                        {revision && (
                            <div className="pf-explorer-panel" aria-busy={loading}>
                                <div className="pf-explorer-toolbar">
                                    <code title={revision}>{revision.slice(0, 12)}</code>

                                    {tab === 'files' && (
                                        <button type="button" className="forge-secondary" onClick={() => selectTab('history')}>Commits</button>
                                    )}

                                    {tab === 'files' && (
                                        <nav aria-label="File path">
                                            <button type="button" onClick={() => navigate('')}>
                                                Root
                                            </button>
                                            {path.split('/').filter(Boolean).map((part, index, parts) => (
                                                <span key={index}>
                                                    {' / '}
                                                    <button
                                                        type="button"
                                                        onClick={() => navigate(parts.slice(0, index + 1).join('/'))}
                                                    >
                                                        {part}
                                                    </button>
                                                </span>
                                            ))}
                                        </nav>
                                    )}
                                </div>

                                {loading && <p role="status" className="pf-explorer-empty">Loading repository content...</p>}

                                {tab === 'files' && data?.kind === 'directory' && (
                                    <div className="pf-explorer-files">

                                        <div className="pf-file-filter">
                                            <svg
                                                width="18"
                                                height="18"
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="1.8"
                                                strokeLinecap="round"
                                                aria-hidden="true"
                                            >
                                                <circle cx="10.5" cy="10.5" r="6.5" />
                                                <path d="m16 16 5 5" />
                                            </svg>

                                            <input
                                                type="search"
                                                aria-label="Filter loaded files"
                                                aria-describedby="pf-file-filter-status"
                                                ref={fileFilter}
                                                placeholder="Filter loaded files..."
                                                value={fileQuery}
                                                onChange={event => setFileQuery(event.target.value)}
                                                autoComplete="off"
                                                spellCheck={false}
                                            />

                                            {fileQuery && (
                                                <button
                                                    type="button"
                                                    className="forge-secondary"
                                                    onClick={() => {
                                                        setFileQuery('');
                                                        fileFilter.current?.focus();
                                                    }}
                                                >
                                                    Clear
                                                </button>
                                            )}
                                        </div>

                                        <p id="pf-file-filter-status" className="pf-file-filter-status" role="status">
                                            {normalizedFileQuery
                                                ? `${matchingEntries.length} of ${loadedEntries.length} loaded entries match.`
                                                : `${loadedEntries.length} loaded ${loadedEntries.length === 1 ? 'entry' : 'entries'}.`}
                                            {cursor && ' More entries are available. Load more to include them.'}
                                        </p>

                                        <div className="pf-file-table-heading">
                                            <span>Name</span>
                                            <span>Type</span>
                                        </div>
                                        {path && (
                                            <button
                                                className="pf-explorer-row"
                                                aria-label="Parent directory"
                                                onClick={() => navigate(path.split('/').slice(0, -1).join('/'))}
                                            >
                                                ../
                                            </button>
                                        )}

                                        {matchingEntries.map(entry => (
                                            <div className="pf-explorer-row" key={entry.path}>
                                                <RepositoryEntryIcon kind={entry.kind} />
                                                {entry.kind === 'directory' || entry.kind === 'file' ? (
                                                    <button type="button" onClick={() => navigate(entry.path)}>
                                                        {entry.name}
                                                    </button>
                                                ) : (
                                                    <span>{entry.name}</span>
                                                )}
                                                <small>{entry.kind}</small>
                                            </div>
                                        ))}

                                        {normalizedFileQuery && loadedEntries.length > 0 && matchingEntries.length === 0 && (
                                            <p className="pf-explorer-empty">
                                                No matching entries among loaded files.
                                            </p>
                                        )}

                                        {!data.entries?.length && (
                                            <p className="pf-explorer-empty">No entries.</p>
                                        )}
                                    </div>
                                )}

                                {tab === 'files' && data?.kind === 'file' &&
                                    (data.entries ?? []).map(entry => (
                                        <div key={entry.path}>
                                            <div className="pf-explorer-toolbar">
                                                <strong>{entry.name}</strong>
                                                <small>{entry.sizeBytes ?? 0} bytes</small>
                                            </div>
                                            {entry.contentState === 'inline' && typeof entry.text === 'string' ? (
                                                <RepositoryDocument key={`${revision}:${entry.path}`} name={entry.name} text={entry.text} />
                                            ) : (
                                                <p className="pf-explorer-empty">
                                                    Inline preview unavailable: {entry.contentState ?? 'unsupported content'}.
                                                </p>
                                            )}
                                        </div>
                                    ))
                                }

                                {tab === 'history' && data && (
                                    <div>
                                        {(data.commits ?? []).map(commit => (
                                            <div className="pf-explorer-commit" key={commit.id}>
                                                <strong>{commit.subject}</strong>
                                                <small>{commit.authoredAt}</small>
                                                <button
                                                    type="button"
                                                    className="forge-secondary"
                                                    onClick={() => {
                                                        resetPage();
                                                        setSelectedRef('');
                                                        setRevision(commit.id);
                                                        setInput(commit.id);
                                                        setTab('files');
                                                        setPath('');
                                                    }}
                                                >
                                                    Browse files · {commit.id.slice(0, 12)}
                                                </button>
                                            </div>
                                        ))}

                                        {!data.commits?.length && (
                                            <p className="pf-explorer-empty">No commits returned.</p>
                                        )}
                                    </div>
                                )}

                                {tab === 'history' && data && (cursor || historyCursors.length > 0) && (
                                    <nav className="pf-explorer-toolbar pf-commit-pagination" aria-label="Commit history pagination">
                                        <button type="button" className="forge-secondary"
                                            disabled={loading || historyCursors.length === 0}
                                            onClick={() => {
                                                setPageCursor(historyCursors[historyCursors.length - 1] ?? null);
                                                setHistoryCursors(previous => previous.slice(0, -1));
                                                setData(null);
                                                setCursor(null);
                                            }}>Newer</button>
                                        <span>Page {historyCursors.length + 1}</span>
                                        <button type="button" className="forge-secondary"
                                            disabled={loading || !cursor}
                                            onClick={() => {
                                                setHistoryCursors(previous => [...previous, pageCursor]);
                                                setPageCursor(cursor);
                                                setData(null);
                                                setCursor(null);
                                            }}>Older</button>
                                    </nav>
                                )}

                                {tab === 'files' && cursor && (
                                    <div className="pf-explorer-toolbar">
                                        <button
                                            className="forge-secondary"
                                            disabled={loading}
                                            onClick={() => {
                                                setPageCursor(cursor);
                                                setRequestId(previous => previous + 1);
                                            }}
                                        >
                                            Load more
                                        </button>
                                    </div>
                                )}

                                {error && (
                                    <div className="pf-explorer-toolbar">
                                        <button
                                            className="forge-secondary"
                                            onClick={() => {
                                                if (restartRequired) resetPage();
                                                setRequestId(previous => previous + 1);
                                            }}
                                        >
                                            {restartRequired ? 'Retry from first page' : 'Retry'}
                                        </button>
                                    </div>
                                )}
                            </div>
                        )}
                    </>
                )}
                </div>

                {tab === 'files' && (
                    <aside
                        className="pf-repository-about"
                        aria-labelledby="pf-about-heading"
                    >
                        <h2 id="pf-about-heading">About</h2>

                        <p className="pf-about-name">
                            {repository.displayName}
                        </p>

                        <dl className="pf-about-details">
                            <div>
                                <dt>Access role</dt>
                                <dd>{repository.role}</dd>
                            </div>

                            <div>
                                <dt>Default branch</dt>
                                <dd>
                                    {referencesLoading
                                        ? 'Loading...'
                                        : references?.defaultBranch
                                            ?? 'Not available'}
                                </dd>
                            </div>

                            <div>
                                <dt>Branches</dt>
                                <dd>{references?.branches.length ?? '—'}</dd>
                            </div>

                            <div>
                                <dt>Tags</dt>
                                <dd>{references?.tags.length ?? '—'}</dd>
                            </div>
                        </dl>

                        <div className="pf-about-links">
                            {repositoryReadEnabled && (
                                <button
                                    type="button"
                                    onClick={() => selectTab('history')}
                                >
                                    Commit history
                                </button>
                            )}

                            <button
                                type="button"
                                onClick={() => selectTab('issues')}
                            >
                                Repository issues
                            </button>

                            <button
                                type="button"
                                onClick={() => selectTab('kanban')}
                            >
                                Project board
                            </button>

                            <a href="/workspace">
                                All repositories
                            </a>
                        </div>
                    </aside>
                )}
            </div>
        </ForgeShell>
    );
}
