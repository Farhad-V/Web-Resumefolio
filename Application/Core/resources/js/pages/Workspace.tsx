import { Head, Link, usePage } from '@inertiajs/react';
import WorkspaceShell, { type WorkspaceContext } from '../components/WorkspaceShell';

type ProfileSummary = { state: 'empty' | 'ready' | 'unavailable'; entryCount: number | null };

export default function Workspace({ profileSummary }: { profileSummary: ProfileSummary }) {
    const { workspace } = usePage<{ workspace: WorkspaceContext | null }>().props;
    const forge = workspace?.forge;
    return <>
        <Head title="Your workspace" />
        <main className="workspace-dashboard">
            <div className="workspace-dashboard-heading">
                <div className="workspace-introduction"><h1>Your workspace</h1><p>Keep applications moving and prepare the materials you need next.</p></div>
                <Link className="workspace-primary" href="/workspace/applications">Track an application</Link>
            </div>
            <div className="workspace-dashboard-grid">
                <section className="workspace-dashboard-section" aria-labelledby="applications-heading">
                    <h2 id="applications-heading">Applications & follow-up</h2>
                    <p className="workspace-supporting">Review your manually recorded applications, current status and next actions.</p>
                    <Link className="workspace-dashboard-link" href="/workspace/applications">Open applications</Link>
                    <p className="workspace-dashboard-note">Recording an application does not send anything to an employer.</p>
                </section>
                <section className="workspace-dashboard-section" aria-labelledby="forge-heading">
                    <h2 id="forge-heading">ProjectForge</h2>
                    <p className="workspace-supporting">{forge?.state === 'available' ? 'Continue to your separate repository workspace.' : forge?.state === 'not_entitled' ? 'ProjectForge access is not enabled for this account.' : 'ProjectForge is currently unavailable. Your Core workspace remains available.'}</p>
                    <Link className="workspace-dashboard-link" href="/workspace/projectforge">{forge?.state === 'available' ? 'Review ProjectForge access' : 'View access information'}</Link>
                    <p className="workspace-dashboard-note">Repository permissions and Git credentials are checked separately.</p>
                </section>
            </div>
            <section className="workspace-sections" aria-labelledby="preparation-heading">
                <h2 id="preparation-heading">Professional materials</h2>
                <p className="workspace-supporting">Prepare private drafts and manage the files you want to use.</p>
                <ul>
                    <li><Link href="/workspace/resumes"><span><strong>Resumes</strong><span>Tailored English and German drafts</span></span><span className="workspace-availability">Open drafts</span></Link></li>
                    <li><Link href="/workspace/media"><span><strong>My Files</strong><span>Your private files and media</span></span><span className="workspace-availability">Open library</span></Link></li>
                </ul>
            </section>
            <section className="workspace-profile" aria-labelledby="profile-heading">
                <div><h2 id="profile-heading">{profileSummary.state === 'empty' ? 'Start with your private profile' : 'Your private profile'}</h2>
                    {profileSummary.state === 'unavailable'
                        ? <p role="alert">Your profile summary is unavailable. Reload the workspace to check again. No profile changes have been made.</p>
                        : profileSummary.state === 'empty'
                            ? <p>Add the experience, achievements and skills you want to reuse. Your entries stay private.</p>
                            : <p>You have {profileSummary.entryCount} saved professional {profileSummary.entryCount === 1 ? 'entry' : 'entries'}. Review them before preparing a tailored resume.</p>}
                </div>
                {profileSummary.state !== 'unavailable' && <Link className="workspace-primary" href="/profile">{profileSummary.state === 'empty' ? 'Build your profile' : 'Open private profile'}</Link>}
                {profileSummary.state === 'unavailable' && <Link className="workspace-primary" href="/workspace">Reload workspace</Link>}
            </section>
            <div className="workspace-footer"><p>English interface. Professional content keeps its own selected language.</p><Link href="/account">Review account & security</Link></div>
        </main>
    </>;
}

Workspace.layout = WorkspaceShell;
