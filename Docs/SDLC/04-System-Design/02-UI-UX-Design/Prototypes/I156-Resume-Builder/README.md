# Resumefolio - Resume Builder Prototype

## 1. Identification

- Related issue: #156 / TECH-0156
- Journey: J04 - Create an independent resume
- Development branch: design/156-core-resume-builder
- Baseline commit: 5ccc200f7bbcb2161eaf577def8822afb095e0cc
- Development date: 2026-12-15
- Status: Experimental prototype; manual regression reviewed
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
- Simulated draft saving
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
| app.js | Application state and interaction |
| README.md | Technical documentation |

The prototype uses HTML, CSS and vanilla JavaScript.

No framework installation, build process, database
or running application server is required.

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

The final 14-item regression checklist remains partially verified.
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
- Independent German-language drafts not implemented.
- No media upload or attachment management.
- No PDF generation or downloads.
- No real publication workflow.
- No profile source comparison.
- No accurate multipage document pagination.
- Template layouts are experimental.
- Automated functional tests are not included.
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
