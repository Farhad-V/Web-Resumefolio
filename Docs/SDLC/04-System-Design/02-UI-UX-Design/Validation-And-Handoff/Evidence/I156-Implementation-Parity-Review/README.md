# TECH-0156 implementation parity review — 2026-12-27

Status: the owner authorized merging this candidate on 2026-12-27, subject to the repository's required CI. Deployment remains outside that authorization. Full pixel parity across every data/error state and PDF typography is not certified; the production-specific adaptations and validation limits below remain documented.

## Approved reference and provenance

- [Published Resume Builder](https://farhad-v.github.io/Web-Resumefolio/resume-builder/index.html)
- [Issue #156](https://github.com/Farhad-V/Web-Resumefolio/issues/156): TECH-0156, connected Core MVP prototype.
- [PR #174](https://github.com/Farhad-V/Web-Resumefolio/pull/174): interactive Resume Builder prototype, merged as `533db1f52b55b52e343751a803c527b9da29df42`; reviewed head `ad5ff0f15118bc99c5b7d1cf0de7f4fa28c2ba50`.
- Prototype README acceptance sections 22–23 record owner acceptance on December 16 at revision `aba96653e70b4163a71f63bcd7d489eda17efc56`.
- Reference source: `Docs/SDLC/04-System-Design/02-UI-UX-Design/Prototypes/I156-Resume-Builder/` (`index.html`, `styles.css`, `app.js`, fixtures and resume-domain helpers), plus the existing `Evidence/I156-Resume-Builder.md` handoff.
- [PR #173](https://github.com/Farhad-V/Web-Resumefolio/pull/173) fixed presentation metadata ordering/validation; it did not integrate the approved workbench into the application.
- Issue/PR metadata, source, acceptance documentation and published prototype were inspected. No additional issue #156 or PR #174 review comments supplied another approved design.

## Verified execution environment

| Item | Observed value |
| --- | --- |
| Running app at Windows `127.0.0.1:8180` | Ubuntu inside VirtualBox, reached through local forwarding; not Windows Docker Desktop |
| VM | `Resumefolio-Linux`, Ubuntu 24.04.5, 1 CPU, 4096 MB |
| Remote repository | `/home/freddie/Web-Resumefolio`, branch `main` |
| Remote checkout SHA | `81e7865a230af03f62116e2d586502c918a833b1` |
| Compose project | `application` |
| Compose files | `Application/compose.yaml`, `Application/compose.identity-local.yaml`, `.local/compose.navigation.yaml` |
| Core image | `application-core:navigation-fix` |
| Core image ID | `sha256:67291a14d548547da31d142204049e83c9e52933c436f56b9a2aff8ca011f7e8` |
| Core start | `2026-12-27T11:08:11.200387183Z` |
| Forge image | `application-forge:github-workspace` |
| Forge image ID | `sha256:291c58d753381bd236b192cc0788cf55198f00da0d6326ef951094b99c9c9e82` |
| Other services | Core worker, separate Core/Forge MySQL 8.4 and Mailpit containers; inspected healthy services |
| Windows Docker Desktop | `desktop-linux` context; an unrelated local worker, no app listener on 8180 |
| Original Windows checkout | `dev-mvp`, branch `mvp/native-repository-runtime`, same SHA, pre-existing dirty changes preserved |
| Candidate worktree | `dev-resume-ssot`, branch `fix/tech-0156-prototype-parity`, same base SHA |

The running Core editor source matched the remote checkout and current main implementation. Its SHA-256 was `5127159930747f9d12944f0d61374340d723eed95af8cd5a17313eda8db1df51`; the deployed build manifest SHA-256 was `ed12392f1f1461b7a22feeb3a59ebd17ff306fb9fd70cb5509942bd2e2f60013`. Both remained unchanged after isolated backend tests.

**Diagnosis:** incomplete integration in the application source. The deployed editor implemented vertically stacked editing stages; the separately accepted prototype implemented section navigation, selected-section editing and an integrated preview. This was not an old editor image hiding an already integrated workbench.

## Candidate implementation

The candidate replaces the Resume Editor page composition with the approved workbench and scopes the prototype stylesheet to this page. It includes the header, compact draft context, section navigation, selected-section controls, three templates, immediate paper preview, mobile panel switching/focus, light default and explicit theme toggle. The shared appearance toolbar is hidden only on this workbench.

Sections keep their real IDs, wording, presentation metadata, media references and ordering. The picker uses owner-scoped active language drafts. Independent draft creation can start empty or copy one saved same-language draft; transactional ownership/version guards and validation remain in force. No example prototype content is inserted into application data. Unsaved working copies remain in memory and are separated by account, draft, locale and saved version.

Profile comparison now loads the existing authenticated `/source` representation inside the approved comparison disclosure. It compares the selected section, protects independent wording, and applies proposed wording to the unsaved editor. It does not invoke the existing immediate-persistence `/apply` action. A draft version mismatch disables application and asks for reload. Simulation-only controls are not presented as real functionality.

Existing PDF generation, uploaded PDF selection, download settings, publication, submitted-material history, private file/video selection and trash functionality are retained. The shared PDF document renderer, authentication, authorization, migrations and database schema are unchanged. Existing separate source-review routes remain available to their current callers.

Follow-up correction: PDF/media now use the prototype's compact `operation-controls`, `field` and `section-actions` structure instead of the earlier stacked production forms. Supporting media uses one real-library selector with explicit section association/removal; global file ordering/removal remains available for selected files. PDFs use variant, language, exact saved artifact and persisted download-choice selectors, with real generation and uploaded-association commands. Historical private downloads remain reachable. No simulated outcomes or fictional artifacts are offered.

The owner explicitly approved moving draft trash to the resume index on December 27. The editor now has exactly the four approved Additional actions disclosures. The index offers versioned, explicitly confirmed trash controls for active owned drafts, while the existing backend still rejects protected or stale commands. Eligibility is calculated in the index query without issuing three extra queries for each draft.

Expanded disclosures remain open across saved-version changes. An actual integration test also exposed an Inertia 429 error dialog that blocked the workbench. The editor now presents this known refusal through the approved inline error styling, preserves edits, reports the server's retry interval and performs no automatic retry. Rate limits and authorization were not changed. The profile comparison request now includes the current Inertia asset version; its earlier missing header caused real 409 responses that the mocked contract check did not expose.

Pre-merge review found and reproduced one further conflict-state defect: a response containing a newer saved version remounted the editor and discarded local wording and the error message. The candidate now retains the original expected version and unsaved content on a server error, displays the conflict, and only replaces that content after an explicit reload. The repository browser regression passed this save-conflict/reload case at all three of its viewports. These frontend-only changes were followed by fresh type checking and a production build; the earlier nine-group actual HTTP run is supplemented by this focused regression. The three data-integrity unit tests are also wired into CI. A further backend regression reproduced an empty copy instruction returning 500; required copy keys now reject empty/incomplete instructions with 422 and no new resume. The final targeted backend rerun passed 43 tests / 1041 assertions, Pint and PHPStan.

## Visual evidence

Playwright 1.66.1 / Chromium headless shell, device scale factor 1, fresh light contexts. Actual `innerWidth`/`innerHeight` were asserted rather than inferred from requested window sizes. Each target was captured at **1440×1000, 1024×900 and 390×844**, with no horizontal overflow.

| Target | 1440 | 1024 | 390 |
| --- | --- | --- | --- |
| Published prototype, original fixtures | [Image](screenshots/pw-prototype-1440.png) | [Image](screenshots/pw-prototype-1024.png) | [Image](screenshots/pw-prototype-390.png) |
| Published prototype, independent empty `jj` draft created in its own memory | [Image](screenshots/pw-prototype-equivalent-empty-1440.png) | [Image](screenshots/pw-prototype-equivalent-empty-1024.png) | [Image](screenshots/pw-prototype-equivalent-empty-390.png) |
| Existing application source, real-data snapshot | [Image](screenshots/pw-baseline-source-1440.png) | [Image](screenshots/pw-baseline-source-1024.png) | [Image](screenshots/pw-baseline-source-390.png) |
| Candidate application source, same real-data snapshot | [Image](screenshots/pw-candidate-1440.png) | [Image](screenshots/pw-candidate-1024.png) | [Image](screenshots/pw-candidate-390.png) |

[Edited candidate interaction screenshot](screenshots/pw-candidate-editing-1440.png) contains explicitly temporary browser-test wording, never saved to the application.

The normalized empty state separates layout differences from fixture-content differences. All three primary panels have **zero measured x, y and width deltas** at all three viewports against that reference; hidden mobile panels are also recorded. The shorter production language helper originally removed the tablet template row; a tablet-only minimum width restores the observed approved wrap. This geometry result is not a claim that every pixel or every expanded operation is identical.

The matched baseline/candidate screenshots render actual source components against a snapshot captured from the authenticated running application. They are **not screenshots of a newly deployed candidate**. The authenticated live baseline was also inspected separately. Earlier computer-use captures whose requested viewport did not take effect are excluded from this evidence set.

Raw evidence: [Playwright results](playwright-results.json), [panel geometry](panel-geometry.json).

Expanded operation captures use the same three viewport contexts, with the page scrolled to the top before a full-page screenshot so the sticky header does not obscure the controls:

| Expanded operation | Prototype | Candidate |
| --- | --- | --- |
| Supporting media, 1440 | [Reference](screenshots/pw-prototype-media-1440.png) | [Candidate](screenshots/pw-candidate-media-1440.png) |
| Supporting media, 1024 | [Reference](screenshots/pw-prototype-media-1024.png) | [Candidate](screenshots/pw-candidate-media-1024.png) |
| Supporting media, 390 | [Reference](screenshots/pw-prototype-media-390.png) | [Candidate](screenshots/pw-candidate-media-390.png) |
| PDF controls, 1440 | [Reference](screenshots/pw-prototype-pdf-1440.png) | [Candidate](screenshots/pw-candidate-pdf-1440.png) |
| PDF controls, 1024 | [Reference](screenshots/pw-prototype-pdf-1024.png) | [Candidate](screenshots/pw-candidate-pdf-1024.png) |
| PDF controls, 390 | [Reference](screenshots/pw-prototype-pdf-390.png) | [Candidate](screenshots/pw-candidate-pdf-390.png) |

## Validation completed

| Check | Result and scope |
| --- | --- |
| Core TypeScript | `npm run types:check` passed after final component changes |
| Core production assets | `npm run build` passed after final component changes |
| Frontend unit tests | 3 passed: entry identity/order, presentation/reference filtering, precise content validation |
| Backend regressions | 43 tests / 1041 assertions passed: `ResumeEditorParityTest`, `ResumeDraftTest`, presentation, generated/uploaded PDF and PDF download suites; includes owner-scoped index trash metadata, rejected unconfirmed deletion and confirmed deletion |
| Backend static/style checks | Pint passed for 3 changed PHP files; targeted PHPStan passed with zero errors |
| Browser interaction groups | 9 passed; validation, editing/live preview, reorder, removal confirmation/cancellation, three templates, mobile visibility/focus, default light/theme toggle, unsaved PDF gating, inline comparison protection |
| Actual backend/browser integration | 9 groups passed with zero JavaScript exceptions; normal sign-in, actual profile comparison/apply/save, language independence, independent copy, real upload/admission/media references, inline 429 and explicit paced retry, generated/uploaded PDF downloads, access denial, index trash and recovery |
| Repository browser regression | `core-resume-trash.test.cjs` passed at 1280×800, 390×844 and 320×568; updated to the approved index placement and now checks four editor disclosures, retained wording on inline 429, confirmation, conflict and recovery |
| Browser exceptions | 0 in captured prototype/baseline/candidate pages |
| Whitespace errors | `git diff --check` passed |

Backend tests used a separate one-off `application-core:resume-ssot-tests` image, anonymous storage and the guarded **testing** database configuration. They did not replace running services or run migrations against application data. The final inline comparison change is frontend-only and consumes the existing source endpoint; its browser test uses an explicitly mocked read response to check the contract without modifying the owner's profile.

The follow-up 42-test run used the updated `application-core:resume-ssot-review` image through an unpublished one-off service with anonymous storage and the same guarded testing target. Pint and PHPStan also passed after the trash relocation. The historical 41-test run preceded that relocation.

A separate actual HTTP/browser integration project, `rf-resume-parity-review`, was then created in the Ubuntu VM with its own MySQL container, database volume, storage volume, cookie and networks. Its only published app port is VM loopback 8183, reached through Windows loopback 18183. The database has no published port. It uses synthetic non-administrator users created in that isolated testing database and normal password login; it neither imports nor mutates the owner's live account/data. The main review screenshot data remains the owner's real authenticated draft snapshot.

That final integrated browser run completed successfully: [actual integration results](integration-results.json). It generated real `%PDF-` bytes, uploaded and associated another real validated PDF, saved both permitted download variants and downloaded each through its authenticated route. It also checked that a foreign draft is 404, an anonymous request redirects to login, trash requires confirmation and recovery restores access. The existing shared limiter returned 429 during the deliberately compressed test sequence; the test verified the inline refusal, waited the actual 58-second Retry-After interval, and then explicitly retried. It did not clear or weaken limiter state. Test-client redirect assertions and Inertia completion waits were corrected during development; the final run exited zero.

Actual running candidate captures, using the isolated synthetic account rather than the owner's data: [1440](screenshots/live-candidate-1440.png), [1024](screenshots/live-candidate-1024.png), [390](screenshots/live-candidate-390.png). They show populated real backend records and opened media/PDF controls; they are not fixture-for-fixture visual parity comparisons against the fictional prototype.

Local reproduction artifacts are in the parent workspace `.local/resume-parity/`: `playwright-review.mjs`, `check-backend.sh`, `tests.Dockerfile`, `compose.tests.yaml`, and the localhost review server. These local harness files contain machine-specific paths; the captured page snapshot is deliberately not copied into this repository evidence directory.

## Remaining differences and review limits

These are the known differences after this pass. They are not implicitly owner-approved redesigns.

| Area | Remaining difference / limitation |
| --- | --- |
| Production wording | Simulation/demo/memory-only labels become truthful private-draft/save labels. Text widths therefore differ in the header even where panel geometry matches. Footer links return to real drafts rather than prototype demo navigation. |
| PDF and download operations | Real compact selectors and persisted rendition/version states replace simulated outcomes. The production download-policy selector retains neither/generated/uploaded/both, which the prototype models differently. Actual private PDF downloads replace the prototype's text-only fake receipt. The document/PDF renderer is preserved; screen-paper preview parity does not certify PDF typographic parity. |
| Media operations | Real owner-owned library selection, pagination, shared selection limits and per-section associations replace fixture-only selectors. Selected-file ordering and removing a file from the whole draft remain additional production actions in the approved control styling. Newly selected material retains the existing save-before-private-draft-preview behavior. |
| Publication | Review links open existing real publication/submission routes; the prototype's simulated publication behavior is not used. Destination pages are outside this editor correction and are not certified against a prototype by this report. |
| Languages | English/German choices are backed by actual owned drafts. A missing locale is disabled instead of fabricating a draft or translating wording. Language creation remains available through the existing draft index workflow. |
| Profile comparison | Uses real current profile entries and selected section instead of one synthetic fixture update. The fake “Simulate a newer profile revision” button is omitted. Applied wording becomes unsaved private editing; the existing backend save/override semantics remain intact. The actual source-fetch/apply/save workflow was tested using an isolated synthetic profile, never a mutated owner profile. |
| Legacy section kind | Existing Interests sections remain editable if present, although Interests is absent from the eight approved choices for a new section. |
| Data states | Main geometry was measured with the owner's genuinely empty `jj` draft. Temporary browser-test sections exercise editing. All populated real-data combinations, extreme headings, attachments and error states have not received complete visual comparison. |
| Live integration scope | Candidate has not been installed on 8180. Actual HTTP/browser integration uses separate synthetic testing data. The owner's production-like data was not used for write tests. Administrator/MFA-specific sign-in, external delivery and publication/sharing destinations are not certified by this editor test pass. |
| Browsers/accessibility | Chromium at three viewports only. Mobile panel keyboard focus was checked; no complete screen-reader, Safari/Firefox or physical-device audit was performed. |

## Review entry point and deployment gate

The local candidate review is at `http://127.0.0.1:18182/`. It renders the real candidate component and the captured real draft. **Navigation and writes are blocked by the review harness**; this is a visual/interaction review, not a second production installation. `?baseline` renders the original source for comparison.

After the final passing integration run, both containers in `rf-resume-parity-review` were stopped. Their fixture-owned volumes were retained for reproducibility; no live application volumes were removed. Port 18183 is not an active review entry point. The separate visual review on 18182 remains available.

Final verification again matched the original main SHA, Core/Forge image IDs and start times, editor-source checksum and build-manifest checksum listed above. The running Core and Forge services were not recreated.

At evidence capture, the running application on 8180 remained unchanged. A disposable candidate runtime was started solely for the isolated integration tests described above. The owner's subsequent instruction to merge authorizes a pull request and merge after required CI; it does not authorize replacing the running application. Full pixel parity across every data/error state and PDF typography is not claimed.
