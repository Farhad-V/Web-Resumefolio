import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { primaryButton } from '../components/ResumeForms';
import { bindShareFragment } from '../shareFragment';

type SharedFile = { name: string; mime: string; state: string; url: string | null };
type SharedContent = { title: string; locale: string; revision: number; displayName: string; contactMethod: string; entries: { text: string }[]; files?: SharedFile[]; downloads?: Record<'generated' | 'uploaded', { state: string; url: string | null }> };

export default function SharedPublication({ content }: { content: SharedContent | null }) {
    const form = useForm({ shareToken: '', password: '' });
    const leave = useForm({});
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    useEffect(() => bindShareFragment(window, token => form.setData(data => ({ ...data, shareToken: token, password: '' }))), []);
    return <><Head title={content ? 'Shared resume' : 'Open shared resume'} /><main className="mx-auto w-full max-w-3xl space-y-7 px-6 py-10 sm:px-8">
        {content ? <>
            <header className="space-y-3"><h1 className="break-words text-3xl font-semibold">{content.displayName}</h1><p className="whitespace-pre-wrap break-words">{content.contactMethod}</p><h2 className="break-words text-xl">{content.title}</h2><p className="text-muted">{content.locale === 'de' ? 'German' : 'English'} · Publication {content.revision}</p></header>
            <section aria-label="Selected resume content" className="space-y-5">{content.entries.map((entry, index) => <p key={index} className="whitespace-pre-wrap break-words">{entry.text}</p>)}</section>
            {content.downloads && <section aria-labelledby="shared-pdfs" className="space-y-4"><h2 id="shared-pdfs" className="text-xl font-semibold">PDF downloads</h2>{(['generated', 'uploaded'] as const).map(variant => {
                const pdf = content.downloads![variant];
                return <div key={variant}>{pdf.url ? <a className="inline-flex min-h-11 items-center underline" href={pdf.url}>{variant === 'generated' ? 'Download generated PDF' : 'Download uploaded PDF'} · {content.locale === 'de' ? 'German' : 'English'}</a> : <p className="text-muted">{variant === 'generated' ? 'Generated PDF' : 'Uploaded PDF'}: {pdf.state === 'disabled' ? 'not enabled by the owner' : pdf.state === 'processing' ? 'being prepared; reopen this page later' : 'unavailable; ask the owner for this language’s PDF'}</p>}</div>;
            })}</section>}
            {content.files && content.files.length > 0 && <section aria-labelledby="shared-files" className="space-y-5"><h2 id="shared-files" className="text-xl font-semibold">Selected files</h2>{content.files.map((file, index) => <div key={index} className="space-y-2">
                {file.url ? <><a className="inline-flex min-h-11 items-center break-all underline" href={file.url}>{file.name}</a>
                    {file.mime.startsWith('image/') && <img className="max-h-96 max-w-full object-contain" src={file.url} alt={file.name} loading="lazy" />}
                    {file.mime.startsWith('audio/') && <audio className="w-full" controls preload="none" src={file.url} aria-label={file.name} />}
                    {file.mime.startsWith('video/') && <video className="max-h-96 w-full" controls preload="none" src={file.url} aria-label={file.name} />}
                </> : <p className="break-words text-muted">{file.name}: unavailable</p>}
            </div>)}</section>}
            <p className="text-sm text-muted">{content.files ? 'This link shares this retained version’s text, selected files and enabled PDFs.' : 'This link shares this retained version’s text only.'} Access can be changed or disabled; copies already obtained cannot be recalled. This view does not prove that an employer received or read a submission.</p>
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
