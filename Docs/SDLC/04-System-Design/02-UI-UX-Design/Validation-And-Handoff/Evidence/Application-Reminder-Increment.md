# In-app follow-up reminders

**Decision (31 December 2026):** The owner requested local in-app follow-up reminders and completion state after the manual Application Tracking increment. This is a narrow extension of manual application management, not completion of PBI-018 provider synchronization, disconnect or notification-delivery requirements.

## Behavior and safety

- Applications → Reminders lists dated, owner-scoped, active pending follow-ups, earliest date first; overdue / due today / upcoming are computed at read time with the saved date's timezone. Counts refer to the displayed page. No undated, archived, trashed, rejected, withdrawn, accepted/declined offer or completed reminder is in this view.
- The application details page requires explicit completion confirmation, checks the current version and owner, and records the completion timestamp plus an audit event. It preserves current application status, next action, date, progress history and submitted material. A repeat/stale write receives conflict; uncertain browser outcomes block writes until saved state is checked. An unfinished material capture blocks completion.
- A changed date, timezone or next action reopens a completed reminder; unrelated details edits preserve completion. No background job, email, calendar event, push or external provider is contacted. The existing manual follow-up view remains distinct.

## Migration compatibility and rollback

The additive nullable `applications.follow_up_completed_at` column starts null for existing records, so dated eligible records are pending without a data backfill. Run migrations using the repository's guarded deployment procedure, not against a production system from this work. Old software may be restored with the column left intact; dropping the column loses completion state, so the rollback migration refuses when any completed marker exists. Audited completion events remain in the existing audit log. Reclamation clears the completion timestamp with the rest of private application content.

## Verification

Owner/date-boundary, terminal/archived filtering, no duplicate completion, re-opening on scheduling changes, and unchanged recorded progress are covered in `ApplicationDetailsTest`. The existing browser archive harness exercises actual UI consent, uncertain completion recovery, exact payload and responsive widths with fictional records. Hosted CI must verify database migration and feature tests before integration.
