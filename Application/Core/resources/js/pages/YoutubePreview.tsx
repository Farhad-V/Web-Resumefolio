import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import { primaryButton } from '../components/ResumeForms';
import type { YoutubeLink } from '../components/YoutubeLibrary';

function Preview({ link }: { link: YoutubeLink }) {
    const [loaded, setLoaded] = useState(false);
    return <>
        <Head title={link.name} />
        <main className="mx-auto w-full max-w-3xl px-6 py-10 sm:px-8 sm:py-14">
            <Link href="/workspace/media#youtube-library" className="inline-flex min-h-11 items-center underline underline-offset-4">Back to My Files</Link>
            <h1 className="mt-6 break-words text-3xl font-semibold">{link.name}</h1>
            <p className="mt-4 text-muted">This saved link is private in your workspace. The video itself is hosted by YouTube; its owner controls availability and embedding.</p>
            <p className="mt-3 text-sm text-muted">Loading the player connects your browser to YouTube and its delivery services, sharing your network address and this site's origin. YouTube's terms and privacy policies apply. No private uploaded files are sent.</p>
            {!loaded ? <button type="button" className={`${primaryButton} mt-6`} onClick={() => setLoaded(true)}>Load YouTube player</button> : <div className="mt-6 space-y-3">
                <iframe title={`YouTube video: ${link.name}`} src={link.embedUrl} className="aspect-video min-h-[200px] w-full rounded-md border border-control" sandbox="allow-scripts allow-same-origin allow-presentation" allow="encrypted-media; fullscreen; picture-in-picture" allowFullScreen referrerPolicy="strict-origin" />
                <button type="button" onClick={() => setLoaded(false)} className="min-h-11 underline underline-offset-4">Unload player</button>
            </div>}
            <p className="mt-6 text-sm text-muted">Private, removed, age-restricted or embedding-disabled videos may not play here. This app does not check external availability or control access on YouTube.</p>
            <a href={link.url} target="_blank" rel="noopener noreferrer" className="mt-3 inline-flex min-h-11 items-center underline underline-offset-4">Open video on YouTube</a>
        </main>
    </>;
}

export default function YoutubePreview({ link }: { link: YoutubeLink }) {
    return <Preview key={link.id} link={link} />;
}

YoutubePreview.layout = WorkspaceShell;
