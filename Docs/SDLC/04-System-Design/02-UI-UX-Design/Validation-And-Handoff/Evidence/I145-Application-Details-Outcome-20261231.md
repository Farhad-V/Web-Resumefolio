# Core application details outcome — 2026-12-31

## Scope

Baseline `f5d3532d5504c403721115327789069992dfc462` after #243/#244. This is a separate narrow continuation of [#145](https://github.com/Farhad-V/Web-Resumefolio/issues/145): the existing Application Details screen's three versioned mutations (details/follow-up, archive/restore and move to trash). No new feature, data, backend/API, status transition, permission, trash retention or release requirement is introduced. Existing protected routes, payload, version checks, archive state and preserved actual material/history remain unchanged.

## Implementation

- An unconfirmed PATCH now locks all three write surfaces for the same application, including direct form-submission attempts. The active action determines the focused feedback and the appropriate recovery destination. The input values remain visible until the applicant deliberately checks saved state. Do not retry automatically or claim success.
- Details conflicts require a saved read before another change. Known archive/trash validation/refusal retains established feedback and existing controls. The canonical application link performs a fresh read (including current resume association); an uncertain move to trash instead offers explicit application trash and saved-application list links, because the application may no longer be reachable at its previous URL.
- The same page prevents competing writes while processing, preserves the existing guards against archiving/discarding dirty form data and keeps the existing trash confirmation. Pending navigation is prevented while the initiating write is active.

## STLC verification

- Core TypeScript and production Vite build passed. `git diff --check` passed.
- Existing `core-application-archive.test.cjs` now includes 21 controlled-response scenarios across Chromium 1280/390/320: all three mutations under network and non-Inertia HTTP failure, plus known details conflict. Exact existing PATCH payloads and CSRF header, focused feedback, retained inputs, disabled competing actions, direct-submit refusal, full navigation to the saved canonical destination, actual archived/trash receiving and no duplicate mutation passed. The existing archive and trash regressions also passed at all three widths (six existing scenarios).
- The test runs the actual React/Inertia components using fictional data and intercepted responses; it does not establish real persistence or authorize any live account action. Hosted CI and backend/real Laravel/MySQL verification, full manual accessibility, owner acceptance and release gates remain pending. The existing CI invocation of the archive regression remains unchanged.
