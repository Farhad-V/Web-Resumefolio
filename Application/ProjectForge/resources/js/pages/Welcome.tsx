import { Head } from '@inertiajs/react';

export default function Welcome({ appName, identityEnabled }: { appName: string; identityEnabled: boolean }) {
    return (
        <>
            <Head title={appName} />
            <main className="min-h-screen bg-surface px-8 py-16 text-ink">
                <h1 className="text-3xl font-semibold">{appName}</h1>
                <p className="mt-4 max-w-prose text-muted">Your project workspace.</p>
                {identityEnabled && <a className="mt-8 inline-flex min-h-11 items-center rounded-md bg-action px-5 py-3 font-medium text-on-action hover:bg-action-hover focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus" href="/identity/start">Continue with Core</a>}
            </main>
        </>
    );
}
