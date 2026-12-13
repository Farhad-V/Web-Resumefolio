# I38-T02b — Isolated HTTPS/PAT transport fixture

Date: 2026-12-01. Continuation of the [native backend checkpoint](../../05-Agile-Iterative-Development/Sprints/Sprint-04/Evidence/I38-T02a.md), merged in PR #76 as `5a0c4c7b66ad27ddca1864d2d96cfa5a1e3ccd6a`. This is a test harness contract, not production ingress Design approval or Git enablement.

## Runtime and trust boundary

`Application/compose.git-spike.yaml` is standalone. The helper uses a separate `<local-project>-git` Compose project with an internal network, no published ports, application networks, host source/store mounts, application keys, databases or persistent volumes. The server and client have distinct numeric UIDs (10001/10002), read-only roots, separate private 64-MiB tmpfs work directories, memory/PID limits, dropped capabilities and no privilege escalation. `down` removes both containers/network and their ephemeral state.

The dedicated image adds Python only to this fixture, not to the Laravel apps or host. Its pinned PHP base matches the existing Debian base; Git/Python/OpenSSL come from that image's Debian repositories. The Python standard-library HTTP server is explicitly test-only: [Python documents that it is not recommended for production](https://docs.python.org/3/library/http.server.html).

The server creates a one-day synthetic CA and a separately signed server certificate with only `DNS:git-server` SAN. Private keys remain in server tmpfs. The client receives only the CA certificate and synthetic PATs over captured container-exec stdin/stdout, not host files, URLs, Compose environment or native Git arguments. Native Git verifies CA and hostname; untrusted CA and wrong-host alias cases must fail with certificate errors. No verification bypass is configured.

## Selected fixture protocol

Only `/git/<fixed-repository-UUID>.git/info/refs?service=git-upload-pack|git-receive-pack` GET and the matching `git-upload-pack|git-receive-pack` POST paths are admitted. Unknown/dumb/traversal/alternate entries are unavailable. Methods and POST content types are fixed. The fixture accepts declared bodies at most 1 MiB and denies unknown/chunked receipt; these are deliberately small fixture limits, not the selected production 64-MiB receiving policy. It tests the installed backend's default protocol, not protocol-v2 completeness or every standard-client pack behavior.

Basic credentials use fixed username `git` and a random 32-byte PAT. The server stores only SHA-256 token digests with synthetic repository, read/write, expiry and revocation metadata. Tokens last one hour in this fixture, except deliberately expired/revoked cases. A fixed synthetic current-policy record supplies account active/entitled, read/write grant and authority-availability states. Every discovery/service request rereads it before invoking Git. Browser/OAuth/JWT-like strings confer no PAT authority. This file is a test double for the authority boundary: it is **not Core status, a Forge credential repository, an issuer-bound real actor, a production PAT lifecycle or a claim that those integrations exist**.

Fixture control is container-exec only, with no HTTP setup/admin endpoint. Serial control phases change authority between operations, compare backend invocation counters and check unchanged native refs. This demonstrates denial before starting the backend under the synthetic state; it does not demonstrate revocation during a running receive or a concurrent grant/ref race.

## Native process and ref policy

The server maps only the fixed repository ID to its known private bare repository. It constructs a clean Git environment from a fixed allowlist, including its own CGI identity; client headers cannot supply paths, identity or environment. Native Git executes under a timeout, address-space/file-size/descriptor limits and bounded output file. Application secrets never enter the fixture, and no shell command is built from an HTTP value. Output/paths/Authorization/native stderr are not logged.

The repository explicitly disables dumb files and enables the selected Smart services only behind the fixture's admission checks. It is not served as static files. `core.hooksPath` points to immutable image-owned fixture hooks outside the repository. A deliberately planted repository-local hook must never execute. The controlled pre-receive hook permits only main/topic branch refs, denies deletion, and verifies nonzero old commits are ancestors of new commits using the receive quarantine environment. Native deny-non-fast-forward/delete settings add the same guards. Tests inspect remote refs after denied force/deletion/forbidden-ref updates and an explicitly requested atomic mixed push; there is no claim of general SQL/Git atomicity or atomicity for arbitrary non-atomic pushes.

## Verification and remaining gate work

`./Application/tools/docker-local.ps1 CheckGit` builds and runs this standalone fixture. `Check` runs it after existing unit/static/isolation/SMTP/identity checks, serially. [Executed evidence](../../05-Agile-Iterative-Development/Sprints/Sprint-04/Evidence/I38-T02b.md) records real native clone/fetch/push, exact bytes/ref identities, TLS failures, PAT/read-write denial, current synthetic policy changes and receive restrictions.

Ordinary Forge's native Git guard is unchanged and unconditional. This harness cannot accept production ingress, Core/Forge current authority wiring, application grant/PAT storage, deployed OS-user/secret separation, capacity/aggregate reservations, concurrent ref/quota/grant races, recovery or the combined G2 disposition. Those remain explicit mandatory work for I38-T02/T03 and #39/#20/#41. No application deployment or milestone completion is authorized.
