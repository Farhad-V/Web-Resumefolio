# I15-T01a — protected publication-text sharing evidence

Base: PR #112 merge `d49753a821210f17b3ba98eca11df26ad2b9cee7`; branch `feat/15-protected-publication-share`. Executed 2026-12-04 in guarded local Docker Core. The [implementation contract](../../../../04-System-Design/03-Low-Level-Design/I15-Protected-Publication-Text.md) defines the exact text-only viewer boundary. This contributes to I15-T01/T03 and PDF-D04/D06/D07, not full selected media/PDF delivery acceptance.

| Criterion / risk | Actual expected/observed check | Result |
| --- | --- | --- |
| I15-T01 / PDF-D04-AC01/02 | Owner explicitly creates a share; fresh signed-out viewer requires correct token/password, no account; no viewer proof denies content | Pass |
| PDF-D04-AC03 / selected scope | Projection contains only exact retained text/identity; no files, YouTube URLs, private IDs or workspace props; private owner/media paths stay denied | Pass for text-only scope |
| Owner authority | Foreign ordinary/admin, unknown share ID, extra fields, weak password and revoked owner session denied | Pass |
| PDF-D06 / revocation | Password change increments generation, rejects saved old proof/password; current password works until disable; disable denies existing/fresh viewer admission | Pass for text requests |
| Stale owner command | Old generation cannot disable after another password change; ordinary form string generation is normalized safely | Pass |
| Q-D11 session | Exact 30-minute idle and eight-hour absolute boundaries deny; owner suspension/resume archival deny subsequent requests | Pass |
| PDF-D07 selected revision | New draft/publication cannot retarget the original share or silently disclose newer private name/text | Pass |
| Secret handling / abuse | 32-byte token, hashed lookup/password, encrypted owner replay value; audit has no raw credential; no-store/no-referrer; old-input credential exclusion; per-link/IP/global failure limits | Pass for tested application boundary |
| Durable command | Matching operation replay returns same URL without duplicate publication/share; changed inputs conflict; injected audit exception rolls back row then same command can retry | Pass |

The initial test reproduced missing owner share creation with HTTP 404. First frontend build rejected two omitted required error-component reload properties; they were corrected before successful rebuild. Eight focused tests passed **136 assertions**. Review then added a ninth ordinary-form generation regression and normalized its numeric generation input. The first full run ended prematurely while a demo rebuild overlapped; its underlying cause is unconfirmed and it is not counted as a pass. The rebuild completed, and full checks were rerun serially. Final Core `app-entrypoint check` passed **271 tests / 4,663 assertions**, Pint **225 files**, PHPStan **no errors**, exit 0. TypeScript/production build and guarded additive migrations passed. Logs: `.local/i15-focused.log`, `.local/i15-core-complete.log`, `.local/i15-final-up.log`. Hosted CI is linked against the exact PR head; Forge source is unchanged.

## Browser observations

Chrome used the existing synthetic account `workspace-demo-20261202@fixture.invalid` and task-owned resume **Publication recovery — QA demo 20261204**, resume `01a240aa-31b9-786a-b9b6-71bb803579da`, retained publication `01a240aa-31f9-78e9-ad1f-4e97bb5cb94a`. Other user resumes/profile/files were not changed. One local synthetic text share was created through keyboard Enter, with disabled pending control and a saved owner link. Its raw token/password are intentionally omitted here.

After owner sign-out, the original fragment link opened a generic password gate. Correct sharing password plus Enter admitted the viewer at clean `/shared/view`, showing **Synthetic Recovery Demo** and the exact retained synthetic text, with no files/PDF/private workspace controls. Desktop light screenshot was legible. At **320 CSS pixels**, dark mode wrapped title, contact and text with document scroll width exactly 320; no horizontal overflow was observed. Appearance and viewport were restored.

Owner signed in again and disabled that share. The owner list showed no active link; reloading the already-open viewer redirected to the generic gate with expired/changed access feedback and disabled admission until the original link is supplied. The synthetic share remains disabled; no active demo access was left behind. Task tabs closed. This browser pass does not claim password rotation by UI, native zoom or cross-engine certification; password rotation is tested at the real HTTP/service boundary.

## Review correction — fragment-only recovery

Review of candidate `d70addc008744a441854c461a98bcca5e63ae49f` reproduced a P2 browser defect: start at `/shared`, then navigate in the same tab to `/shared#<64-hex-token>`. The mount-only effect did not run again, so the button stayed disabled and the fragment remained in the address bar. Merge was held. The correction subscribes to `hashchange` with cleanup, captures initial/replacement links, clears an earlier password/token on changed or invalid input, strips the fragment and preserves existing browser history state.

Three dependency-free Node regression tests exercise initial capture/history preservation, generic gate → first/replacement link, and invalid/removed fragments/listener cleanup. `npm run test:sharing-links` passed **3 tests**, and the shared Docker frontend build invokes it when present; Forge has no matching script and retains its build. TypeScript/production build passed. No backend, schema or admission policy change is introduced by this correction.

Chrome reran the original reproduction on the rebuilt source with synthetic nonexistent `a`/`b` tokens: same-page valid fragment enabled the form and removed the missing-key warning/URL fragment; a second link cleared the typed unused password; an invalid fragment cleared the key, disabled the form and removed the fragment. No admission was submitted or real link/credential created. The task tab closed. This directly proves the client recovery state transition; the existing signed-out/password/revocation browser journey above remains separately attributed.

Failure attribution clarification: the initial local premature shutdown coincided with a rebuild, but the first hosted attempt also ended prematurely in the existing 15 MiB PrivatePdfArtifactTest without an assertion or underlying PHP diagnostic. The rebuild is therefore not an established cause. Two complete local runs passed; the first hosted candidate passed on one rerun. Earlier failures and unconfirmed cause remain recorded in PR #113; no PDF/resource limit or test was weakened. This correction's exact head and fresh CI result are linked from that PR.

## Remaining work after correction

## CI shutdown diagnosis and test isolation

Fresh fragment-fix CI repeated the existing 15 MiB PDF test shutdown. A test-only bootstrap was added before PHPUnit's shutdown handler to retain a bounded fatal type/peak/limit diagnostic; a controlled 20 MiB CLI allocation probe verified it. Both local `.local/i15-fatal-full.log` and [instrumented CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47363851948) then confirmed **128 MiB PHP memory exhaustion**, peak 134,225,920 bytes, while requesting another 15,732,736-byte allocation. This resolves the earlier unconfirmed cause; no sharing-test assertion failed.

The existing exact-size PDF test now runs in its own PHP process with inherited global state disabled. Its 15,728,640-byte usable-file acceptance, 15,728,641-byte rejection and all assertions remain unchanged. Production PHP/PDF/resource limits are unchanged; the isolated test still uses the selected default 128 MiB process limit. This removes dependence on the long-lived test runner's accumulated heap rather than relaxing product admission.

Final local Core check with the diagnostic and isolation passed **271 tests / 4,663 assertions**, Pint **226 files**, PHPStan **no errors**, exit 0 (`.local/i15-isolated-full.log`). Frontend regression tests and browser checks remain as recorded above; hosted CI for the final candidate is linked on PR #113. Earlier failures are retained and are not counted as passes.

## Remaining work after CI correction

I15-T02 must introduce and test selected-file/PDF/full/HEAD/range/conditional delivery under current share generation, locale, availability and download choices. Current private media routes are not a viewer implementation. Broader races/workload/cache deployment, actual submitted sets and full #15/#14/#40 acceptance remain open. Received bytes cannot be recalled; a successful password view is not proof of recipient identity, delivery to an employer or a recorded submission.
