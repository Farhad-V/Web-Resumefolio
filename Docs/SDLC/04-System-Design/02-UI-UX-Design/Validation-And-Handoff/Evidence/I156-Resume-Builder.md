# TECH-0156 - Resume Builder Engineering Evidence

## Identification

- Related issue: #156 / TECH-0156
- Related journey: J04
- Pull request: #174
- Branch: design/156-core-resume-builder
- Verification period: 2026-12-15 through 2026-12-16
- Scope: Experimental Resume Builder prototype
- Status: Local and public verification completed for the defined experimental scope

## Architecture decisions

| ID | Decision | Rationale |
| --- | --- | --- |
| ADR-RB-01 | Separate domain logic from browser interactions | Improve testability and maintainability |
| ADR-RB-02 | Preserve independent in-memory saved snapshots | Protect the last simulated saved revision |
| ADR-RB-03 | Use built-in Node.js testing | Avoid unnecessary npm dependencies |
| ADR-RB-04 | Use Node.js 24 in CI | Align with application engine requirements |
| ADR-RB-05 | Execute lightweight checks before application builds | Fail fast |
| ADR-RB-06 | Pin external GitHub Actions by commit SHA | Reduce dependency substitution risk |
| ADR-RB-07 | Explicit static runtime allowlist | Limit generated preview contents |
| ADR-RB-08 | Use explicit HTML catalogue links | Support direct file-based navigation |
| ADR-RB-09 | Reuse theme-aware link tokens | Improve readability and visual consistency |

These identifiers are local decision references, not
separate repository-wide ADR approvals.

## Verification results

| Verification | Result | Evidence type |
| --- | --- | --- |
| Domain unit tests | 46/46 passed | Local Node.js execution |
| JavaScript syntax | 4/4 passed | Local Node.js execution |
| Defined regression scenarios | 10/10 passed | Browser and manual verification |
| Browser assertions | 171 successful | Browser console output |
| Keyboard checks | 8/8 passed | Owner-reported manual checks |
| CI structural validation | 18/18 passed | Local PyYAML assertions |
| Publication workflow validation | 10/10 passed | Local PyYAML assertions |
| Runtime asset inventory | Exact five-file allowlist | Local static build |
| Runtime asset integrity | 5/5 passed | SHA-256 comparison |
| Existing journey pages | 18 preserved | Local static build |
| Navigation acceptance | 5/5 passed | Owner-operated browser tests |
| Catalogue link generation | 19/19 passed | Local static build |
| Theme-aware link integration | 19/19 passed | Generated source checks |
| Final visual acceptance | 2/2 passed | Owner-reported browser checks |
| Remote CI for accepted revision | Passed | GitHub Actions run 49796386868 |
| Public deployment of current changes | Successful | GitHub Actions run 49805117133 and deployment 8600668318 |

Counts describe distinct verification activities and
must not be interpreted as a code coverage percentage.

## Defect and retest record

### UX-NAV-001

The generated catalogue directory link opened a directory
listing when accessed using the file protocol.

Correction: generate explicit design-system/index.html links.

Result: all 19 generated catalogue links passed checks.
Direct catalogue navigation was subsequently confirmed
by the owner.

### UX-NAV-002

Default browser link colors reduced readability in dark mode.

Correction: reuse the existing theme-specific action color,
underline styling and font weight across the gallery and
all journey pages.

Result: local build and owner visual verification passed.

Numerical contrast compliance has not been established.

### Regression retests

Initial removal verification attempts were inconsistent.
Controlled removal and cancellation retests passed.
The original discrepancy was not conclusively diagnosed.

The initial reload verification failed before a confirmed
reload. A subsequent reload and full verification passed.

Unsuccessful preliminary attempts are not included in
successful assertion totals.

## Security and publication boundary

The prototype uses fictional data and in-memory operations.

The generated Resume Builder directory includes five
explicit runtime assets only. Documentation and domain
test files are not included in that directory.

Existing publication workflow permissions and the
main-branch deployment guard remain unchanged.

Static file allowlisting and local source inspection
do not establish complete security assurance.

The existing static builder's general output-path protection
has not been comprehensively hardened or audited.

Public GitHub Pages deployment was separately authorized
by the project owner on 2026-12-16. This evidence document
records that authorization without extending its scope.

## Remaining verification

- Mobile save interaction after header changes.
- Physical mobile and touch-device testing.
- Narrow viewport, zoom and short-height edge cases.
- Comprehensive accessibility and assistive technology testing.
- Measured contrast compliance.
- Automated browser end-to-end regression tests.
- Production API and persistence integration.
- Remaining Core MVP journeys.

## Acceptance boundary

