# ProjectForge workspace preview

This interactive design preview uses fictional, in-memory data. Open it through
the integrated design preview to exercise Core-to-Forge navigation and themes.
It does not connect to Git, persist issues, or establish production authorization.

The approved direct demo remains the default. To review independent admission,
expand **Review admission states** in the Core dashboard ProjectForge section
or open `#J15` in the integrated preview. This separate path starts at the
fictional admission gate and resets on re-entry.

## Available interactions

- Discover granted repositories and distinguish ready, empty and pending states.
- Browse files at an exact revision, search file paths and inspect history.
- Navigate between repository files, issues and Git access review.
- Create and edit issues, with field validation and confirmation before discarding
  unsaved changes when leaving an issue or repository view.
- Switch between an issue list and fixed Kanban columns while preserving issue
  identity, saved metadata and the active editor.

The application has additional verified repository navigation and issue-filter
work. Its source is under `Application/ProjectForge`; application behavior is
verified separately from this synthetic prototype.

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

The earlier local continuation at commit `8040765` passed 15 model tests, 5
builder tests and the integrated browser suite. The current tree incorporates
the newer prototype from `33da319`; those earlier counts are historical, not a
verification claim for this combined candidate. Candidate-specific results are
recorded with the application continuation evidence. UX/release acceptance
remains separate.

Current connected admission and acceptance evidence: [I157 connected admission](../../Validation-And-Handoff/Evidence/I157-Connected-Admission-20270102.md).
