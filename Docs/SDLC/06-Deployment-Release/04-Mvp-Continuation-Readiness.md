# MVP continuation and release readiness

## Candidate and authority

Implementation candidate: `b68ed0f0fcf534d9c85b93707abf9717f9692f33`, based
on main `33da319`. The owner instructed independent execution of the continuation
on 2026-12-29. The [handoff amendment](../04-System-Design/02-UI-UX-Design/Validation-And-Handoff/13-Handoff-To-Development.md)
records the permission to resume application integration. It does not substitute
for observed user acceptance or verified release gates.

The original checkout was behind main. The continuation preserved its work in
commits, merged current main and retained the newer membership, assignee, board,
local identity, Core dashboard and resume-editor implementations. Results from
the older checkout are historical; the results below identify the combined work.

## Execution against the requested continuation

| Step | Executed outcome | Remaining boundary |
| --- | --- | --- |
| Finalize current Forge work | Saved the initial local work, integrated main and prepared the final application changes on `feat/forge-runtime-workspace-parity`. | PR/hosted results identify the review candidate. |
| Reconcile preview/application gaps | Inspected actual controllers, routes, React pages, tests and open owning issues. Reused the existing implementation instead of replacing its services. | Open issue wording includes historical execution states; this record does not close those issues. |
| Real repository workspace | Existing admitted workspace, repository discovery, exact-revision reader contracts and file/history UI retained. Added readable Markdown/source views and retained file path when switching Code/Commits. | Native reader/provisioning configuration and public transfer activation remain governed by #20/#39 and the intended host. |
| Issues/fixed board | Fixed status filtering being ignored on the board; added shared priority/assignee filters and counts. Preserved main's eligible-assignee picker, dates, versioned/idempotent writes, drag movement and keyboard focus recovery. | Real database/authority evidence is separate from synthetic browser response tests. |
| Core/Forge navigation | Added dirty-editor confirmation and pending-write exit protection, including sign-out and repository links. Reused main's independent shared-sign-in implementation. | The GitHub-hosted live-browser identity fixture is CI-only; it was not run locally by impersonating a CI environment. |
| Remaining Core MVP surfaces | Reused current resume-editor parity, private media/PDF/sharing, manual application history, follow-ups, dashboard and trash/lifecycle work. Ran the full Core suite and connected preview regressions. | These checks contribute evidence; they do not accept every cross-product RTM clause. |
| Integrated verification | Full PHP/MySQL checks, static analysis, guarded HTTP/mail/identity/native fixtures and Chromium UI regressions executed as described below. | Release-wide workload, independent browser/assistive coverage and target-specific operating checks remain open. |
| Release preparation | Updated actual workspace guidance and assembled this candidate/verification/blocker inventory. | A stable release, host rollout and rehearsed recovery are not established by this record. |

## Fresh verification

Backend images were rebuilt from the combined source at `2b9ead4`; the subsequent
changes through `b68ed0f` affect frontend navigation, styles, tests and guidance.
No PHP, schema, native policy or server route changed after that rebuild.

| Check | Observed result |
| --- | --- |
| Guarded local `Up` | Successful; reviewed Core trash-reclamation and Forge grant-event migrations applied through the helper. Core, Forge and the Core worker started. |
| Core `app-entrypoint check` | 409 tests / 8,078 assertions; Pint 280 files; PHPStan no errors. |
| Forge `app-entrypoint check` | 168 tests / 1,275 assertions; Pint 129 files; PHPStan no errors. |
| Forge TypeScript, repository request tests and Vite build | Passed on the final frontend; 4 request/idempotency tests. |
| `tests/browser/workspace.test.cjs` | Passed at 1280×800, 390×844 and 320×568: shared filters, editor preservation, cancelled discard, pending-write exit protection, exact request retry, due fields, version conflict, read-only/denied cleanup, plain-text rendering, large-document source fallback without truncation, file context, light/dark reflow and no page errors. |
| Existing `forge-issue-workspace.test.cjs` | Passed at all three sizes: member paging, assignment, metadata-preserving moves/focus, stale conflicts, removed-assignee recovery and reader controls. |
| Existing `forge-membership.test.cjs` | Passed at all three sizes: grants/pages, revoke confirmation, role changes, conflicts and denied-state cleanup. |
| Actual Core archive/trash browser suites | `core-application-archive`, `core-application-trash` and `core-resume-trash` passed at all three sizes, including four-panel editor, inline throttling, confirmation, conflict and recovery checks. |
| Preview builder tests | 6 passed on the combined tree. |
| Forge preview and Core resume model tests | 22 passed in the combined invocation. These are model tests, not live application evidence. |
| All 10 preview browser suites | Passed: dashboard, scale, navigation, details, lifecycle, documents, historical documents, folders, follow-ups and integrated preview. Uses fictional data; scale results are not production capacity measurements. |