The verified scope is one experimental Resume Builder slice.

This evidence does not complete issue #156 or approve the
production implementation. Merge and public prototype
deployment were separately authorized by the project owner.

PR #173 remains a separate review activity.

## Related source

[Resume Builder prototype documentation](../../Prototypes/I156-Resume-Builder/README.md)

## Remote CI Verification

- Verification date: 2026-12-16
- Pull request: #174
- Verified commit: aba96653e70b4163a71f63bcd7d489eda17efc56
- Workflow: CI
- Event: pull_request
- Run ID: 49796386868
- Job ID: 153416840374
- Started: 2026-12-16 12:27:09 UTC
- Completed: 2026-12-16 12:37:53 UTC
- Duration: 10 minutes 44 seconds
- Conclusion: success

Verification results:

- Successful jobs: 1
- Successful steps: 17
- Failed steps: 0
- Skipped conditional diagnostic steps: 1

The Node.js setup, JavaScript syntax verification,
domain unit test execution, static preview build,
application verification and cleanup steps succeeded.

CI verification applies to the exact commit identified
above, not to subsequent documentation commits.

Run:
https://github.com/Farhad-V/Web-Resumefolio/actions/runs/49796386868

## Owner Design Acceptance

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
approvals were granted on 2026-12-16 for the experimental
prototype. See the release evidence below.

## Release authorization

- Authorization date: 2026-12-16
- Authority: Project owner
- Merge PR #174 into main: Approved
- Public GitHub Pages deployment: Approved
- Authorized revision: ad5ff0f15118bc99c5b7d1cf0de7f4fa28c2ba50
- Issue #156: Must remain open

The original issue phase boundary did not independently
authorize deployment. The owner subsequently granted a
specific exception for this synthetic static prototype.

The exception does not authorize production deployment,
backend integration or other Core MVP releases.

## Merge verification

- Pull request: #174
- Merge strategy: Merge commit
- Merged by: Farhad-V
- Merged at: 2026-12-16 13:14:10 UTC
- Merge commit: 533db1f52b55b52e343751a803c527b9da29df42
- First parent: 5ccc200f7bbcb2161eaf577def8822afb095e0cc
- Second parent: ad5ff0f15118bc99c5b7d1cf0de7f4fa28c2ba50
- Approved tree: 98de5def60ab285777ec65e7c274d2931380433e
- Merged tree: 98de5def60ab285777ec65e7c274d2931380433e

All three development commits were preserved:

- b661531c08d3afcb1035a2921a5654c82f36c443
- aba96653e70b4163a71f63bcd7d489eda17efc56
- ad5ff0f15118bc99c5b7d1cf0de7f4fa28c2ba50

The approved and merged Git trees were identical.

Local main was synchronized using a fast-forward merge.
GitHub automatically deleted the development branch under
the existing repository configuration. The remote branch
was subsequently restored to the exact approved revision.

The local recovery branch backup/pr-174-approved was
preserved. PR #173 was not merged or modified by this release.

Pull request:

https://github.com/Farhad-V/Web-Resumefolio/pull/174

## Final CI and deployment evidence

| Verification | Run ID | Job ID | Duration | Conclusion |
| --- | --- | --- | --- | --- |
| Final pre-merge CI | 49800653703 | 153431626643 | 10m 29s | Success |
| Post-merge main CI | 49805117075 | 153447081238 | 8m 52s | Success |
| Publish design preview | 49805117133 | 153447082322 | 18s | Success |

The final pre-merge CI verified commit
ad5ff0f15118bc99c5b7d1cf0de7f4fa28c2ba50.

Post-merge CI and publication verified commit
533db1f52b55b52e343751a803c527b9da29df42.

Both CI jobs reported seventeen successful steps,
zero failed steps and one skipped conditional
database diagnostic step.

CI completed on main at 2026-12-16 13:23:07 UTC.

Deployment:

- Deployment ID: 8600668318
- Environment: github-pages
- Visibility: Public
- HTTPS enforced: Yes
- Deployment status: Success
- Published at: 2026-12-16 13:14:35 UTC

Publication and main CI ran independently.
Publication completed before post-merge CI.

Workflow evidence:

- https://github.com/Farhad-V/Web-Resumefolio/actions/runs/49800653703
- https://github.com/Farhad-V/Web-Resumefolio/actions/runs/49805117075
- https://github.com/Farhad-V/Web-Resumefolio/actions/runs/49805117133

## Public HTTP and asset integrity verification

Eight public resources returned HTTP 200 without
authentication credentials.

