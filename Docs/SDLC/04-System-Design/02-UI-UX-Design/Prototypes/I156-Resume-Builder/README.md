# Resumefolio - Resume Builder Prototype

## 1. Identification

- Related issue: #156 / TECH-0156
- Journey: J04 - Create an independent resume
- Development branch: design/156-core-resume-builder
- Baseline commit: 5ccc200f7bbcb2161eaf577def8822afb095e0cc
- Development dates: 2026-12-15 through 2026-12-16
- Status: Experimental prototype; merged, publicly deployed and functionally verified on 2026-12-16
- Production implementation: Not approved

## 2. Purpose

Evaluate a task-oriented Resume Builder interface
that reduces cognitive load and improves access to
editing, section management, preview and save actions.

This prototype does not replace the production
Resume Editor or the existing UX01 journey inventory.

## 3. Scope

Implemented:

- Three-column desktop workspace
- Responsive tablet and mobile layouts
- Resume section selection
- Section creation, editing and removal
- Section reordering
- Live document preview
- Three experimental template layouts
- Simulated draft saving and switching between independent English/German demo drafts
- Revision tracking
- Unsaved changes detection
- Client-side validation
- Error recovery
- Light and dark themes
- Keyboard navigation
- Responsive panel switching
- Progressive disclosure of secondary operations

## 4. Architecture

| File | Responsibility |
| --- | --- |
| index.html | Semantic document structure |
| styles.css | Layout, themes and responsive presentation |
| fixtures.js | Synthetic initial data |
| app.js | Application state, DOM rendering and interaction |
| resume-domain.js | Domain operations, invariants, validation and snapshot saving |
| resume-domain.test.mjs | Automated Node.js domain unit tests |
| README.md | Technical documentation |

The prototype uses HTML, CSS and vanilla JavaScript.

No framework installation, database or running application server is required for direct browser execution.

Node.js 24 is required for automated domain tests. Python is required for generating the static design preview.

## 5. Execution

Open index.html in a modern web browser.

All source dependencies are local files.

Do not enter real personal or confidential information.

## 6. State Management

The application maintains an editable draft and an
independent saved snapshot in JavaScript memory.

Changes to the draft are reflected in the live preview.

Simulated saving updates the snapshot and increments
the revision number.

Reloading the page restores the original fixture data.

## 7. Responsive Design

- Desktop: three-column layout above 1150 CSS pixels.
- Tablet: two columns from 761 through 1150 CSS pixels.
- Mobile: independent panels at 760 CSS pixels or below.

The mobile header is not sticky in viewports with a
height of 480 CSS pixels or less.

## 8. UX Improvements

| Finding | Resolution |
| --- | --- |
| UX-RB-01 | Sticky desktop toolbar |
| UX-RB-08 | Validation message before invalid control |
| UX-RB-09 | Compact mobile header |
| UX-RB-10 | Reduced header and document spacing |
| UX-RB-11 | Persistent mobile save visibility |
| UX-RB-12 | Compact secondary-action accordion |

The identifiers are local prototype findings.

They do not represent separately created GitHub issues.

## 9. Manual Verification

Verification date: 2026-12-15.

Evidence consists of owner-operated browser tests,
screenshots and reported acceptance-checklist results.

| Test ID | Scenario | Result |
| --- | --- | --- |
| TC-RB-001 | Editing and live preview | Pass |
| TC-RB-002 | Add section | Pass |
| TC-RB-003 | Reordering | Pass |
| TC-RB-004 | Removal and cancellation | Partial - cancellation unconfirmed |
| TC-RB-005 | Template switching | Pass |
| TC-RB-006 | Simulated save | Pass |
| TC-RB-007 | Validation and recovery | Pass |
| TC-RB-008 | Theme switching | Pass |
| TC-RB-009 | Mobile navigation | Pass |
| TC-RB-010 | Keyboard navigation | Pass |
| TC-RB-011 | Literal text rendering | Pass |
| TC-RB-012 | Reload and memory reset | Pass |
| TC-RB-013 | Sticky desktop toolbar | Partial - visual pass, full regression pending |
| TC-RB-014 | Validation placement | Pass |
| TC-RB-015 | Mobile header | Partial - visual pass, full regression pending |
| TC-RB-016 | Compact accordion | Partial - observed interactions passed |
| TC-RB-017 | Entry and presentation order consistency | Pass - 8 observed assertions |

The original 14-item regression checklist remains partially verified.
A subsequent ten-scenario regression plan is recorded in section 16.
Unconfirmed checks must not be recorded as passed.

Observed mobile screenshot evidence includes the
Chrome iPhone SE emulator at 375 x 667 CSS pixels.

Other checklist results are owner-reported rather
than independently measured automated test results.

### Section Order Consistency

The section reordering implementation synchronizes
presentation metadata using entry identifiers.

Manual browser-console verification confirmed:

- Four synchronized entry and presentation positions.
- Equal array lengths.
- Unique draft entry identifiers.
- Unique presentation entry identifiers.
- Identical identifier ordering.

