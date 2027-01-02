# MVP source and requirement trace

TECH-0154 / TECH-0155 · Historical source candidate: `1da62bc5ddc1018c766c8d615d1ac5a157411490`.

For the latest receiving-screen/route/criterion mapping and current dispositions, see [19 — Current MVP review](19-Current-Mvp-Review.md). The pinned prior references below are preserved.
[Inventory](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md) · [Rules](../Design-System/01-Design-System-Specification.md)

## Requirement anchors

These are existing IDs and scope links, not new acceptance results. Exact wording and current evidence remain in the [criterion register](../../../02-Requirements-Engineering/03-Requirements-Traceability-Matrix/02-Criterion-Coverage.md).

| Criterion | Journeys |
| --- | --- |
| ACC-D01-AC01 | J01 |
| PRP-D01-AC01 | J03–J05 |
| PDF-D01-AC01 | J07–J08 |
| APP-D01-AC01 | J11–J12 |
| GIT-D01-AC01 | J16 |
| PKS-D01-AC01 | J17 |
| EIF-D02-AC01 | J02 |
| MVP-AC01 | J02, J11 |
| MVP-AC02 | J06, J09–J10 |
| MVP-AC03 | J15 |
| MVP-AC04 | J16, J18 |
| MVP-AC05 | J07 |
| MVP-AC06 | J08, J12 |
| MVP-AC07 | J06, J18 |
| MVP-AC09 | J01, J13–J14 |
| MVP-AC10 | J17 |

## Design references

| Journey | Main specification |
| --- | --- |
| J01, J13 | [Access flow 5.1](../Journeys-And-Navigation/05-User-Flows.md#51-invited-access-and-return-context) |
| J02 | [Dashboard wireframe 6.1](../Screen-And-Interaction-Design/06-Wireframes-And-Prototypes.md#61-dashboard) |
| J03–J05, J07–J08 | [Tailor/publish flow 5.2](../Journeys-And-Navigation/05-User-Flows.md#52-tailor-save-and-publish), [files/PDF flow 5.4](../Journeys-And-Navigation/05-User-Flows.md#54-add-private-files-and-produce-pdf) |
| J06, J09–J10 | [Sharing flow 5.3](../Journeys-And-Navigation/05-User-Flows.md#53-configure-sharing-and-view-selected-material), [screen specifications](../Screen-And-Interaction-Design/08-Screen-Specifications.md) |
| J11–J12 | [Application flow 5.5](../Journeys-And-Navigation/05-User-Flows.md#55-track-an-application-and-capture-actual-materials) |
| J14 | [Administration screen 8.10](../Screen-And-Interaction-Design/08-Screen-Specifications.md#810-authorized-administration) |
| J15–J18 | [Repository flow 5.6](../Journeys-And-Navigation/05-User-Flows.md#56-repository-browsing-issues-and-kanban) |

## Implementation references

Source links are pinned to the reviewed candidate. Page names in the inventory resolve within these folders; reusable PDF/media controls resolve within Core components.

| Reference | Source |
| --- | --- |
| Core screens (27) | [Page components](https://github.com/Farhad-V/Web-Resumefolio/tree/1da62bc5ddc1018c766c8d615d1ac5a157411490/Application/Core/resources/js/pages) |
| Core controls | [Shared components](https://github.com/Farhad-V/Web-Resumefolio/tree/1da62bc5ddc1018c766c8d615d1ac5a157411490/Application/Core/resources/js/components) |
| Core routes | [Web routes](https://github.com/Farhad-V/Web-Resumefolio/blob/1da62bc5ddc1018c766c8d615d1ac5a157411490/Application/Core/routes/web.php) |
| Forge screens (3) | [Page components](https://github.com/Farhad-V/Web-Resumefolio/tree/1da62bc5ddc1018c766c8d615d1ac5a157411490/Application/ProjectForge/resources/js/pages) |
| Forge browser routes | [Web routes](https://github.com/Farhad-V/Web-Resumefolio/blob/1da62bc5ddc1018c766c8d615d1ac5a157411490/Application/ProjectForge/routes/web.php) |
| Forge APIs | [API routes](https://github.com/Farhad-V/Web-Resumefolio/blob/1da62bc5ddc1018c766c8d615d1ac5a157411490/Application/ProjectForge/routes/api.php) |
| Glass values | [Core stylesheet](https://github.com/Farhad-V/Web-Resumefolio/blob/1da62bc5ddc1018c766c8d615d1ac5a157411490/Application/Core/resources/css/workspace-glass.css) |

## Verification and history

| Record | Purpose |
| --- | --- |
| [Owner review protocol](12-Usability-Testing.md) | Task observation, assistance, findings and retests |
| [Current Forge credential management candidate](Evidence/I146-Git-Credential-Management-20270101.md) | J18/P08 account-level UI and metadata-only interface; separate native/owner acceptance remains open |
| [Core shell evidence](Evidence/I145-Core-Glass-Shell.md) | Scoped prior UI checks |
| [Resumes/files evidence](Evidence/I145-Resumes-MyFiles.md) | Scoped prior library checks |
| [Applications evidence](Evidence/I145-Applications.md) | Scoped prior application-screen checks |
| [Later JWKS evidence](../../../05-Agile-Iterative-Development/Sprints/Sprint-08/Evidence/I39-Jwks-Rotation.md) | Supersedes the earlier candidate's missing-JWKS finding |
| [CR-0160](https://github.com/Farhad-V/Web-Resumefolio/issues/160) | Central change and impact record |
| [Previous detailed documents](https://github.com/Farhad-V/Web-Resumefolio/tree/b868e186c3ec00f1fb413a9b4b3ad53096dd6f8e/Docs/SDLC/04-System-Design/02-UI-UX-Design) | Preserved full inventory, copied route/criterion snapshot and explanatory history |

This revision shortens presentation without changing requirement IDs, scope, owners or approval. #154/#155 remain in Review. Existing scoped evidence is retained; owner prototype review remains #158; the [#159 owner-directed transition](https://github.com/Farhad-V/Web-Resumefolio/issues/159#issuecomment-8033340637) supersedes the earlier implementation pause without claiming blanket UX approval.