# I157 connected ProjectForge design evidence — 2027-01-02

Scope: fictional, in-memory design preview only. This revision completes the connected J15 admission route without changing the owner-approved direct repository demo. It does not activate native storage, authorize Git, change the application or approve MVP phase exit.

## Review entry

On the integrated design-preview dashboard, open the ProjectForge section and expand **Review admission states**. Open the separate review from there, or use `#J15`. The existing **Open ProjectForge** control and `#J16`–`#J18` still open the direct repository demo. Both previews inherit the host theme. Returning to Core and reopening admission starts a fresh gate instead of revealing an already admitted repository; the direct demo remains independent.

## Acceptance coverage

| #157 criterion | Current review evidence |
| --- | --- |
| Independent entry/return, discovery, creation, pending/ready, detail/files/history, issue and fixed board | Connected gate exercised for denied, unavailable, no grants and allowed; search and exact granted list; request ID reused after a lost response and explicit status check; inspect pending and ready empty repository; direct demo regressions navigate files, commits, create/edit and move one issue. |
| Useful repository detail and understandable context | Exact path/revision breadcrumb; browse prior revision with absent file safely hidden; return to prior repository list and focus; select history again and recover current file. |
| Separate Git authority and outcomes | Read-only role denies push even with sample write credential; revoked and wrong-repository sample credentials denied; unknown host outcome stays unknown; simulated read accepted and clearly ends without a transfer. Pending creation disables Git fields. Withdrawal clears visible repository and transfer context. |
| Alternate states | Empty repository, no search results, no grants, unavailable admission/host, invalid repository name and issue fields, lost-before request outcome, status-only resolution, same-ID retry, stale issue save and board move blocked until reload. |
| Keyboard/non-drag, responsive, wrapping and theme | Controls operated with focused Enter; desktop drag plus keyboard move; stale and dirty edits do not move cards; Long unbroken fictional identifier in issue body remains within viewport; single-scroll embedded frame; light 1280×800 and 320×568, dark 390×844; no browser errors/external requests. |
| Explicit simulation and no runtime changes | Static source only, synthetic identifiers and data; Git result explicitly says no transfer attempted. Native app/release evidence and owner UX exit remain with their separate issues. |

## Reproduction and observed local results

- Build into a fresh output directory with `python3 Application/tools/build-design-preview.py --output <directory>`.
- `python3 -m unittest discover -s Application/tools/tests -p test_design_preview.py`: 6 checks passed.
- `node --test Docs/SDLC/04-System-Design/02-UI-UX-Design/Prototypes/I157-Forge-Entry/forge.test.cjs`: 19 checks passed.
- Serve built output on loopback; with Playwright and working Chromium, run `RF_PREVIEW_URL=http://127.0.0.1:18765 node Application/tools/tests/integrated_preview.test.cjs`: all three viewport runs passed, including J15 admission, Git eligibility, uncertain creation, stale save/move, long content and previous connected Core/Forge regressions. Local Chromium 158, separate isolated environment. No backend server was used.

The associated pull request records exact-head CI and merge verification. These are engineering checks of the preview, not owner approval, GH Pages visual acceptance of the entire design system, native host proof, or a release authorization. #154/#155 owner review and #158/#159 remain separate gates.
