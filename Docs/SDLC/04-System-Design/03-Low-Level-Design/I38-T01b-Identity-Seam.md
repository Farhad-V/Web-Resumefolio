# I38-T01b — Bounded independent identity seam

Date: 2026-12-01. Reviewed and merged in [PR #75](https://github.com/Farhad-V/Web-Resumefolio/pull/75) as `73083c80adf43962c5845be80389fab789f252c0`, based on merged PR #74 (`0dc3c6faba7e08ea294db25ad516417390c85a3e`). Review accepts the bounded synthetic I38-T01 seam. This implements the synthetic continuation of the [compatibility refinement](I38-T01a-Compatibility-Refinement.md); it does not accept G2 or authorize deployment/native Git.

## Credential and storage boundaries

Core retains its binary UUID domain user and the existing invited/active/password/TOTP/session controls. The new owner-local `identity_oauth_clients/codes/tokens` tables store canonical package UUID subjects rather than numeric user IDs. The server derives the subject from the admitted Core session, never an email/UUID supplied by the OAuth client. Existing stock-package tables remain test-only compatibility fixtures. Passport auto-discovery and its broad management/password/refresh routes remain suppressed.

Only authorization-code grant is enabled, with S256 enforced at the receiving boundary, one pinned client/redirect, five-minute authorization code and access lifetimes, and a refresh repository that never issues a refresh token. The code exchange runs transactionally with locked code/current-user state, so code consumption and token persistence commit together. Scope `identity` authorizes only the subject-derived Core receiver.

Core OAuth tokens remain Core resource credentials with client-ID audience; they are not Forge actor JWTs. The separate actor issuer signs RS256 with pinned Core issuer, `projectforge-api` audience, canonical immutable subject, explicit `identity:inspect` action scope, jti/iat/nbf/exp and at most five minutes (also bounded by the source OAuth token's expiry). No issue/repository read/write scope is issued by this slice.

Forge binds a local binary UUID actor to unique `(issuer, Core UUID)`. It copies no Core password, role, profile or database credential. Local `active` is an independent deny control; SSO cannot reactivate it. It grants no repository access. Each admitted Forge native session has its own ledger row and encrypted OAuth token; one browser's reauthorization cannot overwrite another browser's credential context. The browser receives metadata/native cookies, not OAuth tokens or actor JWTs in Inertia props, flash or local storage.

## State, expiry and revocation

A start invalidates the old local context and creates a cryptographic state digest, native-session binding, encrypted verifier and five-minute deadline. Callback locks and consumes that record before network exchange. Missing/wrong/expired/other-browser/replayed state fails closed; failures invalidate the current Forge context. Success regenerates the native session identity and writes its separate admission ledger. Logout removes that ledger, so late native-session writers cannot restore admission.

Core codes/tokens retain the issuing account generation and SHA-256 native-session context. User-info checks current state/generation and Core session tombstones. Actor JWTs carry that same signed context. Forge's API verifies signature/algorithm, issuer, audience, typed required claims, lifetime and exact selected scope before looking up its local actor and making a current Core status request. It never trusts caller headers to select an actor or context.

The status request concretely refines the previously unspecified service query: `generation` and `session` are required expected-context values derived from the verified JWT. They are not native session identifiers or authority by themselves. The restricted service credential is still required; it grants no user-info, token or Forge content authority. Responses remain exactly `{userId, active, entitled}`. Here `active` includes current account/credential-context liveness; entitlement stays a separate boolean. Browser admission rechecks subject-derived user-info on every protected request. No positive status cache or automatic retry is used.

Authority requests pin configured endpoints, refuse redirects, require JSON, use cURL with a two-second request/connect budget and cap decoded response writes at 64 KiB before buffering. Production/local configuration requires HTTPS; only the named internal synthetic servers under APP_ENV=testing permit HTTP. These initial limits are not host-capacity acceptance.

## Receiving inventory

All entries are absent unless `IDENTITY_ENABLED=true`. The normal Compose apps leave it false.

| Owner | Entry | Admission/result |
| --- | --- | --- |
| Core web | GET /identity/authorize | Current Core session/TOTP, explicit entitlement, exact client/redirect/state/S256; redirects a code to the pinned Forge URI |
| Core API | POST /api/identity/token | Public PKCE client, exact authorization_code inputs and one-use code; no refresh grant |
| Core API | GET /api/identity/user-info | Short-lived Core OAuth credential, exact client and identity scope; no subject override |
| Core API | GET /api/identity/status/{subject} | Narrow service credential plus expected generation/context; current metadata only |
| Core API | POST /api/identity/actor-token | Current Core OAuth context; only identity:inspect can be minted |
| Forge web | GET /identity/start and /identity/callback | Browser-bound one-use authorization attempt; server-side exchange and current user-info |
| Forge web | GET /identity/session | Native-session ledger, local actor, unexpired encrypted credential and fresh Core user-info |
| Forge web | POST /identity/logout | Existing web CSRF boundary; invalidates that local context |
| Forge API | GET /api/identity | Exact actor JWT scope, local actor and fresh Core status; returns the admitted UUID only |

Receiving limits use distinct keys so ordinary requests to one identity surface do not consume another surface's allowance. Forge identity errors have the selected safe JSON envelope, no-store/referrer headers and a generated correlation ID; diagnostics contain status/exception class rather than credentials, response bodies or paths. Core OAuth errors remain protocol-specific JSON and sensitive verifier/state fields are not flashed.

## Setup, rollback and remaining acceptance

The package pair is now a gated runtime dependency. Forge additionally declares cURL and the pinned JWT verifier; no existing dependency versions were upgraded. Configuration uses fixed issuer/redirect/client ID and separate file inputs for the Core private key, its public key and the narrow status secret. Only the public key and purpose-specific service secret reach Forge; Core and Forge application/session/database keys remain separate. There is no production provisioning/enabling command in this candidate.

Migrations are additive; ordinary guarded Up creates empty owner-local tables, not clients/accounts. Rollback refuses live Core codes/tokens or Forge identity sessions. Drain traffic and credentials and review rollback against the intended target before deployment. No production migration/rollback rehearsal, key rotation or production entitlement-management workflow is accepted.

`Check` runs the isolated HTTP fixture after normal suites; `CheckIdentity` reruns it after guarded test migrations exist. The override creates temporary, unpublished internal Core/Forge servers, each on its own database network plus a test-only peer network. It uses synthetic accounts/ephemeral keys and cleans only its run's records, files and containers. Fixtures have no public control endpoints. HTTP/insecure cookies are explicit test-profile exceptions; real framework CSRF is exercised. No production TLS evidence, multi-worker load/capacity or native Git transfer evidence is claimed.

[Executed evidence and limits](../../05-Agile-Iterative-Development/Sprints/Sprint-04/Evidence/I38-T01b.md). Actual repository grants, HTTPS Git/PAT, ref/quota/path/header/hook/OS-user isolation and the combined G2 disposition remain I38-T02/T03 and #39/#20 work. The native Git guard remains unconditional.
