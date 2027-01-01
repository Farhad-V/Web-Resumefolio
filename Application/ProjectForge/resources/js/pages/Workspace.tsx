import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import ForgeShell from '../components/ForgeShell';
import RepositoryCreation from '../components/RepositoryCreation';
import GitCredentials from '../components/GitCredentials';
import type { PendingRepository } from '../lib/repositoryCreate';

type Repository = { id: string; displayName: string; role: 'reader' | 'writer' | 'owner' };
type Props = {
    appName: string;
    coreUrl: string;
    actorId: string;
    filters: { q: string };
    canCreateRepository?: boolean;
    gitCredentialsEnabled?: boolean;
    pendingRepositories?: PendingRepository[];
    repositories: { data: Repository[]; total: number; currentPage: number; lastPage: number; previousUrl: string | null; nextUrl: string | null };
};

export default function Workspace({ appName, coreUrl, actorId, filters, repositories, canCreateRepository = false, gitCredentialsEnabled = false, pendingRepositories = [] }: Props) {
    const [signedOut, setSignedOut] = useState(false);
    const emptyPage = repositories.total > 0 && repositories.data.length === 0;
    return (
        <ForgeShell appName={appName} coreUrl={coreUrl} signedIn onSignedOut={() => setSignedOut(true)}>
            <Head title={`Repositories · ${appName}`} />
            <nav aria-label="Breadcrumb" className="forge-breadcrumb"><a href={coreUrl}>Core</a><span aria-hidden="true">/</span><span>{appName}</span><span aria-hidden="true">/</span><span aria-current="page">Repositories</span></nav>
            <div className="forge-page-heading"><h1>Repositories</h1><p>Active repositories you currently have permission to access.</p></div>
            <div className="forge-workspace-grid">
                <section aria-label="Permitted repositories">
                    {canCreateRepository && <RepositoryCreation pendingRepositories={pendingRepositories} />}
                    <form action="/workspace" method="get" className="forge-filter">
                        <div><label htmlFor="repository-filter">Filter repositories</label><input id="repository-filter" name="q" type="search" maxLength={200} defaultValue={filters.q} key={filters.q} /></div>
                        <button className="forge-primary" type="submit">Filter</button>
                        {filters.q && <Link className="forge-text-link" href="/workspace">Clear filter</Link>}
                    </form>
                    <p className="forge-result-count" role="status">{repositories.total} {repositories.total === 1 ? 'repository' : 'repositories'}{filters.q ? ' matching your filter' : ' available'}</p>
                    {repositories.data.length > 0 ? <ul className="forge-repository-list">
                        {repositories.data.map(repository => <li key={repository.id} className="pf-repository-row">
    <div className="pf-repository-icon" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20V22H6.5A2.5 2.5 0 0 1 4 19.5V4.5A2.5 2.5 0 0 1 6.5 2Z" />
            <path d="M8 6H16M8 10H13" />
        </svg>
    </div>
    <div className="pf-repository-information">
        <h2 className="pf-repository-name">
    <a href={`/workspace/repositories/${encodeURIComponent(repository.id)}`}>
        {repository.displayName}
    </a>
</h2>
        <p className="pf-repository-meta">Active repository</p>
    </div>
    <span className="forge-role pf-repository-role">
        {{ reader: 'Reader', writer: 'Writer', owner: 'Owner' }[repository.role]}
    </span>
</li>)}
                    </ul> : <div className="forge-empty"><h2>{emptyPage ? 'No results on this page' : filters.q ? 'No repositories match your filter' : 'No permitted repositories'}</h2><p>{emptyPage ? 'Return to the first page to browse the current results.' : filters.q ? 'Try another name or clear the filter to see all permitted repositories.' : 'Repositories appear here when you have an active repository grant. Ask the repository owner if you expected access.'}</p>{emptyPage && <Link className="forge-text-link" href={`/workspace?q=${encodeURIComponent(filters.q)}`}>First page</Link>}</div>}
                    {!canCreateRepository && <p className="forge-session-note">Repository creation is not available in this installation. You can still work with repositories for which you have access.</p>}
                    {repositories.lastPage > 1 && !emptyPage && <nav aria-label="Repository pages" className="forge-pagination">
                        {repositories.previousUrl ? <Link className="forge-secondary" href={repositories.previousUrl}>Previous page</Link> : <span />}
                        <span>Page {repositories.currentPage} of {repositories.lastPage}</span>
                        {repositories.nextUrl ? <Link className="forge-secondary" href={repositories.nextUrl}>Next page</Link> : <span />}
                    </nav>}
                </section>
                <aside className="forge-context" aria-labelledby="forge-access-heading"><h2 id="forge-access-heading">Access context</h2><p>Your Core access was verified for this request. Each visit checks your current access again.</p><p>Your ProjectForge actor ID (share only with an intended repository owner):</p><code className="pf-own-actor-id">{actorId}</code><p>Repository roles apply to the listed projects. Git transfers use separate credentials and authorization.</p>{gitCredentialsEnabled === true && !signedOut && <p><a href="#git-credentials" className="forge-text-link">Manage Git credentials</a></p>}<a className="forge-text-link" href={coreUrl}>Return to Core</a><p className="forge-session-note">Signing out of ProjectForge keeps your Core session open.</p></aside>
            </div>
            {gitCredentialsEnabled === true && !signedOut && <GitCredentials key={actorId} actorId={actorId} />}
        </ForgeShell>
    );
}
