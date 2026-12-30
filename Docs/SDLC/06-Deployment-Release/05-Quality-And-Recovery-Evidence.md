# Local quality and recovery rehearsal — 2026-12-29

## Verdict and attribution

The selected local T09 HTTP workload passed. Automated accessibility findings
were corrected and the three-engine retest passed its defined checks. Compatible
code rollback passed. Independent SQL/file copy restore is **not operationally
complete**: all file bytes survived, but all 100 protected files returned HTTP
409 after their filesystem identities changed. This is a release/recovery
finding, not a successful full restore or a reason to bypass file verification.

Post-merge [CI run 52522605772](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52522605772)
and [preview run 52522605775](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52522605775)
completed successfully for main `cf293f4dd03544671a522e99d730554bde1993e6`
(PR #225). The quality workload used source `db51ed7dcc19661a28a6b09ca495f4b2b4e3d65c`;
the accessibility retest and captured restore candidate used
`f1b4f73179b6558488690c7fa4c88e6a5af7d5a8`. The intervening application
change adds `tabIndex={0}` to the two workspace skip links; it changes no
database schema, PHP service, route or query. Later changes refine fixture
tooling and evidence attribution. Image IDs in the accompanying
[summary](Evidence/quality-recovery-20261229.json) are authoritative.

Run `393f17e9bf634d128ca26e3174d34dbd` used a separate local Docker project,
separate Core/Forge databases, keys and private volumes, localhost-only random
HTTP ports, array mail and disabled identity/native Git/provisioning. The normal
local stack and retained unrelated work were not changed. The Docker engine
reported 16 CPUs and about 7.64 GiB memory; other local stacks were present.
Read-only inspection of the registered two-CPU host did not constitute a
deployment or production capacity test. No production load or restore ran.

## Workload (#26 / T09)

The real application fixture contains 10 accounts, 20 resumes each, English and
German drafts and published snapshots (400 of each), and 100 real private text
files reused as ten references per resume. Domain services created content;
HTTP clients used actual login and CSRF handling. No storage fake was used.

| Criterion | Observed result |
| --- | --- |
| Duration / concurrency | 120-second warmup; 900.448 measured seconds; five concurrent actors alternating ten accounts |
| Mix | 7,583 published reads, 4,544 private reads, 3,028 saves (15,155 measured requests; approximately 50/30/20) |
| Latency / errors | p95 455.585 ms; zero errors (limits: 2,000 ms and 1%) |
| Authority | 20 cross-account denial checks passed |
| Committed writes | All 400 final draft versions and content matched the last acknowledged values |
| Resources | 32 Docker samples; peak Core CPU 171.51%, Core DB 28.48%; final Core memory 347.2 MiB, Core DB 494 MiB |

Timing ends after the HTTP response body is read. It does not measure rendered
browser interaction, public internet latency, production host capacity, bulk
upload, PDF generation or Git. Published reads exercise both languages of the
first resume per actor; private reads/saves cycle through twenty resumes.
Monthly availability needs an actual deployed observation window.

## Accessibility (#26)

The initial 180-state baseline exposed accessible-name/visible-label mismatch
on media actions (18 states) and skipped workspace skip links in WebKit (two
states). Media labels now include the visible action, including pending/busy
wording; both app shells make their skip links explicitly tabbable. A focused
WebKit reproduction confirmed the skip-link correction.

The final actual-server retest covered ten routes, three engines, widths 1280,
390 and 320, and light/dark themes: 180 states. Engines were Chromium
161.0.8219.4, Firefox 162.0.1 and WebKit 27.2. Routes included workspace,
resume index/editor/source comparison, media, empty applications, account,
identity-disabled Forge entry, shared view and login. There were zero automated
WCAG A/AA tagged violations, page errors, reflow failures or tested skip-link
failures after correction.

An initial root-CSS-zoom probe produced six editor overflow findings. That
method does not change media-query breakpoints. The corrected probe uses a
640×450 CSS viewport as the 200%-zoom-equivalent of 1280×900. It passed, but is
not a native browser zoom test. The original observations remain in local logs.

Axe left incomplete/manual-review results in 162 states: color contrast (162),
prohibited ARIA attribute review (18), and links within text blocks (18).
Automated success does not establish full WCAG 2.2 AA conformance. Manual
screen-reader/native-zoom checks, previous-major browsers, actual mobile devices,
PDF, admin/error/transient states and complete user acceptance remain open.

## Recovery (#27)

Both applications were quiesced for paired SQL and private-file snapshots.
Manifests record every copied file's size/hash and the exact captured images.
The source databases and volumes were retained. No migrations ran during
rollback or restore; no real user content or external delivery was involved.

| Rehearsal | Observed result |
| --- | --- |
| Compatible code rollback to retained main images | Core/Forge domain digests unchanged; 400 exact drafts, 20 published views, 100 served files and ten cross-owner denials passed |
| Forward to candidate | Source volumes retained; candidate images restored before the reviewed snapshot |
| Independent restore to new databases/volumes | Domain digests and all 100 raw file hashes unchanged; 400 drafts, 20 published views and ten cross-owner denials passed |
| Restored file availability | **Failed:** zero of 100 files servable, 100 HTTP 409 responses; verifier exits 1 |

Restored sessions and Core OAuth codes/tokens were fenced, distinct session
cookies used, and workers were not launched. Forge recovery covers actor,
repository and issue metadata, not physical Git repositories or native transport.

The copied payloads have different inode identities. The protected artifact
identity check therefore fails closed despite equal bytes. Existing
`storage:rebind-device` handles reviewed device renumbering with an unchanged
inode; it does not authorize copied-inode rebinding. Do not edit identity
columns, disable verification or claim that this command solves copy restore.
Before relying on copied snapshots, design and review an operator recovery
procedure that verifies snapshot provenance, ownership, path confinement,
payload hashes, version/authority and concurrent-change exclusion, then validates
restored serving and denial behavior. Until that is proven, copy restore remains
a concrete blocker. Code rollback does not require copied file identities.

Follow-up: the [2026-12-30 source-proof recovery rehearsal](07-Verified-Copy-Recovery.md)
now verifies the guarded local/test copy path: all 100 files serve, exact
business/quota/reference invariants pass, and cross-owner denials remain intact.
The failed observations above describe this original run and are retained.
Old snapshots without authenticated source proofs still fail closed; this
follow-up is not a production restore guarantee.

The owner amendment in ADR-006 withdrew the former T08/Q-D26 mandatory storage
restore policy. This requested rehearsal does not silently reinstate its old
restic/RPO/RTO obligations or establish a production restore guarantee.

## Reproduction and retained evidence

Use the isolated helper `Application/tools/quality-local.ps1`; it rejects remote
Docker engines and requires an exact generated run ID for subsequent actions.
Build the two candidate images with the repository Dockerfile before selecting
`Candidate`; retain build logs/source attribution and exact image IDs. Sequence:

1. `Up`, then `Seed` for the printed run ID; do not reuse production data.
2. `Load` with defaults (120-second warmup / 900-second measure).
3. Run `quality-accessibility.cjs` against its state file with the pinned browser tooling.
4. `Integrity -Label before`, then `Snapshot -Label reviewed`.
5. `Rollback`, `Integrity -Label rollback`, then `quality-recovery.cjs <state> rollback`.
6. `Candidate`, then `Restore -Label reviewed` and `quality-recovery.cjs <restored-state> restored`.
7. `Down` stops only the named quality/restore projects and retains their volumes and evidence.

All helper actions also require `-Run <id>`. Small unused explicit fixture
subnets avoid exhausted default Docker pools without pruning unrelated networks
or changing daemon configuration. Snapshot restore refuses existing target
containers or retained target volumes and validates manifest path confinement
and hashes. A repeat restore after `Down` was directly tested: it exited 1 at
the retained-volume guard before importing or writing target configuration.

Raw load/browser/recovery results, private synthetic credentials, snapshots and
expected content stay under ignored `.local/quality-<run>/`; never publish that
directory. The committed summary includes only bounded non-secret measurements.
Three HTTP parser/loopback transport unit tests pass; the PowerShell helper
parses without errors. Candidate image builds passed TypeScript and Vite checks.
Production rollout, complete AA/user acceptance and a stable release remain
separate decisions requiring their outstanding evidence.
