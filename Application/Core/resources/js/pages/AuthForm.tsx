import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';

type Mode = 'login' | 'forgot' | 'reset' | 'challenge' | 'confirm';
const settings = {
    login: { title: 'Sign in', help: 'Use the email address from your invitation.', action: '/login', button: 'Sign in' },
    forgot: { title: 'Recover your account', help: 'Request a one-use password reset link. Your second factor stays enabled.', action: '/forgot-password', button: 'Request recovery email' },
    reset: { title: 'Reset your password', help: 'Choose a unique passphrase of 15–128 characters.', action: '/reset-password', button: 'Reset password' },
    challenge: { title: 'Verify your sign-in', help: 'Enter the six-digit code from your authenticator, or use one of your saved recovery codes.', action: '/two-factor-challenge', button: 'Verify sign-in' },
    confirm: { title: 'Confirm your password', help: 'Confirm your current password to continue with this sensitive action.', action: '/user/confirm-password', button: 'Confirm password' },
};
const inputClass = 'mt-2 w-full rounded-md border border-slate-500 p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950';
const buttonClass = 'w-full rounded-md bg-slate-950 px-4 py-3 font-semibold text-white hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950 disabled:opacity-60';

export default function AuthForm({ mode }: { mode: Mode }) {
    const { status } = usePage<{ status?: string }>().props;
    const [recovery, setRecovery] = useState(false);
    const form = useForm({ email: '', password: '', password_confirmation: '', token: '', code: '', recovery_code: '' });
    const info = settings[mode];
    useEffect(() => {
        if (mode === 'reset' && window.location.hash) {
            const fragment = new URLSearchParams(window.location.hash.slice(1));
            form.setData(data => ({ ...data, token: fragment.get('token') ?? '', email: fragment.get('email') ?? '' }));
            window.history.replaceState(null, '', window.location.pathname);
        }
    }, [mode]);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform(data => {
            if (mode === 'login') return { email: data.email, password: data.password };
            if (mode === 'forgot') return { email: data.email };
            if (mode === 'confirm') return { password: data.password };
            if (mode === 'challenge') return recovery ? { recovery_code: data.recovery_code } : { code: data.code };
            return { email: data.email, token: data.token, password: data.password, password_confirmation: data.password_confirmation };
        });
        form.post(info.action, { onFinish: () => form.reset('password', 'password_confirmation', 'code', 'recovery_code') });
    }

    const missingLink = mode === 'reset' && !form.data.token;
    return <>
        <Head title={info.title}><meta name="referrer" content="no-referrer" /></Head>
        <main className="min-h-screen bg-white px-6 py-16 text-slate-950 sm:px-8">
            <div className="mx-auto max-w-md">
                <h1 className="text-3xl font-semibold">{info.title}</h1>
                <p className="mt-4 text-slate-700">{info.help}</p>
                {status && <p role="status" className="mt-6">{status}</p>}
                {missingLink ? <p role="alert" className="mt-6">Open the complete link from your recovery email, or <Link className="underline underline-offset-4" href="/forgot-password">request a new link</Link>.</p> :
                    <form onSubmit={submit} className="mt-8 space-y-6">
                        {Object.keys(form.errors).length > 0 && <div id="auth-errors" role="alert" className="space-y-2 text-red-800">{Object.entries(form.errors).map(([key, error]) => <p key={key}>{error}</p>)}</div>}
                        {['login', 'forgot', 'reset'].includes(mode) && <div>
                            <label htmlFor="email" className="block font-medium">Email address</label>
                            <input id="email" type="email" autoComplete="username" required maxLength={254} value={form.data.email} onChange={e => form.setData('email', e.target.value)} className={inputClass} aria-invalid={!!form.errors.email} aria-describedby={form.errors.email ? 'auth-errors' : undefined} />
                        </div>}
                        {['login', 'reset', 'confirm'].includes(mode) && <div>
                            <label htmlFor="password" className="block font-medium">{mode === 'reset' ? 'New password' : 'Password'}</label>
                            <input id="password" type="password" autoComplete={mode === 'reset' ? 'new-password' : 'current-password'} required minLength={mode === 'reset' ? 15 : undefined} maxLength={128} value={form.data.password} onChange={e => form.setData('password', e.target.value)} className={inputClass} aria-invalid={!!form.errors.password} aria-describedby={form.errors.password ? 'auth-errors' : undefined} />
                        </div>}
                        {mode === 'reset' && <div>
                            <label htmlFor="confirmation" className="block font-medium">Confirm new password</label>
                            <input id="confirmation" type="password" autoComplete="new-password" required minLength={15} maxLength={128} value={form.data.password_confirmation} onChange={e => form.setData('password_confirmation', e.target.value)} className={inputClass} />
                        </div>}
                        {mode === 'challenge' && <div>
                            <label htmlFor="code" className="block font-medium">{recovery ? 'Recovery code' : 'Authenticator code'}</label>
                            <input id="code" type="text" autoComplete="one-time-code" inputMode={recovery ? 'text' : 'numeric'} pattern={recovery ? undefined : '[0-9]{6}'} required maxLength={recovery ? 64 : 6} value={recovery ? form.data.recovery_code : form.data.code} onChange={e => form.setData(recovery ? 'recovery_code' : 'code', e.target.value)} className={inputClass} aria-describedby={form.errors.code ? 'auth-errors' : undefined} />
                            <button type="button" className="mt-3 underline underline-offset-4" onClick={() => { form.reset('code', 'recovery_code'); setRecovery(!recovery); }}>{recovery ? 'Use an authenticator code' : 'Use a saved recovery code'}</button>
                        </div>}
                        <button disabled={form.processing} className={buttonClass}>{form.processing ? 'Please wait…' : info.button}</button>
                    </form>}
                <nav className="mt-8 flex flex-wrap gap-5" aria-label="Account access">
                    {mode === 'login' ? <Link className="underline underline-offset-4" href="/forgot-password">Forgot your password?</Link> : <Link className="underline underline-offset-4" href={mode === 'confirm' ? '/workspace' : '/login'}>{mode === 'confirm' ? 'Back to workspace' : 'Back to sign in'}</Link>}
                </nav>
            </div>
        </main>
    </>;
}
