# Native peer-process isolation and bounded admission

Selected 2026-12-02 under the instruction to complete Sprint 04. This refines the
disabled host broker; it does not install production Git or enable public routes.

## Observed failure and selected control

The host runs kernel 6.8.0-151-generic and systemd 255. Two native units use UID/GID
10003 so XFS can enforce the aggregate 3-GiB user ceiling. Separate mount views hid
the ordinary peer path, but the same UID could read and mutate a synthetic peer
file through `/proc/<pid>/root` and `/proc/<pid>/fd`. Yama scope 1 did not deny this.
Unique UIDs would change aggregate quota ownership; a new PID namespace launcher
would change the privileged launch boundary. Keep the existing quota identity and
add the host's available AppArmor ptrace mediation instead.

`projectforge-native.apparmor` denies outgoing ptrace `read` and `trace`, including
the peer-process checks underlying these procfs dereferences. It allows unconfined
root observation for supervision. Executables inherit the profile; no profile
transition is allowed. Broad file/network/capability rules deliberately leave those
restrictions to the existing systemd mount, syscall, capability and resource policy.
This profile alone is not a filesystem sandbox.

Both native read and receive launchers require
`AppArmorProfile=projectforge-native-peer-isolation`, without the ignore-failure
prefix. Before Git starts, the read wrapper and receive wrapper require the exact
profile in enforce mode. The receive hook rechecks it after exec. Missing AppArmor,
missing profile, complain mode and another profile fail closed. The selected image
and immutable root policy must be installed and verified by the later deployment
package; public Git remains disabled. Fixture setup refuses to replace an already
loaded profile, loads only its attributed candidate, and unloads after quiescence.

References: [AppArmor rule semantics](https://manpages.ubuntu.com/manpages/noble/man5/apparmor.d.5.html),
[AppArmor ptrace mediation](https://www.apparmor.net/reference/profiles-quick-reference/),
[systemd execution policy](https://www.freedesktop.org/software/systemd/man/latest/systemd.exec.html).

## Selected resource and retained-state policy

- Native project inode hard limit must be nonzero and at most 100,000, matching
  the bounded metadata walk. Admission and reconciliation check kernel readback.
  The caller cannot increase it. Fixtures apply and clear only their own project.
- A journal retains at most 1,000 operation records of at most 16 KiB each.
  A shared admission lock serializes the capacity check and durable intent write
  across repositories, then releases before native execution. Existing receipt
  inspection and reconciliation still work when admission capacity is exhausted.
  No tombstone expiry, truncation or automatic deletion is permitted. An operator
  must review capacity/migration before more work can enter a full journal.
- All retained lock/quarantine allocation remains charged. Accounting reconciliation
  preserves every byte; it does not repair Git. Any `*.lock` or `objects/incoming-*`
  state denies a new writer before intent/quota/native side effects. Read behavior
  remains the separate read-only policy. No automatic artifact removal is added.

The existing physical reserve, 512-MiB repository cap, 3-GiB native aggregate cap,
SQL reservations, process/output/input bounds and launch/replay fences still apply.
These are conservative admission bounds, not a throughput or user-capacity claim.

## Verification contract

The manual peer harness starts two bounded same-UID units, keeps a peer descriptor
open, attempts ordinary/proc-root/proc-fd reads and mutations, compares peer content
and modification metadata, proves own file and actual Git object writes, stops both
units and removes only its UUID-owned state/profile. Its baseline deliberately
demonstrates the previous failure; normal mode requires all denials.

The final host transport suite must also pass with the fixed profile name on actual
Git/XFS, and retained-artifact reconciliation must preserve/account its known test
files and deny another writer. Linux tests cover missing enforcement, journal size,
full-journal admission, concurrent last-slot competition and inode-policy readback.
See [acceptance evidence](../../05-Agile-Iterative-Development/Sprints/Sprint-04/Evidence/S04-Final-Acceptance.md).
