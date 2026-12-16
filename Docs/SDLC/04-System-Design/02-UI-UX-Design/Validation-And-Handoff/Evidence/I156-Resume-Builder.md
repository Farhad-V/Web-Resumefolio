# TECH-0156 - Resume Builder Engineering Evidence

## Identification

- Related issue: #156 / TECH-0156
- Related journey: J04
- Pull request: #174
- Branch: design/156-core-resume-builder
- Verification period: 2026-12-15 through 2026-12-16
- Scope: Experimental Resume Builder prototype
- Status: Local verification completed for the defined scope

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
| Public deployment of current changes | Not performed | Owner approval required |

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

Public GitHub Pages deployment is not authorized by
this evidence document.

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

This evidence does not complete issue #156, approve the
production implementation, authorize a merge, or authorize
public deployment.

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

Merge authorization and public GitHub Pages deployment
approval remain separate decisions.
