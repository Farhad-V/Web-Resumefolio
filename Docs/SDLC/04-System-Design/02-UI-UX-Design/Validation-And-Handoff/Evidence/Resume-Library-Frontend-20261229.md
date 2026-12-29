# Resume library discovery — 2026-12-29

The owner instructed checking and merging the successful private-profile PR,
then independently implementing search, filters and easier selection of saved
resumes. [PR #227](https://github.com/Farhad-V/Web-Resumefolio/pull/227) passed
[CI 52574242805](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52574242805)
and was merged as `04afc2636adf3116d79796d159491f16b64eddb8`.
[Post-merge CI 52584276540](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52584276540)
also completed successfully. This library slice is based on that main revision;
its delivery PR identifies the exact implementation head.

## Delivered behavior

- Search loaded resume names without case/accent sensitivity; whitespace-delimited
  terms may occur in any order. German `ß` also matches `ss`. Search terms are
  literal text, not regular expressions or HTML.
- Combine English/German language with active, retained-in-trash or cleared-after-
  expiry state. Both criteria must match the same language draft, not different
  languages belonging to one resume.
- Keep default server order or choose stable numeric-aware name A–Z / Z–A order.
- Announce the visible/total count, clear the view and return focus to search.
  A no-match result is distinct from a genuinely empty library.
- Give each open link the resume name and explicit language. When a selected
  language is unavailable to edit, show that fact rather than substituting a
  different language. Retained/cleared guidance and existing recovery paths remain.
- Preserve the unsubmitted create-resume form while changing the view. Filter
  controls lock during Inertia operations; acknowledged list updates are evaluated
  against the current filters. The 100-resume creation limit uses total records,
  not the filtered count.

The existing controller returns at most 100 owner-scoped records. Discovery
operates on that received list; it is not a new server-wide search API. Filtering
does not issue network requests, change content, select profile material, publish,
or store query text in the URL or new browser storage. No PHP, schema, permission,
editor, language-creation or trash contract changed. This is an Operate-mode
refinement of the existing floating-glass design with opaque form/list surfaces,
the existing system font and independent language choices.

## Verification

The pre-change real-component browser reproduction failed because the search
control did not exist. Tests then exercised the implemented page and actual
React/Inertia form behavior via Vite; the language-creation acknowledgment uses
a synthetic HTTP response. This is frontend integration evidence, not a live
Laravel/MySQL end-to-end write test.

| Check | Result |
| --- | --- |
| Four `resumeLibrary.test.mjs` unit tests | Passed: literal/accent/token search, same-language state intersection, stable numeric ordering/non-mutation and missing/empty states |
| Core TypeScript and production build | Passed |
| Chromium / Firefox / WebKit | 1280, 390 and 320 widths, light/dark: all 18 combinations passed |
| Search/filter behavior | Exact language href, no other-language fallback, no search requests/URL query, sort/reset, hostile literal input and empty/no-match distinction passed |
| Existing mutation boundary | Expected locale/source-version/CSRF body, pending filter lock and acknowledged list update passed against a synthetic response |
| Form and capacity | Unsubmitted creation title/language preserved; 100 total records still disable creation when only one result is visible |
| Accessibility/render | No tested page errors or page-level horizontal overflow; zero automated A/AA tagged axe violations in the populated view; desktop/mobile light/dark renders inspected |
| Existing resume-trash browser regression | Passed at all three widths, retaining editor conflict, throttling, trash confirmation and recovery behavior |

Unit and focused Chromium regressions are wired into CI. Reproduce locally:

```powershell
node --test Application/Core/resources/js/tests/resumeLibrary.test.mjs
node Application/tools/browser-qa/core-resume-library.test.cjs
# Optional RF_LIBRARY_ENGINE=firefox or webkit with installed Playwright engines.
# Optional RF_LIBRARY_SHOTS=<local directory> captures review images.
```

Automatic checks do not establish full WCAG conformance, manual screen-reader
or native-zoom coverage, previous-major browser support, observed user acceptance
or production deployment. Earlier recovery and operating findings remain open.

## Review images

The following captures contain only synthetic fixture data and show the actual
application components used by the browser regression.

![Resume library desktop](Resume-Library-20261229/desktop.png)

![Resume library mobile dark mode](Resume-Library-20261229/mobile-dark.png)
