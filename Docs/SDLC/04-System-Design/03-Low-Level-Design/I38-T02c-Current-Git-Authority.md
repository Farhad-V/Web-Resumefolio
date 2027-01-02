# I38-T02c — Persisted Forge credentials and current Core authority

Date: 2026-12-01. Candidate: `feat/38-git-current-authority`, based on PR #77 merge `18ad45dc5363199f3e0a8492e1343a3148dfbf4b`. Refines [the HTTPS fixture](I38-T02b-HTTPS-Fixture.md). This is a gated implementation candidate, not Git enablement or G2 acceptance.

**2027-01-01 implementation refinement:** the [account credential management candidate](../02-UI-UX-Design/Validation-And-Handoff/Evidence/I146-Git-Credential-Management-20270101.md) adds an owner-local, metadata-only list and actual workspace controls under the same gates. No plaintext list/reveal receiver, native activation or owner/release acceptance is added. The original slice below is retained as historical evidence.

## Credential lifecycle and owner-local storage

Forge's existing `identity_actors` is the current implementation of the owner-local Forge-user projection; new FKs target that table rather than creating duplicate `forge_users` identities. The additive `repositories` metadata follows the selected UUID/owner/display-name/storage-key/state/version/counter shape. `repository_grants` persists owner/writer/reader roles per actor and repository. There is no repository provisioning, ownership transfer or grant-management product receiver in this slice. The fixture creates only attributable synthetic rows; metadata is not evidence that a production native store was provisioned.

`git_credentials` stores a local UUID, actor FK, unique binary SHA-256 digest of a random 32-byte PAT, read/write access ceiling, trusted Core account generation, creation/90-day expiry and nullable revocation time. A PAT does not confer any repository role: both its ceiling and the current repository grant must allow the requested operation. The plaintext is returned only by issuance, never persisted or available through a list/reveal receiver. The fixture's encrypted CLI context retains test secrets only for its run; Git gets them through askpass rather than URLs/command arguments.

Issuance/revocation require the current Forge native-session ledger and a fresh subject-derived Core user-info response, with real web CSRF. Issuance obtains the generation from a freshly requested, signature/issuer/audience/scope/subject-verified Core actor assertion, then checks current account status. Neither the PAT owner nor generation/expiry is caller-selected. Revocation filters by both credential UUID and the admitted actor; another actor's UUID yields 404 without mutation. Read/write issuance limits the token, not future repository grants. Native Git cannot use browser cookies, Core OAuth or actor JWTs as PATs.

## Separate account and browser liveness

Core's existing `/api/identity/status/{subject}` remains session-context-sensitive for actor JWTs. Its required generation/session proof has not been loosened. The new restricted `/api/identity/account-status/{subject}` requires the status-only service credential plus a single validated expected generation. Its exact `{userId,active,entitled}` response derives from current Core account state, generation and entitlement; it does not depend on a browser-session tombstone. The credential still grants metadata only, not user-info, token issuance or Forge access.

This explicitly separates PAT lifetime from browser logout. A PAT minted from a valid account may remain usable after the issuing browser logs out. Account-wide generation changes invalidate it, as do suspension, entitlement loss, local actor disablement, expiry and explicit PAT revocation. Returning entitlement/active flags does not grant Git rights: Forge must independently check its own current rows. No positive status cache, stale fallback or automatic retry is used.

## Receiving inventory and admission

| Entry | Boundary/result |
| --- | --- |
| Core GET /api/identity/account-status/{subject} | Identity gate, narrow status service credential, canonical UUID/expected generation; current metadata only |
| Forge POST /identity/git-credentials | Identity and Git-authority gates, current browser ledger/Core context, CSRF, only access=read or write; one-time token response (201) |
| Forge DELETE /identity/git-credentials/{id} | Same browser/CSRF gates, owner-filtered revocation; no token returned |
| Forge POST /api/git/authorize | Both gates, Basic git:PAT, exact repositoryId/operation; 204 only after current authority, otherwise safe error |

`GIT_AUTHORITY_ENABLED` defaults false, and Forge additionally requires `IDENTITY_ENABLED`. Normal Compose keeps both receivers unavailable. The authorize receiver never starts Git or returns a path, identity impersonation header or reusable admission ticket. It locks and verifies the current credential, actor, active repository and grant, obtains current Core status with the existing bounded/pinned HTTP client, and rechecks expiry after that network wait. SQL lookup derives the actor and Core subject from the PAT digest, not a supplied user ID. Read requires a valid read/write PAT plus an owner/writer/reader grant; write also requires write PAT plus owner/writer. Non-active repository states fail closed in this initial gated seam.

The status/client error path is no-store JSON with safe correlation IDs; passwords/PATs/native stderr are not emitted. Default exposure tests, unit predicates and actual HTTP integration cover these boundaries. Repositories/credentials are additive; rollback refuses live credentials or existing repositories until reconciled. No production rollback rehearsal or credential management UI is accepted.

## Isolated real transfer integration and remaining limits

The optional `Application/compose.git-authority-spike.yaml` attaches only the test Git server (not its client) to the existing test identity HTTP peer network. No application key, status secret, database credential/network or native store is mounted into Git. The server has one fixed Forge URL and forwards only the native PAT and its own canonical repository/operation mapping, without redirects or fallback. Forge performs a real MySQL lookup and a real Core HTTP status request on both discovery and actual service requests. The earlier file-policy fixture remains separately runnable and does not stand in for these checks.

Client-to-Git HTTPS verifies the ephemeral CA/hostname. The internal Forge/Core HTTP hops remain named testing-only exceptions; production ingress, proxy trust, TLS between services and deployment remain unverified. The native fixture still maps a fixed repository UUID to its temporary bare store; it is not the final storage-key/provisioning adapter. No token/status exchange is mocked in the integrated journey. A deliberately unentitled second actor's negative PAT is seeded through the internal persistence service solely to prove missing-repository-grant denial; ordinary usable PATs are issued through real SSO/CSRF receivers.

Admission rows are locked during a decision, not across the later remote Git operation. Concurrent grant/ref/quota races, revocation during an admitted receive, aggregate reservations, deployed OS-user/secret separation, capacity, recovery and the combined I38-T03/G2 disposition remain mandatory pending work. The native receive hook still enforces only the already-tested ref policy. Ordinary Forge's unconditional Git guard remains unchanged; no normal native transport route is enabled.
