import { Head } from '@inertiajs/react';
import ForgeShell from '../components/ForgeShell';

export default function Welcome({ appName, identityEnabled }: { appName: string; identityEnabled: boolean }) {
    return (
        <ForgeShell appName={appName}>
            <Head title={appName} />
            <section className="forge-access-state">
                <h1>Your project workspace</h1>
                <p>Sign in with your invited Core account. ProjectForge checks your current access before opening the workspace.</p>
                {identityEnabled ? <div className="forge-access-actions"><a className="forge-primary" href="/identity/start">Continue with Core</a></div> : <p role="status">ProjectForge sign-in is currently unavailable.</p>}
            </section>
        </ForgeShell>
    );
}
