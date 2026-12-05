import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';

export default function ForgeShell({ appName, coreUrl, signedIn = false, children }: { appName: string; coreUrl?: string; signedIn?: boolean; children: ReactNode }) {
    const [leaving, setLeaving] = useState(false);
    const [error, setError] = useState('');

    async function signOut() {
        setLeaving(true);
        setError('');
        try {
            const csrf = document.cookie.split('; ').find(cookie => cookie.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
            const response = await fetch('/identity/logout', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf ?? '') } });
            if (!response.ok) throw new Error('Sign-out failed');
            router.visit('/');
        } catch {
            setError('Could not sign out. Please try again.');
            setLeaving(false);
        }
    }

    return <div className="forge-shell"><a className="forge-skip" href="#forge-main">Skip to content</a>
        <header className="forge-header"><div><a className="forge-brand" href="/">{appName}</a><nav aria-label="Workspace">{coreUrl && <a className="forge-text-link" href={coreUrl}>Return to Core</a>}{signedIn && <button className="forge-secondary" disabled={leaving} onClick={signOut}>{leaving ? 'Signing out…' : 'Sign out of ProjectForge'}</button>}</nav></div></header>
        <main id="forge-main" className="forge-main" tabIndex={-1}>{error && <p role="alert" className="forge-error">{error}</p>}{children}</main>
    </div>;
}
