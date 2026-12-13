# I145 — Applications screen hierarchy

## Scope

Continues the selected Core floating-glass direction across the Applications
list, details, manual progress/history and associated-resume screens.
The list exposes a primary Add an opportunity action and focusable section links.
Its empty state correctly permits creation with or without a resume.
Progress adds a focusable history destination. Shared scoped styles strengthen
headings, form measure, wrapping, saved rows and material-completeness guidance.

Request initialization and state/helper prefixes were compared with main and
are unchanged in all four components. Existing request URLs, payloads, version
checks, confirmation requirements and archived guards remain unchanged.
Progress recording and actual-material capture remain explicitly independent;
no saving or status change is presented as delivery or employer receipt.

## Verification

- Frontend type/client/build checks passed.
- Core: 376 tests / 7,324 assertions; Pint 268 files; PHPStan clean.
- git diff --check passed.
- Compiled synthetic preview on loopback port 8192; no real user, DB or saves.
- Desktop 1440px dark list/history and mobile 390px light details/resume/progress
  and dark empty-list layouts were inspected. Both theme controls remained visible.
- Long opportunity and resume names wrapped. Checked list/details layouts had
  no horizontal overflow. Native forms and date controls fit the mobile surface.
- Add an opportunity and View progress history moved focus to their headings;
  Tab from the creation heading reached its input with a visible focus outline.
- Empty application, history and resume-choice states were checked.
- Archived details, progress and resume forms showed their read-only notices and
  disabled controls. Selecting a resume enabled its save control without saving.
- Choosing Offer exposed its outcome field. Unconfirmed progress remained disabled.

## Limits

Synthetic preview checks do not prove real writes, pagination, material capture
or employer contact. No save or progress event was submitted in the browser.
Existing backend tests provide separate evidence. Whole-interface accessibility,
other Core screens and full #145 acceptance remain pending. Hosted and post-merge
CI remain pending at submission. Keep #145 open/In Progress.

## Subsequent CI record

[PR #153](https://github.com/Farhad-V/Web-Resumefolio/pull/153) merged; [post-merge CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/48969233196) passed on `1da62bc5ddc1018c766c8d615d1ac5a157411490`. This resolves the submission-time CI-pending note above; it adds no new browser/task acceptance.
