import { Head, Link, usePage } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import PublicationContent, { type PublicationSnapshot } from '../components/PublicationContent';

export default function PublicationShow({ publication }: { publication: { id: string; resumeId: string; revision: number; locale: string; snapshot: PublicationSnapshot } }) {
    const { status } = usePage<{ status?: string }>().props;
    return <><Head title={`Publication ${publication.revision}`} /><main className="mx-auto w-full max-w-3xl space-y-8 px-6 py-10 sm:px-8">
        <Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/resumes/${publication.resumeId}/drafts/${publication.locale}/publication`}>Review draft and publication history</Link>
        <div className="space-y-3"><h1 className="text-3xl font-semibold">Publication {publication.revision}</h1><p className="break-words text-xl">{publication.snapshot.title}</p>
            {status && <p role="status">{status}</p>}<p className="text-muted">This retained version stays separate from later draft changes. You are viewing it as the owner. Employer sharing is not enabled.</p></div>
        <PublicationContent snapshot={publication.snapshot} publicationId={publication.id} />
    </main></>;
}
PublicationShow.layout = WorkspaceShell;
