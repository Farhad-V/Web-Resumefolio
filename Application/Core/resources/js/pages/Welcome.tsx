import { Head, Link } from '@inertiajs/react';

export default function Welcome({ appName }: { appName: string }) {
    return (
        <>
            <Head title={appName} />
            <main className="min-h-screen bg-white px-8 py-16 text-slate-950">
                <h1 className="text-3xl font-semibold">{appName}</h1>
                <Link href="/login" className="mt-6 inline-block underline underline-offset-4">Sign in</Link>
            </main>
        </>
    );
}
