export type RepositoryState = 'provisioning' | 'active';
export type PendingRepository = { id: string; displayName: string; state: RepositoryState };
export type CreationAttempt = Readonly<{ key: string; name: string }>;
export type CreationOutcome =
    | { kind: 'accepted'; repository: { id: string; state: RepositoryState } }
    | { kind: 'error'; message: string; editable: boolean; retryable: boolean };

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
const unknown: CreationOutcome = { kind: 'error', editable: false, retryable: true,
    message: 'Your request could not be confirmed. Check pending requests or retry this same request.' };

async function json(response: Response): Promise<unknown> {
    if (response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() !== 'application/json' || !response.body) throw new Error('Invalid response');
    const reader = response.body.getReader();
    const chunks: Uint8Array[] = [];
    let size = 0;
    for (;;) {
        const { done, value } = await reader.read();
        if (done) break;
        size += value.byteLength;
        if (size > 8192) { await reader.cancel(); throw new Error('Response too large'); }
        chunks.push(value);
    }
    const bytes = new Uint8Array(size);
    let offset = 0;
    for (const chunk of chunks) { bytes.set(chunk, offset); offset += chunk.byteLength; }
    return JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(bytes));
}

function object(value: unknown, fields: string[]): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value)
        && Object.keys(value).length === fields.length && fields.every(field => Object.hasOwn(value, field));
}
function state(value: unknown): value is RepositoryState { return value === 'provisioning' || value === 'active'; }

export async function createRepository(attempt: CreationAttempt, csrf: string, signal?: AbortSignal, transport: typeof fetch = fetch): Promise<CreationOutcome> {
    try {
        const response = await transport('/workspace/repositories', {
            method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrf, 'Idempotency-Key': attempt.key },
            body: JSON.stringify({ displayName: attempt.name }),
        });
        if (response.status === 202) {
            const value = await json(response);
            if (!object(value, ['data']) || !object(value.data, ['id', 'state']) || typeof value.data.id !== 'string'
                || !uuid.test(value.data.id) || !state(value.data.state)) return unknown;
            return { kind: 'accepted', repository: { id: value.data.id, state: value.data.state } };
        }
        if ([400, 413, 415, 422].includes(response.status)) return { kind: 'error', editable: true, retryable: false,
            message: 'Check the repository name and submit again. Use 1–120 characters without control characters.' };
        if ([401, 403, 419].includes(response.status)) return { kind: 'error', editable: false, retryable: false,
            message: 'Your session or access has changed. Return to Core and sign in again before continuing.' };
        if (response.status === 409) return { kind: 'error', editable: false, retryable: false,
            message: 'This request conflicts with an earlier submission. Check pending requests before creating another repository.' };
        return unknown;
    } catch { return unknown; }
}

export async function repositoryStatus(id: string, signal?: AbortSignal, transport: typeof fetch = fetch): Promise<PendingRepository> {
    if (!uuid.test(id)) throw new Error('Invalid repository');
    const response = await transport(`/workspace/repositories/${id}/provisioning`, {
        credentials: 'same-origin', cache: 'no-store', redirect: 'error', headers: { Accept: 'application/json' }, signal,
    });
    if (!response.ok) throw new Error([401, 403, 404].includes(response.status)
        ? 'This repository is no longer available to your current session.' : 'Status could not be checked. Try checking again.');
    const value = await json(response);
    if (!object(value, ['data']) || !object(value.data, ['id', 'displayName', 'state']) || value.data.id !== id
        || typeof value.data.displayName !== 'string' || Array.from(value.data.displayName).length > 120 || !state(value.data.state)) throw new Error('Invalid status response');
    return { id, displayName: value.data.displayName, state: value.data.state };
}