# 3. Users

[Principles](02-Design-Goals-And-Principles.md) · [Navigation](../Journeys-And-Navigation/04-Information-Architecture.md)

These are requirements-derived roles, not interview findings or fictional personas. One person can have several roles; permissions do not merge.

| Role | Main tasks | Information needed | Boundary |
| --- | --- | --- | --- |
| Invited account holder/applicant | Maintain profile, tailor drafts, select files/PDFs, publish/share, track applications and retrieve submitted material | Resource, language/version, selection, availability and actual result | Own permitted records; no automatic propagation or employer submission |
| Share recipient | Read selected content and download eligible material | Available language/content and clear access/download states | Link-scoped; no owner workspace/history or inferred named-employer identity |
| Repository collaborator | Browse files/history, use authorized Git, manage issues/fixed board | Repository/revision, action permission and issue identity/version | Current entitlement/local grants; Git has separate authority |
| Administrator | Invite accounts and perform selected account/status/session duties | Target, permitted action, consequence and result | No unrestricted private-content or repository access |

![User roles and tasks](Diagrams/users-role-tasks.svg)

[Source](Diagrams/users-role-tasks.puml) · [PNG](Diagrams/users-role-tasks.png)

## Usage and validation

- Support desktop/mobile, keyboard and assistive use; record actual configurations during review.
- English UI with independently maintained EN/DE content and explicit date/timezone meaning.
- Invalid input, stale state, interruptions and changed authority need safe recovery.
- Keep source, draft, publication and submitted copy understandable; never silently substitute content.

Use [P01–P09](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md#prototype-review-tasks). Observe context recognition, selections, consequences and safe next steps. Separate usability friction, accessibility barriers and functional/authorization failures. Record assistance and retest using the [session protocol](../Validation-And-Handoff/12-Usability-Testing.md).
