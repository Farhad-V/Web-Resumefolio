# UI/UX layout alternatives — #144

Open `layout-alternatives.html` in a browser.

| Alternative | Direction |
| --- | --- |
| A | Persistent sidebar |
| B | Compact top navigation |
| C | Task-first workspace |
| D | Floating glass — selected by the owner |

The prototype includes Core/ProjectForge views, light/dark modes and responsive layouts, using fictional content and simulated actions.

Use the connected dashboard for feature review; **Forge layout comparison** retains the earlier visual comparison separately. Every J01–J18 review sheet now has a direct connected-journey link. [Coverage, developer checks and owner review](../../Validation-And-Handoff/Evidence/Connected-Prototype-Review.md) distinguish the implemented simulation from production behavior and owner acceptance.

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

### Dashboard next actions — J02

The dashboard reads the same in-memory application and saved-draft state as the connected previews. **Review application** opens that exact record; **Create application** focuses the new-role form. Saved follow-up actions, dates and their selected time zones return to the dashboard. Archived examples are excluded, and **Follow-up planned** has a separate empty state.

**Open English draft** and **Open German draft** select that language without discarding its current edits. The dashboard lists saved revisions only; typing without saving cannot advance the displayed revision. Publication and recipient-access status remain separate from private drafts. Summary loading has an explicit retry path if a sample screen cannot initialize.

These are synthetic prototype observations, not owner acceptance or backend integration. Changes still reset on a full reload.

Local Chrome checks on 2026-12-18 covered desktop light mode, 390px dark mode and 320px light mode; keyboard application/language handoffs, follow-up updates, unsaved versus saved revisions, empty follow-up, and separate publication/access summaries. An intentionally unavailable sample script exercised the retry state; restoring it and retrying loaded the summary and returned keyboard focus to its action. Mobile widths were emulated. No browser errors were observed in the checked paths; whole-journey owner/accessibility acceptance remains open.

### Second-factor help — J01 / J13

Under **Account & security**, open **Can’t use your authenticator?** and try the paths with and without a saved recovery code. The latter shows a separate escalation note for a sole administrator; it does not grant access or open a support request. **Password reset** is a distinct sample route and leaves the second factor unchanged. The integrated browser test exercises both choices and keyboard focus return. This is prototype evidence for #156 only: actual identity verification, recovery-code handling and the operational recovery process remain outside this preview and are not accepted by it (#176).
