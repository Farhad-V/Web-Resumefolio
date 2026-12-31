# Resume recovery feedback — 2026-12-31

## Scope and behavior

Resume-trash recovery now has a synchronous request guard and feedback owned
by the selected resume/language/revision. Successful recovery focuses the
server's status and offers Open saved resumes. Repeated successful recoveries
with the same status wording still receive focus when the list changes. The
other language remains independently actionable; the empty list remains clear.

Known field-validation errors receive focused feedback and permit deliberate
correction. The server's existing draft-domain error (including version
conflicts) blocks another attempt until a deliberate saved-list reload receives
current state. Network failures, HTTP exceptions and cancelled requests are
treated as uncertain, not as confirmed failures: another PATCH is blocked, and
full-page links let the user check saved resumes and draft trash. Nothing is
retried automatically. Leaving the page receives normal server state; this is
not persistent browser-close recovery or new server idempotency.

The request remains expectedVersion, trashed=false and confirmed=true. No PHP,
route, schema, ownership, retention-window, reference, storage or authorization
policy changes belong to this slice. Recently merged application-dashboard,
reminder and ProjectForge work was preserved by merging current main into #242,
then developing this change on the synchronized branch.

## Regression evidence

Implementation and receiving-assertion source:
`a4568a3f9aaa7ed14a2eca4d121bd2467f611158`.

- The pre-fix controlled browser test fails because an uncertain recovery
  enables another PATCH. The original failure log remains under ignored .local.
- A second baseline returns a newer saved revision with a conflict. The old
  version-based React key remounts the row and loses its error, so the test fails
  waiting for that feedback. The row now keeps its resume/language identity and
  the submitted version until deliberate reload; the test verifies the error,
  original request identity and disabled retry survive the newer received props.
- Eighteen configurations pass across Chromium, Firefox and WebKit,
  1280/390/320 px, light/dark, with the actual workspace shell. Cases cover
  English/German recovery bodies, pending duplicates, network/HTTP uncertainty,
  cancellation by another row's operation, owned focus, unrelated-row isolation,
  validation refusal, conflict, deliberate reload receiving revision 3,
  successful recovery, repeated same-status focus and the empty list.
- Selected axe WCAG-tagged checks report zero violations and no horizontal
  overflow in tested uncertainty states. Desktop/light and narrow/dark renders
  were inspected; adjacent recovery links were spaced after desktop review.
- Existing Chromium trash/editor/conflict/recovery checks pass at three widths,
  and six adjacent trash-move width/theme configurations pass. Core type
  checking and production build pass. An initial type check rejected access to
  the server-only draft error as a submitted form field; the final code checks
  the existing error key without adding a field to the outgoing request.

The real browser/Laravel/MySQL CI journey additionally checks the recovery
status and focused receiving element, follows Open saved resumes, opens the
recovered German draft and retains the existing exact wording/revision,
English-isolation, owner-only authority and PDF checks. Hosted completion and
exact candidate identity belong to the delivery PR's own CI result; implementing
an assertion alone is not a successful actual-server execution claim.

Controlled fixtures inject unknown responses and cancellation. The actual-server
journey does not inject network loss after a committed recovery. Full manual,
screen-reader/native-zoom and final-host acceptance remain separate. No
production deployment is performed.

![Desktop light recovery feedback](Evidence/resume-recovery-desktop-light.png)
![Narrow dark recovery feedback](Evidence/resume-recovery-mobile-dark.png)

## Reproduction and integration

```powershell
node Application/tools/browser-qa/core-resume-recovery-outcome.test.cjs
node Application/tools/browser-qa/core-resume-trash.test.cjs
node Application/tools/browser-qa/core-resume-trash-outcome.test.cjs
```

Set RF_LIBRARY_ENGINE to firefox or webkit to select the other pinned engines.
CI runs the Chromium regression and the actual receiving journey.

PR #242 was synchronized with main `e0d9c8d7ff7a69b9e2509ea3b2651e930887d0d0`
as `de0e3bf093cf3ad4fc208c4ef1c3de7561b73276`.
Its fresh [CI 52967122026](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52967122026)
is a separate integration gate from the recovery UI change.
