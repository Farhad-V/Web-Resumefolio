import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { primaryButton } from '../components/ResumeForms';
import { bindShareFragment } from '../shareFragment';
import ResumeDocument, { type ViewerPresentation } from '../components/ResumeDocument';

type SharedFile = { name: string; mime: string; state: string; url: string | null };
type SharedVideo = { key: string; name: string; state: string; playerUrl: string | null; watchUrl: string | null };
type SharedContent = { title: string; locale: string; revision: number; displayName: string; contactMethod: string; entries: { text: string }[]; presentation?: ViewerPresentation; files?: SharedFile[]; downloads?: Record<'generated' | 'uploaded', { state: string; url: string | null }>; youtube?: SharedVideo[] };

function SelectedFile({ file }: { file: SharedFile }) {
    return <div className="space-y-2">{file.url ? <><a className="inline-flex min-h-11 items-center break-all underline" href={file.url}>{file.name}</a>
        {file.mime.startsWith('image/') && <img className="max-h-96 max-w-full object-contain" src={file.url} alt={file.name} loading="lazy" />}
        {file.mime.startsWith('audio/') && <audio className="w-full" controls preload="none" src={file.url} aria-label={file.name} />}
        {file.mime.startsWith('video/') && <video className="max-h-96 w-full" controls preload="none" src={file.url} aria-label={file.name} />}
    </> : <p className="break-words text-muted">{file.name}: unavailable</p>}</div>;
}

function SelectedVideo({ video }: { video: SharedVideo }) {
    const [loaded, setLoaded] = useState(false);
    return <article className="space-y-3"><h3 className="break-words font-semibold">{video.name}</h3>{video.playerUrl && video.watchUrl ? <>
        <p className="text-sm text-muted">Loading the player connects to YouTube and its delivery services, sharing your network address and this site's origin. YouTube controls availability and embedding. Its terms and privacy policies apply.</p>
        {!loaded ? <button type="button" className={primaryButton} onClick={() => setLoaded(true)}>Load YouTube player</button> : <>
            <iframe title={`YouTube video: ${video.name}`} src={video.playerUrl} className="aspect-video min-h-[200px] w-full rounded-md border border-control" sandbox="allow-scripts allow-same-origin allow-presentation" allow="encrypted-media; fullscreen; picture-in-picture" allowFullScreen referrerPolicy="no-referrer" />
            <button type="button" className="inline-flex min-h-11 items-center underline" onClick={() => setLoaded(false)}>Unload player</button>
        </>}
        <p><a className="inline-flex min-h-11 items-center underline" href={video.watchUrl} target="_blank" rel="noopener noreferrer">Open video on YouTube</a></p>
    </> : <p className="text-muted">This selected video is unavailable. Ask the owner for a reviewed link.</p>}</article>;
}

export default function SharedPublication({ content }: { content: SharedContent | null }) {
    const form = useForm({ shareToken: '', password: '' });
    const leave = useForm({});
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    useEffect(() => bindShareFragment(window, token => form.setData(data => ({ ...data, shareToken: token, password: '' }))), []);
    const assignedFiles = new Set(content?.presentation?.sections.flatMap(section => section.fileIndexes) ?? []);
    const assignedVideos = new Set(content?.presentation?.sections.flatMap(section => section.youtubeIndexes) ?? []);
    return <><Head title={content ? 'Shared resume' : 'Open shared resume'} /><main className="mx-auto w-full max-w-5xl space-y-7 px-4 py-8 sm:px-8">
        {content ? <>
            <header><h1 className="sr-only">{content.displayName} · {content.title}</h1><p className="text-muted">{content.locale === 'de' ? 'German' : 'English'} · Publication {content.revision}</p></header>
            <ResumeDocument title={content.title} name={content.displayName} contact={content.contactMethod} locale={content.locale} entries={content.entries} presentation={content.presentation} renderMedia={index => {
                const section = content.presentation?.sections.find(item => item.entryIndex === index);
                return <>{section?.fileIndexes.map(position => content.files?.[position] ? <SelectedFile key={position} file={content.files[position]} /> : null)}{section?.youtubeIndexes.map(position => content.youtube?.[position] ? <SelectedVideo key={content.youtube[position].key} video={content.youtube[position]} /> : null)}</>;
            }} />
            {content.downloads && <section aria-labelledby="shared-pdfs" className="space-y-4"><h2 id="shared-pdfs" className="text-xl font-semibold">PDF downloads</h2>{(['generated', 'uploaded'] as const).map(variant => {
                const pdf = content.downloads![variant];
                return <div key={variant}>{pdf.url ? <a className="inline-flex min-h-11 items-center underline" href={pdf.url}>{variant === 'generated' ? 'Download generated PDF' : 'Download uploaded PDF'} · {content.locale === 'de' ? 'German' : 'English'}</a> : <p className="text-muted">{variant === 'generated' ? 'Generated PDF' : 'Uploaded PDF'}: {pdf.state === 'disabled' ? 'not enabled by the owner' : pdf.state === 'processing' ? 'being prepared; reopen this page later' : 'unavailable; ask the owner for this language’s PDF'}</p>}</div>;
            })}</section>}
            {content.files && content.files.some((_, index) => !assignedFiles.has(index)) && <section aria-labelledby="shared-files" className="space-y-5"><h2 id="shared-files" className="text-xl font-semibold">Selected files</h2>{content.files.map((file, index) => assignedFiles.has(index) ? null : <SelectedFile key={index} file={file} />)}</section>}
            {content.youtube && <section aria-labelledby="shared-videos" className="space-y-5"><h2 id="shared-videos" className="text-xl font-semibold">Selected YouTube videos</h2>{content.youtube.length === 0 ? <p>No YouTube videos were selected for this publication.</p> : content.youtube.map((video, index) => assignedVideos.has(index) ? null : <SelectedVideo key={video.key} video={video} />)}<p className="text-sm text-muted">Changed access blocks future requests through this app. Already loaded external players may continue; public YouTube URLs cannot be recalled.</p></section>}
            <p className="text-sm text-muted">This link shares this retained version’s text{content.files ? ', selected files and enabled PDFs' : ''}{content.youtube ? ', and selected YouTube videos' : ''}. Access can be changed or disabled; copies already obtained cannot be recalled. This view does not prove that an employer received or read a submission.</p>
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
