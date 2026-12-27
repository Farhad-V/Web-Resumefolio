import { useForm } from '@inertiajs/react';
import { DraftErrors, language, primaryButton } from './ResumeForms';

export default function ResumeDraftTrash({ resumeId, locale, version, canTrash }: { resumeId: string; locale: 'en' | 'de'; version: number; canTrash: boolean }) {
    const form = useForm({ expectedVersion: version, trashed: true, confirmed: false });
    if (!canTrash) return <p className="text-sm text-muted">The {language[locale]} draft has publication/application references or unfinished PDF generation and cannot be moved to trash.</p>;
    return <details className="mt-3">
        <summary className="cursor-pointer text-sm underline underline-offset-4">Move {language[locale]} draft to trash</summary>
        <p className="mt-3 text-sm text-muted">Move this language draft to trash. Recover it within 30 days. Other language drafts and saved library files are not changed.</p>
        <DraftErrors errors={form.errors} reload="/workspace/resumes" />
        <form className="mt-3 space-y-3" onSubmit={event => { event.preventDefault(); form.patch(`/resumes/${resumeId}/drafts/${locale}/trash`, { preserveScroll: true }); }}>
            <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={form.data.confirmed} disabled={form.processing} onChange={event => form.setData('confirmed', event.target.checked)} />I confirm moving this {language[locale]} draft to trash.</label>
            <button className={primaryButton} disabled={form.processing || !form.data.confirmed}>{form.processing ? 'Moving to trash…' : `Move ${language[locale]} draft to trash`}</button>
        </form>
    </details>;
}
