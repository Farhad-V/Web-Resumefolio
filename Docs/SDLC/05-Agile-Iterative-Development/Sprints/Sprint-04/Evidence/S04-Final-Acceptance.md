# Sprint 04 final acceptance evidence

Date: 2026-12-02. Base: PR #88 merge
`bb6ff86e7ed595064885b48b7e7aa834d3f8c9c3`; candidate branch
`sprint4/acceptance-closure`. The final PR head/merge and hosted CI links are recorded
on #38/#41. The tests below run on this branch's source; hosted CI identifies the
final submitted tree. No production service is installed or enabled.

## Reproduction and correction

On the actual target (kernel 6.8.0-151-generic, systemd 255), baseline run
`rf-peer-90f21fa9-be6f-488e-804c-f5c6f03ca346` hid the ordinary path but allowed
read/write through both peer proc-root and known-open-fd paths. The synthetic peer
was modified. Both units were stopped and their attributed state removed. This is
an observed failure, superseding the earlier "not executed" assessment.

The candidate applies [the selected profile and bounded-state policy](../../../../04-System-Design/03-Low-Level-Design/I38-T03-Peer-Isolation.md).
Final peer run `rf-peer-26700fe3-f2ca-4551-a925-37faa0c9d1c9` denied all six
attempts: ordinary read/write returned ENOENT; proc-root and proc-fd read/write
returned EACCES. Peer bytes/size/mtime/ctime and the actual peer Git ref were unchanged. Own file and actual Git
hash-object/cat-file writes succeeded under the enforced inherited profile. Both
units quiesced; the uniquely named profile and UUID directory were removed.

Reproduce using the documented non-secret SSH target/key-path parameters:

```powershell
./Application/tools/check-peer-isolation-host.ps1 -SshTarget <user@host> -IdentityFile <key-path> -DisposableVerification
# Explicit regression control; expected to reproduce the unprotected failure:
./Application/tools/check-peer-isolation-host.ps1 -SshTarget <user@host> -IdentityFile <key-path> -DisposableVerification -Baseline
```

## Requirement-to-evidence map

| Criterion | Observed evidence | Disposition |
| --- | --- | --- |
| I38-T01: independent identity/current authority | Real Core/Forge HTTP/MySQL SSO, PKCE/state/claims, one-use contexts and current-status denial; [T01b](I38-T01b.md), [T02c](I38-T02c.md), fresh full Check | Pass for selected seam |
| I38-T02: real native clients and credential/ref boundaries | Actual host TLS/Git/Broker/XFS suite plus real-authority native/container regression; [host matrix](I38-T02-Host-HTTPS-XFS.md) | Pass for isolated spike |
| I38-T03 / G2: filesystem/process isolation | Actual baseline failure, selected Design correction, final six denied peer accesses and allowed own Git operations above; exact enforce-mode startup checks | Pass for tested host/launch configuration |
| G2: quota/ref races and retained uncertainty | [T02d](I38-T02d.md), actual independent-process SQL competition, native same-old ref competition, kernel quota refusal and retained-charge/retry proof | Pass at identified component/native/host boundaries; no unrun combined host concurrency claimed |
| I41-T01: per-file/user/global reservations and physical reserve | [Core admission](I41-T01.md), [Forge ledger](I41-Forge-Ledger-Worker.md), actual host aggregate/project quota evidence and fresh SQL race suite | Pass for reusable bounded admission |
| I41-T02: process/request/allocation bounds | [Receiving limits](I41-T02.md), actual host XFS transport/refusal, kernel inode readback, journal cap and last-slot race tests | Pass for implemented receiving boundaries |
| I41-T03: reconciliation preserves charged bytes | [Core reconciliation](I41-T03.md), [native reconciliation](I41-Native-Recovery.md), fresh interrupted pre-ref + retained-artifact experiment below | Pass; accounting close does not imply repository repair |

G2 retains the admission-time revocation policy: later actual service requests are
freshly checked; an admitted bounded operation may finish. No mutation-time recall
guarantee is asserted. Peer isolation closes the previously explicit G2 blocker;
earlier evidence retains its recorded configuration and limitations.

## Fresh retained-artifact experiment

`check-native-broker-host.ps1 -RecoveryScenario pre-ref -RetainedArtifacts` used
actual provisioned XFS and the isolated Forge test database. After confirming the
interrupted worker quiescent, the fixture injected a known native-owned main-ref
lock and quarantine payload. This is a controlled retained-state test, not a claim
that Git itself created those two particular files during the crash.

All stored file hashes and the committed ref were preserved across reconciliation.
Kernel allocation and the settled SQL used charge were **36,864 bytes**. Twelve
native checks and five SQL checks passed; settlement was once, the old ref was
unchanged, a delayed native start was denied, and another writer was rejected
because retained state requires reviewed repair. Attributed repository/journal/
hook/profile state was cleaned and the storage guard passed.

## Execution record and limitations

- Linux suite: 78 methods passed in an isolated read-only, network-disabled
  container. New journal tests first failed for the missing bound; after the fix,
  the full and concurrent last-slot cases pass without native/quota side effects.
- The first host transport attempt denied a ticket as expired or clock-different.
  Its exact skew was not captured; no isolation failure or successful write is
  inferred. Cleanup was confirmed. Deadline diagnostics now report only remaining
  seconds, without credentials. A subsequent complete run passed; expiry limits
  were not relaxed.
- Full integrated `docker-local.ps1 Check` passed: Core **115 / 1,235**;
  Forge **50 / 310**; Pint/PHPStan, independent databases/private contexts,
  HTTP/SMTP/capture/retry checks and all identity/native-Git fixture runs and teardown.
  CI independently rebuilds the final PR tree.
- Final host source run `edb45c0a-1b3e-4c26-81ec-8480f797b7f8` passed all
  **138 client checks**, with **four closed operations**, **33 native invocations**
  and **86,016 allocated/hard-limit bytes**. This includes real clone/fetch/push,
  read-only/revoked/wrong credentials, anonymous/dumb/ref restrictions, kernel
  quota refusal retaining a 1,024-byte charge, blocked retry, scoped reconciliation
  and successful same-commit retry. Both native read and receive used the required
  fixed-name enforce-mode policy; selected inode limits were read back by the
  actual backend. Its attributed profile/listeners/store/journal were cleaned.
- Final read-only storage guard passed: native user allocation **0 bytes**,
  available XFS space **20,963,876,864 bytes** against the 10-GiB reserve,
  synthetic lease absent, temporary fixed-name profile absent, website TLS HEAD
  **302**. Public Git remained disabled.

## Sprint and release boundary

Sprint 04 delivers reusable bounded admission and an isolated identity/native-Git
spike. #38 acceptance does not install ProjectForge. #41 acceptance does not claim
future media consumers or repository UI have been built. Their integration must
use this admitted path and is verified in the consuming stories. Existing-store
provisioning/locator, immutable profile installation and authenticated production
RPC/ingress are rollout work owned by #39/#20, before public enablement. No
deployment exception or feature removal is introduced.

G5 is the separate release-wide T09 load/browser/accessibility/PDF/disk gate. It
cannot pass against not-yet-built Sprint 05 journeys and is not required to claim
their foundation is implemented. G5 remains open for release; no throughput,
1,000-user capacity, browser/accessibility or PDF acceptance is inferred here.
