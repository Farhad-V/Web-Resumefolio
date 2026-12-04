import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { primaryButton } from '../components/ResumeForms';

type SharedContent = { title: string; locale: string; revision: number; displayName: string; contactMethod: string; entries: { text: string }[] };

export default function SharedPublication({ content }: { content: SharedContent | null }) {
    const form = useForm({ shareToken: '', password: '' });
    const leave = useForm({});
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    useEffect(() => {
        if (/^#[a-f0-9]{64}$/.test(window.location.hash)) {
            form.setData('shareToken', window.location.hash.slice(1));
            window.history.replaceState(null, '', window.location.pathname);
        }
    }, []);
    return <><Head title={content ? 'Shared resume' : 'Open shared resume'} /><main className="mx-auto w-full max-w-3xl space-y-7 px-6 py-10 sm:px-8">
        {content ? <>
            <header className="space-y-3"><h1 className="break-words text-3xl font-semibold">{content.displayName}</h1><p className="whitespace-pre-wrap break-words">{content.contactMethod}</p><h2 className="break-words text-xl">{content.title}</h2><p className="text-muted">{content.locale === 'de' ? 'German' : 'English'} · Publication {content.revision}</p></header>
            <section aria-label="Selected resume content" className="space-y-5">{content.entries.map((entry, index) => <p key={index} className="whitespace-pre-wrap break-words">{entry.text}</p>)}</section>
            <p className="text-sm text-muted">This link shares this retained version’s text. Files, videos and PDF downloads are not available through this view. Access can be changed or disabled; copies already obtained cannot be recalled.</p>
            <form onSubmit={event => { event.preventDefault(); leave.post('/shared/leave'); }}><button className={primaryButton} disabled={leave.processing}>Leave shared resume</button></form>
        </> : <>
            <h1 className="text-3xl font-semibold">Open shared resume</h1><p className="text-muted">Use the original sharing link and the password supplied by its owner. No account is needed.</p>
            {Object.values(errors).map((error, index) => <p role="alert" className="text-danger" key={index}>{error}</p>)}
            <form className="space-y-5" onSubmit={event => { event.preventDefault(); form.post('/shared/access', { onFinish: () => form.reset('password') }); }}>
                {!form.data.shareToken && <p role="status">Open the original complete link to supply its sharing key.</p>}
                <label className="block">Sharing password<input type="password" autoComplete="off" required maxLength={128} value={form.data.password} onChange={event => form.setData('password', event.target.value)} className="mt-2 w-full rounded-md border border-control p-3" /></label>
                <button className={primaryButton} disabled={form.processing || !form.data.shareToken}>{form.processing ? 'Checking access…' : 'Open resume'}</button>
            </form>
        </>}
    </main></>;
}
