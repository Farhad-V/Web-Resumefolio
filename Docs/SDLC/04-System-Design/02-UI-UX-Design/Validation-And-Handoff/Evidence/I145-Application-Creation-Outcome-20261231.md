# Core application creation outcome — 2026-12-31

## Scope and requirement

Baseline `f5d3532d5504c403721115327789069992dfc462` after #243/#244. This independently continues [#145](https://github.com/Farhad-V/Web-Resumefolio/issues/145) and APP-D01/D02, covering the existing general application creation and resume-scoped opportunity creation routes. The approved Floating Glass design, private/manual meaning, resume association, owner checks and server idempotency remain unchanged. The service hashes the actual command inputs with its resume association and uses the existing operation UUID; an identical known intent is idempotent and a conflicting one is refused. No new backend, provider or submission action is added.

## Implementation

- Both real creation entries now share focused, action-specific uncertainty feedback. When a POST cannot be confirmed, retain the company/role values, lock another creation and require the applicant to deliberately check the saved application list or the scoped resume's saved opportunities. Do not retry automatically or imply an application was sent.
- Same-screen filters, pagination and relevant application views preserve the current creation state rather than accidentally clearing a lock or losing typed company/role. An explicit canonical full read checks the saved records independently of the current list filter/paging state. In-flight creation prevents competing submits/navigation; explicit known validation permits correction using the unchanged operation-intent contract.
- General creation continues to send `resumeId: null`; the scoped endpoint continues to use its route's resume association with no added body field. A successful response receives the actual details or material-capture workspace. Existing permissions and read-only state remain enforced by the same server and UI guards.

## STLC verification

- Core TypeScript and production Vite build passed; `git diff --check` passed.
- Added `core-application-create-outcome.test.cjs` to the existing CI browser step. All 18 Chromium controlled-response scenarios passed (1280/390/320 px × two creation routes × network failure, non-Inertia HTTP failure and known validation). Verified exact endpoint, operation UUID, CSRF header and body, focused feedback, preserved inputs, lock across same-screen pagination and general search, direct-submit refusal, explicit fresh read of saved opportunity, fresh blank form and observed acknowledged destination after a known refusal/corrected retry. No uncaught JS errors or document overflow observed.
- The browser suite renders real React/Inertia pages against synthetic intercepted responses. No real Laravel/MySQL persistence, employer contact, live account, protected-record serving or production deployment is established by this fixture. Hosted CI and full manual accessibility/user acceptance remain pending; do not close APP-D01/D02 or #145 based on this incremental evidence.
