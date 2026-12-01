# Git retained-reservation inspection evidence

Date: 2026-12-01. Candidate: the revision containing this record on `feat/41-git-recovery-inspection`. Base: PR #80 merge `e0653353d6c3d02b605cd49b204d3b5bfb8bed2f`. Exact submitted head and hosted CI are attached to the PR/issues. [Observation contract, experiment and deferred recovery protocol](../../../../04-System-Design/03-Low-Level-Design/I41-Git-Recovery-Inspection.md).

PR #80 was reviewed on `12c81008fa4a7f78accd23f01c1fec02e16db9d0` with no blocking findings within its gated contract, freshly verified with the complete local Check (154 application tests / 1,464 assertions; both Pint/PHPStan; all identity/three native Git/isolation/HTTP/SMTP checks and cleanup), and merged with the same tree. [Review](https://github.com/Farhad-V/Web-Resumefolio/pull/80#pullrequestreview-6130181365). Its deployment/hard-growth/restart exclusions remain binding.

## Executed checks

Environment: existing guarded local/testing Forge Docker / PHP 8.4.28 / MySQL 8.4, synthetic metadata only. Core code, normal Git guard, dependency locks and native fixtures are unchanged.

| #41 recovery contribution / check | Expected and observed result |
| --- | --- |
| Real committed process loss | Independent child commits reservation, pauses before returning an operation receipt, and is killed by SIGKILL; observed terminating signal is 9 |
| Reconnect and rediscover without local journal | Fresh database connection finds one reserved operation/version with 100 reserved bytes, zero measured used bytes; command reports identical inventory; another repository has no pending operations |
| Retained ownership | Global counter remains 100 after observation and a new receive on the same repository receives 429; no expiry, process exit or inspection releases it |
| Capacity trip / archive | Inspection still reports uncertain version 2, before 100, reserved 50 and observed-after 151 for an archived repository while global admission is blocked |
| Read-only and scope | Compare actual global/account/operation rows before/after inspection: no change. Settled operations are absent; unmeasured accounts report null used bytes; unrelated repositories are excluded |
| Guarded operator entry | Missing explicit target, mismatched database and production environment are refused; no public endpoint or mutation/apply mode is added |

The regression was first run against merged PR #80 production code with only the new child/test copied into the disposable container. It failed specifically because `inspectRepository()` did not exist, after the real child commit/SIGKILL barrier succeeded. Final focused Forge verification passed **42 tests / 256 assertions**, Pint **64 files** and PHPStan. Hosted integrated CI is attached to the PR/issues. No data was migrated and no real repository or host was touched.

This is observation plus a broker-process-loss test, not successful host/MySQL/native-store restart or unknown-ref replay/cleanup evidence. The gateway fixture still has disposable tmpfs. Operation fencing/native epoch/provenance and reviewed cleanup must precede any future automatic settlement. The user reports the Hetzner Git filesystem is not provisioned/known; kernel hard quota provisioning/enforcement, physical disk reserve and the other G2/G5 prerequisites remain pending. Normal Git remains disabled. #38/#41 stay open / In Progress. Advisor runtime was unavailable; root owns the scoped verification. The follow-up PR awaits review and is not merged by this task.
