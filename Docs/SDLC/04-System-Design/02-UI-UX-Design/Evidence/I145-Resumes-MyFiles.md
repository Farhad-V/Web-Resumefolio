# I145 — Resumes and My Files screen hierarchy

## Observable changes

Continues the Core glass direction from PR #151 without changing application APIs.
Resumes has a clear creation action, focusable section destinations, saved-resume
count and distinct English/German draft links. Existing independent-language and
profile-entry selection behavior is retained.

My Files brings saved files ahead of upload/link forms. Section links expose
pending, unavailable and removal sections when those states exist. Full format,
size, PDF and media guidance remains accessible in an expandable disclosure next
to the upload form. Pending/error feedback and removal confirmations are retained.
No pending file is relabeled as usable. PDFs remain download-only.

Scoped CSS supplies section hierarchy, readable saved-item rows, wrapping and focus.
Native anchor navigation focuses the existing section headings. No backend,
authorization, request payload, upload limit or destructive action was changed.

## Verification

- Guarded local build: TypeScript, existing client checks and Vite passed.
- Core: 376 tests / 7,324 assertions passed; Pint 268 files; PHPStan no errors.
- git diff --check passed.
- Source comparison confirmed the request/state-handler prefixes of ResumeIndex
  and MediaLibrary are unchanged. YoutubeLibrary changed only heading focusability.
- Rendered review used compiled application assets with ignored, synthetic routes
  in a disposable loopback preview on port 8191; no real user, database or saved
  application data was used.
- Populated and empty Resumes/My Files states, plus interrupted-upload, unavailable
  validation and removed-file presentation were inspected. Native section links
  moved focus to the expected headings. Tabbing from Create a resume reached its
  input with a visible focus outline. Format guidance expanded to its full content.
- Light/dark and desktop/mobile layouts were inspected (1440 and 390 CSS pixels).
  Long names and section navigation wrapped; no horizontal overflow was observed
  at the checked widths. Appearance controls stayed visible.
- The interrupted-upload check displayed the fixture's intentional 503/unavailable
  message without claiming a successful cleanup or performing a mutation.

## Limits

Synthetic rendering/error checks do not prove real upload, save, removal,
pagination, download or external-provider operations. Their handlers remain
unchanged and existing backend checks are separate evidence. No destructive
action, real upload or provider connection was exercised in the preview.
Whole-interface accessibility, other Core screens and #145 completion remain
pending. Hosted and post-merge CI are pending at submission. No separate advisor
review is claimed. Related to #145; keep it open/In Progress.

## Subsequent CI record

[PR #152](https://github.com/Farhad-V/Web-Resumefolio/pull/152) merged; [post-merge CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/48965566721) passed on `65d0b268bdc01a75ba1f5bbca514cde0cddfeddc`. This resolves the submission-time CI-pending note above; it adds no new browser/task acceptance.
