# 5. User Flows

[Navigation](04-Information-Architecture.md) · [Wireframes](../Screen-And-Interaction-Design/06-Wireframes-And-Prototypes.md) · [Journey inventory](16-Mvp-Journey-Screen-State-Inventory.md)

## 5.1 Invited Access and Return Context

Invitation/sign-in → validate account/session/factor → permitted workspace. Invalid/expired context offers the allowed recovery route. Recheck resource authority on return; do not promise unsaved-private-content recovery beyond policy.

## 5.2 Tailor, Save and Publish

Open draft/language → edit or compare selected profile changes → save/apply → preview → separately confirm publication. Independent wording and existing publication stay unchanged unless the corresponding explicit operation succeeds.

![Tailor/save/publish](Diagrams/user-flow-publication.svg)

[Source](Diagrams/user-flow-publication.puml) · [PNG](Diagrams/user-flow-publication.png)

## 5.3 Configure Sharing and View Selected Material

Owner selects publication/content/download policy and manages link/password → recipient establishes link-scoped access → views/downloads eligible material. Recheck direct delivery. No owner workspace, unrelated fallback or promise to recall downloaded bytes.

![Recipient flow](Diagrams/user-flow-sharing.svg)

[Source](Diagrams/user-flow-sharing.puml) · [PNG](Diagrams/user-flow-sharing.png)

## 5.4 Add Private Files and Produce PDF

Choose file/link → validate admission/type/size/quota → observe usable/failed/pending result → explicitly associate with draft → generate/select exact language PDF. Upload, usable bytes, association and publication are distinct. Failed replacement identifies the remaining usable/protected state.

## 5.5 Track an Application and Capture Actual Materials

Create/find application → update tracking/next action/follow-up → choose exact material actually sent → review/confirm capture → retrieve immutable event. Progress is independent of capture; neither sends material. Later edits/withdrawal do not rewrite history.

![Actual-material capture](Diagrams/user-flow-submission.svg)

[Source](Diagrams/user-flow-submission.puml) · [PNG](Diagrams/user-flow-submission.png)

## 5.6 Repository Browsing, Issues and Kanban

Enter Forge with current entitlement/grants → select repository/revision → browse files/history or manage issue/board. Preserve issue/version and provide non-drag movement. Native Git uses separate credentials/transport; browser/API success does not prove a transfer.

![Issue/board flow](Diagrams/user-flow-repository.svg)

[Source](Diagrams/user-flow-repository.puml) · [PNG](Diagrams/user-flow-repository.png)

## Alternative and recovery paths

Use [states A–J](16-Mvp-Journey-Screen-State-Inventory.md#shared-states) and [feedback rules](../Screen-And-Interaction-Design/09-Interaction-And-Feedback.md). Invalid input permits correction; conflict requires current-state review; denied/expired access returns safely; pending/unknown effects resolve the recorded operation before unsafe repetition. Refresh/back must not repeat a mutation.

Review P01–P09 with keyboard, focus, long EN/DE content and narrow/enlarged layouts. [Usability testing](../Validation-And-Handoff/12-Usability-Testing.md) records observations; diagrams describe intended behavior only.

<!-- Compatibility targets for existing SDLC links. -->
<a id="3-consequential-journey-design"></a>
