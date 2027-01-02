import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import ThemeSwitch from './ThemeSwitch';

type IconName = 'menu' | 'repositories' | 'home' | 'external' | 'user' | 'chevron' | 'logout';

function ForgeIcon({ name }: { name: IconName }) {
    const paths: Record<IconName, ReactNode> = {
        menu: <><path d="M4 6h16M4 12h16M4 18h16" /></>,
        repositories: <><path d="M5 4h14v16H5zM8 4v16M11 8h5" /></>,
        home: <><path d="m3 10 9-7 9 7M5 9v12h14V9M10 21v-7h4v7" /></>,
        external: <><path d="M13 5h6v6M19 5l-9 9M19 14v5H5V5h5" /></>,
        user: <><circle cx="12" cy="8" r="4" /><path d="M4 21v-2a8 8 0 0 1 16 0v2" /></>,
        chevron: <path d="m6 9 6 6 6-6" />,
        logout: <><path d="M10 4H4v16h6M10 12h11m-4-4 4 4-4 4" /></>,
    };

    return (
        <svg
            width="20"
            height="20"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.7"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            focusable="false"
        >
            {paths[name]}
        </svg>
    );
}

export default function ForgeShell({
    appName,
    coreUrl,
    signedIn = false,
    repositoryNavigation,
    beforeLeave,
    onSignedOut,
    children,
}: {
    appName: string;
    coreUrl?: string;
    signedIn?: boolean;
    repositoryNavigation?: ReactNode;
    beforeLeave?: () => boolean;
    onSignedOut?: () => void;
    children: ReactNode;
}) {
    const [leaving, setLeaving] = useState(false);
    const [error, setError] = useState('');

    async function signOut() {
        if (beforeLeave && !beforeLeave()) return;
        setLeaving(true);
        setError('');

        try {
            const csrf = document.cookie
                .split('; ')
                .find(cookie => cookie.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);

            const response = await fetch('/identity/logout', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(csrf ?? ''),
                },
            });

            if (!response.ok) throw new Error('Sign-out failed');
            onSignedOut?.();

            router.visit('/');
        } catch {
            setError('Could not sign out. Please try again.');
            setLeaving(false);
        }
    }

    return (
        <div className="forge-shell">
            <a className="forge-skip" href="#forge-main" tabIndex={0}>
                Skip to content
            </a>

            <header className="forge-header">
                <div className="pf-global-header">

                    <div className="pf-global-leading">

                        <details className="pf-global-menu">
                            <summary
                                className="pf-icon-button"
                                aria-label="Main navigation"
                            >
                                <ForgeIcon name="menu" />
                            </summary>

                            <nav
                                className="pf-global-popover"
                                aria-label="Main navigation"
                            >
                                <a href="/">
                                    <ForgeIcon name="home" />
                                    Home
                                </a>

                                {signedIn && (
                                    <a href="/workspace">
                                        <ForgeIcon name="repositories" />
                                        Repositories
                                    </a>
                                )}

                                {coreUrl && (
                                    <a href={coreUrl}>
                                        <ForgeIcon name="external" />
                                        Return to Core
                                    </a>
                                )}
                            </nav>
                        </details>

                        <a className="forge-brand" href="/">
                            {appName}
                        </a>

                    </div>

                    <div className="pf-global-actions">

                        {signedIn && (
                            <a
                                className="pf-global-workspace"
                                href="/workspace"
                            >
                                <ForgeIcon name="repositories" />
                                <span>Repositories</span>
                            </a>
                        )}

                        {coreUrl && (
                            <a
                                className="pf-icon-button"
                                href={coreUrl}
                                title="Return to Core"
                                aria-label="Return to Core"
                            >
                                <ForgeIcon name="external" />
                            </a>
                        )}

                        <details className="pf-global-menu pf-account-menu">
                            <summary
                                className="pf-icon-button pf-account-trigger"
                                aria-label="Account and appearance"
                            >
                                <ForgeIcon name="user" />
                                <ForgeIcon name="chevron" />
                            </summary>

                            <div className="pf-global-popover pf-account-popover">

                                <strong>
                                    {signedIn ? 'Account' : 'Appearance'}
                                </strong>

                                <ThemeSwitch />

                                {signedIn && (
                                    <button
                                        type="button"
                                        className="pf-menu-action"
                                        disabled={leaving}
                                        onClick={signOut}
                                    >
                                        <ForgeIcon name="logout" />
                                        {leaving
                                            ? 'Signing out...'
                                            : 'Sign out of ProjectForge'}
                                    </button>
                                )}

                            </div>
                        </details>

                    </div>
                </div>
            </header>

            {repositoryNavigation}

            <main
                id="forge-main"
                className="forge-main"
                tabIndex={-1}
            >
                {error && (
                    <p role="alert" className="forge-error">
                        {error}
                    </p>
                )}

                {children}
            </main>
        </div>
    );
}
