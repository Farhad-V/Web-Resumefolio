import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect, type FormEvent } from 'react';

export default function ActivateAccount() {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({ token: '', password: '', password_confirmation: '' });

    useEffect(() => {
        const token = window.location.hash.slice(1);
        if (token) form.setData('token', token);
        window.history.replaceState(null, '', window.location.pathname);
        return () => form.reset('password', 'password_confirmation');
    }, []);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/activate', { onFinish: () => form.reset('password', 'password_confirmation') });
    }

    return (
        <>
            <Head title="Activate your account"><meta name="referrer" content="no-referrer" /></Head>
            <main className="min-h-screen bg-surface px-6 py-16 text-ink sm:px-8">
                <div className="mx-auto max-w-md">
                    <h1 className="text-3xl font-semibold">Activate your account</h1>
                    {status ? <p role="status" className="mt-6">{status}</p> : <>
                        <p className="mt-4 text-muted">Choose a password to accept your invitation. The link works once and expires 72 hours after issue.</p>
                        {!form.data.token ? <p role="alert" className="mt-6">Open the complete link from your invitation email. If it has expired, contact your administrator.</p> :
                            <form onSubmit={submit} className="mt-8 space-y-6">
                                {form.errors.token && <p role="alert" className="text-danger">{form.errors.token}</p>}
                                <div>
                                    <label htmlFor="password" className="block font-medium">Password</label>
                                    <p id="password-help" className="mt-1 text-sm text-muted">Use 15–128 characters. A unique passphrase works well.</p>
                                    <input id="password" type="password" autoComplete="new-password" required minLength={15} maxLength={128} value={form.data.password} onChange={e => form.setData('password', e.target.value)} aria-invalid={!!form.errors.password} aria-describedby="password-help password-error" className="mt-2 w-full rounded-md border border-control p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus" />
                                    <p id="password-error" role="alert" className="mt-1 text-sm text-danger">{form.errors.password}</p>
                                </div>
                                <div>
                                    <label htmlFor="password-confirmation" className="block font-medium">Confirm password</label>
                                    <input id="password-confirmation" type="password" autoComplete="new-password" required minLength={15} maxLength={128} value={form.data.password_confirmation} onChange={e => form.setData('password_confirmation', e.target.value)} className="mt-2 w-full rounded-md border border-control p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus" />
                                </div>
                                <button disabled={form.processing} className="w-full rounded-md bg-action px-4 py-3 font-semibold text-on-action hover:bg-action-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:opacity-60">{form.processing ? 'Activating…' : 'Activate account'}</button>
                            </form>}
                    </>}
                </div>
            </main>
        </>
    );
}
