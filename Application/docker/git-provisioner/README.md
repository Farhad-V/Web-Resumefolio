# Private native repository provisioning adapter

This is an opt-in internal adapter, not an installed service or public endpoint.
It does not create an SSH or workflow runner. Production enablement is not accepted
by the local tests. Keep both PHP and host provisioning gates disabled until the
intended host configuration has passed its affected negative-path checks.

## Data flow

1. RepositoryProvisioning records a non-active request and owner grant.
2. The trusted executor supplies a reviewed filesystem/epoch/project assignment to
   RepositoryProvisionReceipts.begin. It rechecks current owner authority and
   reserves 1 MiB in the allocated-byte SQL ledger before returning a signed ticket.
   A retry returns the original encrypted ticket, never a refreshed admission.
3. coordinator.py authenticates the provision-purpose ticket, binds its identities
   and deadline, and persists intent before quota/directory/native side effects.
4. host_adapter.py verifies the fixed XFS mount and configured assignment. It sets
   and reads back the nonzero byte/inode limits, assigns project inheritance, then
   gives the new directory to UID/GID 10003. Existing paths are never adopted.
5. The existing immutable launch_fence.py and native_gate.py protect the queued
   start. Git runs under the fixed systemd/AppArmor peer-isolation profile, clean
   environment, bounded process/memory/time/output and private repository namespace.
   Native ioctl is blocked; project attributes are inspected by the root adapter.
6. initialize.py creates only a new empty bare repository with main, no templates,
   hooks or alternates. HTTP receive remains false. The root adapter verifies the
   required immutable receive hook/policy sources, initialization metadata and
   quiescence, measures allocated bytes and freezes the hard fence to that charge.
7. A purpose-signed receipt settles SQL once. Activation is separate and rechecks
   current owner grant/Core status, settled accounting and the unchanged storage
   epoch/project binding. An uncertain receipt keeps reservation and admission slots.

## Configuration contract

PHP uses REPOSITORY_PROVISIONING_ENABLED (default false) and
REPOSITORY_PROVISIONING_KEY_FILE. The separate provisioning key is 64 lowercase
hex characters, shared only with the trusted root adapter; never browser props,
Core, native worker environment, repository contents or receive credentials.

The host config is a root-owned 0600 file under a non-writable trusted path. Start
from host.disabled.example.json. Its enabled flag and broker.enabled both remain
false by default. The project namespace and separate provisioning journal must be
root-owned, with the journal 0700. Use the existing reviewed quota-broker shape for
the broker object, including mount, receive-journal path, immutable helper/hook
hashes and assigned stores. Store entries contain exactly filesystemUuid, epoch and
projectId; the same filesystem/project cannot be assigned twice. No caller path,
remote URL or arbitrary executable is accepted as a job parameter.

All source paths must be root-owned and non-writable by native/application users.
initializerSha256 pins initialize.py; the existing fence/gate/worker/hook hashes
remain required by XfsBackend. This repository provides no automatic installer or
host policy expansion. An attributed operator must verify the installed profile,
paths, quotas, native identity and cross-peer denial before target acceptance.

The fixed root CLI takes a private config path and action provision or inspect,
with bounded JSON on stdin. Provision consumes the PHP envelope. Inspect takes
an operationId and never launches Git. It does not repair uncertain state. Do not
automatically retry Git, delete partial storage, refresh the native ticket, free
SQL capacity or issue a replacement epoch after a crash or transport timeout.
Retain the journal, SQL operation, assignment and actual bytes for reconciliation.

## Local checks and limitations

    python3 -m unittest discover -s docker/git-provisioner/tests -p 'test_*.py'

CI runs the native tests and tools/check-provision-protocol.ps1 through the guarded
Docker Check command. The cross-language fixture uses real PHP services/SQL,
ticket signatures, Python journals and bare Git; its quota measurements and Core
authority are simulated. The entire SQL fixture rolls back and temporary files
are removed. It does not exercise XFS quota enforcement, a successful privileged
systemd/AppArmor launch, authenticated remote transport or deployed provisioning.

Remaining #20 work includes target-specific native acceptance, a reviewed execution
entry/assignment flow, user-facing repository creation, safe Files/History UI and
real transfer integration. No completion or public Git enablement is implied.