# I38-T02 — HTTPS clients and signed native admission

Date: 2026-12-01. Base: `9be305426f23ad666f26289cd5dba3def18e1c32` (PR #86).
Candidate: `test/38-https-native-broker`; exact submitted head and hosted CI belong
to the PR. This is an isolated transport test, not production ingress deployment.

## Gap and implementation

The existing HTTPS fixture exercised actual Core status, Forge grants/PATs and
native Git, but its receive path did not call the signed native admission broker.
The new NativeMode adds the existing Forge `/api/git/broker/admit` and `/finish`
receivers and imports the unchanged `quota_broker.Broker` into the fixture gateway.
The native worker remains a separate UID/container, outside the application network,
with no signing key, purpose service credential, TLS key or native journal.

The gateway validates the selected single-main ref command before reserving SQL
capacity. Accepted commands receive an operation-bound signed SQL ticket, enter the
broker journal, execute real native Git in the separate worker and return a signed
receipt to Forge. SQL verification independently checks allocated usage, settled
operations, native bindings and zero outstanding reservation. The fixture removes
only its attributed test rows under the global lock after those checks.

The quota backend is explicitly **TransportBackend**, a controlled readback seam
around the real worker's allocated-block observation. It is not XfsBackend. This
run does not exercise XFS ioctl enforcement, systemd launch fencing, host paths or
the deployed proxy. The old native concurrency and durable-ledger suites still run
separately. Their results must not be relabeled integrated XFS/HTTPS proof.

## Criterion and risk matrix

| Criterion / risk | Executable observation | Result |
| --- | --- | --- |
| GIT-D03-AC01 / selected client transfer | Real HTTPS clone, fetch and exact seed/pushed commit and byte comparisons | Pass in matching-source local run |
| GIT-D03-AC02 / pull | Real `pull --ff-only`; HEAD and working tree equal pushed commit/bytes | Pass in matching-source local run |
| GIT-D03-AC03 / allowed and rejected push | Fast-forward main accepted; deletion, forbidden ref, mixed atomic update and non-fast-forward denied; retained refs checked | Pass in matching-source local run |
| GIT-D02-AC01/02 / resource authority | Read PAT can retrieve but cannot receive; wrong owner, missing/forged/expired/revoked credential and alternate path/header denials | Pass in matching-source local run |
| GIT-D02-AC03 / changed authority | Current read/write grant, active status, entitlement and Core availability changes deny safely; a live PAT is read before owner revocation and then denied | Pass in matching-source local run |
| TLS | Untrusted CA and wrong hostname rejected specifically as certificate failures; allowed client validates fixture CA | Pass in matching-source local run |
| Receiving bounds | Declared oversized body, unsupported chunking, method and media-type denial before native execution | Pass in matching-source local run |
| Native admission and accounting | Two signed receive operations, independently observed allocated bytes, authenticated settlement and no outstanding reservation | Pass in matching-source local run |
| Secret isolation | Actual native-hook UID, capabilities, no-new-privileges, environment and private application/gateway canary checks | Pass in matching-source local run |
| Transport failures | Five focused tests: signed round trip, disallowed ref before reserve, concurrent rejection, wrong binding without launch, native loss retains uncertainty | 5 passed; controlled collaborators |

## Execution and limitations

Commands: guarded local `Application/tools/docker-local.ps1 Up`, then `Check`; Linux
`python3 -m unittest discover -s host-storage/tests -p 'test_*.py'` with the Docker
directory mounted read-only in a networkless, capability-free bounded container.
No live host operation, public route enablement or application source change is
part of this candidate. All generated tokens/keys are fixture-only and travel
through private mounts or stdin; evidence contains labels/counts only.

An initial Windows unit-test invocation could not load the Linux broker dependency;
the Linux container is the required environment. The first local integration run
passed the signed admission/transfer and policy cases, then failed at the newly
added pre-revocation PAT check because its PHP fixture image predated that setup
change. That run was not counted as a pass. Attributed teardown completed; the
image was rebuilt before rerunning with matching sources.

The matching-source native matrix passed 122 labeled client checks plus four SQL
verification checks. The real owner revocation control passed 20 checks. Full local
and exact-head hosted results are attached to the PR after execution; they are not
established by writing this record. The Linux suite passed 63 methods in total.

**Acceptance disposition:** the isolated client matrix is submitted for review.
I38-T03/G2 remains open for the actual host adapter/proxy, full containment and
combined resource/policy evidence. #38/#41 stay In Progress; public Git stays
disabled. Neither a controlled quota seam nor this document closes those gates.
