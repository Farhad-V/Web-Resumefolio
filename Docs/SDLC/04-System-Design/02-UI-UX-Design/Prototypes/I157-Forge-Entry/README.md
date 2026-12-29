# ProjectForge workspace preview

This interactive design preview uses fictional, in-memory data. Open it through
the integrated design preview to exercise Core-to-Forge navigation and themes.
It does not connect to Git, persist issues, or establish production authorization.

## Available interactions

- Discover granted repositories and distinguish ready, empty and pending states.
- Browse files at an exact revision, search file paths and inspect history.
- Switch Markdown files between source and a plain-text rendered view. Rendering
  supports headings and paragraphs; HTML, links and embedded media are not executed.
- Navigate between repository files, issues and Git access review.
- Create and edit issues, with field validation and confirmation before discarding
  unsaved changes when leaving an issue or repository view.
- Switch between an issue list and fixed Kanban columns while preserving issue
  identity, saved metadata and the active editor.
- Apply shared search, status, priority and assignee filters to both issue views.

## Verification

Run the model tests from the repository root:

```powershell
node --test Docs/SDLC/04-System-Design/02-UI-UX-Design/Prototypes/I157-Forge-Entry/forge.test.cjs
python -m unittest discover -s Application/tools/tests -p test_design_preview.py
```

Build into a new, empty output directory with
`python Application/tools/build-design-preview.py --output <directory>` and serve
that directory locally. With Playwright and its Chromium browser available, run:

```powershell
$env:RF_PREVIEW_URL = 'http://127.0.0.1:8760'
node Application/tools/tests/integrated_preview.test.cjs
```

`RF_CHROMIUM` can select an existing Chromium executable. The integration suite
checks keyboard interactions, dirty-edit protection, revision context, issue
synchronization, filters, theme colors and horizontal overflow at 1280×800,
390×844 and 320×568. It also checks the connected Core preview journeys and
rejects browser errors and external requests.

On 2026-12-29, all 15 model tests, all 5 preview-builder tests and the complete
integration suite at all three viewport sizes passed against the local working
tree. This verifies the design preview; application implementation and UX/release
acceptance remain separate.