All eight observed assertions passed.

The result applies to the tested four-entry state.
It does not establish exhaustive state-transition
coverage or production API compatibility.

## 10. Privacy and Security Boundary

- Synthetic data only.
- No backend communication.
- No persistent browser storage.
- No real authentication or authorization.
- No real saving, publication or sharing.
- User text is rendered using textContent.

The manual literal-text test and source inspection
do not constitute a complete security audit.

## 11. Accessibility Boundary

Keyboard navigation, visible focus and responsive
behavior received initial manual verification.

Full WCAG conformance, assistive-technology testing
and measured contrast compliance are not established.

## 12. Known Limitations

- No production persistence.
- English synthetic content only.
- English and German demo drafts have independent working copies, saved snapshots and revision numbers; they do not translate one another. All changes reset on reload.
- No media upload or attachment management.
- Simulated PDF previews pin a saved language and revision. They must be selected explicitly, remain unchanged by later draft edits, and do not produce real PDF files or downloads.
- No real publication workflow.
- Synthetic profile review compares one locale-specific section update against the working draft. Changes require explicit application and separate simulated save. Custom wording and omitted sections are protected; a simulated newer profile revision demonstrates that stale comparisons must be refreshed before applying. Shared profile storage and real concurrency are not implemented.
- No accurate multipage document pagination.
- Template layouts are experimental.
- Automated domain unit tests are included.
- Automated end-to-end browser tests are not included.
- The compact header is still subject to further
  accessibility and usability evaluation.

## 13. Future Integration

Production integration requires:

- Owner acceptance of the UX design.
- Review of issues #154 and #155.
- Integration with the connected Core prototype.
- Verification against existing React components.
- Preservation of backend validation and versioning.
- Preservation of authorization and privacy boundaries.
- Automated regression tests.
- Review of remaining Core journeys.

Completion of this isolated prototype does not
complete issue #156 or authorize a production release.

PR #173 is outside the scope of this prototype.

## 14. Definition of Done

This experimental slice requires:

- Source review.
- Recorded manual verification.
- Explicit documentation of limitations.
- Git change review.
- Pull request review.
- Applicable CI verification.

Production acceptance remains a separate decision.

## 15. Automated Domain Testing

The domain module separates section operations and draft
validation from browser interaction and DOM rendering.

Responsibilities include:

- Synchronized entry and presentation ordering.
- Section creation, removal and reordering.
- Structural invariants and validation limits.
- Unsaved change detection.
- Revision handling.
- Independent saved snapshots.

The module supports classic browser script execution and
Node.js testing without third-party npm dependencies.

Run from the repository root:

```powershell
node --test "Docs/SDLC/04-System-Design/02-UI-UX-Design/Prototypes/I156-Resume-Builder/resume-domain.test.mjs"
```

Local verification: 46 tests passed, zero failed,
zero skipped and zero cancelled.

These tests do not establish exhaustive code coverage,
production compatibility or browser end-to-end coverage.

## 16. Subsequent Regression Verification

Verification period: 2026-12-15 through 2026-12-16.

| Test ID | Scenario | Successful checks |
| --- | --- | ---: |
| INIT | Browser initialization | 9 |
| TC-REG-001 | Section creation | 11 |
| TC-REG-002 | Section reordering | 12 |
| TC-REG-003 | Cancellation and removal | 16 |
| TC-REG-004 | Invalid save rejection | 14 |
| TC-REG-005 | Validation recovery and save | 17 |
| TC-REG-006 | Snapshot isolation | 13 |
| TC-REG-007 | Template switching | 30 |
| TC-REG-008 | Responsive navigation | 32 |
| TC-REG-009 | Manual keyboard accessibility | 8 |
| TC-REG-010 | Reload and state reset | 17 |

All ten defined scenarios achieved successful final results.

Totals:

- 171 successful browser assertions, including initialization.
- 8 owner-reported manual keyboard checks.
- Preliminary probes and unsuccessful attempts excluded.

Earlier removal attempts produced unexpected results.
Controlled cancellation and removal retests subsequently
passed. The cause of the earlier discrepancies was not
conclusively established.

The first reload verification failed while the modified
state remained visible. After a confirmed browser reload,
the final seventeen assertions passed.

Responsive navigation was verified at a narrow desktop
viewport of 691 CSS pixels. This does not establish
physical mobile device or touch interaction coverage.

## 17. Continuous Integration

The local CI workflow now configures Node.js 24 using
actions/setup-node pinned to a full commit SHA.

New quality gates:

- Syntax checks for all four JavaScript source/test files.
- Execution of the 46 domain unit tests.
- Failure propagation through the CI job.

These gates precede the heavier application build steps.

Local structural verification: 18 of 18 checks passed.

The modified workflow passed remote GitHub Actions CI on 2026-12-16 for commit aba96653e70b4163a71f63bcd7d489eda17efc56.

## 18. Static Preview Integration

The static preview builder includes the following
explicit runtime asset allowlist:

