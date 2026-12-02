# Sprint 04 engineering retrospective

Date: 2026-12-02. This records engineering observations, not a human meeting.

The real-client, SQL and kernel experiments found failures that path-list checks
could not reveal. In particular, same-UID peers crossed mount isolation through
procfs; that failure now has a reproducible negative control, an enforced policy
and a passing allowed-operation control. Retained uncertainty is accounted for
without treating accounting reconciliation as Git repair.

The work became repetitive because isolated checkpoints accumulated while parent
cards mixed foundation acceptance, consuming-feature integration and release gates.
The final review now maps each Sprint commitment to its evidence and keeps later
integration/release ownership explicit. G5 cannot demonstrate workflows that have
not yet been implemented, and must be run on the eventual release candidate.

For subsequent Sprints: define the finite acceptance matrix before editing; retain
the first failed result; test the actual trust boundary; group related corrections
into one reviewable PR; update the Sprint record with the merged evidence. Avoid
reopening accepted scoped evidence unless new findings invalidate it. Report
completed outcomes and concrete blockers without assigning the owner a schedule.
