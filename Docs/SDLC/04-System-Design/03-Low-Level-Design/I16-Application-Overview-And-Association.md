# I16-T01b — application overview and current resume association

## Selected behavior

Replace the Applications placeholder with the signed-in owner's actual opportunities across resumes. Show company/role, associated resume title, manual status, next action, date-only follow-up/timezone and archived label. Do not fetch or expose letters/material manifests in this overview. Applications and available active owned resumes have independent 20-row pages, ordered by immutable ID descending. No other user's supplied ID changes the actor scope.

Adding an opportunity starts by explicitly choosing an active owned resume and opens the existing creation workflow. No placeholder application is created by browsing. This slice does not introduce unattached creation, detach, status mutation, reminders, provider actions or lifecycle administration.

## Stable entry and current association

- `GET /workspace/applications`: Inertia `ApplicationIndex`, or JSON `{applications}`. Own non-deleted applications only; archived rows remain identifiable/read-only.
- `GET /applications/{applicationId}`: owner-only stable entry; resolves current `resume_id` and redirects to its existing details workspace. Legacy null association redirects to selection rather than fabricating a resume.
- `GET /applications/{applicationId}/resume`: owner-only current association/version and paginated active resume choices, as Inertia `ApplicationResume` or JSON `{application}`.
- `PATCH /applications/{applicationId}/resume`: only `expectedVersion` (positive JS-safe integer) and required owned active `resumeId` UUID. Other keys reject 422; foreign/missing/deleted application or target is unavailable. Archived application or stale version conflicts 409. Browser conflict returns reload feedback. JSON success returns the selected ID; browser success redirects directly to saved details so its confirmation survives.

Reuse existing `applications.resume_id`, scoped owner foreign key and application version. No migration or parallel application identity is required. The stable entry persists across association changes; old resume-scoped URLs intentionally reject mismatched current association. Users recover through Applications. Historical material remains reachable under the same application ID through its current workspace, including the exact earlier PDF/letter/event.

## Transaction and capture boundary

Reuse current actor/account authority and local ledger lock, then lock the owner-scoped application and selected active owned target. A matching current target is a no-op after validating current version/eligibility; it creates no event/audit/version increment. Otherwise reject while any actual-material capture is `processing`. The actual verifier-boundary test exercises this guard while provisional references exist.

Commit only `resume_id`, version increment, updated time and ID-only `application.resume_changed` audit together. Do not alter company/letter/action/date/status, creation command fingerprint, saved preparation, captures, actual events, manifests or artifact references. Completed/failed capture reconciliation uses stable application identity, so completed material can settle after changing the current resume. The original eligible create operation still resolves to its same application rather than reverting association or duplicating a record.

Old material review embeds the previous resume and expected application version. It cannot authorize capture in the new context. Preserve saved preparation for user recovery, but require a new explicit review; a generated PDF for the former resume cannot be relabelled as generated for the new one. Existing completed events remain exact; no hashing or external I/O is added under the association transaction.

## Remaining work

This historical slice completes the overview/current-association contribution to I16-T01 with [current details](I16-Private-Application-Details.md). The [final manual-progress contract](I16-Manual-Progress.md) adds unlinked creation/preparation, all manual transitions, immutable history and independent incomplete/actual-material acceptance. General lifecycle/administration and release-wide qualification retain their named owners.
