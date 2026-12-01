# Git recovery inspection after broker process loss

Date: 2026-12-01. Candidate: `feat/41-git-recovery-inspection`. Base: reviewed PR #80 merge `e0653353d6c3d02b605cd49b204d3b5bfb8bed2f`. This is a read-only recovery prerequisite for #41/#38, not complete native restart recovery or G2 acceptance.

## Observation contract

`GitStorageLedger::inspectRepository(repository UUID)` reads a consistent view under the same global ledger lock used by mutations. It reports the repository UUID, whether global admission is blocked, that repository's measured used/reserved counters, and unresolved operation IDs/states/versions/before/reserved/observed-after bytes. It omits settled history, other repositories, credentials, actors and filesystem paths. A missing account reports `usedBytes: null`, not a fabricated measured-zero baseline. Inspection remains available for an archived repository and a tripped global fence. An unknown repository is denied.

The `git:inspect-reservations` Artisan command exposes this observation only against an explicit matching local/testing Forge MySQL target. Both `--environment` and `--database` must match application environment, selected database/user/host/port and the actual database. URL/socket/read-write overrides and production targets are refused before inspection. There is no HTTP receiver, apply flag, cleanup, counter reset, unblock, native process launch or retry. A trusted local operator can discover charged operation IDs without a gateway intent file.

## Process-loss experiment

An independent guarded PHP/MySQL child commits a real reservation, flushes a committed barrier, and waits without returning an operation receipt or running a cleanup handler. The parent sends SIGKILL and verifies the terminating signal. After disconnecting/reopening its own database connection, it inspects the repository by its stable UUID. The reserved operation/version and global/repository charge remain, the command emits the same inventory, another repository is excluded, and a new receive is denied with 429. Test teardown removes only the synthetic rows it created and restores its captured test-only baseline.

This demonstrates process-loss discovery and retained SQL ownership. It does not reboot the host, restart MySQL, preserve native tmpfs, reconstruct missing native provenance or determine whether an unknown receive committed refs. Observation must never be treated as cleanup authority. A future recovery implementation must first fence the identified operation against late native starts/retries, establish the actual worker/process/store epoch, inspect refs and bytes, prove attributable cleanup/absence, and settle with the current SQL version. A read followed by a separate liveness check is insufficient to exclude a delayed native start. Unknown/running/stale work stays charged. No automatic replay is introduced.

## Hard quota prerequisite

The user confirmed that the Hetzner Git filesystem is not yet provisioned/known. Kernel-enforced per-store growth requires an identified quota-capable filesystem/mount and actual enforcement evidence. No host was provisioned or filesystem reformatted here. The 4-MiB fixture envelope and per-file rlimits remain insufficient for arbitrary aggregate expansion. Hard allocation, physical reserve, inventory/bootstrap, production authenticated RPC/TLS, deployed isolation and complete host/store restart recovery remain pending before Git enablement. Normal Git stays unconditionally disabled; #38/#41 remain In Progress and G2/G5 are unaccepted.
