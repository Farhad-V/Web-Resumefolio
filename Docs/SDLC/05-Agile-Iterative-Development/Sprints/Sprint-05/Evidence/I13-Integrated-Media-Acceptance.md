# Integrated private media acceptance

Closeout update, 2026-12-04: [Sprint 05 closeout](Sprint-05-Closeout.md) supersedes
the historical open assessment below. #99 is repaired, #102 is merged and private
admission/delivery/retirement acceptance is recorded. Sharing, actual submitted
sets and release-wide compatibility retain #15/#16/#40/#26 ownership.

Follow-up: the historical retained-data failure below was reconciled and browser-verified after reviewed PR #101; #99 is closed. See [the subsequent compatibility evidence](I13-G5-Media-Compatibility.md) for the merged candidate, completed playback/keyboard/reflow checks and remaining limits. The original observations below are retained as historical evidence.

Tested 2026-12-03 against merged main `95f5fc49cc68aaa872657c577657d1ec350e3f47` (PR #98), with the accompanying integrated test added. Production source was unchanged.

## Automated results

`app-entrypoint check` passed in the isolated local Core test environment: **202 tests, 3,210 assertions**, Pint **183 PHP files**, PHPStan **no errors**. The test uses synthetic fixtures, fake private storage and a capacity snapshot; it does not certify retained-volume lifecycle behavior. Clock advancement keeps request-rate middleware enabled without real waits.

| Acceptance area | Evidence | Result |
| --- | --- | --- |
| I13-T01 admission | Public reservation, byte receipt and admission endpoints for TXT, Markdown, JPEG, PNG, WebP, PDF, MP3, H.264/AAC MP4 and VP9/Opus WebM; canonical bytes/digests and charged sizes | Pass |
| I13-T02 owner delivery | Full, single-range and HEAD reads; private/no-store and nosniff headers; public-path denial | Pass |
| I13-T02 draft selection | Nine files and one YouTube link in one EN draft; independent DE denial; stale-save conflict | Pass |
| Authorization | Foreign owner and administrator denial, revoked-session denial, selection-scoped denial after unselection | Pass |
| I13-T03 retirement | Selected resources cannot retire; explicit retirement after unselection; inaccessible retired content; storage usage returns to baseline and reservations clear | Pass |
| Isolation | Profile version unchanged, no remaining draft associations, no publication audit events | Pass |

The focused journey complements existing format-specific and hostile-input tests. It does not replace them.

## Browser observations

Local Docker Core at `127.0.0.1:8180`, existing synthetic demo account. Existing user resumes and files were preserved.

- Fresh synthetic TXT (51 bytes), PDF (611 bytes), and MP4 (2,446 bytes) uploaded and appeared in My Files through the in-app browser.
- The task-owned draft **Integrated media acceptance — QA demo** saved those three files and the existing synthetic YouTube documentation link. Reload retained exactly those four selections. Opening the saved, draft-scoped YouTube preview showed the explicit Load control and **zero iframes** before consent.
- Native Chrome zoom was confirmed at **200%**, with a 692 CSS-pixel viewport and no horizontal overflow. Skip-to-content focused `workspace-main`; the light appearance and collapsed navigation were observed. Zoom was restored to its original **100%**, and the app to dark appearance. Save interaction at 200% was inconclusive; this is a partial visual/accessibility observation, not a complete G5 pass.
- Chrome upload automation was unavailable because the extension's file-URL permission was disabled. The setting was left unchanged; fresh-upload checks used the supported in-app browser instead.

## Retained-data failure: issue #99

Selecting seven existing synthetic retained files and the YouTube link rejected the draft save with **“Quarantined content is unavailable.”** The draft remained empty when subsequently reopened before the fresh-upload comparison.

Read-only inspection of those seven files found: file exists, byte count matches, SHA-256 matches, but the stored filesystem identity does not match the current `dev:ino` identity. Their database state remains `usable`. No retained bytes or integrity metadata were changed. The cause of identity drift has **not** been isolated; a restart/remount explanation is unproven.

Tracked in [#99](https://github.com/Farhad-V/Web-Resumefolio/issues/99). The failure blocks unconditional retained-data acceptance. A fix needs a controlled lifecycle reproduction and must preserve descriptor/path replacement defenses; a matching digest alone does not authorize metadata rebinding.

## Completion assessment

#13 remains **Open / In Progress**. The automated current-ingress journey passes, but retained-data acceptance fails under #99. Full G5 interaction coverage and publication/viewer integration under #40 remain outstanding. Passing CI for this tests/evidence change must not be interpreted as completion of #13.
