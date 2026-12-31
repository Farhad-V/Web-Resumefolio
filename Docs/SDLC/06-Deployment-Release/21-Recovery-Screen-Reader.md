# Resume recovery screen-reader continuation

## Environment and method

The continuation starts from main a08bcc26a372856625838fa70363f8acea72a4a5.
Windows Narrator 10.0.26100.10075 was launched for the check and exited afterwards.
Microsoft Edge 159.0.4402.78 ran in a separate disposable Playwright browser with
the actual ResumeTrash/WorkspaceShell components, a loopback Vite fixture and
synthetic English/German drafts. Requests were controlled fixture responses,
not a production account or a database recovery. No system volume or mute
setting was changed. The temporary browsers and fixture servers were stopped.

The session cannot consume system audio. Narrator's own visible **Speech recap**
was inspected instead; this is observed output of a running screen reader,
not a browser accessibility-tree snapshot presented as speech. It is also not
human listening, blind-user acceptance, NVDA/JAWS/VoiceOver acceptance or a full
assistive-technology matrix. The helper could read Edge's tree but its reported
focused element was stale; focus assertions therefore use browser regression
checks, while the actual spoken strings come from Speech recap. Narrator's
higher-integrity windows expose limited UIA text, so recap was read visually.
No elevation or protection bypass was used. Full recap screenshots were not
committed because they also contained unrelated desktop speech.

## Findings and changes

- Both controls were named only `Recover draft`. The baseline announcement
  contract fails on that ambiguity. Their accessible names now include the
  unchanged visible action followed by the existing draft title and language,
  using aria-labelledby references. The visible label remains part of the name.
- Focused error feedback could begin with an action link and give no draft
  identity. Its name now references the existing title and complete error/
  uncertainty guidance before the action links. Descriptions alone did not
  provide reliable observed reading in this session. Existing focused alerts,
  version/conflict handling and uncertainty locks remain.
- A persistent atomic progress status identifies the draft while a request is
  pending. The workspace previously marked the whole content busy for all
  requests, suppressing descendant live regions during a mutation. It now
  distinguishes GET page navigation from form requests for aria-busy; form busy
  state and existing request/sign-out guards remain. A held-PATCH regression
  asserts that progress has no busy workspace ancestor; a held-GET regression
  proves page navigation still marks content busy and focuses its destination.
- Successful recovery has an explicit message name and atomic status. The
  empty-trash paragraph is ordinary content so it does not introduce a second
  live status competing with the recovery receipt.

## Observed Narrator output

The following are relevant synthetic application fragments transcribed from
Speech recap, not generated speech or a claim that every spoken item occurred
exactly once:

| Check | Observation |
| --- | --- |
| Baseline recovery | `Recover draft, button` without language/title. |
| Tab to the other draft | `Recover draft Private resume · German, button`. Tab reached Reload saved state and then the German recovery control; Enter activated it. |
| Validation | `Private resume · English Recovery confirmation was not accepted.` followed by Reload saved state. |
| Conflict | `Private resume · English This draft changed. Reload the saved state. Reload the current trash list before recovering again. The draft may have changed or become unavailable.` |
| Network uncertainty | `Private resume · German Could not confirm recovery of the German draft. Check saved resumes and draft trash before trying again. The draft may already be recovered. Nothing is retried automatically.` |
| Success | `Private draft recovered., status`. |

Narrator sometimes repeated alert descendants after the focused summary.
The essential title/language/error was available before the next action; no
claim of duplicate-free speech across AT is made. A five-second pending fixture
was exercised, but pending speech timing was not consistently observable amid
desktop/approval focus interruptions. Its live-region and busy-state contract
is verified automatically; uninterrupted human timing acceptance remains open.
HTTP uncertainty shares the same presentation and was verified in regression,
not separately claimed as a native spoken observation.

## Regression evidence and limits

The new `core-resume-recovery-announcements.test.cjs` uses Chromium's computed AX
names/roles, held requests, real Inertia receiving and keyboard activation to
cover validation, conflict, network, HTTP and success. It verifies distinct
English/German names, pending duplicate prevention, progress, focused message
content, independent language controls, saved-link receiving, GET busy state and
the empty state. This is a semantic contract test, not a screen-reader emulator.
CI executes it alongside existing outcome, keyboard, native zoom and actual
server/PDF journeys. Existing test selectors now accept the contextual action
names; the new contract independently asserts the complete exact names.

Local verification includes the 18 three-engine keyboard/reflow cases, six
native Chromium zoom cases, six outcome cases, adjacent trash/editor recovery,
TypeScript and the production build. An initial WebKit execution was interrupted
by a source edit/HMR; it is not counted as success and the final unchanged source
matrix is rerun. Hosted completion belongs to this delivery PR's own CI and
post-merge main CI, not an earlier delivery's result.

Request bodies, persistence, ownership, retention and storage policy are
unchanged. No migration, production deployment, global runtime installation,
browser-extension installation or personal-profile use was performed.

References: [Microsoft Narrator speech recap](https://support.microsoft.com/en-us/accessibility/windows/narrator/chapter-2-narrator-basics),
[Narrator commands](https://support.microsoft.com/en-us/accessibility/windows/narrator/appendix-b-narrator-keyboard-commands-and-touch-gestures),
[WAI accessible names and descriptions](https://www.w3.org/WAI/ARIA/apg/practices/names-and-descriptions/).
