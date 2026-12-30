# I145 / I156 — Core application tracking refinement (2026-12-30)

## Design and implementation scope

Baseline: `235ea368aa7e4516b1ddd1f30637fab507448aaa`. This review candidate refines the existing approved Floating Glass interface without modifying its shared shell or backend contracts. The list exposes a readable company/role hierarchy, explicit status (not color alone), archive state, associated resume, next action, date and timezone. It provides visible navigation, responsive filters, per-page counts, distinct filtered/empty guidance, and direct access to creation, detail and progress workflows. Details separate opportunity information from the next action; progress presents confirmation and event history in related panels.

The connected I156 prototype reuses comparable status, hierarchy and panel styling while retaining the previously reviewed interactive functionality. Its fictional records and extended design-only document, folder, and filtering workflows are explicitly disclosed. The production list uses the existing owner-scoped, server-paginated data; no fabricated total or simulated feature is added to Core. Perfect parity with the broader prototype still depends on implementing and approving its additional workflows separately.

The same request routes, optimistic-version checks, permission/archival guards, input constraints, confirmation and data ownership remain in place. Saving does not submit to an employer or create a reminder. No new persistence, schema, external integration, or backend authorization has been added.

## STLC verification evidence

| Check | Result |
| --- | --- |
| Core `npm run types:check` and `npm run build` | Passed |
| I156 `node --test application.test.cjs` | 304 tests passed |
| `python3 -m unittest discover -s Application/tools/tests -p test_design_preview.py` | 6 tests passed |
| `python3 Application/tools/build-design-preview.py --output <isolated-directory>` | Passed |
| Compiled React application with synthetic Inertia page fixtures on loopback | Passed at 1280, 390, and 320 px; list, active details/progress and archived details/progress (15 views); no horizontal overflow or page JS errors; archived editing and confirmation guard respected |
| Compiled Core list accessibility tree | Status, Resume and Next action labels present at all three widths and both themes; no horizontal overflow in six combinations |
| I156 prototype browser suites | All nine suites passed at three viewports (standalone/embedded where applicable) on initial candidate; final company-role hierarchy refinement further verified by 304 unit tests and focused browser checks |
| Real Core CI browser regression | Added follow-up listing, search/reset, navigation, responsive checks and progress confirmation; execution pending in CI |

The local cloud runner lacks PHP/Composer/Docker; real Laravel/MySQL writes, full backend tests, and hosted CI remain unverified. Synthetic fixtures contain no real personal or employer data. No production or native laptop checkout has been edited, deployed, or merged. Full accessibility conformance and user acceptance remain open. Keep existing issue acceptance criteria open until verified.

## Review images

These captures of the actual compiled Core component use fictional fixture data, not a real account or database.

![Desktop tracking list, light](Application-Tracking-20261230/core-desktop-light.png)

![Mobile tracking list, dark](Application-Tracking-20261230/core-mobile-dark.png)

## Actual-material workflow extension

The same protected Core routes now organize resume/cover-letter, supporting files, reported submission context, exact review and preserved records as related tracking panels. Asynchronous review acceptance moves keyboard focus to the confirmation heading and scrolls the reviewed material into the upper half of the viewport, without animation. Editing any preparation field still clears the review and confirmation token; the capture request shape and explicit confirmation remain unchanged. Archived records explicitly disclose the unavailable preparation and retain history. Existing reconciliation actions, server paging, file access, and immutable history URLs remain unchanged. The preserved record retains the exact file names, purpose, size, hashes, download URLs and cover-letter disclosure.

The new `core-application-materials.test.cjs` renders the actual React/Inertia pages against controlled synthetic responses. All three Chromium viewports (1280/390/320) passed: exact review request fields, CSRF header, focus following both reviews, confirmation gate and editing invalidation, archived notice and existing event/download links, light/dark overflow checks and no uncaught JS errors. No real capture or employer delivery occurred; Laravel persistence and protected download behavior remain separately tested by server-side CI and are not established by this synthetic test.

![Exact-material review with focus and confirmation gate](Application-Tracking-20261230/core-material-review.png)

### Fresh-review confirmation correction

Reviewing unchanged preparation previously retained the checkbox from the earlier review even when the server issued a fresh review token. The regression reproduced this failure before the correction. Starting a new review now clears the earlier review and confirmation, including when inputs are unchanged; a failed review cannot silently reuse the earlier confirmation. The successful response retains the existing fresh operation UUID and token protocol. The controlled-response browser regression verifies unchanged-input review requires renewed consent and that the subsequent POST contains only a valid operation UUID, the newest review token, and `confirmedActual: true`, with the existing CSRF header. No real material is submitted.
