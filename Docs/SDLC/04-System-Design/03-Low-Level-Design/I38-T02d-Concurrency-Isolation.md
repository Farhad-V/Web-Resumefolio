# I38-T02d — Native concurrency, isolation and recovery checkpoint

Date: 2026-12-01. Candidate: the revision containing this record on `feat/38-git-concurrency-isolation`. Base: reviewed PR #78 merge `deaf097d3f083b9a2560f0ed8f01fc64fbae1bf9`, with [passing main CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/46551099364). Refines [current Git authority](I38-T02c-Current-Git-Authority.md). Test infrastructure only; no application Git enablement.

## Explicit revocation disposition

The current receiver makes an authority decision at service admission. A native receive that already passed that decision can commit after its PAT is owner-revoked while paused in pre-receive. Subsequent discovery/service requests with that PAT are denied. This checkpoint deliberately measures and records both outcomes. It does **not** implement or certify ref-update-time revocation, nor silently reinterpret the in-flight commit as a denial.

The requirement trace makes effective revocation semantics a reviewed policy decision (ACC-D12-AC02 / USR-D08-AC03). Before G2, explicitly accept the admission effective point for running receives or revise the owning protocol to bind current authority to the native mutation boundary. A second uncoordinated HTTP check would still leave a later race and is not introduced as a false atomicity fix. SQL, authorization and native refs do not form one transaction. This checkpoint cannot resolve that policy/coordination decision on its own.

## Deterministic native scheduling

The private HTTPS fixture uses a threaded server so two standard Git clients can enter actual native receive processes concurrently. Container PID/memory limits remain. A container-exec-only controller arms at most two one-shot barriers; no HTTP header, repository content or public endpoint selects a barrier or process ID. The server allocates monotonic local attempt IDs and launches each bounded native group in its own session. The controlled image-owned pre-receive hook records Git's quarantine path and actual old/new/ref tuple atomically, then waits for a bounded release signal. Controllers verify both races reached the barrier with the same old main ref and distinct new commits before release.

Native Git then performs the ref update: exactly one competing sibling commit wins; the loser reports a native ref compare/update failure. The client verifies the remote main ref equals the winning commit. There is no shadow SQL ref, timing-based sleep race, force-update workaround or invented atomicity guarantee. Explicit polling deadlines detect missing barriers rather than assuming work reached a point.

## Temporary reservation and killed-work experiment

The fixture has a flock-serialized journal for fixed 4-MiB **test temporary envelopes**, with configurable one/two-envelope capacity. It reserves before starting a receive service, tracks native group IDs, and retains an uncertain reservation after abnormal termination. Concurrent requests against one-envelope capacity produce one admitted receive and one HTTP 429; the second does not enter a receive service. After confirmed normal release, the losing client fetches/rebases and pushes successfully through standard Git.

For recovery, the controller kills the unique native group paused before ref publication. The remote exact old ref remains, the client reports failure, and the uncertain envelope remains charged. Another receive is denied until reconciliation confirms the native group is dead and cleans only the attested Git quarantine path. Cleanup requires the known private objects parent, the measured `tmp_objdir-incoming-` prefix, canonical containment, no parent/target symlink and no live owner PID. The record is removed only after absence is confirmed. The client re-observes the old ref before retry; the retry commits its identified revision once.

This journal is **fixture accounting**, not Forge's production aggregate quota/reservation ledger. It does not account committed repository growth, arbitrary pack expansion or a host restart. The fixed envelope is an experiment bound for known small synthetic pushes, not a proved production pack-growth ceiling. Existing Core SQL reservation races/reconciliation tests still run separately, but cannot certify Forge accounting. The production integration and capacity policy remain G2/#41/#39 work.

## Native isolation evidence

A networkless, one-off initializer creates random runtime canaries on a fixture-owned Docker volume: separate Core/Forge directories owned by UIDs 11001/11002 (0700), files 0600. It has only the CHOWN capability needed for those synthetic owners. The volume is mounted read-only into the Git fixture; no real application keys are copied or mounted.

The actual receive hook checks its UID is 10001, effective capabilities are zero, no-new-privileges is set, selected Core/Forge credential environment variables and secret mounts are absent, and attempts to open both canaries fail with PermissionError rather than merely missing files. Each canary directory's expected owning UID is verified. The planted repository hook remains unexecuted. Init processes reap orphaned native descendants; teardown removes only the standalone fixture project and its canary volume.

This is actual fixture UID/filesystem/process evidence, not a deployed Core/Forge host assessment. The test HTTP gateway and its native child still share UID 10001 and the gateway's TLS working directory; this checkpoint does not certify TLS-key isolation between those two roles. Production worker/gateway separation, proxy/TLS rollout, least-privilege mounts and recovery/capacity remain review prerequisites. The application guard stays unconditional and authority defaults off.

## Validation and gate disposition

The same native concurrency probes run both against the standalone file-policy regression and the actual Core/Forge PAT/grant/status bridge. The integrated case revokes the already-admitted PAT through the real owner/CSRF receiver. Only exact run-owned test limiter prefixes are reset between the independent baseline/concurrency suites; production limits are unchanged. [Evidence, failed fixture diagnostics and final counts](../../05-Agile-Iterative-Development/Sprints/Sprint-04/Evidence/I38-T02d.md).

G2 remains **not satisfied**: in-flight semantics need explicit acceptance or Design revision; aggregate Forge accounting, production store/provisioning, deployed isolation/TLS/capacity/restart recovery remain unverified. I38-T02/T03 stay unchecked and #38 stays In Progress. Passing regression CI establishes the recorded experimental behavior, not a blanket security Pass.
