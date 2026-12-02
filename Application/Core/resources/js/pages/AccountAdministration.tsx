import WorkspaceShell from '../components/WorkspaceShell';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

type Account = { id: string; email: string; state: string; isAdmin: boolean; version: number; self: boolean };

function AccountRow({ account }: { account: Account }) {
    const form = useForm({ state: account.state });
    function change(operation: 'state' | 'administrator' | 'revoke_sessions') {
        form.transform(data => operation === 'state' ? { expectedVersion: account.version, state: data.state } : operation === 'administrator' ? { expectedVersion: account.version, isAdmin: !account.isAdmin } : { expectedVersion: account.version });
        form.post(`/admin/accounts/${account.id}/${operation}`);
    }
    return <li className="py-8">
        <h2 className="wrap-anywhere text-lg font-semibold">{account.email}{account.self ? ' (you)' : ''}</h2>
        <p className="mt-2 text-slate-700">{account.state} · {account.isAdmin ? 'Administrator' : 'Ordinary account'}</p>
        {Object.keys(form.errors).length > 0 && <div role="alert" className="mt-4 text-red-800">{Object.entries(form.errors).map(([key, error]) => <p key={key}>{error}</p>)}</div>}
        {!account.self && <div className="mt-5 flex flex-wrap items-end gap-4">
            <div><label htmlFor={`state-${account.id}`} className="block font-medium">Account status</label><select id={`state-${account.id}`} value={form.data.state} onChange={event => form.setData('state', event.target.value)} className="mt-2 rounded-md border border-slate-500 p-3">{account.state === 'invited' ? <option value="invited">Invited</option> : <><option value="active">Active</option><option value="suspended">Suspended</option></>}<option value="disabled">Disabled</option></select></div>
            <button disabled={form.processing} onClick={() => change('state')} className="rounded-md bg-slate-950 px-4 py-3 font-semibold text-white hover:bg-slate-800 disabled:opacity-60">Apply status</button>
            {account.state === 'active' && <button disabled={form.processing} onClick={() => change('administrator')} className="underline underline-offset-4 disabled:opacity-60">{account.isAdmin ? 'Remove administrator duty' : 'Assign administrator duty'}</button>}
        </div>}
        <button disabled={form.processing} onClick={() => change('revoke_sessions')} className="mt-5 underline underline-offset-4 disabled:opacity-60">Revoke all sessions for this account</button>
    </li>;
}

export default function AccountAdministration({ accounts, page, hasMore }: { accounts: Account[]; page: number; hasMore: boolean }) {
    const { status } = usePage<{ status?: string }>().props;
    return <>
        <Head title="Account administration" />
        <main className="min-h-screen bg-white px-6 py-16 text-slate-950 sm:px-8">
            <div className="mx-auto min-w-0 max-w-3xl">
                <h1 className="text-3xl font-semibold">Account administration</h1>
                <p className="mt-4 max-w-xl text-slate-700">Manage account status and administrator duty. Each change revokes that account’s sessions. Administrator duty grants no private-profile or ProjectForge access.</p>
                <p className="mt-3 text-slate-700">You cannot change your own status or administrator duty. Invited accounts must activate through their invitation.</p>
                {status && <p role="status" className="mt-6">{status}</p>}
                <ul className="mt-6 divide-y divide-slate-200">{accounts.map(account => <AccountRow key={account.id} account={account} />)}</ul>
                <nav className="mt-8 flex flex-wrap gap-6" aria-label="Accounts navigation">{page > 1 && <Link href={`/admin/accounts?page=${page - 1}`} className="underline underline-offset-4">Previous accounts</Link>}{hasMore && <Link href={`/admin/accounts?page=${page + 1}`} className="underline underline-offset-4">Next accounts</Link>}<Link href="/admin/invitations" className="underline underline-offset-4">Invite an account</Link><Link href="/workspace" className="underline underline-offset-4">Back to workspace</Link></nav>
            </div>
        </main>
    </>;
}

AccountAdministration.layout = WorkspaceShell;
