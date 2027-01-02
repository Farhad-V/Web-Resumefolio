import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type MouseEvent, type ReactNode } from 'react';
import useWorkspaceMotion from './useWorkspaceMotion';

export type WorkspaceContext = {
    accountLabel: string;
    canAdmin: boolean;
    forge: { state: 'not_entitled' | 'unavailable' | 'available'; url: string | null };
};

const navigation = [
    { href: '/workspace', label: 'Overview', matches: (path: string) => path === '/workspace' },
    { href: '/profile', label: 'Private profile', matches: (path: string) => path === '/profile' || path.startsWith('/profiles/') },
    { href: '/workspace/resumes', label: 'Resumes', matches: (path: string) => path === '/workspace/resumes' || path.startsWith('/workspace/resumes/') || (path.startsWith('/resumes/') && !path.includes('/submission-contexts')) },
    { href: '/workspace/media', label: 'My Files', matches: (path: string) => path === '/workspace/media' },
    { href: '/workspace/applications', label: 'Applications', matches: (path: string) => path === '/workspace/applications' || path.startsWith('/workspace/applications/') || path.startsWith('/applications/') || (path.startsWith('/resumes/') && path.includes('/submission-contexts')) },
    { href: '/workspace/projectforge', label: 'ProjectForge', matches: (path: string) => path === '/workspace/projectforge' },
    { href: '/account', label: 'Account & security', matches: (path: string) => path === '/account' || path.startsWith('/accounts/') || path.startsWith('/security/') },
];

export default function WorkspaceShell({ children }: { children: ReactNode }) {
    const page = usePage<{ workspace: WorkspaceContext | null }>();
    const context = page.props.workspace;
    const { paused, systemReduced, toggleMotion } = useWorkspaceMotion();
    const path = page.url.split('?')[0];
    const [busy, setBusy] = useState(false);
    const [navigating, setNavigating] = useState(false);
    const [failed, setFailed] = useState(false);
    const content = useRef<HTMLDivElement>(null);
    const lastUrl = useRef(page.url);
    useEffect(() => {
        const start = router.on('start', event => { setBusy(true); setNavigating(event.detail.visit.method === 'get'); setFailed(false); });
        const finish = router.on('finish', () => { setBusy(false); setNavigating(false); });
        const network = router.on('networkError', event => { event.preventDefault(); setFailed(true); });
        const http = router.on('httpException', event => { event.preventDefault(); setFailed(true); });
        return () => { start(); finish(); network(); http(); };
    }, []);
    useEffect(() => {
        if (lastUrl.current !== page.url) {
            // A page may opt its newly received feedback into destination focus.
            // Otherwise retain the usual workspace navigation focus.
            const region = content.current;
            const target = region?.querySelector<HTMLElement>('[data-workspace-feedback][role="alert"]')
                ?? region?.querySelector<HTMLElement>('[data-workspace-feedback][role="status"]')
                ?? region;
            target?.focus();
            lastUrl.current = page.url;
        }
    }, [page.url]);
    if (!context) return <>{children}</>;
    function skipToContent(event: MouseEvent<HTMLAnchorElement>) {
        const target = content.current;
        if (!target || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        // Own this in-page jump so delayed router hash scrolling cannot undo Tab.
        event.preventDefault();
        target.focus({ preventScroll: true });
        target.scrollIntoView({ block: 'start', inline: 'nearest', behavior: 'instant' });
    }
    function links() {
        return <nav aria-label="Workspace"><ul>{navigation.map(item => <li key={item.href}>
            <Link href={item.href} aria-current={item.matches(path) ? 'page' : undefined}>{item.label}</Link>
        </li>)}</ul>{context?.canAdmin && <div className="workspace-admin">
            <p>Administration</p><ul>
                <li><Link href="/admin/invitations" aria-current={path === '/admin/invitations' ? 'page' : undefined}>Invite an account</Link></li>
                <li><Link href="/admin/accounts" aria-current={path === '/admin/accounts' ? 'page' : undefined}>Manage accounts</Link></li>
                <li><Link href="/admin/account-audit" aria-current={path === '/admin/account-audit' ? 'page' : undefined}>Account audit</Link></li>
            </ul>
        </div>}</nav>;
    }
    return <div className="workspace-shell workspace-glass" data-motion={paused ? 'paused' : 'running'}>
        <div className="workspace-glass-scene" aria-hidden="true"><span className="workspace-orb-violet" /><span className="workspace-orb-coral" /><span className="workspace-orb-small" /><span className="workspace-orb-ring" /></div>
        <a className="workspace-skip" href="#workspace-main" tabIndex={0} onClick={skipToContent}>Skip to content</a>
        <header className="workspace-header">
            <Link className="workspace-brand" href="/workspace">Resumefolio <span>Core workspace</span></Link>
            <div className="workspace-account"><button type="button" className="workspace-motion-control" aria-pressed={paused} disabled={systemReduced} onClick={toggleMotion}>{systemReduced ? 'Reduced motion enabled' : paused ? 'Resume motion' : 'Pause motion'}</button><span>{context.accountLabel}</span><button disabled={busy} onClick={() => router.post('/logout')}>Sign out</button></div>
        </header>
        <div className="workspace-frame">
            <aside className="workspace-sidebar">{links()}<p className="workspace-privacy">Your workspace is private.<br />Saving does not publish.</p></aside>
            <details className="workspace-mobile"><summary>Workspace menu</summary>{links()}</details>
            <div className="workspace-region">
                <p className="workspace-visit-status" role="status">{busy ? 'Loading the requested page…' : ''}</p>
                <div ref={content} id="workspace-main" tabIndex={-1} className="workspace-content" aria-busy={navigating}>
                    {failed && <div className="workspace-error" role="alert"><h2>Could not confirm the response</h2><p>Check the saved state before repeating an action. You can reload this page to check your current access.</p><button onClick={() => router.reload()}>Reload page</button></div>}
                    {children}
                </div>
            </div>
        </div>
    </div>;
}
