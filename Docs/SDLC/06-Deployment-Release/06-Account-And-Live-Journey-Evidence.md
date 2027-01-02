# Account security and real Core journeys — 2026-12-29

## Requested continuation and disposition

The owner asked to advance the remaining work within the available context.
Automation advances the following criteria; it does not replace physical-device,
assistive-user, legal/owner or production operating evidence.

| Work item | Current disposition |
| --- | --- |
| #229 CI / integration | [PR #229](https://github.com/Farhad-V/Web-Resumefolio/pull/229) passed [CI 52593367991](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52593367991) and merged as `356d5db1ca762abc3824ef1f3c738f06cb383309`. [Post-merge CI 52595865095](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52595865095) also completed successfully. |
| Real profile-to-resume journey | Passed with actual production-built React/Inertia pages, Laravel HTTP handlers and isolated MySQL. No intercepted/mocked browser responses. Details below. |
| Account/security frontend | Implemented and locally verified: explicit session/recovery-code/disable confirmations, pending locks, useful focus, clear session identity/time and workspace styling. Delivery PR/CI identifies integration status. |
| Publication/sharing/PDF review | Real retained publication, share/viewer revocation, exact private/publication PDF generation/download and denial cases passed. This is not complete visual/manual acceptance of every publication/error/expiry variant. |
| Manual accessibility | Still open: real screen reader, native zoom, physical mobile and previous-major matrix; automated browser/axe evidence is partial. |
| Copied-file recovery | [Local source-proof recovery now passes](07-Verified-Copy-Recovery.md): 100 exact served files, preserved quota/references and cross-owner denials. Original failure retained; old snapshots without proofs and production recovery remain outside this result. |
| Production workload/deployment rehearsal | Still open on the selected final host/configuration. Local isolated success is not production capacity or a rollout. |
| Final operating/privacy/license acceptance | Still open. Dependency-license metadata inventory prepared; it is not legal approval, complete third-party notices, OS/assets coverage or observed user acceptance. No stable release/deployment claimed. |

## Candidate and environment

Application images were built from `993568ad6e6bfe5512f503dec6aea43cc5569f71`,
based on merged main above. Later changes refine verification tooling/evidence.
Exact image IDs are in the committed redacted result files. Two fresh synthetic
ordinary accounts were created with the guarded factory fixture; professional
content and operations then used real browser/HTTP requests and domain handlers.

Every quality run had a distinct project, keys, Core/Forge test databases,
private volumes and random loopback HTTP ports. Mail was array-only and external
identity/native Git/provisioning were disabled. Normal local services, prior
load/recovery evidence and retained user work were not changed. All owned live
test stacks were stopped without deleting their volumes or private evidence.

## Real journey results

The [journey result](Evidence/live-journey-20261229.json) records successful:

- Browser login, two-entry private-profile save and explicit profile selection
  when creating an English resume.
- Independently tailored wording, a separately saved German draft, and an exact
  retained English publication with password-protected sharing.
- A newer profile with one protected entry, one replacement and one addition.
- A real concurrent draft write causing source apply to fail version checks;
  deliberate reload then selected apply to saved English draft revision 4.
- Preserved independent wording, unchanged German revision 2 and its content,
  unchanged retained publication and unchanged authorized recipient view.
- Two cross-owner denial checks, recipient denial after share disable, and
  explicit real revocation of the other owner session after password confirmation.

The [PDF result](Evidence/live-pdf-20261229.json) records real bounded Dompdf
rendering and storage admission for the English revision 4 draft and a newly
reviewed publication with generated PDF enabled. Both downloaded byte streams
passed `qpdf --check` and extracted-text assertions for the intended English
content, excluding German content. Wrong-owner/wrong-language private downloads,
anonymous recipient download and recipient access after share disable were
denied. Reusing the draft-generation operation ID returned the same artifact.

The new integrated helper repeated both real suites successfully. A rapid PDF
request received 429; the verifier honored the server's 57-second Retry-After
with the same operation identity. Rate limits were not cleared or weakened.
Two earlier harness corrections resolved relative share URLs and waited for
pending/error reload completion; failed attempts were retained separately and
were not counted as passes or repaired by deleting/resetting user data.

## Account and second-factor frontend

Sensitive actions require a separate visible review and acknowledgment before
the existing API request. Cancellation makes no request and restores focus.
Pending operations lock controls/navigation; responses preserve the existing
password-confirmation and mandatory-administrator boundaries. Current/other/all
session consequences are explicit, with session ordinal and captured last-active
context where relevant. No API payload field or server authority changed.

Recovery-code responses are validated and held in component memory. Successful
display focuses its heading; no code is added to new browser storage or Inertia
props. QR/setup-key behavior remains backend-provided. This continuation did not
enroll a real authenticator or independently certify the cryptographic protocol.

Core TypeScript and production build passed. The focused real-component Vite
regression passed all 18 Chromium/Firefox/WebKit × 1280/390/320 × light/dark
combinations, including cancellation/focus, delayed revocation, 423 password
gate, deliberate recovery-code reissue, disable confirmation and mandatory-policy
UI. Those endpoint responses are synthetic; the separate live journey proves
the actual session-revocation integration. Account-view axe A/AA tagged checks
reported no automated violations; full conformance is not established.

![Account security desktop](Evidence/Account-Security-20261229/desktop.png)

![Account security narrow dark mode](Evidence/Account-Security-20261229/mobile-dark.png)

## Reproduction and safeguards

```powershell
node Application/tools/browser-qa/core-account-security.test.cjs
./Application/tools/check-live-journeys.ps1 -SourceRevision <exact-build-commit>
# Optional: -CoreImage sha256:... -ForgeImage sha256:... for retained exact local images.
```

Build both application images with the existing guarded local workflow first.
The integrated command captures exact IDs, creates its own isolated test stack,
uses `Seed -Fixture journey`, executes the real browser and PDF suites, copies
only redacted result JSON and stops its owned stack in `finally`. Default load
fixtures remain unchanged. The final explicit source-revision metadata parameter
was syntax-checked; CI supplies its checked-out build revision.

Credentials, share tokens, SQL, private content and downloaded PDFs remain under
ignored `.local/quality-<run>/`; never upload that directory. Only bounded result
JSON and synthetic review screenshots are committed. The UI regression and
integrated real-journey command are wired into CI; the delivery PR's exact CI
result remains the integration gate.

## Dependency metadata

[Inventory](Evidence/dependency-license-inventory-20261229.json): 494 records
across Core/Forge Composer runtime/dev packages and npm package-lock entries,
excluding root application entries. Every collected record had self-reported
license metadata. Records are sorted by application, ecosystem, scope and name;
the report lists its four lockfile sources. This does not resolve license
compatibility, distribution notices, container OS packages, fonts, uploaded
content rights, privacy policy or the final owner's operating decision.
