import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

type Mode = 'login' | 'forgot' | 'reset' | 'challenge' | 'confirm';
const settings = {
    login: { title: 'Sign in', help: 'Use the email address from your invitation.', action: '/login', button: 'Sign in' },
    forgot: { title: 'Recover your account', help: 'Request a one-use password reset link. Your second factor stays enabled.', action: '/forgot-password', button: 'Request recovery email' },
    reset: { title: 'Reset your password', help: 'Choose a unique passphrase of 15–128 characters.', action: '/reset-password', button: 'Reset password' },
    challenge: { title: 'Verify your sign-in', help: 'Enter the six-digit code from your authenticator, or use one of your saved recovery codes.', action: '/two-factor-challenge', button: 'Verify sign-in' },
    confirm: { title: 'Confirm your password', help: 'Confirm your current password to continue with this sensitive action.', action: '/user/confirm-password', button: 'Confirm password' },
};
const inputClass = 'mt-2 w-full rounded-md border border-control p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus';
const buttonClass = 'w-full rounded-md bg-action px-4 py-3 font-semibold text-on-action hover:bg-action-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:opacity-60';

export default function AuthForm({ mode }: { mode: Mode }) {
    const { status } = usePage<{ status?: string }>().props;
    const [recovery, setRecovery] = useState(false);
    const [uncertain, setUncertain] = useState(false);
    const active = useRef(false), error = useRef<HTMLDivElement>(null), code = useRef<HTMLInputElement>(null), switched = useRef(false);
    const form = useForm({ email: '', password: '', password_confirmation: '', token: '', code: '', recovery_code: '' });
    const info = settings[mode];
    useEffect(() => {
        form.reset('password', 'password_confirmation', 'code', 'recovery_code', 'token');
        form.clearErrors(); setRecovery(false); setUncertain(false);
        if (mode === 'reset' && window.location.hash) {
            const fragment = new URLSearchParams(window.location.hash.slice(1));
            form.setData(data => ({ ...data, token: fragment.get('token') ?? '', email: fragment.get('email') ?? '' }));
            const clean = window.location.pathname;
            window.history.replaceState(window.history.state, '', clean);
            // Keep Inertia's queued initial history write from restoring the
            // consumed fragment; preserve the token only in this form's state.
            router.replace({ url: clean, preserveState: true, preserveScroll: true });
        }
    }, [mode]);

    useEffect(() => {
        if (uncertain || Object.keys(form.errors).length > 0) error.current?.focus();
    }, [form.errors, uncertain]);
    useEffect(() => {
        if (switched.current) { code.current?.focus(); switched.current = false; }
    }, [recovery]);
    useEffect(() => {
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault(); setUncertain(true);
            form.reset('password', 'password_confirmation', 'code', 'recovery_code');
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, []);

    function submit(event: FormEvent) {
        event.preventDefault();
        if (active.current || form.processing || uncertain) return;
        active.current = true;
        form.transform(data => {
            if (mode === 'login') return { email: data.email, password: data.password };
            if (mode === 'forgot') return { email: data.email };
            if (mode === 'confirm') return { password: data.password };
            if (mode === 'challenge') return recovery ? { recovery_code: data.recovery_code } : { code: data.code };
            return { email: data.email, token: data.token, password: data.password, password_confirmation: data.password_confirmation };
        });
        form.post(info.action, { onFinish: () => { active.current = false; form.reset('password', 'password_confirmation', 'code', 'recovery_code'); } });
    }

    const missingLink = mode === 'reset' && !form.data.token;
    const fieldError = (field: keyof typeof form.data) => form.errors[field] ? `auth-error-${field}` : undefined;
    const challengeError = form.errors.code ? 'code' : 'recovery_code';
    const restart = mode === 'reset' || mode === 'forgot' ? '/forgot-password' : mode === 'confirm' ? '/user/confirm-password' : '/login';
    return <>
        <Head title={info.title}><meta name="referrer" content="no-referrer" /></Head>
        <main className="min-h-screen bg-surface px-6 py-16 text-ink sm:px-8">
            <div className="mx-auto max-w-md">
                <h1 className="text-3xl font-semibold">{info.title}</h1>
                <p className="mt-4 text-muted">{info.help}</p>
                {status && <p role="status" className="mt-6">{status}</p>}
                {missingLink ? <p role="alert" className="mt-6">Open the complete link from your recovery email, or <Link className="underline underline-offset-4" href="/forgot-password">request a new link</Link>.</p> :
                    <form onSubmit={submit} aria-busy={form.processing} className="mt-8 space-y-6">
                        {(uncertain || Object.keys(form.errors).length > 0) && <div ref={error} id="auth-errors" role="alert" tabIndex={-1} className="space-y-2 text-danger focus:outline-2 focus:outline-offset-4 focus:outline-focus">
                            {uncertain ? <><p>Could not confirm the response. Start again before submitting another request.</p><p>{mode === 'reset' ? 'Open the complete recovery email link again, or request a new link. Your authenticator stays enabled.' : mode === 'forgot' ? 'Check for a recovery email before requesting another one.' : mode === 'confirm' ? 'Reload password confirmation to check your current access.' : 'Return to sign in and check your current access.'}</p><Link href={restart} className="inline-flex min-h-11 items-center underline underline-offset-4">{mode === 'reset' ? 'Request a new recovery link' : mode === 'forgot' ? 'Start another recovery request' : mode === 'confirm' ? 'Reload password confirmation' : 'Start sign-in again'}</Link></> : Object.entries(form.errors).map(([key, message]) => <p id={`auth-error-${key}`} key={key}>{String(message)}</p>)}
                            {!uncertain && mode === 'reset' && form.errors.token && <Link href="/forgot-password" className="inline-flex min-h-11 items-center underline underline-offset-4">Request a new recovery link</Link>}
                        </div>}
                        <fieldset disabled={form.processing || uncertain} className="min-w-0 space-y-6 border-0 p-0"><legend className="sr-only">{info.title} details</legend>
                        {['login', 'forgot', 'reset'].includes(mode) && <div>
                            <label htmlFor="email" className="block font-medium">Email address</label>
                            <input id="email" type="email" autoComplete="username" required maxLength={254} value={form.data.email} onChange={e => form.setData('email', e.target.value)} className={inputClass} aria-invalid={!!form.errors.email} aria-describedby={fieldError('email')} />
                        </div>}
                        {['login', 'reset', 'confirm'].includes(mode) && <div>
                            <label htmlFor="password" className="block font-medium">{mode === 'reset' ? 'New password' : 'Password'}</label>
                            <input id="password" type="password" autoComplete={mode === 'reset' ? 'new-password' : 'current-password'} required minLength={mode === 'reset' ? 15 : undefined} maxLength={128} value={form.data.password} onChange={e => form.setData('password', e.target.value)} className={inputClass} aria-invalid={!!form.errors.password} aria-describedby={fieldError('password')} />
                        </div>}
                        {mode === 'reset' && <div>
                            <label htmlFor="confirmation" className="block font-medium">Confirm new password</label>
                            <input id="confirmation" type="password" autoComplete="new-password" required minLength={15} maxLength={128} value={form.data.password_confirmation} onChange={e => form.setData('password_confirmation', e.target.value)} className={inputClass} aria-invalid={!!form.errors.password_confirmation} aria-describedby={fieldError('password_confirmation')} />
                        </div>}
                        {mode === 'challenge' && <div>
                            <label htmlFor="code" className="block font-medium">{recovery ? 'Recovery code' : 'Authenticator code'}</label>
                            <input ref={code} id="code" type="text" autoComplete="one-time-code" inputMode={recovery ? 'text' : 'numeric'} pattern={recovery ? undefined : '[0-9]{6}'} required maxLength={recovery ? 64 : 6} value={recovery ? form.data.recovery_code : form.data.code} onChange={e => form.setData(recovery ? 'recovery_code' : 'code', e.target.value)} className={inputClass} aria-invalid={!!(form.errors.code || form.errors.recovery_code)} aria-describedby={fieldError(challengeError)} />
                            <button type="button" disabled={form.processing || uncertain} className="mt-3 min-h-11 underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus" onClick={() => { form.reset('code', 'recovery_code'); form.clearErrors('code', 'recovery_code'); switched.current = true; setRecovery(!recovery); }}>{recovery ? 'Use an authenticator code' : 'Use a saved recovery code'}</button>
                        </div>}
                        <button type="submit" disabled={form.processing || uncertain} className={buttonClass}>{form.processing ? 'Please wait…' : info.button}</button>
                        </fieldset>
                    </form>}
                <nav className="mt-8 flex flex-wrap gap-5" aria-label="Account access">
                    {mode === 'login' ? <Link className="underline underline-offset-4" href="/forgot-password">Forgot your password?</Link> : <Link className="underline underline-offset-4" href={mode === 'confirm' ? '/workspace' : '/login'}>{mode === 'confirm' ? 'Back to workspace' : 'Back to sign in'}</Link>}
                </nav>
            </div>
        </main>
    </>;
}
