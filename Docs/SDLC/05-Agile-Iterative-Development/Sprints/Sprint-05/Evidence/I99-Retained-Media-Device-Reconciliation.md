# Retained media device reconciliation (#99)

Follow-up: PR #101 was reviewed and merged as `dedd6d4e59f408c0458d2f072354bd3d8d2ebdf6`; its post-merge CI passed. The command was applied to the seven reviewed synthetic local fixtures, preserving quota/references. Retained-file browser acceptance passed and #99 was closed. See [the follow-up evidence](I13-G5-Media-Compatibility.md#related-retained-data-result). The original pre-merge investigation and pending disposition below are historical.

## Finding and bounded contract

Investigated 2026-12-03 from merged main `251d1a238e9576f83dfbd82777b7db8605be0ebc`. Main CI passed for that revision.

All seven affected synthetic demo files retain their inode, size and canonical SHA-256. Their persisted identities exactly equal `SHA256("2096:<current inode>")`; their current volume device is `2112`. This isolates device-number drift as the identity mismatch mechanism. The host lifecycle event that caused the renumbering has not been reproduced or established. A read-only second container mounting the retained volume observes the same current device number; container creation alone did not reproduce a renumbering. No global Docker/host restart was performed.

Persisted `dev:ino` identities are intentionally strict but are not portable across device renumbering. This change provides an **explicit local/test operator reconciliation path**, rather than automatically accepting mismatches. It does not introduce a portable identity format, support arbitrary volume copies/restores, or change ordinary read/admission/cleanup checks.

## Operator workflow

New Core Artisan command, executed through the configured app entrypoint:

```text
app-entrypoint php artisan storage:rebind-device OWNER_UUID ARTIFACT_UUID \
  --environment=local --database=resumefolio_core_dev --review=GH-99 \
  --from-device=KNOWN_PRIOR_DEVICE --to-device=CONFIRMED_CURRENT_DEVICE
```

The command defaults to preview. Inspect the result, then repeat with `--apply --expected-version=PREVIEW_ARTIFACT_VERSION` only after reviewing the target. Testing uses `--environment=testing --database=resumefolio_core_test` and the isolated Core test credentials. Production, arbitrary database/host/connection targets, missing review references and malformed device values are refused. There is no new HTTP or administrator endpoint.

The operator must independently establish the device transition for the intended retained volume. Never guess a device ID to bypass an unknown identity failure. The command accepts no filesystem path. It resolves a canonical artifact and its image-source copy through owner-scoped database attribution.

Under processor/receiver barriers and the existing global → owner → account SQL lock order, it locks the artifact and reservations and requires:

- Usable artifact, expected apply version, protected reservation, no cleanup intent or legacy protection, and the artifact's durable storage reference.
- Current `dev:ino` identity matches the opened descriptor; current device matches the explicit target device.
- Persisted identity matches the explicit prior device with the **same current inode**. An identical-byte replacement at another inode fails.
- Exact held-descriptor byte length and canonical digest; image sources use their completed admission journal digest and normalized copies use the artifact digest. Both must pass.
- A final path/descriptor identity and size check before committing any change. Exceptions roll back the entire SQL transaction and release all handles/barriers.

Apply changes only reservation identities/versions and the artifact version, plus an operator audit event (`actor_id=null`, review reference, owner, artifact, device transition and copy count). Quota counters, references, bytes and draft content are preserved. Normal owner authority and session revocation remain enforced after reconciliation. Repeating an old-device apply is refused rather than silently accepting a new transition. Unknown inodes, pending/failed work, missing journal attribution and copied/replaced volumes remain unavailable for separate investigation.

## Evidence

- Before reconciliation, deterministic fixtures retain inode/bytes but carry a prior-device identity and owner content retrieval returns 409. This recreates the observed boundary without restarting unrelated Docker projects.
- New tests cover preview without identity/audit changes, explicit apply, owner/range retrieval, foreign-owner and revoked-session denial, quota/reference invariance, both image copies and successful retirement afterward.
- Negative cases cover identical bytes at a different inode, changed bytes at the same inode, wrong prior/current device, stale apply version, symlinks, invalid image source (atomic rollback), replacement during review, and target/review/input guards.
- Preview-only checks on **all seven existing affected synthetic artifacts** returned eligible: four single-copy files and three two-copy images. No existing identities or bytes were changed. Browser retained-file acceptance remains pending reviewed application of reconciliation; #13 is not Done.

Fresh `app-entrypoint check` passed: **209 tests / 3,283 assertions**, Pint **186 PHP files**, PHPStan **no errors**, exit 0. The first run exposed a test fixture version error (images are admitted at version 2); the corrected suite uses the actual preview version. The final run includes the replacement-during-review and image-source rollback cases.

#99 stays open until the reviewed reconciliation is applied to the intended local fixtures and retained-file browser acceptance is rerun. This command is a guarded reconciliation capability, not a production deployment or an automatic startup repair.
