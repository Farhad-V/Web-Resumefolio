# Forge host boundary source and evidence candidate

Date: 2026-12-01. Candidate: this revision on `feat/41-storage-boundary-broker`.
Base: merged PR #81, `baf8b4577a138a68558d47113caf048bdeb4f500`. Related #41/#38.
Exact submitted head and hosted CI are attached to the PR/issues.

The committed readiness script, worker drop-in, verifier unit and fstab fragment
match the deployed 2026-12-01 configuration. `docker/host-storage/observed-host.json`
records exact source hashes and actual host measurements. No credential, provider
API key, private key or deployed application secret is included. This PR itself
performs no host formatting, mounting, account creation, deployment or enablement.

Actual host evidence: Git 2.43.0 / Python 3.12.3 / xfsprogs 6.6.0 on Ubuntu 24.04.4,
kernel 6.8.0-124-generic. The 32-assertion disposable suite exercised native Git
loose-object allocation denial with retained committed ref, project/global/inode
exhaustion, private-path denial and corrected project-ID escape prevention. The
fsynced native-owned probe and quota configuration survived controlled remount;
disabled enforcement, wrong expected UUID, missing mount and bare-directory
fallback were denied. Native allocated bytes returned to zero after confirmed
fixture cleanup. Website services remained active; TLS-verified HEAD returned 302.

Failure history is retained: strict checker namespace initially observed its own
read-only mount; scoped ReadWritePaths corrected that. Project quota returns ENOSPC
on this kernel; controlled quota increases established causality before changing
the oracle. Most importantly, ownership/capability isolation permitted project-ID
mutation. The passing suite used real seccomp ioctl denial, with independent root
project-ID observation. That correction is mandatory for every future launcher.

Portable guard tests verify selected limits/reserve boundaries, identity/options,
quota accounting/enforcement, policy integrity/ownership and exact snapshot hashes.
They mock OS observations; a CI Pass is not another host XFS or restart Pass. Live
provisioning is historical direct evidence, separately identified above. Complete
host reboot/backup, runtime broker integration and G2/G5 remain unaccepted.
