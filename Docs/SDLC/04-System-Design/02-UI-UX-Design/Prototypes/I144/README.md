# UI/UX layout alternatives — #144

Open `layout-alternatives.html` in a browser.

| Alternative | Direction |
| --- | --- |
| A | Persistent sidebar |
| B | Compact top navigation |
| C | Task-first workspace |
| D | Floating glass — selected by the owner |

The prototype includes Core/ProjectForge views, light/dark modes and responsive layouts, using fictional content and simulated actions.

Recorded checks: desktop/mobile, both themes, filtering, form focus/return, Pause/Resume and prototype reduced-motion emulation. Reading surfaces use 80% opacity; calculated secondary-text contrast bounds are 5.02:1 light and 6.18:1 dark. Whole-journey and accessibility acceptance remain pending.

From the Core dashboard, open **Private profile** to edit and reorder sample experience (including the unsaved-navigation check), or **My Files** to inspect, select and remove fictional PDFs, photos and video links. For My Files, try **Interrupted → Check recorded outcome → Retry sample**; a second add of the same kind never creates an extra record. Prototype state lives only in the open page and does not change résumé text, upload files or attach documents.

Next: [journey inventory](../../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md), [shared rules](../../Design-System/01-Design-System-Specification.md), [trace and preserved history](../../Validation-And-Handoff/18-Mvp-Journey-Source-Trace.md). Related: #144–#146.

### Combined browser review

Build the gallery without publishing it, then use its **Open interactive layout prototype** link:

```text
python Application/tools/build-design-preview.py --output .local/integrated-design-review
python -m http.server 8760 --bind 127.0.0.1 --directory .local/integrated-design-review
```

Open `http://127.0.0.1:8760/`. The output directory must be empty or absent. Use fictional input only. Sections preserve sample state in the open dashboard; a full reload resets it. Publication and Applications use explicitly chosen saved revisions only, never unsaved edits. A selected ready PDF from My Files becomes eligible for application review but is not attached automatically. A shared source summary is offered for comparison, never written into existing drafts automatically. The downloadable preview PDF is a text rendition of the exact selected EN/DE revision, not a production layout or a real sharing link. Review and consent for the real product remain separate from this simulation.

With Playwright and Poppler (`pdftotext`) available, rerun the cross-screen smoke test while the loopback server is running: `node Application/tools/tests/integrated_preview.test.cjs`. Set `RF_CHROMIUM` only when using a non-default Chromium executable, or `RF_PREVIEW_URL` to change the loopback port.
