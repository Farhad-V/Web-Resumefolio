import { Head, Link, router } from '@inertiajs/react';

export default function Workspace({ canInvite }: { canInvite: boolean }) {
    return <>
        <Head title="Your workspace" />
        <main className="min-h-screen bg-white px-6 py-16 text-slate-950 sm:px-8">
            <div className="mx-auto max-w-xl">
                <h1 className="text-3xl font-semibold">Your workspace</h1>
                <p className="mt-4 text-slate-700">You are signed in. Your account security settings are available below.</p>
                <nav aria-label="Workspace" className="mt-8 flex flex-col items-start gap-5">
                    <Link href="/profile" className="underline underline-offset-4">Your private profile</Link>
                    <Link href="/account" className="underline underline-offset-4">Your account and sessions</Link>
                    <Link href="/security/two-factor" className="underline underline-offset-4">Two-factor authentication</Link>
                    {canInvite && <Link href="/admin/invitations" className="underline underline-offset-4">Invite an account</Link>}
                    {canInvite && <Link href="/admin/accounts" className="underline underline-offset-4">Account administration</Link>}
                    <button onClick={() => router.post('/logout')} className="underline underline-offset-4">Sign out</button>
                </nav>
            </div>
        </main>
    </>;
}
