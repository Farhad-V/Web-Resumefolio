# CR-RESUME-001 — Resume templates and section evidence

| Record | Decision / impact |
| --- | --- |
| Change type / date | Modified · 2026-12-14 |
| Authority / reason | Farhad explicitly authorised continuing from the existing demo without waiting for his wireframes, and implementing the agreed resume capabilities. |
| Description | Three templates: formal, two-column and portfolio. Independently ordered sections with headings/types and explicitly selected image/audio/video/PDF or YouTube evidence. Recruiter access still requires the sharing password. |
| Related requirements | Existing PRP-D02/D03/D05/D06/D07/D08 and PDF/ACC protected-sharing criteria retain their IDs and history. This refines their presentation/evidence behaviour; it does not duplicate them as new requirements. |
| Related backlog | FEAT-RESUME-001: implementation slice under existing PBI-012/013/014/015/033. No existing issue is closed by this change. |
| System analysis | Distinguish private draft, exact retained publication, recipient access and historical submitted materials. |
| Architecture | Core/Forge remain independent; existing server-side owner checks and password-scoped file delivery remain authoritative. |
| System design | Reuse the current application shell. Shared resume-document renderer, responsive template selection, optional section metadata, print-safe PDF layouts. |
| Implementation | Store optional presentation metadata in existing draft JSON; preserve it on source apply and old-client saves, capture it in publication/PDF inputs. No database migration or new dependency. |
| Testing | Template persistence, stale-save denial, invalid associations, frozen publication layout, explicit evidence PDF delivery and revoked access; real PDF rendering and fingerprint stability/change detection. |
| Scope | The complete-prototype-first pause is replaced by page-by-page implementation. Owner acceptance remains pending; no deployment/publication authority is inferred. |
| Cost / schedule | Reuse existing storage, sharing and renderer infrastructure; no purchase, deadline or numeric effort estimate is introduced. |
| Dependencies | Existing private-media selection, publication snapshots, guarded PDF worker and authenticated owner/recipient sessions. |
| Testing effort / risk | Preserve old PDF policies when evidence was not explicitly attached. Verify rendered layouts and all protected paths; PDF output is a print adaptation, not embedded audio/video playback. |

## Acceptance and evidence

| Check | Observed result |
| --- | --- |
| Existing/new Core suite | 379 tests, 7,388 assertions passed locally. |
| PHP style / analysis | Pint: 271 files passed; PHPStan: no errors. |
| Frontend | Docker build passed TypeScript, existing sharing-link tests and Vite production build. |
| Browser | Synthetic local account: selected/saved two-column and portfolio layouts; reload preserved two-column choice. All three templates checked at requested mobile/tablet/desktop widths of 320/768/1440 pixels; no horizontal overflow. Earlier five-width checks also passed. |
| PDF | All three templates rendered real draft and publication PDFs in tests; escaped heading, changed template/heading fingerprints and JSON property-order stability checked. |
| Recipient boundary | Explicit section PDF delivered only under enabled file scope and current viewer proof; revocation denied later delivery. Existing no-proof, wrong-scope and PDF-choice regression tests passed. |

Owner visual acceptance, publication to the online demo and hosted CI for this change are not claimed. A synthetic account/resume was added only to the guarded local development database for browser review; the test database remains separate.

## Compatibility and history

- Previous requirements, publication snapshots and submitted records are retained.
- Legacy drafts default to the formal web presentation. Legacy PDF inputs retain their original rendering path and fingerprints.
- New publication snapshots freeze the chosen template and section associations. Later draft edits do not rewrite them.
- PDF evidence attached explicitly to a section is separate from generated/uploaded resume-PDF mode. The owner must still include files when creating the protected share.
- YouTube remains an external service: app-controlled routes require the viewing grant, but an already obtained public external URL cannot be made private or recalled by this application.
- Implementation and tests: `ResumePresentation`, `ResumeDocument`, `ResumePresentationTest`, `ResumeTemplatePdfTest`, `SharedPublicationFilesTest` in Core.
- Owner readability follow-up, same date: opaque numbered editor groups, individually titled content cards, distinct media/preview/PDF/publication panels and jump links; existing shell direction retained. This changes presentation only.
- Follow-up verification: frontend build/type checks passed; section cards inspected in light and dark appearances and on mobile. Requested widths 320/390/768/1440 showed no horizontal overflow. Original dark appearance and normal viewport were restored after review.
- Owner colour/type refinement: distinct stage colours, evidence-kind badges, larger headings and a local Segoe UI Variable / Segoe UI / Tahoma fallback stack. No external font request or new dependency. Owner also authorised committing and pushing this feature; online demo deployment is separate.
- Colour verification: stage-heading contrast against each opaque stage background measured 5.94–6.31:1 in light mode and 8.09–8.86:1 in dark mode. This is a scoped heading check, not full accessibility certification. Build/type checks and four responsive widths passed again after styling.
