# I13-T02 owner delivery and draft selection evidence

Candidate: `feat/13-private-retrieval-association`, based on image-admission merge
`468622bb75a65df04e10330cdbf237fe014e89a1`. Exact candidate head and hosted CI
are recorded on the PR. This record accepts no unmerged code or whole #13 package.

Environment: guarded local Docker, Core PHP 8.4 / Laravel 13 / MySQL 8.4,
React 19 / Inertia 3; synthetic isolated test database. Browser checks use the
retained ordinary local demo account and newly created labelled demo resume.

| Requirement / risk | Actual evidence |
| --- | --- |
| I13-T02 protected direct/range delivery; AFO-D06 / G3 authority | Owner full, HEAD, download and range requests pass. Foreign owner and administrator requests deny metadata/bytes, including HEAD/range. Guest denial and revoked-generation denial preserve confidentiality. Existing identity/factor/session tests also pass. |
| AFO-D05/D07 usable exact bytes | Failed/quarantined/retired/deleting/deleted artifacts deny content. Changed same-size and missing payloads fail before bytes are emitted. Actual normalized JPEG/PNG/WebP bytes and their range slices match the canonical output, not original uploads. |
| Range and response safety | Tests cover exact partial length/Content-Range, suffix/open-ended/clamped huge values, empty 416, ignored malformed/multipart/unknown-unit ranges, matching/nonmatching If-Range, HEAD, no-store, nosniff, sandbox CSP, plain-text Markdown and attachment disposition. No public storage path serves bytes. |
| PRP-D06 independent selection | Ordered selection persists only for the chosen resume/language. Other resume/language direct paths deny omitted files. Legacy text save preserves associations. Unselecting denies that draft path while owner library retrieval still works. |
| Atomic replacement / stale intent | Foreign, failed, wrong-language, duplicate and oversized selections fail. Missing payload rolls back text, draft version and previous associations/references. Stale versions conflict, revoked sessions deny writes, original artifact references remain. No publication event is created. |
| Lifecycle boundaries | Archived/deleted resumes and deleted drafts deny selected direct paths while independent library authority remains available. |

Six initial tests failed against merged #93: **156 tests / 1,984 assertions,
6 failures**, due to absent routes and rejected selection inputs. The integrated
suite passed **158 tests / 2,181 assertions**, including eight new delivery and
selection tests and extensions to existing real-codec tests. One formatting
finding was corrected. Fresh Pint passes **157 PHP files** and PHPStan reports no
errors; Core frontend type checking/build passes and the unchanged Forge frontend
stage remains cached from its verified build. The guarded migration succeeds on
both the retained local development schema and the isolated test schema.

## Browser observations

- Created `Private file selection — QA demo`, leaving prior resumes, profile
  entries and files untouched. No source entries or files were automatically selected.
- Selected the synthetic PNG and text fixture, saved, opened the actual saved
  draft text path, and observed the expected plain text. Reordered, saved and
  reloaded: the text file remains first and PNG second.
- Light and dark appearance controls work; original dark appearance restored.
  At the observed 1280-pixel DOM width, there is one main landmark and no
  horizontal document overflow.
- The viewport capability did not change the observed DOM width to 320, and its
  CDP full-page screenshot timed out. Native screenshots were available but
  clipped to the app window. Narrow-layout visual acceptance is **unverified**;
  no 320-pixel or complete compatibility/G5 claim is made. Temporary viewport
  overrides were reset. This is a tooling limitation, not a responsive test Pass.

The labelled demo is retained at
`/resumes/01a23748-9f19-7c72-9f6a-0bac78426e8b/drafts/en`.
Browser download completion was not exercised; HTTP attachment disposition and
bytes are directly tested. Production large-media/Nginx delivery, employer
viewers, other admitted formats, publication/history and retirement remain outside
this owner-workspace slice. #13 stays In Progress.