| Resource | HTTP | Published bytes | Exact SHA-256 match |
| --- | --- | ---: | --- |
| index.html | 200 | 28596 | No |
| resume-builder/index.html | 200 | 8932 | Yes |
| resume-builder/styles.css | 200 | 15612 | Yes |
| resume-builder/fixtures.js | 200 | 2907 | Yes |
| resume-builder/resume-domain.js | 200 | 7402 | Yes |
| resume-builder/app.js | 200 | 16677 | Yes |
| journeys/j04.html | 200 | 6846 | No |
| design-system/index.html | 200 | 86116 | Yes |

All five Resume Builder runtime assets matched exactly.

The two mismatched HTML files were investigated using
strict UTF-8 decoding, line-ending counts and SHA-256
comparison after CRLF-to-LF normalization.

| Resource | Local bytes | Public bytes | Local CRLF | Public LF | Normalized match |
| --- | ---: | ---: | ---: | ---: | --- |
| index.html | 28598 | 28596 | 2 | 2 | Yes |
| journeys/j04.html | 6848 | 6846 | 2 | 2 | Yes |

Neither file contained a UTF-8 BOM.

Normalized SHA-256:

- index.html:
  B2564737AE430B1BB90E20169E660BCC5457DD68062F38F1140C8355539A44F8
- journeys/j04.html:
  A4D4B6F60ACE878A99A9347C3A7591EA6073EE1417C18561831F4A6017628D21

Final assessment:

- HTTP availability: 8/8.
- Exact runtime byte integrity: 5/5.
- Overall exact byte integrity: 6/8.
- Normalized content integrity: 8/8.

The original byte mismatches remain recorded.
The content comparison was accepted with the documented
line-ending exception. No redeployment was required.

## Public browser smoke testing

Verification date: 2026-12-16.

| Test ID | Scenario | Result |
| --- | --- | --- |
| PUB-01 | Public browser initialization | Pass |
| PUB-02 | Resume content editing | Pass |
| PUB-03 | Live preview synchronization | Pass |
| PUB-04 | Section creation and ordering | Pass |
| PUB-05 | Template switching | Pass |
| PUB-06 | Validation and simulated save | Pass |
| PUB-07 | Light and dark themes | Pass |
| PUB-08 | Responsive navigation | Pass |
| PUB-09 | Gallery and J04 navigation | Pass |
| PUB-10 | Reload and initial-state recovery | Pass |

PUB-01 passed eight browser-console initialization checks.

PUB-02 through PUB-10 were accepted through direct
owner-reported functional verification.

PUB-02 through PUB-06 received grouped owner confirmation.
PUB-07 through PUB-10 received explicit scenario-level
acceptance.

PUB-08 used a simulated mobile viewport of 390 x 844
CSS pixels, not a physical mobile device.

PUB-10 confirmed the designed in-memory reset behavior.
The prototype does not implement persistent storage.

The public smoke test result is 10/10 passed for the
defined scenarios. It is not an automated end-to-end
test suite or exhaustive browser compatibility result.

## Public release findings

### PUB-DEF-001 - Missing favicon

- Category: Static asset defect
- Proposed severity: Low
- Proposed priority: P3
- Evidence: Browser console HTTP 404 for favicon.ico
- Status: Open finding
- Known functional impact: None on tested interactions
- Release blocker: No

Acceptance for resolution:

- Provide an intentional favicon configuration.
- Verify that the published favicon resolves successfully.
- Confirm that no favicon-specific HTTP 404 remains.

### PUB-DEF-002 - Cross-platform build reproducibility

- Category: Build reproducibility technical debt
- Proposed priority: P3
- Status: Open finding
- Evidence: Two generated HTML files differed by CRLF/LF.
- Normalized content integrity: Passed
- Release blocker: No

Acceptance for resolution:

- Define deterministic generated HTML line endings.
- Verify equivalent Windows and Linux static build outputs.
- Compare generated files by exact SHA-256 hashes.
- Add an appropriate reproducibility regression check.

These are local finding identifiers, not newly created
GitHub issues. Backlog registration remains pending.

## Remaining release and integration boundaries

Outstanding verification and implementation:

- Physical mobile and touch-device testing.
- Actual mobile save interaction.
- Narrow viewport, zoom and short-height edge cases.
- Comprehensive accessibility and assistive-technology tests.
- Measured contrast compliance.
- Automated browser end-to-end regression testing.
- Production API and persistence integration.
- Remaining Core MVP journeys.

The experimental Resume Builder has been merged,
publicly deployed and accepted for the defined scope.

Issue #156 remains open because the complete connected
Core MVP prototype has not been delivered.

PR #173 remains an independent review activity.
No production application release is claimed.

Public preview:

https://farhad-v.github.io/Web-Resumefolio/resume-builder/index.html
