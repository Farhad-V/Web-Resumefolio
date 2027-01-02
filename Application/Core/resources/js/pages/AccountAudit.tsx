import { Head, Link } from '@inertiajs/react';
import WorkspaceShell from '../components/WorkspaceShell';

type Details = {
    operation?: 'state' | 'administrator' | 'revoke_sessions';
    status?: number;
    old_state?: string;
    new_state?: string;
    old_is_admin?: boolean;
    new_is_admin?: boolean;
    version?: number;
};

type Event = {
    id: string;
    actorId: string | null;
    targetId: string | null;
    event: string;
    outcome: string;
    occurredAt: string;
    details: Details;
};

const eventLabels: Record<string, string> = {
    'account.invited': 'Account invited',
    'account.administrator_bootstrapped': 'Initial administrator created',
    'account.state_changed': 'Account status changed',
    'account.administrator_changed': 'Administrator duty changed',
    'account.revoke_sessions_changed': 'Account sessions revoked',
    'account.administration_rejected': 'Account change rejected',
};

const operationLabels = { state: 'Account status', administrator: 'Administrator duty', revoke_sessions: 'Session revocation' };
const statusLabels: Record<number, string> = { 403: 'Not permitted', 404: 'Account unavailable', 409: 'Version conflict', 422: 'Invalid request' };

export default function AccountAudit({ events, page, hasMore }: { events: Event[]; page: number; hasMore: boolean }) {
    return <>
        <Head title="Account audit" />
        <main className="min-w-0 px-4 py-8 text-ink sm:px-8">
            <h1 className="text-3xl font-semibold">Account audit</h1>
            <p className="mt-4 max-w-2xl text-muted">Read-only history of account administration for the past 180 days. Private profile, resume, application and repository activity is not included.</p>
            {events.length === 0 ? <p className="mt-8">No account administration events on this page.</p> :
                <ol className="mt-6 divide-y divide-line">
                    {events.map(event => <li className="min-w-0 py-5" key={event.id}>
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 className="text-lg font-semibold">{eventLabels[event.event] ?? 'Account administration'}</h2>
                            <span className="rounded-md border border-line px-2 py-1 text-sm">{event.outcome === 'accepted' ? 'Accepted' : event.outcome === 'denied' ? 'Denied' : event.outcome}</span>
                        </div>
                        <time className="mt-2 block text-sm text-muted" dateTime={event.occurredAt}>{event.occurredAt.replace('T', ' ').replace('Z', ' UTC')}</time>
                        <dl className="mt-3 grid min-w-0 gap-2 sm:grid-cols-[minmax(0,8rem)_minmax(0,1fr)]">
                            <dt className="font-medium">Actor ID</dt><dd className="wrap-anywhere">{event.actorId ?? 'System'}</dd>
                            <dt className="font-medium">Account ID</dt><dd className="wrap-anywhere">{event.targetId ?? 'Not recorded'}</dd>
                            {event.details.operation && <><dt className="font-medium">Operation</dt><dd>{operationLabels[event.details.operation]}</dd></>}
                            {event.details.status !== undefined && <><dt className="font-medium">Reason</dt><dd>{statusLabels[event.details.status] ?? 'Rejected'}</dd></>}
                            {event.details.old_state && event.details.new_state && <><dt className="font-medium">Status</dt><dd>{event.details.old_state} → {event.details.new_state}</dd></>}
                            {event.details.old_is_admin !== undefined && event.details.new_is_admin !== undefined && <><dt className="font-medium">Administrator</dt><dd>{event.details.old_is_admin ? 'Yes' : 'No'} → {event.details.new_is_admin ? 'Yes' : 'No'}</dd></>}
                            {event.details.version !== undefined && <><dt className="font-medium">Version</dt><dd>{event.details.version}</dd></>}
                        </dl>
                    </li>)}
                </ol>}
            <nav className="mt-6 flex flex-wrap items-center gap-4" aria-label="Account audit pages">
                {page > 1 && <Link className="underline underline-offset-4" href={`/admin/account-audit?page=${page - 1}`}>Newer events</Link>}
                <span>Page {page}</span>
                {hasMore && <Link className="underline underline-offset-4" href={`/admin/account-audit?page=${page + 1}`}>Older events</Link>}
                <Link className="underline underline-offset-4" href="/admin/accounts">Manage accounts</Link>
            </nav>
        </main>
    </>;
}

AccountAudit.layout = WorkspaceShell;
