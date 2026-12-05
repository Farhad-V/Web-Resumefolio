import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

export default function Workspace({ appName, coreUrl }: { appName: string; coreUrl: string }) {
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

    return (
        <>
            <Head title={appName} />
            <main className="min-h-screen px-6 py-12 text-ink sm:px-12">
                <div className="mx-auto max-w-5xl">
                    <header className="flex flex-wrap items-center justify-between gap-6 border-b border-line pb-8">
                        <div><p className="text-sm font-medium text-muted">Project workspace</p><h1 className="mt-2 text-3xl font-semibold">{appName}</h1></div>
                        <button className="min-h-11 rounded-md border border-control px-4 py-2 hover:bg-[var(--surface-hover)] disabled:cursor-wait disabled:opacity-60 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus" disabled={leaving} onClick={signOut}>{leaving ? 'Signing out…' : 'Sign out of ProjectForge'}</button>
                    </header>
                    {error && <p role="alert" className="mt-6 text-danger">{error}</p>}
                    <section className="py-12">
                        <h2 className="text-xl font-semibold">You’re signed in</h2>
                        <p className="mt-3 max-w-prose leading-7 text-muted">Your Core account is connected. You can return to Core or sign out of this workspace.</p>
                        <a className="mt-8 inline-flex min-h-11 items-center rounded-md bg-action px-5 py-3 font-medium text-on-action hover:bg-action-hover focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus" href={coreUrl}>Return to Core</a>
                        <p className="mt-4 max-w-prose text-sm leading-6 text-muted">Signing out here keeps your Core session open.</p>
                    </section>
                </div>
            </main>
        </>
    );
}
