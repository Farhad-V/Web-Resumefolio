# I13-T01b private image admission evidence

Candidate: `feat/13-private-image-admission`, based on PR #92 merge
`1c4ba34e52c41f50259eeba43b1eb88f060c4930`. Its exact merged revision passed CI
run [46895300489](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/46895300489).
The new PR identifies the image candidate head and required CI. No image merge,
whole #13 completion or production deployment is asserted by this record.

Environment: guarded local Docker, PHP 8.4 / Laravel 13 / MySQL 8.4, GD with
JPEG/PNG/WebP and Exif, React 19 / Inertia 3. Application tests use synthetic test
schemas; browser fixtures use the separately guarded local demo database.

## Acceptance contribution

| Criterion / boundary | Expected and observed result |
| --- | --- |
| I13-T01 / AFO-D03 / T06 byte and pixel admission | JPEG/PNG/WebP input is actually decoded/re-encoded. The truecolor 4000×3000 boundary passes; 4001×3000 and 10-MiB-plus-one reservation fail. Extension/magic mismatch, SVG and incomplete raster data cannot become usable images. |
| AFO-D05 supported content / PRP-D09 safe admission | Normalized bytes have the expected detected MIME/dimensions/digest and omit an appended synthetic payload. PNG/WebP alpha survives. JPEG, PNG and WebP Exif orientation is applied and metadata removed. Animation is rejected instead of flattened. |
| AFO-D04 concurrent quota / T06 temporary bytes | Source plus normalized output are charged once; unused reserved output capacity is settled. A second processing slot is denied before staging. Existing Core quota/headroom/concurrency regressions remain in the suite. |
| AFO-D06 / G3 authority | Another user and an administrator cannot admit a foreign image. Stale/incomplete tickets fail. Revocation after staging denies output admission, leaves no usable artifact and retains unresolved allocation. |
| AFO-D07 interrupted outcomes | An independent MySQL connection observes the committed journal, protected source and output reservation before any output file exists. Advancing past nominal expiry does not replay or free it. Source release is denied. Corrupt decoding produces no usable image; repeated failed/preparing requests cannot duplicate processing/output reservations. |
| I13-T03 reference contribution | Source/output references and canonical normalized artifact protect bytes from ordinary release. Full source/artifact retirement and interrupted-attempt reconciliation remain pending. |
| Repetition | Exact completed replay returns the same artifact; changed name/locale/original version conflicts. Three supported-format admissions create three artifacts and six charged reservations/references, with no duplicate work. |

Six initial tests failed against the missing routes (143 tests / 1,808 assertions,
six failures). The expanded suite passed **150 tests / 1,934 assertions**, including
12 image feature tests and one nontransactional durability test. The durability
fixture cleans only its attributed rows/files and restores its own counter
contribution; it performs no shared reset.

Process-library inspection identified default temporary-file output buffering
and callback re-entry during termination. Default buffering is disabled; bounded
callback capture records limit flags without throwing. A regression worker emits
oversized output and stays alive: admission rejects it, reaps its process, marks
the attempt failed and creates no usable artifact.

The first truecolor boundary fixture exhausted PHPUnit's 128-MiB process while
generating its PNG, independently reproduced without the application. Fixture
generation was moved into a separately bounded process; the final suite still
exercises a real truecolor 12-megapixel source and the actual codec worker.
Formatting findings were corrected; Pint passes **151 files**. PHPStan's two
redundant-check findings were corrected without weakening its configuration;
fresh analysis reports no errors. Both frontend type checks/production builds
passed through the guarded local helper. Exact-head hosted CI is recorded on the PR.

## Browser checks

Using the retained ordinary synthetic demo account and only newly generated
fixture files, the real upload flow admitted:

- `image-qa-raster.png`: normalized PNG, 64×40 pixels.
- `image-qa-orientation.jpg`: input 64×40 with Exif orientation; normalized JPEG
  metadata correctly shows 40×64 pixels.
- `image-qa-static.webp`: normalized WebP, 64×40 pixels.

Reload retained those private metadata records and the existing valid text file.
`image-qa-over-pixels.png` was rejected with the 12-megapixel feedback and remained
an unavailable pending upload. No prior profile/resume/file edits were removed or
reset. Fixture objects remain labelled in local development for demonstration.

At 1280×900 (dark) and 320×780 (light), the library had one main landmark and no
horizontal document overflow. A final confirmation checked actual light-theme
DOM/computed background, exact byte feedback for the tiny pending fixture, and
restored the original dark setting and default viewport. The live demo remains
at `/workspace/media`. This is not a public image preview: byte/range delivery
and association remain I13-T02.

No broad media, artifact retirement, complete recovery protocol, actual 200%
zoom, full browser/screen-reader matrix, G5 or production acceptance is claimed.
