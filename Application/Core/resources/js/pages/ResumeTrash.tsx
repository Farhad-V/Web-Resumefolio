import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import { language, primaryButton } from '../components/ResumeForms';

type Item = { resumeId: string; title: string; locale: 'en' | 'de'; version: number; restoreUntil: string };
type Trash = { items: Item[]; previous: string | null; next: string | null };

function RecoverDraft({ item }: { item: Item }) {
    const form = useForm({ expectedVersion: item.version, trashed: false, confirmed: true });
    const [uncertain, setUncertain] = useState(false);
    const active = useRef(false), feedback = useRef<HTMLDivElement>(null);
    const conflict = Object.hasOwn(form.errors, 'draft');
    const feedbackId = `draft-recover-${item.resumeId}-${item.locale}-${form.data.expectedVersion}`;
    const titleId = `${feedbackId}-title`, actionId = `${feedbackId}-action`, messageId = `${feedbackId}-message`;
    useEffect(() => {
        if (uncertain || Object.keys(form.errors).length > 0) feedback.current?.focus();
    }, [form.errors, uncertain]);
    useEffect(() => {
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault(); setUncertain(true);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, []);
    function submit(event: FormEvent) {
        event.preventDefault();
        if (active.current || form.processing || uncertain || conflict) return;
        active.current = true; form.clearErrors();
        form.patch(`/resumes/${item.resumeId}/drafts/${item.locale}/trash`, {
            preserveScroll: true,
            onCancel: () => { setUncertain(true); },
            onFinish: () => { active.current = false; },
        });
    }
    return <li className="space-y-2 py-4">
        <h2 id={titleId} className="break-words text-lg font-semibold">{item.title} · {language[item.locale]}</h2>
        <p>Recover before <time dateTime={item.restoreUntil}>{item.restoreUntil.slice(0, 10)} {item.restoreUntil.slice(11, 19)} UTC</time>.</p>
        {(uncertain || Object.keys(form.errors).length > 0) && <div ref={feedback} id={feedbackId} data-workspace-feedback role="alert" aria-labelledby={`${titleId} ${messageId}`} tabIndex={-1} className="my-6 space-y-3 text-danger focus:outline-2 focus:outline-offset-4 focus:outline-focus">
            {uncertain ? <>
                <div id={messageId} className="space-y-3">
                <p>Could not confirm recovery of the {language[item.locale]} draft.</p>
                <p>Check saved resumes and draft trash before trying again. The draft may already be recovered. Nothing is retried automatically.</p>
                </div>
                <div className="flex flex-wrap gap-4">
                    <a href="/workspace/resumes" tabIndex={0} className="inline-flex min-h-11 items-center underline underline-offset-4">Check saved resumes</a>
                    <a href="/workspace/resumes/trash" tabIndex={0} className="inline-flex min-h-11 items-center underline underline-offset-4">Check draft trash</a>
                </div>
            </> : <><div id={messageId} className="space-y-3">{Object.entries(form.errors).map(([field, message]) => <p key={field}>{String(message)}</p>)}{conflict && <p>Reload the current trash list before recovering again. The draft may have changed or become unavailable.</p>}</div><Link href="/workspace/resumes/trash" tabIndex={0} className="inline-flex min-h-11 items-center underline underline-offset-4">Reload saved state</Link></>}
        </div>}
        <p role="status" aria-atomic="true" className="sr-only">{form.processing ? `Recovering the ${language[item.locale]} draft of ${item.title}.` : ''}</p>
        <form onSubmit={submit} aria-busy={form.processing}>
            <button type="submit" aria-labelledby={`${actionId} ${titleId}`} className={primaryButton} disabled={form.processing || uncertain || conflict}><span id={actionId}>{form.processing ? 'Recovering…' : 'Recover draft'}</span></button>
        </form>
    </li>;
}

export default function ResumeTrash({ trash, status }: { trash: Trash; status?: string }) {
    const feedback = useRef<HTMLDivElement>(null);
    useEffect(() => { if (status) feedback.current?.focus(); }, [status, trash.items]);
    return <><Head title="Resume draft trash" /><main className="workspace-library workspace-resumes space-y-6">
        <nav className="workspace-section-nav" aria-label="Resume views"><Link href="/workspace/resumes" tabIndex={0}>All resume drafts</Link><span aria-current="page" className="font-semibold">Draft trash</span></nav>
        <header className="workspace-page-heading"><div><h1>Resume draft trash</h1><p>Recover private language drafts within 30 days. Expired drafts cannot be recovered here; their stored data is not necessarily erased.</p></div></header>
        {status && <div ref={feedback} id="resume-recovery-status" data-workspace-feedback role="status" aria-labelledby="resume-recovery-message" aria-atomic="true" tabIndex={-1} className="space-y-3 focus:outline-2 focus:outline-offset-4 focus:outline-focus"><p id="resume-recovery-message">{status}</p><Link href="/workspace/resumes" tabIndex={0} className="inline-flex min-h-11 items-center underline underline-offset-4">Open saved resumes</Link></div>}
        {trash.items.length ? <ul className="workspace-library-list divide-y divide-control">{trash.items.map(item => <RecoverDraft key={`${item.resumeId}/${item.locale}`} item={item} />)}</ul> : <p>No recoverable drafts in trash.</p>}
        <nav aria-label="Trash pages" className="flex flex-wrap gap-6">{trash.previous && <Link tabIndex={0} className="inline-flex min-h-11 items-center underline" href={trash.previous}>Previous drafts</Link>}{trash.next && <Link tabIndex={0} className="inline-flex min-h-11 items-center underline" href={trash.next}>More drafts</Link>}</nav>
    </main></>;
}
ResumeTrash.layout = WorkspaceShell;
