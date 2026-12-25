import { Head, Link, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, language, primaryButton } from '../components/ResumeForms';

type Item = { resumeId: string; title: string; locale: 'en' | 'de'; version: number; restoreUntil: string };
type Trash = { items: Item[]; previous: string | null; next: string | null };

function RecoverDraft({ item }: { item: Item }) {
    const form = useForm({ expectedVersion: item.version, trashed: false, confirmed: true });
    return <li className="space-y-2 py-4">
        <h2 className="break-words text-lg font-semibold">{item.title} · {language[item.locale]}</h2>
        <p>Recover before <time dateTime={item.restoreUntil}>{item.restoreUntil.slice(0, 10)} {item.restoreUntil.slice(11, 19)} UTC</time>.</p>
        <DraftErrors errors={form.errors} reload="/workspace/resumes/trash" />
        <form onSubmit={event => { event.preventDefault(); form.patch(`/resumes/${item.resumeId}/drafts/${item.locale}/trash`, { preserveScroll: true }); }}>
            <button type="submit" className={primaryButton} disabled={form.processing}>{form.processing ? 'Recovering…' : 'Recover draft'}</button>
        </form>
    </li>;
}

export default function ResumeTrash({ trash, status }: { trash: Trash; status?: string }) {
    return <><Head title="Resume draft trash" /><main className="workspace-library workspace-resumes space-y-6">
        <nav className="workspace-section-nav" aria-label="Resume views"><Link href="/workspace/resumes">All resume drafts</Link><span aria-current="page" className="font-semibold">Draft trash</span></nav>
        <header className="workspace-page-heading"><div><h1>Resume draft trash</h1><p>Recover private language drafts within 30 days. Expired drafts cannot be recovered here; their stored data is not necessarily erased.</p></div></header>
        {status && <p role="status">{status}</p>}
        {trash.items.length ? <ul className="workspace-library-list divide-y divide-control">{trash.items.map(item => <RecoverDraft key={`${item.resumeId}/${item.locale}/${item.version}`} item={item} />)}</ul> : <p role="status">No recoverable drafts in trash.</p>}
        <nav aria-label="Trash pages" className="flex flex-wrap gap-6">{trash.previous && <Link className="inline-flex min-h-11 items-center underline" href={trash.previous}>Previous drafts</Link>}{trash.next && <Link className="inline-flex min-h-11 items-center underline" href={trash.next}>More drafts</Link>}</nav>
    </main></>;
}
ResumeTrash.layout = WorkspaceShell;