- index.html
- styles.css
- fixtures.js
- resume-domain.js
- app.js

Output directory: resume-builder/

README and unit test files are excluded from this
generated runtime directory.

The UX01 gallery and Journey J04 link to the interactive
Resume Builder. Source links are rewritten during the build.

All 18 existing journey pages and catalogue assets
were retained during local build verification.

The five runtime files passed SHA-256 integrity checks.

Navigation acceptance: 5 of 5 checks passed.

## 19. Navigation Defect Corrections

| Finding | Resolution | Verification |
| --- | --- | --- |
| UX-NAV-001 | Explicit catalogue index.html links | Local build and owner browser pass |
| UX-NAV-002 | Theme-aware link styling using existing action tokens | Local build and owner visual pass |

Theme-aware link styling was verified in the generated
gallery and all 18 journey pages.

Measured contrast compliance remains unverified.

## 20. Publication Configuration

The GitHub Pages workflow includes the I156 prototype
path filter.

Ten local structural checks passed.

The existing main-branch deployment guard, permissions,
concurrency configuration and deployment job were preserved.

GitHub Pages is public. Publication of this experimental prototype required explicit owner approval. The project owner granted that approval on 2026-12-16; publication is recorded in section 23.

Publication of the experimental prototype was authorized, completed and verified on 2026-12-16. See section 23.

## 21. Engineering Evidence

See:

[Resume Builder engineering evidence](../../Validation-And-Handoff/Evidence/I156-Resume-Builder.md)

Remaining verification includes physical mobile behavior,
mobile save interaction, measured contrast and comprehensive
accessibility.

Production integration and completion of issue #156 remain
outside the completion claim for this experimental slice.

## 22. Owner Design Acceptance

- Acceptance date: 2026-12-16
- Accepted revision: aba96653e70b4163a71f63bcd7d489eda17efc56
- Related issue: #156 / TECH-0156
- Pull request: #174
- Acceptance authority: Project owner
- Evidence: Explicit owner-submitted acceptance checklist

| ID | Acceptance criterion | Result |
| --- | --- | --- |
| UAT-01 | Information Architecture | Accepted |
| UAT-02 | Cognitive Load | Accepted |
| UAT-03 | Visual Design | Accepted |
| UAT-04 | Editing Experience | Accepted |
| UAT-05 | Live Preview | Accepted |
| UAT-06 | Template Selection | Accepted |
| UAT-07 | Save Experience | Accepted |
| UAT-08 | Progressive Disclosure | Accepted |
| UAT-09 | Responsive Design | Accepted |
| UAT-10 | Theme Consistency | Accepted |

Summary:

- Accepted: 10
- Needs improvement: 0
- Rejected: 0
- Design acceptance result: Accepted

Acceptance applies only to the experimental Resume
Builder design and its demonstrated interaction model.

This acceptance does not establish full accessibility,
physical mobile-device coverage, production readiness,
backend integration or completion of issue #156.

Separate merge and public GitHub Pages deployment
approvals were granted by the project owner on 2026-12-16.
The approvals apply only to the experimental prototype.

## 23. Prototype Release and Public Verification

- Release date: 2026-12-16
- Related issue: #156 / TECH-0156
- Pull request: #174
- Authorized revision: ad5ff0f15118bc99c5b7d1cf0de7f4fa28c2ba50
- Merge commit: 533db1f52b55b52e343751a803c527b9da29df42
- Owner merge authorization: Approved
- Owner public deployment authorization: Approved
- Pull request status: Merged
- Final pre-merge CI: Passed
- Post-merge CI: Passed
- GitHub Pages deployment: Successful
- Public smoke test scenarios: 10/10 passed

Public prototype:

https://farhad-v.github.io/Web-Resumefolio/resume-builder/index.html

Published resource verification:

- HTTP availability: 8/8 passed.
- Resume Builder runtime byte integrity: 5/5 passed.
- Overall exact SHA-256 integrity: 6/8 matched.
- Content integrity after CRLF-to-LF normalization: 8/8 matched.
- The two raw hash differences were isolated to line endings
  in the gallery and Journey J04 HTML files.

Public smoke testing included initialization, editing,
live preview, section management, template switching,
validation, simulated saving, theme switching, responsive
navigation, gallery navigation and initial-state recovery.

The responsive test used a simulated 390 x 844 CSS-pixel
viewport. It does not establish physical mobile-device
or touch interaction coverage.

Known release findings:

- Missing favicon request returned HTTP 404.
- Cross-platform build output is not fully byte-reproducible
  because two generated HTML files use different line endings.

Neither finding prevented acceptance of the defined
experimental prototype scope.

Full accessibility assessment, physical mobile testing,
automated browser end-to-end testing and production
integration remain outstanding.

This publication is not a production application release.
Issue #156 remains open. PR #173 remains independent.

Detailed verification evidence:

[Resume Builder engineering evidence](../../Validation-And-Handoff/Evidence/I156-Resume-Builder.md)
