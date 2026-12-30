export const applicationStatusLabel = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

export function ApplicationStatusBadge({ status, archived = false }: { status: string; archived?: boolean }) {
    return <span className="tracking-status" data-status={status}>
        <span className="tracking-status-dot" aria-hidden="true" />{applicationStatusLabel(status)}{archived && <span className="tracking-archived"> · Archived</span>}
    </span>;
}
