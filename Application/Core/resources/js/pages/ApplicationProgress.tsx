import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import WorkspaceShell from '../components/WorkspaceShell';
import { primaryButton, textControl } from '../components/ResumeForms';
import { ApplicationStatusBadge } from '../components/ApplicationStatusBadge';

type ProgressEvent = { id: string; actorId: string; version: number; fromStatus: string; toStatus: string; fromOfferOutcome: string | null; toOfferOutcome: string | null; reason: string | null; effectiveAt: string; recordedAt: string };
type Application = { id: string; company: string; opportunityTitle: string; version: number; status: string; offerOutcome: string | null; canChange: boolean; materialState: string; materialCount: number; history: { items: ProgressEvent[]; previous: string | null; next: string | null } };
const states = ['preparing', 'ready', 'submitted', 'interview', 'offer', 'rejected', 'withdrawn'];
const label = (value: string) => value[0].toUpperCase() + value.slice(1);

export default function ApplicationProgress({ application, status }: { application: Application; status?: string }) {
    return <ProgressForm key={`${application.id}/${application.version}`} application={application} status={status} />;
}
function ProgressForm({ application: app, status }: { application: Application; status?: string }) {
    const path = `/applications/${app.id}/progress`;
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const time = (value: string) => new Date(value).toLocaleString(undefined, { timeZone: zone });
    const form = useForm({ operationId: crypto.randomUUID(), expectedVersion: app.version, status: app.status, offerOutcome: app.offerOutcome ?? '', reason: '', effectiveAt: '', confirmed: false });
    const [uncertain, setUncertain] = useState(false);
    const active = useRef(false), feedback = useRef<HTMLDivElement>(null);
    const errors = form.errors as Record<string, string>;
    const conflict = Boolean(errors.progress);
    const blocked = uncertain || conflict;
    useEffect(() => {
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault();
            setUncertain(true);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, []);
    useEffect(() => {
        if (uncertain || Object.keys(errors).length > 0) feedback.current?.focus();
    }, [form.errors, uncertain]);
    useEffect(() => {
        const stop = router.on('before', event => { if (form.processing) event.preventDefault(); });
        const unload = (event: BeforeUnloadEvent) => { if (form.processing) event.preventDefault(); };
        window.addEventListener('beforeunload', unload);
        return () => { stop(); window.removeEventListener('beforeunload', unload); };
    }, [form.processing]);
    function submit(event: FormEvent) {
        event.preventDefault();
        if (!app.canChange || active.current || form.processing || blocked || !form.data.confirmed) return;
        active.current = true;
        form.clearErrors();
        form.post(path, {
            preserveScroll: true,
            onError: () => form.setData('confirmed', false),
            onCancel: () => setUncertain(true),
            onFinish: () => { active.current = false; },
        });
    }
    function change(key: 'status' | 'offerOutcome' | 'reason' | 'effectiveAt', value: string) {
        form.setData(old => ({ ...old, [key]: value, confirmed: false, ...(key === 'status' && value !== 'offer' ? { offerOutcome: '' } : {}) }));
    }
    return <><Head title="Application progress" /><main className="workspace-library workspace-applications application-tracking space-y-6">
        <nav className="workspace-section-nav tracking-nav" aria-label="Application navigation"><Link className="inline-flex min-h-11 items-center underline" href="/workspace/applications">All applications</Link><Link className="inline-flex min-h-11 items-center underline" href={`/applications/${app.id}`}>Application details</Link></nav>
        <header className="workspace-application-heading space-y-3"><h1 className="text-3xl font-semibold">Application progress</h1><div className="tracking-detail-title"><p className="break-words text-xl font-semibold">{app.company} · {app.opportunityTitle}</p><ApplicationStatusBadge status={app.status} archived={!app.canChange} /></div><p>Current status: <strong>{label(app.status)}</strong>{app.offerOutcome ? ` · ${label(app.offerOutcome)}` : ''}</p><a className="inline-flex min-h-11 items-center underline" href="#progress-history">View progress history</a></header>
        <section className="space-y-3 tracking-panel" aria-label="Actual material completeness"><p>{app.materialState === 'recorded' ? `${app.materialCount} preserved actual-material record(s). These do not prove delivery or receipt.` : 'Actual material is incomplete: no complete submitted set is recorded.'}</p><p className="text-muted">Status and material capture are independent. You can record Submitted without a complete set. Recording progress never sends material or rewrites an earlier set.</p></section>
        {(uncertain || Object.keys(errors).length > 0) && <div ref={feedback} tabIndex={-1} role="alert" className="tracking-panel space-y-3 text-danger focus:outline-2 focus:outline-offset-4 focus:outline-focus">
            {uncertain ? <><h2 className="text-xl font-semibold">Progress could not be confirmed</h2><p>The event may already be recorded. Check saved progress and history before recording another event. Your current inputs are kept here until you reload; nothing is retried automatically.</p></> : <><h2 className="text-xl font-semibold">Progress request was not accepted</h2><ul className="space-y-2">{Object.entries(errors).map(([field, message]) => <li key={field}>{message}</li>)}</ul>{conflict && <p>Check saved progress and history before another event. Earlier history is preserved.</p>}</>}
            {blocked && <a className="inline-flex min-h-11 items-center underline" href={path}>Check saved progress</a>}
        </div>}
        {status && !blocked && <p role="status">{status}</p>}
        {!app.canChange && <p>This application is archived. Progress is read-only.</p>}
        <form className="space-y-5" aria-busy={form.processing} onSubmit={submit}>
            <fieldset disabled={!app.canChange || form.processing || blocked} className="tracking-panel space-y-5"><legend className="tracking-legend">Record a progress event</legend>
                <p>Choose any status, including a backward move or the same status for another occurrence. A reason is optional.</p>
                <label className="block">New status<select className={textControl} value={form.data.status} onChange={event => change('status', event.target.value)}>{states.map(state => <option key={state} value={state}>{label(state)}</option>)}</select></label>
                {form.data.status === 'offer' && <label className="block">Offer outcome (optional)<select className={textControl} value={form.data.offerOutcome} onChange={event => change('offerOutcome', event.target.value)}><option value="">No outcome recorded</option><option value="accepted">Accepted</option><option value="declined">Declined</option></select></label>}
                <label className="block">Reason (optional)<textarea className={textControl} maxLength={2048} value={form.data.reason} onChange={event => change('reason', event.target.value)} /></label>
                <label className="block">Effective time (optional, include UTC offset)<input className={textControl} maxLength={64} placeholder="2026-12-05T15:00:00+01:00" value={form.data.effectiveAt} onChange={event => change('effectiveAt', event.target.value)} /></label><p className="text-sm text-muted">Leave blank to use the recording time. History shows when progress occurred separately from when it was recorded.</p>
                <label className="flex min-h-11 items-start gap-3"><input className="mt-1" type="checkbox" required checked={form.data.confirmed} onChange={event => form.setData('confirmed', event.target.checked)} /><span>I confirm this manual progress event. It will be added to history.</span></label>
            </fieldset><button className={primaryButton} disabled={!app.canChange || form.processing || blocked || !form.data.confirmed}>{form.processing ? 'Recording progress…' : 'Record progress event'}</button>
        </form>
        <section className="tracking-panel space-y-4" aria-labelledby="progress-history"><h2 id="progress-history" tabIndex={-1} className="text-xl font-semibold">Progress history</h2><p className="text-sm text-muted">Newest recorded events first. Times shown in {zone}. Earlier events remain unchanged.</p>{app.history.items.length === 0 && <p>No progress events recorded yet.</p>}
            <ol className="tracking-history-list">{app.history.items.map(item => <li key={item.id} className="space-y-2 py-5"><div className="tracking-event-status"><ApplicationStatusBadge status={item.fromStatus} />{item.fromOfferOutcome && <span>({item.fromOfferOutcome})</span>}<span>to</span><ApplicationStatusBadge status={item.toStatus} />{item.toOfferOutcome && <span>({item.toOfferOutcome})</span>}</div><p>Effective: <time dateTime={item.effectiveAt} title={item.effectiveAt}>{time(item.effectiveAt)}</time></p><p>Recorded: <time dateTime={item.recordedAt} title={item.recordedAt}>{time(item.recordedAt)}</time></p><p className="break-all text-sm text-muted">Recorded by your account · {item.actorId}</p>{item.reason && <p className="whitespace-pre-wrap break-words">{item.reason}</p>}</li>)}</ol>
            <nav aria-label="Progress history pages" className="flex flex-wrap gap-6">{app.history.previous && <Link className="inline-flex min-h-11 items-center underline" href={app.history.previous}>Newer events</Link>}{app.history.next && <Link className="inline-flex min-h-11 items-center underline" href={app.history.next}>Older events</Link>}</nav>
        </section>
    </main></>;
}
ApplicationProgress.layout = WorkspaceShell;
