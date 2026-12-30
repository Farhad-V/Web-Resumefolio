import WorkspaceShell from '../components/WorkspaceShell';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

export default function InviteAccount() {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({ email: '' });
    const active = useRef(false), error = useRef<HTMLDivElement>(null), notice = useRef<HTMLParagraphElement>(null);
    const [uncertain, setUncertain] = useState(false);

    useEffect(() => {
        if (uncertain || Object.keys(form.errors).length > 0) error.current?.focus();
    }, [form.errors, uncertain]);
    useEffect(() => {
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault(); setUncertain(true);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, []);

    function submit(event: FormEvent) {
        event.preventDefault();
        if (active.current || form.processing || uncertain) return;
        active.current = true;
        form.post('/admin/invitations', {
            onSuccess: () => { form.reset(); requestAnimationFrame(() => notice.current?.focus()); },
            onFinish: () => { active.current = false; },
        });
    }

    return (
        <>
            <Head title="Invite an account" />
            <main className="min-h-screen bg-surface px-6 py-16 text-ink sm:px-8">
                <div className="mx-auto max-w-md">
                    <h1 className="text-3xl font-semibold">Invite an account</h1>
                    <p className="mt-4 text-muted">Send a one-use activation link, valid for 72 hours. New accounts receive no administrator or ProjectForge access.</p>
                    {status && !uncertain && <p ref={notice} id="invitation-status" role="status" tabIndex={-1} className="mt-6 focus:outline-2 focus:outline-offset-4 focus:outline-focus">{status}</p>}
                    <form onSubmit={submit} aria-busy={form.processing} className="mt-8 space-y-6">
                        {(uncertain || Object.keys(form.errors).length > 0) && <div ref={error} id="invitation-errors" role="alert" tabIndex={-1} className="space-y-2 text-danger focus:outline-2 focus:outline-offset-4 focus:outline-focus">
                            {uncertain ? <><p>Could not confirm whether the invitation was queued.</p><p>Check saved accounts before sending another invitation. A queued invitation does not confirm email delivery.</p><Link href="/admin/accounts" className="inline-flex min-h-11 items-center underline underline-offset-4">Check saved accounts</Link></> : Object.entries(form.errors).map(([field, message]) => <p id={`${field}-error`} key={field}>{String(message)}</p>)}
                        </div>}
                        <fieldset disabled={form.processing || uncertain} className="min-w-0 space-y-6 border-0 p-0"><legend className="sr-only">Invitation details</legend>
                        <div>
                            <label htmlFor="email" className="block font-medium">Email address</label>
                            <input id="email" type="email" autoComplete="email" required maxLength={254} value={form.data.email} onChange={e => form.setData('email', e.target.value)} aria-invalid={!!form.errors.email} aria-describedby={!uncertain && form.errors.email ? 'email-error' : undefined} className="mt-2 w-full rounded-md border border-control p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus" />
                        </div>
                        <button type="submit" disabled={form.processing || uncertain} className="w-full rounded-md bg-action px-4 py-3 font-semibold text-on-action hover:bg-action-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:opacity-60">{form.processing ? 'Queuing invitation…' : 'Send invitation'}</button>
                        </fieldset>
                    </form>
                </div>
            </main>
        </>
    );
}

InviteAccount.layout = WorkspaceShell;
