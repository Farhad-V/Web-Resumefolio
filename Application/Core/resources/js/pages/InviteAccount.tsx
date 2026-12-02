import WorkspaceShell from '../components/WorkspaceShell';
import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function InviteAccount() {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({ email: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/admin/invitations', { onSuccess: () => form.reset() });
    }

    return (
        <>
            <Head title="Invite an account" />
            <main className="min-h-screen bg-white px-6 py-16 text-slate-950 sm:px-8">
                <div className="mx-auto max-w-md">
                    <h1 className="text-3xl font-semibold">Invite an account</h1>
                    <p className="mt-4 text-slate-700">Send a one-use activation link, valid for 72 hours. New accounts receive no administrator or ProjectForge access.</p>
                    {status && <p role="status" className="mt-6">{status}</p>}
                    <form onSubmit={submit} className="mt-8 space-y-6">
                        <div>
                            <label htmlFor="email" className="block font-medium">Email address</label>
                            <input id="email" type="email" autoComplete="email" required maxLength={254} value={form.data.email} onChange={e => form.setData('email', e.target.value)} aria-invalid={!!form.errors.email} aria-describedby="email-error" className="mt-2 w-full rounded-md border border-slate-500 p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950" />
                            <p id="email-error" role="alert" className="mt-1 text-sm text-red-800">{form.errors.email}</p>
                        </div>
                        <button disabled={form.processing} className="w-full rounded-md bg-slate-950 px-4 py-3 font-semibold text-white hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950 disabled:opacity-60">{form.processing ? 'Queuing invitation…' : 'Send invitation'}</button>
                    </form>
                </div>
            </main>
        </>
    );
}

InviteAccount.layout = WorkspaceShell;
