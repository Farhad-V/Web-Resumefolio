import { Head, Link } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';

type ProfileSummary = { state: 'empty' | 'ready' | 'unavailable'; entryCount: number | null };

export default function Workspace({ profileSummary }: { profileSummary: ProfileSummary }) {
    return <>
        <Head title="Your workspace" />
        <main>
            <div className="workspace-introduction"><h1>Your workspace</h1><p>A private place to prepare your professional story and keep the next step in view.</p></div>
            <section className="workspace-profile" aria-labelledby="profile-heading">
                <div><h2 id="profile-heading">Start with your private profile</h2>
                    {profileSummary.state === 'unavailable'
                        ? <p role="alert">Your profile summary is unavailable. Reload the workspace to check again. No profile changes have been made.</p>
                        : profileSummary.state === 'empty'
                            ? <p>Add the experience, achievements and skills you want to reuse. Your entries stay private.</p>
                            : <p>You have {profileSummary.entryCount} saved professional {profileSummary.entryCount === 1 ? 'entry' : 'entries'}. Review them before preparing a tailored resume.</p>}
                </div>
                {profileSummary.state !== 'unavailable' && <Link className="workspace-primary" href="/profile">{profileSummary.state === 'empty' ? 'Build your profile' : 'Open private profile'} <span aria-hidden="true">↗</span></Link>}
                {profileSummary.state === 'unavailable' && <Link className="workspace-primary" href="/workspace">Reload workspace</Link>}
            </section>
            <section className="workspace-sections" aria-labelledby="preparation-heading">
                <h2 id="preparation-heading">Your preparation space</h2>
                <p className="workspace-supporting">Prepare private resume drafts, text files and images. Application tools will follow.</p>
                <ul>
                    <li><Link href="/workspace/resumes"><span><strong>Resumes</strong><span>Tailored English and German drafts</span></span><span className="workspace-availability">Open drafts <span aria-hidden="true">→</span></span></Link></li>
                    <li><Link href="/workspace/media"><span><strong>My Files</strong><span>Private text and image library; more media types will follow</span></span><span className="workspace-availability">Open library <span aria-hidden="true">→</span></span></Link></li>
                    <li><Link href="/workspace/applications"><span><strong>Applications</strong><span>Manually recorded application activity</span></span><span className="workspace-availability">Not available yet <span aria-hidden="true">→</span></span></Link></li>
                </ul>
            </section>
            <div className="workspace-footer"><p>English interface. Professional content will keep its own selected language.</p><Link href="/account">Review account & security</Link></div>
        </main>
    </>;
}

Workspace.layout = WorkspaceShell;
