import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, type FormEvent } from 'react';
import { language, primaryButton } from './ResumeForms';

export default function ResumeDraftTrash({ resumeId, locale, version, canTrash, uncertainMoves, onUncertain }: { resumeId: string; locale: 'en' | 'de'; version: number; canTrash: boolean; uncertainMoves: ReadonlySet<string>; onUncertain: (key: string) => void }) {
    const form = useForm({ expectedVersion: version, trashed: true, confirmed: false });
    const operationKey = `${resumeId}/${locale}/${version}`;
    const uncertain = uncertainMoves.has(operationKey);
    const active = useRef(false), feedback = useRef<HTMLDivElement>(null);
    const feedbackId = `draft-trash-${resumeId}-${locale}-${version}`;
    useEffect(() => {
        if (uncertain || Object.keys(form.errors).length > 0) feedback.current?.focus();
    }, [form.errors, uncertain]);
    useEffect(() => {
        if (!canTrash) return;
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault(); onUncertain(operationKey);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, [canTrash, onUncertain, operationKey]);
    function submit(event: FormEvent) {
        event.preventDefault();
        if (active.current || form.processing || uncertain || !form.data.confirmed || !canTrash) return;
        active.current = true; form.clearErrors();
        form.patch(`/resumes/${resumeId}/drafts/${locale}/trash`, { preserveScroll: true, onFinish: () => { active.current = false; } });
    }
    if (!canTrash) return <p className="text-sm text-muted">The {language[locale]} draft has publication/application references or unfinished PDF generation and cannot be moved to trash.</p>;
    return <details className="mt-3" open={uncertain || undefined}>
        <summary className="cursor-pointer text-sm underline underline-offset-4">Move {language[locale]} draft to trash</summary>
        <p className="mt-3 text-sm text-muted">Move this language draft to trash. Recover it within 30 days. Other language drafts and saved library files are not changed.</p>
        {(uncertain || Object.keys(form.errors).length > 0) && <div ref={feedback} id={feedbackId} role="alert" tabIndex={-1} className="my-6 space-y-3 text-danger focus:outline-2 focus:outline-offset-4 focus:outline-focus">
            {uncertain ? <><p>Could not confirm whether the {language[locale]} draft moved to trash.</p><p>Check saved resumes and draft trash before trying again. The move may already be saved. Nothing is retried automatically.</p><a href="/workspace/resumes" className="inline-flex min-h-11 items-center underline underline-offset-4">Check saved resumes</a></> : <>{Object.entries(form.errors).map(([field, message]) => <p key={field}>{String(message)}</p>)}<Link href="/workspace/resumes" className="underline underline-offset-4">Reload saved state</Link></>}
        </div>}
        <form className="mt-3 space-y-3" onSubmit={submit} aria-busy={form.processing}>
            <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={form.data.confirmed} disabled={form.processing || uncertain} onChange={event => form.setData('confirmed', event.target.checked)} />I confirm moving this {language[locale]} draft to trash.</label>
            <button className={primaryButton} disabled={form.processing || uncertain || !form.data.confirmed}>{form.processing ? 'Moving to trash…' : `Move ${language[locale]} draft to trash`}</button>
        </form>
    </details>;
}
