/** Account-level Git authority client. The only plaintext value returned by
 * this module is a verified one-time issuance result. Never log result bodies.
 */
export type CredentialAccess = 'read' | 'write';
export type CredentialStatus = 'issued' | 'expired' | 'revoked';
export type GitCredential = Readonly<{
    id: string;
    access: CredentialAccess;
    createdAt: string;
    expiresAt: string;
    revokedAt: string | null;
    status: CredentialStatus;
}>;
export type CredentialPage = Readonly<{
    actorId: string;
    data: GitCredential[];
    nextCursor: string | null;
}>;
export type VerifiedIssuance = Readonly<{ id: string; token: string; expiresAt: string; page: CredentialPage }>;

export class CredentialRequestError extends Error {
    readonly kind: 'denied' | 'unconfirmed' | 'unavailable';
    constructor(kind: 'denied' | 'unconfirmed' | 'unavailable') {
        super(kind === 'denied'
            ? 'Your account access or session has changed.'
            : 'Credential information could not be verified.');
        this.kind = kind;
    }
}

const endpoint = '/identity/git-credentials';
const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/;
const hex = /^[a-f0-9]{64}$/;
const timestamp = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,6})?(?:Z|[+-](\d{2}):(\d{2}))$/;
const unconfirmed = () => new CredentialRequestError('unconfirmed');
const accessValid = (value: unknown): value is CredentialAccess => value === 'read' || value === 'write';
function identifier(value: unknown): value is string { return typeof value === 'string' && uuid.test(value); }
function date(value: unknown): value is string {
    if (typeof value !== 'string' || !Number.isFinite(Date.parse(value))) return false;
    const match = timestamp.exec(value);
    if (!match) return false;
    const [year, month, day, hour, minute, second, offsetHour, offsetMinute] = match.slice(1).map(Number);
    const leap = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
    const days = [31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    return year >= 1 && month >= 1 && month <= 12 && day >= 1 && day <= days[month - 1]
        && hour <= 23 && minute <= 59 && second <= 59
        && (match[7] === undefined || (offsetHour <= 23 && offsetMinute <= 59));
}
function object(value: unknown, fields: string[]): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value)
        && Object.keys(value).length === fields.length && fields.every(field => Object.hasOwn(value, field));
}
function validateCredential(value: unknown): GitCredential {
    if (!object(value, ['id', 'access', 'createdAt', 'expiresAt', 'revokedAt', 'status'])
        || !identifier(value.id) || !accessValid(value.access)
        || !date(value.createdAt) || !date(value.expiresAt)
        || Date.parse(value.createdAt) >= Date.parse(value.expiresAt)
        || !(value.revokedAt === null || (date(value.revokedAt) && Date.parse(value.revokedAt) >= Date.parse(value.createdAt)))
        || !(value.status === 'issued' || value.status === 'expired' || value.status === 'revoked')
        || (value.status === 'revoked') !== (value.revokedAt !== null)) throw unconfirmed();
    return { id: value.id, access: value.access, createdAt: value.createdAt, expiresAt: value.expiresAt,
        revokedAt: value.revokedAt, status: value.status };
}
export function displayedStatus(value: GitCredential, now = Date.now()): CredentialStatus {
    return value.status === 'issued' && Date.parse(value.expiresAt) <= now ? 'expired' : value.status;
}
function validatePage(value: unknown, actorId: string, cursor: string | null): CredentialPage {
    if (!identifier(actorId) || !object(value, ['actorId', 'data', 'nextCursor'])
        || value.actorId !== actorId || !Array.isArray(value.data) || value.data.length > 25) throw unconfirmed();
    const data = value.data.map(validateCredential);
    if (new Set(data.map(row => row.id)).size !== data.length
        || data.some((row, index) => (index > 0 && data[index - 1].id <= row.id) || (cursor !== null && row.id >= cursor))
        || !(value.nextCursor === null || (identifier(value.nextCursor) && data.length === 25 && value.nextCursor === data.at(-1)?.id))) {
        throw unconfirmed();
    }
    return { actorId, data, nextCursor: value.nextCursor };
}
function safeResponse(response: Response, expectedStatus: number): void {
    if (response.redirected || (response.url !== '' && typeof window !== 'undefined'
        && new URL(response.url).origin !== window.location.origin)) throw unconfirmed();
    if ([401, 403, 404, 419].includes(response.status)) throw new CredentialRequestError('denied');
    if (response.status !== expectedStatus || !response.headers.get('Cache-Control')?.split(',')
        .some(value => value.trim().toLowerCase() === 'no-store')) throw unconfirmed();
}
async function boundedJson(response: Response, maxBytes: number): Promise<unknown> {
    if (response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() !== 'application/json'
        || response.body === null) throw unconfirmed();
    const header = response.headers.get('Content-Length');
    if (header !== null && (!/^\d+$/.test(header) || Number(header) > maxBytes)) throw unconfirmed();
    const reader = response.body.getReader();
    const chunks: Uint8Array[] = [];
    let size = 0;
    try {
        for (;;) {
            const { done, value } = await reader.read();
            if (done) break;
            size += value.byteLength;
            if (size > maxBytes) { await reader.cancel(); throw unconfirmed(); }
            chunks.push(value);
        }
        const bytes = new Uint8Array(size);
        let offset = 0;
        for (const chunk of chunks) { bytes.set(chunk, offset); offset += chunk.byteLength; }
        return JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(bytes)) as unknown;
    } catch { throw unconfirmed(); }
    finally { reader.releaseLock(); }
}
function options(signal?: AbortSignal): RequestInit {
    return { credentials: 'same-origin', mode: 'same-origin', cache: 'no-store', redirect: 'error',
        referrerPolicy: 'no-referrer', signal, headers: { Accept: 'application/json' } };
}
function checkedCsrf(csrf: string): string {
    if (typeof csrf !== 'string' || csrf.length === 0 || csrf.length > 4096 || /[\s\x00-\x1f\x7f]/u.test(csrf)) {
        throw new CredentialRequestError('denied');
    }
    return csrf;
}
export function credentialCsrf(): string {
    const cookies = document.cookie.split(';').map(value => value.trim()).filter(value => value.startsWith('XSRF-TOKEN='));
    if (cookies.length !== 1) throw new CredentialRequestError('denied');
    try { return checkedCsrf(decodeURIComponent(cookies[0].slice('XSRF-TOKEN='.length))); }
    catch { throw new CredentialRequestError('denied'); }
}
export async function listCredentials(actorId: string, cursor: string | null = null, signal?: AbortSignal,
    transport: typeof fetch = fetch): Promise<CredentialPage> {
    if (!identifier(actorId) || !(cursor === null || identifier(cursor))) throw unconfirmed();
    try {
        const response = await transport(endpoint + (cursor ? '?cursor=' + cursor : ''), { ...options(signal), method: 'GET' });
        safeResponse(response, 200);
        return validatePage(await boundedJson(response, 32768), actorId, cursor);
    } catch (error) { throw error instanceof CredentialRequestError ? error : unconfirmed(); }
}