The full guarded `./Application/tools/docker-local.ps1 Check` completed with
exit 0 on the combined backend candidate. It additionally exercises synthetic database and
service isolation, HTTP entries, separate Mailpit captures, SMTP failure/unknown
outcomes, connected Core/Forge identity, native Git fixtures and provisioning
protocol checks. The final message confirmed both isolated suites, local HTTP,
capture inboxes and SMTP retry checks passed. Provisioning protocol: 9 checks;
its quota and authority are explicitly simulated. Hosted CI is recorded with
the delivery PR.
Native fixtures include real Git clients under their documented fixture policy;
they do not enable application Git on a production host.

The new browser regression first demonstrated the board ignoring the list's
status filter. A final regression also demonstrated an assignee selector showing
All while retaining a now-unlisted actor filter after reassignment. Both were
corrected; the selected actor option remains visible even when no loaded issue
matches it. The final workspace suite, TypeScript check and build passed again.

An initial run on the older checkout failed because a retained local Forge
storage volume had root-owned framework directories. Local volume ownership was
repaired for the app user; the application/MySQL checks then passed. No volume
or stored data was deleted. Raw local logs remain under ignored `.local/`:
`autonomous-integrated-up.log`, `autonomous-integrated-check.log` and
`autonomous-preview-browser.log`. These logs are not publication artifacts or
the sole durable evidence; commands, scopes and results are summarized here.

## Concrete release blockers and existing owners

The [account/security and real-journey continuation](06-Account-And-Live-Journey-Evidence.md)
adds real browser/Laravel/MySQL profile-to-resume conflict/apply, publication,
sharing, PDF and session-revocation evidence, plus a bounded dependency-license
metadata inventory. It records the current disposition of the eight remaining
steps. Manual accessibility, selected-host operating
rehearsal and final owner/privacy/license decisions remain open.

The subsequent [2026-12-29 quality/recovery rehearsal](05-Quality-And-Recovery-Evidence.md)
records successful post-merge CI, the full selected local HTTP workload,
three-engine automated accessibility retest and compatible code rollback.
Independent copied-snapshot restore retained domain records and raw bytes but
failed protected-file serving (100 HTTP 409 responses). The subsequent
[authenticated copy recovery](07-Verified-Copy-Recovery.md) resolves that local
source-proof path with 100 exact served files and preserved authority/quota.
Older snapshots without proofs remain unsupported. These local results do not
close production capacity, full accessibility or host-specific deployment/recovery
gates below.

The [administration review continuation](08-Account-Administration-Review.md)
adds deliberate account-authority confirmation, stale/unknown-outcome handling,
18 automated rendered states and a real two-factor administration journey.
It also corrects the post-effect destination for an administrator revoking their
own sessions. Its exact source/image evidence and pending manual checks remain
separate from complete user acceptance and the new delivery PR's CI gate.

The [authentication form continuation](09-Authentication-Form-Recovery.md)
adds field-linked errors, focus, pending/unknown-outcome handling and a real
password/factor refusal-and-success journey. It also resolves validation errors
returning to an earlier auth step when Referrer is intentionally suppressed.
Its 90 automated form states and receiving evidence remain bounded; complete
assistive/manual and selected-host acceptance still require their own results.

The [delivered email recovery rehearsal](10-Delivered-Email-Recovery.md) now
covers the ordinary queue/local SMTP/delivered-link/browser path, old-session
and old-password refusal, one-use links and preserved second-factor receiving.
It also corrects a delayed Inertia history write restoring reset fragments.
This bounded capture evidence does not establish production mail delivery,
complete invitation/activation acceptance or the final-host gates below.

The [invitation activation rehearsal](11-Invitation-Activation-Rehearsal.md)
extends that local capture evidence through deliberate activation retry, one-use
consumption, ordinary-account receiving and reviewed disable before dispatch.
It adds shared form feedback and eighteen rendered activation states. Production
mail, full manual/assistive acceptance and final-host gates remain separate.

The [invitation request continuation](12-Invitation-Request-Feedback.md) adds
pending/duplicate and unknown-outcome safeguards to the administrator's form,
focuses errors/queued status and keeps feedback on its canonical page after
another authenticated session read. Its local delivered-link journey verifies
duplicate refusal without another message; production/manual gates stay open.

