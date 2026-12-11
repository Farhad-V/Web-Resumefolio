# I39 — Criterion-level acceptance review

## Basis and disposition

Application candidate: 7817eaacd2bf7bdca501bb5f62acac562d214270 (PR #138).
Criterion wording: current Criterion Coverage register.
T03/T07 and gates: frozen baseline 1f2acaa351ac306cb57cbe4fe9742e8bd90720d9.
This inventory contributes scoped evidence; it does not accept entire
cross-product criteria or deployment.

- T02: reviewed API implementation and connected evidence through PRs #128-138
  are ready for scoped acceptance review.
- T01: receiving identity works in the demonstrated configuration; selected
  signing-key discovery and rotation are not implemented.
- T03: real allowed/denied adapter and isolation evidence exists; complete
  key-lifecycle verification on the final configuration before full acceptance.
- Keep #39 open/In Progress and its whole-task/common boxes unchecked.

## Criterion mapping

AC ranges below enumerate the indicated criterion rows within each domain.
“Demonstrated slice” does not accept every clause of a cross-product criterion.

| Criteria | #39 evidence | Disposition/remaining ownership |
| --- | --- | --- |
| MVP-AC03; ACC-D01-AC01–03 | Real two-user OAuth/PKCE, issuer/UUID binding, wrong/absent scope and caller-selected identity denial; I39-T01a and identity journey. | Demonstrated receiving/admission slice; selected key lifecycle remains open. |
| ACC-D02-AC01–02 | WorkspaceIdentityTest, PR #126 and real workspace journey verify independent receiving context and destination authority. | Server/session slice demonstrated; no blanket interactive-browser acceptance. |
| ACC-D03-AC01–03; ACC-D05-AC03; EIF-D03-AC01/03 | Real reader/writer, hidden/cross-user repository, revoked-grant and replay denial; issue phases 198/21/21 checks. | Demonstrated Forge resource-authorization slice. |
| ACC-D04-AC01–03; ACC-D05-AC01–02 | Forge private-content/purpose separation contributes. Full private resume/application/sharing and board-invitation clauses are not these API tests. | Partial #39 contribution; retain the owning Core/board evidence. |
| ACC-D06-AC01–03; ACC-D07-AC01–03; ACC-D08-AC01–03; EIF-D03-AC02 | These clauses govern employer links, protected Core files/PDFs and sharing passwords. | Cross-product/dependency clauses; no new Forge sharing feature or acceptance inferred. |
| ACC-D09-AC01–03; ACC-D10-AC01–02 | Local grants/actors constrain API operations; immutable/actor fields cannot elevate authority. | API boundary demonstrated. General administration/role-management remains with #10 and owning scope. |
| ACC-D11-AC01–02 | Unavailable authority fails closed; safe errors/evidence omit credentials/private bodies. | Identity failure slice demonstrated; delivery-based verification remains a dependency. |
| ACC-D12-AC01–03 | Logout/generation/entitlement/account/grant denial phases and independent Forge sessions. | Tested admission-time revocation demonstrated; no already-admitted mutation recall. Reverify affected key boundaries. |
| EIF-D01-AC01–03 | Versioned routes, concrete schemas, errors and scope separation; API sections 5.9–5.11; PRs #128-137. | API contracts demonstrated; publish the exact key/configuration refinement before final T01/T03 acceptance. |
| EIF-D02-AC01–03 | Receiving-workspace/UI evidence retained; API errors do not prove keyboard/focus/contrast across the client matrix. | No blanket UX acceptance. I20-T03 owns native file/history views; issue/board UI retains its backlog owner. |
| EIF-D04-AC01–03 | Complete 8 MiB responses, 1 MiB previews, metadata-only listings and non-dereference rules have reader/API checks. | JSON/read slice demonstrated; Core PDFs/media and native transfer capacity remain with owning items. |
| EIF-D06-AC01–03 | Reuse #38/Sprint 04 real Git and isolation evidence. | #20 owns native provisioning/transfers/views and affected deployment acceptance; no enablement inferred here. |
| EIF-D08-AC01–03 | Safe unavailable/rejection outcomes, no automatic consumer retry, atomic outcomes/replay, retained uncertainty, rollback and two-process races. T07 is now 2s connect/10s response. | API/persistence slice demonstrated; no unrun lost-network-response, send or deployment acceptance inferred. |
| EIF-D09-AC01 | Endpoint pins, separate stores/keys, status-only credentials and opt-in gates are present. Verification uses one configured PEM. | OPEN: selected T03 pinned JWKS and kid rotation; final intended identity configuration evidence. |
| EIF-D10-AC01–03 | UTF-8/preview preservation and real issue date/timezone clearing contribute. Full agreed bilingual professional content and submitted-material clauses are broader Core requirements. | Scoped contribution only; no automatic translation/provider synchronization added. |

## Exact key-lifecycle gap

Frozen T03 selects pinned JWKS discovery, a kid identifier and rotation overlap no
longer than outstanding actor-token lifetime. Current Core issuers sign with
identity.private_key and no kid; Forge CoreIdentity decodes against one configured
identity.public_key. No JWKS receiver, pinned JWKS resolver or tested overlapping
key retirement exists in this application candidate.

The locked Firebase verifier and compatibility refinement are already recorded
by I38-T01a/T01b. This review does not silently switch libraries or reinterpret
library compatibility as withdrawal of the key-lifecycle requirement.
Next: implement the selected key lifecycle and verify valid, wrong/unknown-kid,
signature, expiry, overlap/retirement and unavailable-key behavior.

## Gate boundaries

Frozen implementation-sequence.md defines G2 as the identity/Git trust boundary
and G3 as broader Core acceptance/security. Sprint 04 S04-Final-Acceptance.md
records tested host/component isolation and quota/ref evidence; retain it without
claiming wholly absent G2 evidence or unrun combined-host proof.
Internal HTTP fixtures and the synthetic TLS/native seam do not establish
production identity ingress or target-specific native enablement. Attribute
remaining observations to their owning item/configuration before closure.

## CI and review evidence

Run 48647030371 on 7817eaacd2bf7bdca501bb5f62acac562d214270: status=in_progress; conclusion=. https://github.com/Farhad-V/Web-Resumefolio/actions/runs/48647030371

Prior local implementation evidence: Core 370 tests / 7,301 assertions; Forge
97 / 786; both formatting/static checks passed. Latest connected issue run:
198/21/21 checks; content 63; consumer 23; scoped cleanup passed. Exact candidates,
failures and limitations remain in individual I39 evidence and PRs #126-138.
No independent review is claimed; unchanged suites are not rerun for this document.