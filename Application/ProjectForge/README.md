# ProjectForge

## Current workspace

The browser workspace reuses the existing receiving-session and repository/issue
services. With identity configured, invited and entitled Core accounts can sign
in independently, discover permitted repositories, browse exact revisions when
the native reader is configured, and use repository issues and the fixed board.
Owners can manage repository members. Current Core status and local grants are
checked by the server; a browser role does not grant native Git credentials.

Issue lists and boards share loaded-record search, status, priority and assignee
filters. Switching between those views preserves the active editor. Leaving the
issue view or cancelling an edited draft asks before discarding changes. Pending
or uncertain writes retain the exact request identity and block workspace exits
until resolved. Browser reload/close uses the browser's unsaved-change warning;
closing the browser cannot be prevented unconditionally. Drafts are not durable
until the server confirms the save.

File browsing retains the selected revision and path across the Code/Commits
views. Markdown previews offer source or a plain-text rendered view supporting
headings and paragraphs. Repository HTML, links and embedded media are displayed
as text. Binary/oversized content retains the existing unavailable-preview state.
Markdown documents over 2,000 lines use source display to bound rendered nodes.

Normal local configuration keeps native read, provisioning and Git-authority
features disabled. See the [local setup and opt-in shared sign-in instructions](../docker/README.md).
Enabling browser identity does not activate native storage or public transfers.

## Verification

Use the guarded Docker helper from the repository root for application/MySQL
tests. For browser tests, install each existing lockfile with `npm ci` in
`Application/ProjectForge` and `Application/tools/browser-qa`, then install the
Chromium runtime with `node node_modules/playwright/cli.js install chromium`
from the browser QA directory. Run `npm run types:check`,
`npm run test:repositories`, `npm run test:workspace` and `npm run build` in the
ProjectForge directory. `RF_CHROMIUM` may select an installed Chromium executable.

The workspace browser fixture runs only on localhost with synthetic HTTP
responses. It installs no authentication bypass or application route. Existing
Laravel and connected identity tests supply separate backend/persistence evidence.
CI runs the workspace, issue/assignee and membership browser regressions.

## Historical foundation and retained boundaries

I38-T01b adds gated GenericProvider SSO with one-use browser-bound state, encrypted per-session OAuth tokens, issuer-bound local actors, native-session ledger revocation and separately pinned actor-JWT admission. Browser/API requests recheck current Core authority; no positive cache or repository permission is introduced. Normal apps leave IDENTITY_ENABLED=false, and native Git remains closed unconditionally. cURL enforces the selected request deadline and responses are bounded before buffering. See [identity contracts/setup](../../Docs/SDLC/04-System-Design/03-Low-Level-Design/I38-T01b-Identity-Seam.md) and [executed scope/limits](../../Docs/SDLC/05-Agile-Iterative-Development/Sprints/Sprint-04/Evidence/I38-T01b.md).

Independent Laravel 13 / Inertia 3 / React 19 foundation, derived from the MIT-licensed Laravel skeleton v13.11.0. Run through the repository's local setup tools; use synthetic MySQL stores only.

This slice provides the entry page and framework session/cache/job tables. Account/domain tables, invitation/authentication flows and scoped integration belong to later work items. No public signup or login route is exposed. Package session user identifiers use nullable canonical UUID strings; later domain identities retain the selected owner-local binary UUID contract.
I41-T02 adds a pre-enablement native Git guard: recognized Git paths remain closed with 503, and declared bodies above 64 MiB are rejected with 413 before Laravel body parsing. No pack, discovery or dumb-file request is served; spoofed actor headers do not confer access. There is no enabling switch. #38/#39/#20 must establish authenticated bounded transport, quotas, repository/ref controls and a dedicated Git OS identity before this guard can be removed.

The internal ProcessRunner permits at most two trusted Git invocations using child-held kernel slots and native wall/CPU, memory, file, descriptor and diagnostic limits. Its configuration is process_budget.php. Arguments are arrays and child environment is cleared; no HTTP command API is provided. These resource controls do not provide dedicated OS-user/secret isolation, PAT authorization or 3-GiB global/512-MiB aggregate repository accounting. Real Git transfer/performance and those trust boundaries remain gated. docker/nginx/git-disabled-limits.conf is an unapplied deployment include, not an installed public CGI configuration.
