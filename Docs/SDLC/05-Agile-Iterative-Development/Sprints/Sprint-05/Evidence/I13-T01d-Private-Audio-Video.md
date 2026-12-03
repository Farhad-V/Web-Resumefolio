# I13-T01d — Private audio/video evidence

Candidate: branch `feat/13-private-av-admission`, based on merged PDF revision `dc23b3b02ea48412ad88fdc97b2723a2199c945d`. The PR identifies the exact reviewed candidate and hosted CI. This document accepts no unmerged work on main.

Environment: guarded local Docker project `rf-local-f8256550`, independent Core test database, PHP 8.4 / Laravel 13 / MySQL 8.4, Debian FFmpeg 5.1.9. Synthetic silent/blue-frame fixtures only; existing demo profiles, resumes and files retained.

## Criteria and observed results

| Applicable slice criterion | Check | Result |
| --- | --- | --- |
| I13-T01 / G3: actual type and supported profile | Real MP3, H.264/AAC MP4 and VP9/Opus WebM; forged bytes, category mismatch, unsupported MPEG-4 codec, truncated MP4, wrong WebM DocType and invalid EBML lengths | Pass in API/native-parser tests |
| I13-T01: size/current policy | Audio/video ceiling +1 reservations denied; tightened persisted policy denies an already received candidate | Pass; full-size maximum-duration compatibility is unverified |
| I13-T01: unusable failed/incomplete candidates | Missing parser, bounded flooding parser, revocation after real parsing and abandoned receipt | Pass; no usable artifact on failure, no duplicate output allocation |
| I13-T02 / G3: private owner delivery | Byte-identical full stream, HEAD, prefix/suffix range, unsatisfiable range, forced download, private cache, public-path denial, foreign user/admin and revoked session | Pass |
| I13-T02: canonical integrity and association | Same-inode tampering denied; actual selected draft retains audio, unselection permits removal | Pass |
| I13-T03: durable staging and cleanup | Independent child commits audio staging; live slot blocks retirement; kill releases slot, retirement fences and reclaims once; stale receipt cannot restore | Pass |
| Bounded UI journey | Real UI reserve → receive → validate → save synthetic MP4 and WebM, private cards and reload persistence | Pass |
| Browser-native media loading | Initially both formats failed; media-only CSP correction then loaded MP4/WebM at readyState 4, with durations 0.3/0.308 seconds and visible WebM blue frame | Pass for loading/decoding; play-to-end via native controls unverified |
| Existing appearance and responsive surface | Dark narrow screenshot (observed viewport 463 px), light desktop screenshot at 1280 px; no horizontal overflow at either; dark restored and viewport reset | Bounded pass; full G5 matrix remains unverified |

## Fresh validation and failures retained

- Initial fixture omission was a test setup error. After supplying the fixture, `/media/av` failed HTTP 405, demonstrating the absent admission seam.
- Two baseline checks were mistakenly started concurrently against the same isolated test database. Their unrelated failures are not accepted evidence; subsequent checks ran serially.
- First integrated result: 185 tests / 2,534 assertions passed. Formatting then failed because copied container files were not writable; formatting was completed as their owner with a separate cache.
- Expanded run exposed the new test worker still dispatching PDF staging for `av-stage`; corrected to actual audio staging. This was a test-harness defect, not classified as a product pass.
- Static analysis identified redundant type checks; replaced by explicit video-track counting. Full decode progress now enforces actual decoded duration in addition to container metadata.
- Before the browser-found CSP change: 192 tests / 2,599 assertions, Pint (176 PHP files), PHPStan and both frontend typechecks/builds passed. The final CSP revision passed 192 tests / 2,603 assertions, Pint (176 PHP files) and PHPStan (`.local/i13-av-playback-core.log`); explicit response-policy assertions cover both video containers. Hosted CI must pass on the submitted exact head.
- Browser control could not activate the tiny native player's play control; loading/decoded-frame evidence does not establish play-to-end, audible output or seek behavior across browsers.

Ignored local logs: `.local/i13-av-red-fixture.log`, `.local/i13-av-core.log`, `.local/i13-av-expanded-core.log`, `.local/i13-av-final-core.log`, `.local/i13-av-playback-core.log`, `.local/i13-av-final-up.log`. No secret values or user media are committed.

Issue #13 stays Open / In Progress. Safe YouTube embeds, integrated publication/viewer flows, full compatibility and package-level acceptance remain pending.