/** No retry, even if an issuance response is lost. Verify actor identity before
 * the state-changing request and again against the new metadata before reveal.
 */
export async function issueCredential(actorId: string, access: CredentialAccess, csrf: string, signal?: AbortSignal,
    transport: typeof fetch = fetch): Promise<VerifiedIssuance> {
    if (!identifier(actorId) || !accessValid(access)) throw unconfirmed();
    const header = checkedCsrf(csrf);
    const before = await listCredentials(actorId, null, signal, transport);
    try {
        const response = await transport(endpoint, { ...options(signal), method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': header },
            body: JSON.stringify({ access }) });
        safeResponse(response, 201);
        const value = await boundedJson(response, 4096);
        if (!object(value, ['data']) || !object(value.data, ['id', 'token', 'expiresAt'])
            || !identifier(value.data.id) || typeof value.data.token !== 'string' || !hex.test(value.data.token)
            || !date(value.data.expiresAt) || Date.parse(value.data.expiresAt) <= Date.now()) throw unconfirmed();
        const id = value.data.id, expiresAt = value.data.expiresAt, token = value.data.token;
        if (before.data.some(item => item.id === id)) throw unconfirmed();
        const page = await listCredentials(actorId, null, signal, transport);
        const row = page.data.find(item => item.id === id);
        if (!row || row.access !== access || displayedStatus(row) !== 'issued' || row.expiresAt !== expiresAt
            || signal?.aborted) throw unconfirmed();
        return { id, token, expiresAt, page };
    } catch (error) { throw error instanceof CredentialRequestError ? error : unconfirmed(); }
}

/** Recheck the selected page before DELETE. No automatic replay after a lost
 * response. Caller re-loads metadata and never assumes an error means no write.
 */
export async function revokeCredential(actorId: string, credential: GitCredential, cursor: string | null, csrf: string,
    signal?: AbortSignal, transport: typeof fetch = fetch): Promise<void> {
    if (!identifier(actorId) || !identifier(credential.id)) throw unconfirmed();
    const header = checkedCsrf(csrf);
    const page = await listCredentials(actorId, cursor, signal, transport);
    const row = page.data.find(item => item.id === credential.id);
    if (!row || displayedStatus(row) !== 'issued' || row.access !== credential.access
        || row.createdAt !== credential.createdAt || row.expiresAt !== credential.expiresAt
        || signal?.aborted) throw unconfirmed();
    try {
        const response = await transport(endpoint + '/' + credential.id, { ...options(signal), method: 'DELETE',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': header } });
        safeResponse(response, 204);
        const length = response.headers.get('Content-Length');
        if (length !== null && length !== '0') throw unconfirmed();
        // Chromium can expose an empty ReadableStream even on a genuine HTTP 204.
        // Accept only a stream that ends without any bytes; never accept content.
        if (response.body !== null) {
            const reader = response.body.getReader();
            try {
                for (;;) {
                    const { done, value } = await reader.read();
                    if (done) break;
                    if (!(value instanceof Uint8Array) || value.byteLength !== 0) {
                        await reader.cancel();
                        throw unconfirmed();
                    }
                }
            } finally { reader.releaseLock(); }
        }
    } catch (error) { throw error instanceof CredentialRequestError ? error : unconfirmed(); }
}
