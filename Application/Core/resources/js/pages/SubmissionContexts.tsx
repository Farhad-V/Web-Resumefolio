import { Head, Link, useForm } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import { DraftErrors, primaryButton, textControl } from '../components/ResumeForms';

export default function SubmissionContexts({ contexts }: { contexts: { resumeId: string; title: string; canCreate: boolean; items: { id: string; company: string; opportunityTitle: string }[]; previous: string | null; next: string | null } }) {
    const form = useForm({ operationId: crypto.randomUUID(), company: '', opportunityTitle: '' });
    const path = `/resumes/${contexts.resumeId}`;
    return <><Head title="Actual submission history" /><main className="mx-auto w-full max-w-3xl space-y-7 px-6 py-10 sm:px-8">
        <Link className="inline-flex min-h-11 items-center underline" href="/workspace/resumes">Back to resumes</Link>
        <h1 className="text-3xl font-semibold">Actual submission history</h1><p className="break-words text-xl">{contexts.title}</p>
        <p className="text-muted">Keep the exact material you report sending for each opportunity. A saved record does not send an application, confirm employer receipt or change application progress.</p>
        <section className="space-y-4" aria-labelledby="existing-contexts"><h2 id="existing-contexts" className="text-xl font-semibold">Your opportunities</h2>
            {contexts.items.length === 0 && <p>No opportunities recorded for this resume yet.</p>}
            <ul className="divide-y divide-control">{contexts.items.map(item => <li key={item.id} className="py-4"><Link className="inline-flex min-h-11 items-center break-words underline" href={`${path}/submission-contexts/${item.id}`}>{item.company} · {item.opportunityTitle}</Link></li>)}</ul>
            <nav aria-label="Opportunity pages" className="flex gap-6">{contexts.previous && <Link className="inline-flex min-h-11 items-center underline" href={contexts.previous}>Previous opportunities</Link>}{contexts.next && <Link className="inline-flex min-h-11 items-center underline" href={contexts.next}>More opportunities</Link>}</nav>
        </section>
        {contexts.canCreate && <section className="space-y-4 border-t border-control pt-7" aria-labelledby="new-context"><h2 id="new-context" className="text-xl font-semibold">Add an opportunity</h2>
            <DraftErrors errors={form.errors} reload={`${path}/submissions`} />
            <form className="space-y-5" onSubmit={event => { event.preventDefault(); form.post(`${path}/submission-contexts`); }}>
                <label className="block">Company<input className={textControl} required maxLength={255} value={form.data.company} onChange={event => form.setData('company', event.target.value)} /></label>
                <label className="block">Opportunity or role<input className={textControl} required maxLength={255} value={form.data.opportunityTitle} onChange={event => form.setData('opportunityTitle', event.target.value)} /></label>
                <button className={primaryButton} disabled={form.processing}>{form.processing ? 'Saving opportunity…' : 'Save opportunity'}</button>
            </form>
        </section>}
    </main></>;
}
SubmissionContexts.layout = WorkspaceShell;
