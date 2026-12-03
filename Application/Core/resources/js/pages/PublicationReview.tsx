import { Head, Link, useForm, usePage } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';
import PublicationContent, { type PublicationSnapshot } from '../components/PublicationContent';
import { DraftErrors, primaryButton, textControl } from '../components/ResumeForms';

type Candidate = { snapshot: PublicationSnapshot; reviewToken: string; liveVersion: number; liveId: string | null; history: { id: string; revision: number }[] };
export default function PublicationReview({ candidate }: { candidate: Candidate }) {
    return <Review key={candidate.reviewToken} candidate={candidate} />;
}
function Review({ candidate }: { candidate: Candidate }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const snapshot = candidate.snapshot;
    const path = `/resumes/${snapshot.resumeId}/drafts/${snapshot.locale}`;
    const form = useForm({ operationId: crypto.randomUUID(), reviewToken: candidate.reviewToken, confirmed: false, displayName: '', contactMethod: '' });
    const meaningful = snapshot.entries.some(entry => /\S/u.test(entry.text));
    return <><Head title="Review publication" /><main className="mx-auto w-full max-w-3xl space-y-8 px-6 py-10 sm:px-8">
        <Link href={path} className="inline-flex min-h-11 items-center underline underline-offset-4">Return to private draft</Link>
        <div className="space-y-3"><h1 className="text-3xl font-semibold">Review publication</h1><p className="break-words text-xl">{snapshot.title}</p>
            <p className="text-muted">Confirm one exact saved version. This creates a retained publication record and replaces this language’s current publication. It does not enable employer access or publish a public link.</p></div>
        <PublicationContent snapshot={snapshot} />
        <form className="space-y-5 border-t border-control pt-7" onSubmit={event => { event.preventDefault(); form.post(`${path}/publications`); }}>
            <DraftErrors errors={{ ...errors, ...form.errors }} reload={`${path}/publication`} />
            <label className="block font-medium" htmlFor="publication-name">Display name for this publication</label><input id="publication-name" className={textControl} maxLength={120} required value={form.data.displayName} onChange={event => form.setData('displayName', event.target.value)} />
            <label className="block font-medium" htmlFor="publication-contact">Contact method for this publication</label><input id="publication-contact" className={textControl} maxLength={254} required value={form.data.contactMethod} onChange={event => form.setData('contactMethod', event.target.value)} />
            <p className="text-sm text-muted">Use the contact details you intend to include. Your sign-in email is not copied automatically.</p>
            <label className="flex min-h-11 cursor-pointer items-start gap-3"><input type="checkbox" className="mt-1 h-5 w-5 shrink-0" checked={form.data.confirmed} onChange={event => form.setData('confirmed', event.target.checked)} /><span>I reviewed saved draft version {snapshot.draftVersion} and its selected files and confirm this publication.</span></label>
            <button className={primaryButton} disabled={!meaningful || !form.data.confirmed || !form.data.displayName.trim() || !form.data.contactMethod.trim() || form.processing}>{form.processing ? 'Publishing selected version…' : 'Publish this selected version'}</button>
        </form>
        {candidate.history.length > 0 && <section className="space-y-3 border-t border-control pt-7"><h2 className="text-xl font-semibold">Retained publication history</h2><ul>{candidate.history.map(row => <li key={row.id}><Link className="inline-flex min-h-11 items-center underline underline-offset-4" href={`/resumes/${snapshot.resumeId}/publications/${row.id}`}>Open publication {row.revision}{row.id === candidate.liveId ? ' · Current' : ''}</Link></li>)}</ul><p className="text-sm text-muted">Showing the latest 20 retained versions.</p></section>}
    </main></>;
}
PublicationReview.layout = WorkspaceShell;
