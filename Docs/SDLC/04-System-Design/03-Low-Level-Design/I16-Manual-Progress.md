# I16 — manual progress and independent actual-material history

## Completed contract

This completes the selected [owner manual policy](../../02-Requirements-Engineering/01-Software-Requirements-Specification/03-Requirements-Specification/09-Manual-Application-Management.md#owner-selected-manual-application-status). All seven statuses can move to all seven statuses, including backward/reopen and deliberate same-status events. Reasons are optional. No status is inferred by creation, details, association, sharing, capture or a provider.

`GET /applications/{id}/progress` is owner-only and returns current version/status/outcome, historical actual-material count/completeness and 20-row immutable progress pages. History is ordered by recorded application version descending, not by a possibly backdated effective time. Effective/recorded timestamps are returned separately as UTC ISO values; the browser renders both in its identified user timezone.

`POST` on that route accepts only `operationId`, `expectedVersion`, `status`, nullable `offerOutcome`/`reason`/`effectiveAt`, and explicit accepted `confirmed`. Status is one of `preparing,ready,submitted,interview,offer,rejected,withdrawn`; a non-null outcome is `accepted`/`declined` only with Offer. Reason is at most 2,048 characters. Optional effective time must be a valid offset-bearing timestamp within the selected MySQL TIMESTAMP range (1970-01-01T00:00:01Z to 2038-01-19T03:14:07Z); omitted effective time uses server-confirmed recording time. Invalid/unconfirmed/unknown-field inputs reject without a business effect.

## Atomic history and retries

The existing current-account/owner/application lock serializes progress with detail/capture/association changes. Within one local transaction, compare the shared version; append `application_progress_events` with actor, previous/new status/outcome, reason, effective time and recorded time; increment current application version/status/outcome; and record an ID-only audit. There is no byte verification or external I/O in this transaction.

Unique owner/operation and application/version keys fence duplicates. The event retains the canonical command digest. A matching original operation returns its original event without changing current status, even after later changes; changed intent conflicts. Current authority still applies before replay. A stale new intent conflicts for explicit review. No event update/delete endpoint exists. Leaving Offer clears the current outcome while retaining both endpoint snapshots in history.

The additive migration adds progress history and the selected owner/follow-up/status index. Existing application/material columns and old consumers remain compatible. Rolling back application code does not require deleting history; do not run destructive schema rollback merely to switch code.

## Independence and incomplete preparation

Selecting Submitted never sends, proves receipt or marks captured material complete. No complete actual set means explicit `incomplete`, and does not block status. A count of preserved historical sets does not associate those sets with the current progress event. Progress never modifies submission events, exact bytes, digests or references. If progress changes the shared version during actual-material verification, progress stays saved and the stale capture becomes failed/retryable; its normal reconciliation protects/releases provisional references. A fresh explicit material review can then complete without changing status.

`POST /applications` also permits company/role preparation without choosing a resume. Nullable selection reuses the existing column and creation receipt. Canonical owner-only `GET/PATCH /applications/{id}/details` supports the same bounded current-detail fields before association. Existing resume-scoped routes keep exact context checks. A user may prepare a letter/action/date and record manual progress without a resume or provider connection; actual file capture still requires explicit eligible selection through its existing workflow.

See [current details](I16-Private-Application-Details.md), [overview/association](I16-Application-Overview-And-Association.md) and [actual material](I40-Submitted-Materials.md). Generic administration, board permissions, provider mail/calendar and release-wide operational qualification retain their named owners.