The [recovery-code response continuation](13-Recovery-Code-Response-Handling.md)
locks uncertain confirmation/rotation responses, focuses actionable feedback and
preserves deliberate correction after known refusal. A real reviewed rotation
and one-use sign-in/replay journey extends local evidence without changing the
server's factor or password gates. Complete manual/host acceptance remains open.

The [authenticator mutation continuation](14-Authenticator-Mutation-Feedback.md)
extends uncertain-outcome handling to preparation and reviewed disable. Its real
local journey preserves mandatory administrator policy and verifies ordinary
disable/password admission and saved pending preparation. Device confirmation,
complete privacy/manual review and selected-host acceptance remain separate.

The [profile save continuation](15-Profile-Save-Outcome.md) retains editable
local wording after an uncertain save, locks another PATCH and requires
deliberate saved-state reload. Its real profile version-conflict journey
preserves browser wording and saved server content before explicit reload;
resume/publication/other-language receiving remains separately verified.

The [resume creation continuation](16-Resume-Creation-Outcome.md) locks the
primary creation form after an unconfirmed response, retains explicit choices
and directs a deliberate saved-resume check. Its real journey verifies one
confirmed creation and exact copied content without changing server ownership,
source-version, language or capacity rules.

The [other-language continuation](17-Other-Language-Creation.md) scopes unknown
outcomes to a resume/locale action and retains its lock across library filters.
The real UI journey creates an empty German draft under the existing resume,
preserving English wording and revision before separate German editing.

The [reviewed trash-move continuation](18-Resume-Trash-Outcome.md) adds explicit
client consent and synchronous pending/uncertain-outcome guards to each
language draft's move. Filtering preserves an uncertain move's lock. Recovery
controls, server reference/version checks and the retention window stay intact.

The [resume recovery continuation](19-Resume-Recovery-Feedback.md) gives each
restore action focused validation/conflict/uncertain-outcome feedback and a
synchronous duplicate guard. Successful recovery focuses server status and
links to the saved drafts; existing server recovery/expiry rules remain intact.

The [recovery keyboard/zoom continuation](20-Recovery-Keyboard-And-Zoom.md)
corrects paged receiving focus and WebKit task-link tabbing. It verifies the
keyboard path across three engines and native Chromium zoom through 400%, with
clear limits separating that evidence from full assistive/user acceptance.

The [screen-reader continuation](21-Recovery-Screen-Reader.md) records observed
Windows Narrator speech recap on synthetic recovery paths, contextual control
and feedback names, and mutation/navigation announcement contracts. Human
listening, uninterrupted pending timing and the complete AT matrix remain open.

| Owner | Required remaining evidence/input | Exit condition |
| --- | --- | --- |
| #20 / #39 | Final intended native reader/provisioner/transport and identity configuration, with the selected host's storage/quota/process/ingress boundaries. Default `REPOSITORY_READ_ENABLED`, `REPOSITORY_PROVISIONING_ENABLED` and `GIT_AUTHORITY_ENABLED` remain false. | Verify actual configured application entry points, allowed/denied transfers, current authority and host-specific failure/recovery cases before activation. Preserve the established component/host evidence in Sprint 04; do not relabel it absent. |
| #25 / #158 / #159 | Criterion-linked complete journey disposition and actual owner/user observations. | Attribute demonstrated behavior and remaining findings to exact candidates. Automation and permission to continue are not observed user acceptance. |
| #26 | Selected combined workload, latency/error/resource measurements and the full agreed browser/keyboard/zoom/assistive matrix on an identified candidate/environment. | Record actual measurements and findings. Chromium viewport checks and fictional 1,000-row scale tests do not establish full G5 or production capacity. |
| #27 | Concrete rehearsal target, approved configuration, pending-work policy, migration compatibility and compatible code rollback/recovery execution. | Rehearse the [runbook](02-Runbook.md) and record actual results. This continuation changes no database schema relative to main, but that alone does not prove a complete deployment rollback. |
| #28 / #29 | Consolidated user/admin/operator walkthrough, remaining license/privacy dispositions, exact release candidate and final operating decision. | Close applicable release gates and publish/deploy only the reviewed candidate with actual smoke/recovery evidence. |

The next dependency is the intended release/rehearsal environment and its
configuration/evidence, followed by the remaining criterion and quality reviews.
No production target or credential was inferred from a local Docker stack.
The first stable tag remains planned `v1.0.0`; no release or deployment is claimed.
