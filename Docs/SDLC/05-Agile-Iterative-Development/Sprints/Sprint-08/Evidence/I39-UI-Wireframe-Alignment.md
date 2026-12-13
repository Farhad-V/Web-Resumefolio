# ProjectForge overview — wireframe alignment

## Candidate and controlling UI references

Branch `feat/i39-wireframe-repositories`, based on reviewed PR #126 merge `3a7480b94c958c227cbe2aea341afef68a250219`. The delivery PR records its exact head and CI result. This responds to the owner's request to follow the wireframes immediately. It contributes to #39; the issue and Sprint 08 remain in progress.

The controlling references are [wireframes §6.1 and §6.5](../../../../04-System-Design/02-UI-UX-Design/Screen-And-Interaction-Design/06-Wireframes-And-Prototypes.md), [screen specifications §8.1, §8.8 and §8.9](../../../../04-System-Design/02-UI-UX-Design/Screen-And-Interaction-Design/08-Screen-Specifications.md), and the [design system](../../../../04-System-Design/02-UI-UX-Design/Design-System/03-Usage-Guidance.md). The wireframes define task hierarchy, context, permission cues and states; their diagram colors are not approved product branding. This change retains the implemented semantic palette and both selected product modes.

## UI-to-contract mapping

| Reference / requirement | Implemented surface and limits |
| --- | --- |
| §6.1 ProjectForge connection and permitted navigation; §8.8 receiving context | Shared ProjectForge header, safe Core return, breadcrumb/current-location cue, current access explanation and independent sign-out. Protected `/workspace` retains fresh Core admission. |
| §8.8 permitted repositories and filtering | Actual MySQL-backed repository overview, active repositories with the current actor's explicit reader/writer/owner grant only. Literal name filtering, 25-row browser pages, result count and previous/next navigation. Current grants are reevaluated on each request. No storage paths or unrelated repositories are serialized. |
| §6.1/§8.8 distinct alternative states | Separate no-permitted-results, no-filter-matches and out-of-range-page guidance. Browser 401/403/503 screens explain safe recovery; missing authority or read failures are not fabricated empty results. JSON callers retain the sanitized error envelope. |
| Design system / responsive behavior | Semantic headings and landmarks, labelled search, native GET/Enter submission, skip link, focus indicators, wrapping long names and stacked narrow layout. Both light and dark modes inherit existing preference behavior. |
| §6.5 / §8.8 selected repository, revision, Files and History | **Pending feature implementation.** This overview lists permitted repository names and roles; names are not fake links to unimplemented content. No resolved revision or file/history view is claimed. |
| §6.5 / §8.9 Issues and Board | **Pending feature implementation.** No decorative tabs, fake issue data, drag/drop or completed-board claim. These screens must use the existing wireframe when delivered. |

Core dashboard, draft editor, recipient and application wireframes are unchanged and are not newly audited or accepted by this ProjectForge change. This record makes the current alignment and remaining UI work explicit instead of asserting project-wide visual completion.

## Verification

- New overview/filter/state tests first failed at the missing repository props and browser recovery screen. The test HTTP cookie binding was corrected when switching existing JSON-denial assertions to `getJson`; that fixture correction is not a product defect claim.
- Focused `WorkspaceIdentityTest`: **8 tests / 144 assertions**, exit 0. Real Laravel/MySQL/receiving-session state, with controlled remote HTTP responses. Cases include other-account data, missing/invalid grant, archived repository, grant removal, 28-item pagination, literal `%_` filter, no matches and browser 401/403/503. Existing session expiry, issuer, actor inactivity and fresh Core denial tests remain green.
- `docker exec rf-local-f8256550-forge-1 app-entrypoint check`: **58 tests / 454 assertions**, Pint **73 files**, PHPStan **no errors**, exit 0. Guarded Docker build passed TypeScript and Vite compilation.
- Chrome visual/interactions: actual built React screens rendered with **synthetic props in a disposable localhost-only preview**, distinct from the real permission integration above. Desktop and approximately 390px mobile, light/dark, long-name wrapping, labelled filter via Enter, no-match/clear-filter, empty and 401/403/503 recovery states were checked. Skip-to-content moved focus to main. No horizontal overflow observed; search control exceeded 44px height. Viewport and original dark preference restored. This preview is not OAuth or backend authorization evidence.
- Measured semantic token contrast from rendered themes: light primary **14.72:1**, secondary **6.02:1**, action **15.55:1**; dark **16.31:1**, **10.37:1**, **12.79:1** respectively. Mechanical UI detector returned no findings.
- One correction distinguishes an out-of-range filtered page from zero matching repositories. The final rebuilt UI showed the correct guidance; **First page** retained the filter and returned its matching repository in Chrome.

Root review covers visible resource scope, current grants, literal filtering, response field selection, independent session behavior, browser versus JSON errors and honest unavailable states. Advisor preflight/completion checks returned `parent_runtime_unavailable`; no independent consultation is claimed. Hosted CI must pass on the PR head before this candidate is reported ready. This is browser UI delivery, not completion of #39's signed scoped JSON API, production setup, file/history contracts or final criterion acceptance.
