# I38-T02 — actual host HTTPS and XFS verification

Date: 2026-12-02. Base: PR #87 merge `71d98d65f410c62c8115068a9a868ba2b577a858`.
[Post-merge CI passed](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/46769512420).
Candidate: `test/38-host-https-xfs`; exact submitted head and hosted results are
attached to the PR. This closes the controlled quota-backend limitation in the
[preceding client matrix](I38-T02-Signed-HTTPS.md) for this supervised host experiment.

## Executed boundary

The normal Git client ran as UID 10002 on `resume-demo-server`. It used a generated
test CA and actual separate Nginx 1.24.0 listeners on **127.0.0.1:8443** only. Nginx
streamed bounded requests to the test receiver at **127.0.0.1:18444**. Fresh Core
status and Forge PAT/grant/ticket/receipt requests reached the isolated local
MySQL-backed test applications through an operator-owned reverse SSH tunnel.

Unlike PR #87, native admission used the unchanged **Broker and XfsBackend** on
volume 107707120, UUID `e80ea97a-36a7-4111-894b-f57e97e2eb63`, project 900061.
Systemd launched actual Git as UID 10003 with no capabilities, no-new-privileges,
the ioctl filter and a repository-only mount namespace. Read operations also
verified those boundaries before Git and used a read-only repository bind.
Native processes received no PAT, signing key, purpose secret or TLS key.
Observed host Python was 3.12.3 and xfsprogs 6.6.0.

No public Git listener, production broker installation, public-site Nginx reload,
application deployment, production schema or production user data was involved.
The receiver is a disposable root-supervised fixture, not a production RPC service.
CI never connects to this host; the live path requires explicit opt-in and target.

## Actual results

First successful host matrix: RunId `bc1271ea-4a6d-47f2-86c4-0d721a27cc5e`;
two closed operations, 23 native invocations, 40,960 allocated/hard-limit bytes.
Its listener/source/store state was cleaned and the deployed guard passed.

Final matrix including kernel exhaustion: RunId
`573a51cb-f855-4235-80ad-d028bf6dc6bb`; **four closed operations**, **33 native
invocations**, **86,016 allocated/hard-limit bytes** before teardown.

| Criterion / risk | Expected / actual | Result |
| --- | --- | --- |
| GIT-D03-AC01/02 | Real TLS clone/fetch/pull and exact pushed commit/byte comparisons | Pass |
| GIT-D03-AC03 | Fast-forward main accepted; deletion, forbidden ref, mixed atomic update and non-fast-forward rejected without unintended ref changes | Pass |
| GIT-D02-AC01/02 | Read-only, wrong-user, missing/forged/expired/revoked credentials, alternate paths and spoofed headers denied | Pass |
| GIT-D02-AC03 | Changed grants/status/entitlement, unavailable Core and live owner PAT revocation deny subsequent access; denied cases do not start native work | Pass |
| TLS / receiving | Wrong CA/hostname, oversized declaration, unselected framing, wrong method/media type denied | Pass |
| Kernel quota refusal | A valid 32-KiB high-entropy file commit fails with only 1 KiB of admitted growth; main remains unchanged | Pass |
| Charged uncertainty | Real SQL retains exactly 1,024 reserved bytes; another push cannot start another receive | Pass; three SQL checks |
| Scoped reconciliation | Existing same-boot broker reconciles the attributed unchanged-ref operation; authenticated receipt settles the observed retained allocation | Pass; two SQL checks |
| Success control | The same client commit succeeds after scoped reconciliation and restoring 4-MiB allowance; fetched bytes match | Pass |
| Final ledger/fence | All four native bindings/operations settled, no reserved charge, independent allocated usage equals the XFS hard fence | Pass; four SQL checks |
| Attributed teardown | Stop owned Nginx/receiver, prove quiescence of every receive/read unit, remove only owned fixture paths/project limit and tunnel | Pass |

The final run passed **138 labeled client checks** (122 matrix + 16 quota-control
checks). It used real XFS enforcement, not substituted quota observations. The
same-commit control distinguishes the insufficient kernel allowance from a generic
transport rejection. Reconciliation retained files; it did not replay the failed
native operation or grant restored authority.

After cleanup: native-user allocation **zero**, no listeners on 8443/18444/18481,
fixture repository/journal/source/lease absent, deployed storage guard passed and
the existing website returned TLS-verified HEAD **302**. Public Git remained disabled.
The original default identity, native concurrency and durable-ledger regressions
also completed successfully after the supervised host case.

## Failure history and reproducibility

The first attempt stopped before starting HTTPS/native work because Docker's
internal-only network did not make its published test port reachable. A disposable
HTTP probe failed locally and through the tunnel; the identical probe on an ordinary
bridge returned 200. Only the explicit host override now adds that bridge while
keeping its published port on Windows loopback. The failed attempt's attributed
host/SQL state was cleaned. No SSH policy or public website configuration changed.

Eight new control tests cover advertisement framing, no receive bypass, loopback/
streaming configuration, active-unit and wrong-lease cleanup denial, complete
quiescence, and bounded fault allowance selection. The final Linux suite passed
**71 methods**. The Windows unit seam initially needed an explicit mocked geteuid;
that portability correction is not host-runtime evidence. A subsequent supervisor
guard denies Docker endpoint overrides before fixture creation; its negative case
was checked independently. Remote adapter/client bytes did not change after the
successful final host run. Final default validation initially flagged fixture PHP
formatting; Pint corrected the import/operator formatting using a writable temporary
copy because runtime image source is immutable. No host behavior changed. Full
default checks and hosted results belong to the PR.

```powershell
./Application/tools/check-identity-spike.ps1 -ProjectName <existing-rf-local-project> -HostNative -SshTarget <approved-target> -IdentityFile <existing-key-path> -DisposableXfsVerification
```

Keep the purpose keys private. Unconfirmed host quiescence/cleanup retains the
attributed SQL context and private fixture state for inspection instead of clearing
charges. Default `Check` runs no SSH or host provisioning.

**Acceptance disposition:** submit this host-integrated I38-T02 evidence for review.
It does not accept a public production ingress/RPC design, combined workload capacity,
provisioner/inode/journal policy, every retained-lock/quarantine case or final G2/G5.
#38/#41 remain In Progress pending those scoped exits and review disposition.
