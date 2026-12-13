# 4. Information Architecture

[Users](../UX-Foundations/03-Users.md) · [Flows](05-User-Flows.md) · [Inventory](16-Mvp-Journey-Screen-State-Inventory.md)

## Site map

![MVP navigation](Diagrams/information-architecture.svg)

[Source](Diagrams/information-architecture.puml) · [PNG](Diagrams/information-architecture.png)

| Context | Destinations | Rule |
| --- | --- | --- |
| Core | Overview, Private profile, Resumes, My Files, Applications, ProjectForge, Account & security | Section → resource → task; maintain context and safe return |
| Application preparation | Details, associated resume, authored letter, progress and actual-material history | Cover letters belong to application preparation; no separate top-level destination is assumed |
| Forge | Repository list/detail, Files, History, Issues, Board and Git guidance | Separate session/grants; preserve repository, revision/path and issue |
| Recipient | Access entry, selected presentation/language and downloads | No owner editing/navigation/private history |
| Administration | Invitations and permitted account duties | Current authorized duties only |

## Screen hierarchy

Purpose/resource → language/version/state → main task/action → supporting comparison/preview → persistent outcome/recovery.

Keep draft, publication, PDF availability, sharing and historical submission distinct. Actual submitted material must not resolve to today's live content.

## Navigation behavior

- Current section and meaningful resource headings/breadcrumbs.
- Preserve permitted filter/return context; no secrets/private text in URLs.
- Compact narrow navigation without removing essential destinations.
- Direct entry/back/refresh/changed access retain orientation and avoid repeated writes.
- No-match, authorized-empty and unavailable results remain distinct.
- Canonical application routes keep Applications current; resolve resume-scoped capture context in #156.

[Shared rules](../Design-System/01-Design-System-Specification.md) define presentation; [screens](../Screen-And-Interaction-Design/08-Screen-Specifications.md) and owning API contracts define behavior. Hidden controls do not enforce authorization.

<!-- Compatibility targets for existing SDLC links. -->
<a id="2-navigation-and-context"></a>
