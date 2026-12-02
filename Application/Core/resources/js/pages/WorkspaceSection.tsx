import { Head, Link, usePage } from '@inertiajs/react';
import WorkspaceShell, { type WorkspaceContext } from '../components/WorkspaceShell';

const sections = {
    resumes: { title: 'Resumes', description: 'Tailored resume drafts are not available yet. You can prepare reusable experience and achievements in your private profile.', action: 'Open private profile', href: '/profile' },
    media: { title: 'My Files', description: 'Private file uploads and media tools are not available yet. No files have been uploaded or shared from this page.', action: 'Back to workspace', href: '/workspace' },
    applications: { title: 'Applications', description: 'Application tracking is not available yet. Opening this page does not send an application, email or other external action.', action: 'Back to workspace', href: '/workspace' },
    projectforge: { title: 'ProjectForge', description: '', action: 'Back to workspace', href: '/workspace' },
};

export default function WorkspaceSection({ section }: { section: keyof typeof sections }) {
    const { workspace } = usePage<{ workspace: WorkspaceContext }>().props;
    const value = sections[section];
    const forge = workspace.forge;
    return <>
        <Head title={value.title} />
        <main><div className="workspace-introduction"><h1>{value.title}</h1></div>
            <section className="workspace-unavailable" aria-labelledby="availability-heading">
                <h2 id="availability-heading">{section === 'projectforge' ? forge.state === 'available' ? 'Open your separate workspace' : forge.state === 'not_entitled' ? 'Access is not enabled for this account' : 'ProjectForge is currently unavailable' : 'Not available yet'}</h2>
                <p>{section === 'projectforge' ? forge.state === 'available' ? 'ProjectForge opens in a new tab and checks its own sign-in and repository permissions. Core access does not grant Git write access.' : forge.state === 'not_entitled' ? 'An administrator must grant ProjectForge access separately. Your Core workspace remains available.' : 'Your account has ProjectForge entitlement, but no destination is configured here. Your Core workspace remains available.' : value.description}</p>
                {section === 'projectforge' && forge.state === 'available' && forge.url
                    ? <a className="workspace-primary" href={forge.url} target="_blank" rel="noopener noreferrer" referrerPolicy="no-referrer">Open ProjectForge <span aria-hidden="true">↗</span><span className="workspace-sr-only"> (opens in a new tab)</span></a>
                    : <Link className="workspace-primary" href={value.href}>{value.action}</Link>}
            </section>
        </main>
    </>;
}

WorkspaceSection.layout = WorkspaceShell;
