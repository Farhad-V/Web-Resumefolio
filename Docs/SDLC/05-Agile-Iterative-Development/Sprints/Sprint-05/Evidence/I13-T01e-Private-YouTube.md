# I13-T01e — Private YouTube evidence

Candidate: `feat/13-private-youtube-links`, based on audio/video merge `23f95d4bbe564f97c1751e55d1d1a3eecfe0e493`. The PR records the exact submitted head and hosted CI. This candidate does not establish acceptance on main.

Environment: guarded local Docker project `rf-local-f8256550`, independent synthetic Core test database, PHP 8.4 / Laravel 13 / MySQL 8.4. The example video ID is from the official YouTube player documentation. No private uploaded file is sent to YouTube.

## Acceptance trace

| Criterion slice | Evidence |
| --- | --- |
| I13-T01 / PRP-D05: external video saved privately without implicit resume selection/publication | Save/canonical URL/replay API test; no artifact/reservation or association created; HTTP facade prevents stray requests; code has no network client |
| Safe URLs and bounded library input | Exact allowed host/path/ID cases; credential/port/fragment/percent/duplicate/playlist/redirect/host-confusion/script rejection; name shape and 100-identity limit |
| I13-T02 / G3: owner and current authority | Foreign user/admin list/read/removal denial, guest/revoked-session responses and internal stale authority denial |
| Optional language-specific selection | Saved link selection, exact draft-preview association, wrong language/foreign ID denial, independent EN/DE selection, omitted-field preservation |
| Atomic bounded save | Stale version, duplicate/21 IDs, shared 20-file/link limit; failed updates leave draft/version/associations unchanged |
| I13-T03: selected-link retention and concurrency | Selected link cannot retire; unselect then idempotent retirement; retired read/reselection denied; separate real processes race selection/removal under actor locking |
| Explicit external playback and existing themes | Bounded browser check recorded below; provider playback and full G5 matrix are not inferred from API success |

## Validation record

- Baseline: the new route test failed HTTP 405 with the existing 192 tests otherwise passing.
- First integrated run: 198 tests / 2,708 assertions, one incorrect test expectation (401 JSON guest response after revocation was expected as a redirect). Corrected the assertion; no authorization code was weakened.
- Final commands: `docker exec rf-local-f8256550-core-1 app-entrypoint check` in the guarded isolated test target; `./Application/tools/docker-local.ps1 Up -ProjectName rf-local-f8256550` for guarded migration and both frontend typechecks/builds. Final checks passed: 201 tests / 2,743 assertions; Pint across 182 PHP files; PHPStan with no errors; both frontend typechecks/builds.

Ignored logs: `.local/i13-youtube-red.log`, `.local/i13-youtube-core.log`, `.local/i13-youtube-final-core.log`, `.local/i13-youtube-up.log`. No secret values or personal media are committed.

Issue #13 remains Open / In Progress pending review/merge, integrated publication/viewer behavior and full compatibility/package acceptance. The broad package checkboxes remain pending.

## Bounded browser result

- Saved the official player-documentation example through the real My Files form; the private card appeared with neutral language and external availability explicitly unchecked.
- Preview contained zero iframes before the explicit Load action. It mounted only the fixed `youtube-nocookie.com` embed after the notice. The external example played: Pause control, captions and elapsed time at 15 seconds were observed. Play-to-end, audible output, unavailable-video variations and the full G5 matrix remain unverified.
- Unload removed the iframe (count zero). Desktop dark and narrow light presentation were inspected; observed widths were 1280 and 391 CSS pixels, with no horizontal overflow. Dark was restored and the temporary viewport reset.
- Created a separate synthetic **YouTube selection — QA demo** resume `01a23ad9-fdcb-72ed-8db8-95ee950c6e66`, selected the saved link, saved and reloaded; the checkbox remained selected. Its exact saved-draft preview rendered with no iframe until another explicit load.
- Saved demo link: `01a23ad9-018c-7e18-a3b6-a65460453b77`. Existing user-created resumes, profile and local file demos were retained. No browser removal was executed.