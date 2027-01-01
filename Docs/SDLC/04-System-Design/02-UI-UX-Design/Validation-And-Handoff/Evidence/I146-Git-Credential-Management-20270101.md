# ProjectForge account credential management: implementation candidate

J18 / P08 · #146 / #157 · existing #20 / #39 authority boundary · 2027-01-01

This change integrates the existing gated credential issue/revoke contract with the actual ProjectForge workspace. It does not activate native Git, establish a repository URL, grant repository access, perform a real transfer, or approve the complete UX baseline. The [connected prototype review](Connected-Prototype-Review.md) remains synthetic; the [handoff](../13-Handoff-To-Development.md) distinguishes implementation authorization from owner acceptance.

## Current application behavior

| Action | Contract and boundary |
| --- | --- |
| Review credentials | Gated `GET /identity/git-credentials`, optional canonical UUID `cursor`; current browser session and Core user-info required. Returns up to 25 descending-ID rows belonging only to the current Forge actor, plus actor identity and next cursor; no plaintext, token digest, account generation or other-user metadata. |
| Issue | Existing CSRF-protected `POST /identity/git-credentials` with only `access=read|write`; server's existing fresh issuance context/current Core account status, expiry and local actor checks unchanged. The UI requires explicit review, then verifies actor and matching new metadata before presenting the one-time secret. |
| Reveal/hide | Secret is component-memory only, never URL, storage, Inertia props or log; hide, sign-out, unmount and page-hide/visibility changes clear it. Copy is an explicit user action, not automatic. Failed/mismatched issuance confirmation never displays a secret and requires refresh/review before another issuance. |
| Revoke | Existing body-free CSRF-protected `DELETE /identity/git-credentials/{id}`, exact current actor-owned credential ID; confirmation names the selected ID. The UI checks current metadata before and after the operation. Unknown/denied/expired results do not trigger automatic replay. |
| Interpret status | `issued` means only locally unrevoked and unexpired at the observation, not verified usability. `expired` and `revoked` are explicit. Read/write is an account-level ceiling, independently constrained by current repository grant and authority at Git admission. |

Both identity and Git-authority feature gates remain required; defaults stay disabled. The workspace flag controls the account UI and repository detail displays account-management guidance, not a fictional clone/push address. No database migration or production configuration change is included.

## Developer verification and limits

- HTTP feature tests exercise actual Laravel routes and synthetic actor/credential rows: disabled/partial gates, receiving session and expiry, current Core unavailable/denied, strict query shape, 25-row owner-isolated pagination and exact safe metadata, one-time issue/owner-only revoke, UI flags. Run in the isolated MySQL CI application test stack; these PHP tests were not executed on the local cloud checkout, which lacks PHP/Docker.
- Native Node transport tests: 9/9 passed, including real empty HTTP 204 response-stream compatibility, bounded/strict metadata and issuance responses, pre/post actor matching, no automatic POST/DELETE replay, and exact-ID body-free revoke.
- Actual Workspace React component Chromium with synthetic intercepted API: passed 1280×800, 390×844, 320×568, both themes, default light under a dark system preference, keyboard/focus, pagination, expired/revoked/denied states, unknown/mismatched issuance, hidden/refresh/reload secret handling, precise revoke and no overflow or page errors. Test includes red/green findings for cancel-revocation focus and empty-stream HTTP 204 handling. TypeScript check and Vite production build passed.
- The existing real SSO/native identity integration fixture now checks the metadata-only owner projection in place of its historical assertion that no list receiver existed: exact known IDs, scope/status, no other actor, no plaintext/digest, no per-ID reveal, unauthenticated denial. It retains existing issuance/CSRF and native transfer checks. Pending exact full CI.
- Both new browser/transport suites are wired into the existing full CI. The pull request and final-main CI must independently pass before calling this merged and verified.

No real user credential was issued or revoked, no native host used, no deployment performed. Native Git interoperability, XFS quotas, AppArmor/process isolation and recovery on the intended host remain separate G2/G3/G5 evidence; #25–#29 are not closed by this change. Owner task observation P08 and full UX acceptance #158/#159 remain open.

See the [existing authority decision](../../../03-Low-Level-Design/I38-T02c-Current-Git-Authority.md) and [repository browsing/issue source inventory](../../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md).
