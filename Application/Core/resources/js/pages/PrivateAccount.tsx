import WorkspaceShell from '../components/WorkspaceShell';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

type Session = { digest: string; current: boolean; lastSeen: number };

export default function PrivateAccount({ account, sessions }: { account: { email: string; state: string }; sessions: Session[] }) {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({});
    return <>
        <Head title="Your account and sessions" />
        <main className="min-h-screen bg-white px-6 py-16 text-slate-950 sm:px-8">
            <div className="mx-auto max-w-xl">
                <h1 className="text-3xl font-semibold">Your account and sessions</h1>
                <p className="mt-4 break-words">{account.email}</p>
                <p className="mt-2 text-slate-700">Account status: {account.state}</p>
                {status && <p role="status" className="mt-6">{status}</p>}
                <h2 className="mt-10 text-xl font-semibold">Signed-in sessions</h2>
                <p className="mt-3 text-slate-700">Revoke a session to require sign-in again. Revoking all sessions includes this one and any pending sign-in. Password confirmation may be required.</p>
                <ul className="mt-6 divide-y divide-slate-200">{sessions.map(session => <li key={session.digest} className="flex flex-wrap items-center justify-between gap-4 py-5">
                    <div><p className="font-medium">{session.current ? 'This session' : 'Another session'}</p><p className="mt-1 text-sm text-slate-700">Last active {new Date(session.lastSeen * 1000).toLocaleString()}</p></div>
                    <button disabled={form.processing} onClick={() => form.post(`/account/sessions/${session.digest}/revoke`)} className="underline underline-offset-4 disabled:opacity-60">{session.current ? 'Revoke this session' : 'Revoke session'}</button>
                </li>)}</ul>
                {sessions.length === 0 && <p className="mt-6">No other sessions were found.</p>}
                <button disabled={form.processing} onClick={() => form.delete('/account/sessions')} className="mt-8 rounded-md bg-slate-950 px-4 py-3 font-semibold text-white hover:bg-slate-800 disabled:opacity-60">Revoke all my sessions</button>
                <nav className="mt-8 flex flex-wrap gap-6" aria-label="Account navigation"><Link href="/security/two-factor" className="underline underline-offset-4">Two-factor authentication</Link><Link href="/workspace" className="underline underline-offset-4">Back to workspace</Link></nav>
            </div>
        </main>
    </>;
}

PrivateAccount.layout = WorkspaceShell;
