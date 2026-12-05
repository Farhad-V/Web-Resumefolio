import { Head } from '@inertiajs/react';
import ForgeShell from '../components/ForgeShell';

export default function WorkspaceAccess({ appName, status, correlationId }: { appName: string; status: number; correlationId: string }) {
    const title = status === 401 ? 'Sign in to ProjectForge' : status === 403 ? 'Access is not available' : 'ProjectForge is temporarily unavailable';
    const message = status === 401 ? 'Your ProjectForge session is missing or has ended. Continue with Core to check your access and sign in again.' : status === 403 ? 'Your current account or ProjectForge access does not permit this workspace. Contact your administrator if you expected access.' : 'The workspace could not verify access or load its data. This does not mean you have no repositories. Try signing in again when the service is available.';
    return <ForgeShell appName={appName}><Head title={`${title} · ${appName}`} /><section className="forge-access-state"><h1>{title}</h1><p>{message}</p><div className="forge-access-actions"><a className="forge-primary" href="/identity/start">Continue with Core</a><a className="forge-text-link" href="/">ProjectForge home</a></div><p className="forge-diagnostic">Support reference: <span>{correlationId}</span></p></section></ForgeShell>;
}
