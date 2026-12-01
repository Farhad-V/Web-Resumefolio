# Scoped backup consistency and restore rehearsal

Date: 2026-12-01. Base: PR #83 merge `0b06160eedf4b31677b8d719e799aa2728ef76f0`.
Related #38/#41. This slice adds diagnostic evidence and an isolated rehearsal;
it does not authorize promotion, production restore or Git enablement.

## Read-only inventory and comparison

`GitRecoveryInventory` reads under the existing global ledger lock. It exports one
repository's account basis, used/reserved bytes, store association, admission state,
and all bounded operation versions/digests/store bindings. Missing bindings remain
visible through a left join instead of disappearing. No token, signing key, signature,
actor correspondence or payload is exported. More than 1,000 operations fails closed.
The guarded local/test inspection command exposes this through `--recovery`; no HTTP
route or production-target permission is added. Normal inspection remains compatible.

`recovery_audit.py` compares that inventory with a bounded fd-relative tree observation
and projected journal records. Hashes cover bytes and regular-file/directory mode,
UID and GID metadata, including empty directories. Symlinks, cross-device/special
inodes, hardlinks and observed file changes are denied. Budgets: 512 MiB logical
content, 100,000 inodes, 1,000 operation/journal rows, 16 MiB JSON/manifest. Journal
projection omits nonce/signature/key material and preserves operation/ticket/store
identity, original reservation, phase, boot, fence version and observed refs.

Capture records the supplied source revision and independently obtained store/boot/
allocated-byte observation. Audit requires an external SHA-256 pin for the manifest
bytes, rejecting duplicate JSON and wrong pins. Current SQL/journal/content/observation
differences and relational inconsistencies are separately reported. Every unresolved
reservation must still total correctly; observed allocation must fit used plus held
growth. Missing/orphan journals, old launch fences, changed epochs/boots, missing
bindings, settlement mismatch and uncovered allocation cannot appear as a clean match.

A match is a diagnostic comparison under caller-supplied inputs, not an authenticity,
freshness, current-authority or quiescence attestation. Capture requires independently
controlled writers; a live scan cannot establish an atomic application-wide point.
No caller may use this result to grant admission or release capacity. Every result
sets admissionReady/actionsApplied false and requires independent review. An operator
must not erase a mismatch by replacing a pin or relabeling an old epoch.

## Isolated real-boundary rehearsal

The existing supervised XFS fixture is extended only for the post-ref uncertain case.
It uses an isolated local Forge test database and the already provisioned identified
volume. After actual native commit/broker loss, uncertainty retains the full SQL
charge and denies new admission. Test-only backup captures encrypted fixture context,
synthetic SQL rows and the read-only inventory. An optional explicit switch restarts
only the local Forge database container. Restore deletes/reinserts only the fixture's
rows atomically under the global lock, keeping global counters unchanged throughout;
the resulting inventory must equal the captured one.

While holding the source repository fence, root confirms the original native unit
is quiescent, verifies the source identity/project tree and syncs. It captures the
private metadata manifest, then makes attributed repository/journal copies. Restore
uses a separate directory and project 900062, capped at 1 MiB for this tiny fixed
fixture; it reapplies owner/mode metadata and independently verifies XFS inheritance.
Read-only unprivileged Git fsck verifies object/ref usability in a private namespace
with scrubbed environment and bounded cgroup resources. Root never executes Git or
repository configuration.

The restored copy has a new project/epoch: file/SQL/journal match may be observed,
but identity readiness must be denied. Additional controls remove a copied journal,
corrupt copied bytes, change observed boot (simulation only) and supply a wrong pin.
Source bytes/journal remain unchanged. After the rehearsal, ordinary same-boot source
reconciliation/settlement still happens through the existing authenticated protocol;
no diagnostic finding itself releases the reservation. Attributed copied state and
temporary limits are cleaned after inactive-unit/identity checks.

## Current acceptance boundary

This document records the completed diagnostic fixture, not an operating-service
requirement. Current SRS/RTM dispositions and ADR-006's owner amendment govern
completion; withdrawn requirements are neither pending gates nor passing tests.
The fixture does not establish production identities/grants/sessions or reconcile
external effects.
Changed-epoch adoption, missing/rolled-back journal recovery and cross-boot native
settlement remain denied by the broker; retained charges and denied admission must
be demonstrated at those boundaries. A repair/adoption facility is not an exit
condition for this scoped admission work.
Use the [live reboot procedure](I41-Reboot-Procedure.md) for the separate mount/quota/
service persistence check. Public Git, production broker rollout and G2/G5 remain gated.
