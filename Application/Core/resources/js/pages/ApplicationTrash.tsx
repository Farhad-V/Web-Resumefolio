import { Head, Link, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton } from '../components/ResumeForms';

type Item = { id: string; company: string; opportunityTitle: string; version: number; archived: boolean; restoreUntil: string };
type Trash = { items: Item[]; previous: string | null; next: string | null };

function RecoverApplication({ item }: { item: Item }) {
    const form = useForm({ expectedVersion: item.version, trashed: false, confirmed: true });
    return <li className="space-y-2 py-4">
        <h2 className="break-words text-lg font-semibold">{item.company} · {item.opportunityTitle}</h2>
        <p>Recover before <time dateTime={item.restoreUntil}>{item.restoreUntil.slice(0, 10)} {item.restoreUntil.slice(11, 19)} UTC</time>.</p>
        <p className="text-muted">Returns to {item.archived ? 'the archive' : 'active applications'}.</p>
        <DraftErrors errors={form.errors} reload="/workspace/applications/trash" />
        <form onSubmit={event => { event.preventDefault(); form.patch(`/applications/${item.id}/trash`, { preserveScroll: true }); }}>
            <button type="submit" className={primaryButton} disabled={form.processing}>{form.processing ? 'Recovering…' : 'Recover application'}</button>
        </form>
    </li>;
}

export default function ApplicationTrash({ trash, status }: { trash: Trash; status?: string }) {
    return <><Head title="Application trash" /><main className="workspace-library workspace-applications space-y-6">
        <nav aria-label="Application views" className="workspace-section-nav"><Link href="/workspace/applications">All applications</Link><Link href="/workspace/applications?view=followups&scope=active">Follow-ups</Link><span aria-current="page" className="font-semibold">Trash</span></nav>
        <header className="workspace-application-heading space-y-3"><h1 className="text-3xl font-semibold">Application trash</h1><p className="text-muted">Recover private applications within 30 days. Expired items are no longer recoverable here; this does not establish that their stored data has been erased.</p></header>
        {status && <p role="status">{status}</p>}
        {trash.items.length ? <ul className="workspace-library-list divide-y divide-control">{trash.items.map(item => <RecoverApplication key={`${item.id}/${item.version}`} item={item} />)}</ul> : <p role="status">No recoverable applications in trash.</p>}
        <nav aria-label="Trash pages" className="flex flex-wrap gap-6">{trash.previous && <Link className="inline-flex min-h-11 items-center underline" href={trash.previous}>Previous applications</Link>}{trash.next && <Link className="inline-flex min-h-11 items-center underline" href={trash.next}>More applications</Link>}</nav>
    </main></>;
}
ApplicationTrash.layout = WorkspaceShell;
