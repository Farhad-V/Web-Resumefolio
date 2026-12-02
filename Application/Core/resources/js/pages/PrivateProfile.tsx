import WorkspaceShell from '../components/WorkspaceShell';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Entry = { id: string; text: string };
type Profile = { id: string; version: number; entries: Entry[] };

export default function PrivateProfile({ profile }: { profile: Profile }) {
    const { status } = usePage<{ status?: string }>().props;
    const form = useForm({ expectedVersion: profile.version, entries: profile.entries });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.patch(`/profiles/${profile.id}`, { onSuccess: page => form.setData('expectedVersion', (page.props.profile as Profile).version) });
    }
    function move(index: number, direction: number) {
        const entries = [...form.data.entries];
        [entries[index], entries[index + direction]] = [entries[index + direction], entries[index]];
        form.setData('entries', entries);
    }
    return <>
        <Head title="Your private profile" />
        <main className="min-h-screen bg-white px-6 py-16 text-slate-950 sm:px-8">
            <div className="mx-auto max-w-xl">
                <h1 className="text-3xl font-semibold">Your private profile</h1>
                <p className="mt-4 text-slate-700">Keep reusable professional entries here. These entries are visible only to you.</p>
                {status && <p role="status" className="mt-6">{status}</p>}
                <form onSubmit={submit} className="mt-8 space-y-8">
                    {Object.keys(form.errors).length > 0 && <div role="alert" className="space-y-2 text-red-800">{Object.entries(form.errors).map(([key, error]) => <p key={key}>{error}</p>)}<Link href={`/profiles/${profile.id}`} className="underline underline-offset-4">Reload saved profile</Link></div>}
                    {form.data.entries.length === 0 && <p className="text-slate-700">No entries yet. Add an experience, achievement or skill you want to reuse.</p>}
                    {form.data.entries.map((entry, index) => <div key={entry.id}>
                        <label htmlFor={entry.id} className="block font-medium">Professional entry {index + 1}</label>
                        <textarea id={entry.id} required maxLength={2000} rows={5} value={entry.text} onChange={event => form.setData('entries', form.data.entries.map(item => item.id === entry.id ? { ...item, text: event.target.value } : item))} className="mt-2 w-full rounded-md border border-slate-500 p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950" />
                        <div className="mt-2 flex flex-wrap gap-5">
                            <button type="button" disabled={index === 0} onClick={() => move(index, -1)} className="underline underline-offset-4 disabled:opacity-40" aria-label={`Move entry ${index + 1} up`}>Move up</button>
                            <button type="button" disabled={index === form.data.entries.length - 1} onClick={() => move(index, 1)} className="underline underline-offset-4 disabled:opacity-40" aria-label={`Move entry ${index + 1} down`}>Move down</button>
                            <button type="button" onClick={() => form.setData('entries', form.data.entries.filter(item => item.id !== entry.id))} className="underline underline-offset-4" aria-label={`Remove entry ${index + 1}`}>Remove</button>
                        </div>
                    </div>)}
                    <button type="button" disabled={form.data.entries.length >= 100} onClick={() => form.setData('entries', [...form.data.entries, { id: crypto.randomUUID(), text: '' }])} className="underline underline-offset-4 disabled:opacity-40">Add professional entry</button>
                    <p className="text-sm text-slate-700">Up to 100 entries, with 2,000 characters per entry. Saving does not publish or share your profile.</p>
                    <button disabled={form.processing} className="w-full rounded-md bg-slate-950 px-4 py-3 font-semibold text-white hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950 disabled:opacity-60">{form.processing ? 'Saving…' : 'Save private profile'}</button>
                </form>
                <Link href="/workspace" className="mt-8 inline-block underline underline-offset-4">Back to workspace</Link>
            </div>
        </main>
    </>;
}

PrivateProfile.layout = WorkspaceShell;
