# I40 — short publication transactions and integrated retained material

## Candidate and contract

Based on merged PR #117, `e679a68c76e3f5396c3df375156ada543e3a873f`. This contribution completes the retained short-transaction requirement: exact file bytes are verified outside SQL, then current owner/session authority, draft/current-pointer versions and the reviewed immutable manifest are checked again before the existing atomic publication commit. Matching replay is resolved before physical work and never rewinds a newer pointer. See [boundary design](../../../../04-System-Design/03-Low-Level-Design/I40-Publication-Verification-Boundary.md).

## Executed evidence

Environment: guarded `resumefolio_core_test` on the existing local Core Docker service. All accounts/material are synthetic. Real child processes use the same test database and immutable local-artifact protocol; source cleanup is owner-scoped and preserves an unrelated byte sentinel.

| Check | Expected and actual result |
| --- | --- |
| Reproduction before production fix | Real review probe recorded transaction level 1 instead of required 0; both competing-publication cases failed the new assertion. |
| Review and publish verification | Real verifier probes record level 0. No selected-file hashing runs under publication SQL locks. |
| Matching/different competing commands | Existing actual competing connections still create once/replay or reject the stale loser; exact snapshot, references, current pointer and counters remain consistent. |
| Source change during paused verifier | Another request removes the selection and explicitly retires its file; resumed old publication rejects with 409 and no publication/reference/audit effect. |
| Session revocation during paused verifier | Current session generation changes after byte verification; resumed publication rejects with 403, retaining prior history and charges. |
| Before/after-commit process death | Existing real SIGKILL checks remain passing, preserving rollback or exact one-effect replay. |
| Cross-feature actual-history integration | Capture exact uploaded PDF and untrimmed authored letter; select/replace the uploaded variant with different bytes, update the profile via its normal endpoint, withdraw publication and archive source. Original event and exact PDF remain identical; retry returns the original event, count stays one, application progress remains `preparing`. Missing submission reference projection does not permit retirement. |

Focused durability tests passed **6 tests / 238 assertions**. Full Core checks after the production boundary change passed **321 tests / 5,720 assertions**, Pint **245 files**, PHPStan **no errors**. The subsequently added cross-feature test passed with the complete submitted-material suite: **22 tests / 468 assertions**; its file was formatted with Pint. Hosted CI must identify the exact final commit and validate the combined candidate before merge.

## Review boundaries

Root review checked metadata revalidation, current-authority checks on both sides of physical work, operation replay before file access, concurrent source deletion and immutable association protection. No schema, frontend, rendering or external deployment change. The same-host immutable-file contract remains controlling; this is no claim against arbitrary external filesystem mutation or machine/power failure. Parent-runtime advisor routing was unavailable; no independent advisor review is claimed.

The final Sprint acceptance record must link the exact merged revision and hosted results. #14 and #40 remain active until that reconciliation is reviewed.
