# 14. Traceability

[Handoff](13-Handoff-To-Development.md) · [Assets](../15-Appendices.md)

## Mapping location

**[19 — Current MVP review](19-Current-Mvp-Review.md) reconciles the current source mappings; [18 — Source/requirement trace](18-Mvp-Journey-Source-Trace.md) preserves the prior pinned references.** [16](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md) holds journey/state/finding IDs. The [RTM](../../../02-Requirements-Engineering/03-Requirements-Traceability-Matrix/02-Criterion-Coverage.md) owns exact criterion meanings, scope and acceptance evidence. This chapter defines the method, not another register.

![Trace chain](Diagrams/uiux-traceability.svg)

[Source](Diagrams/uiux-traceability.puml) · [PNG](Diagrams/uiux-traceability.png)

## Trace record

| Link | Record |
| --- | --- |
| Requirement → task | Existing criterion, scope, actor/resource and goal |
| Task → design | Journey/screen/state, prototype revision and shared pattern |
| Design → contract | Owner, authority, validation, selected material, version/retry semantics |
| Contract → implementation | Page/component/route, issue and revision |
| Implementation → verification | Case/candidate/environment, expected/observed result, evidence and limits |
| Finding → correction | Impact, owner, changed revision and affected retest |

## Update procedure

1. Retain IDs; duplicate-check independent new work.
2. Identify affected journeys, screens, patterns, contracts and data.
3. Record New/Modified/Removed, date/reason and analysis/architecture/design/implementation/testing impacts in [CR-0160](https://github.com/Farhad-V/Web-Resumefolio/issues/160).
4. Update mappings and invalidated evidence; preserve prior versions.
5. Check both directions: screens without a governing task and criteria without a design/contract/test owner are gaps.

## Evidence status

| State | Treatment |
| --- | --- |
| Design/prototype only | Coverage and simulation limits |
| Planned/not run | Pending; expected behavior is not a result |
| Passed/failed | Exact observed candidate/configuration and follow-up |
| Blocked | Dependency and owner |
| Deferred/conditional | Preserve applicability; do not count as passed |
| Changed | Reassess affected prior evidence |

Current authority, exact history, truthful recovery and complete accessible tasks remain cross-cutting traces. Visible prototype controls do not establish direct-request security or real Git/persistence.