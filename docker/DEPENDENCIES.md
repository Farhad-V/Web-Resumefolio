# Dependency review - local setup

Both applications have separate, identical-version Composer/npm lock graphs. Review uses upstream license metadata and retained installed notices, not a legal-compliance declaration.

| Graph per application | Declared license families | Missing declarations |
| --- | --- | --- |
| 114 Composer packages (including development) | MIT 82; BSD-3-Clause 29; BSD/GPL alternatives 2; Apache-2.0 1 | 0 |
| 113 npm entries (including optional platforms) | MIT 89; 0BSD 2; ISC 5; Apache-2.0 3; BlueOak-1.0.0 1; MPL-2.0 12; BSD-3-Clause 1 | 0 |

Nette schema/utils declare BSD/GPL alternatives. MPL entries are Lightning CSS and its optional platform build tools; their source is unmodified. Composer vendor notices remain in local images; frontend tool licenses remain in dependency distributions. Application licensing and release notice/distribution obligations are not decided by this setup review. Preserve upstream notices and reassess changed packages before release.

Local capture tool: Mailpit v1.34.0 (upstream MIT), pinned image digest. Application Composer/npm graphs are unchanged.

I41-T02 explicitly installs the existing Debian coreutils/util-linux runtime tools used for env/timeout/flock/prlimit. Their distribution notices remain under /usr/share/doc in the image; no tool source is modified. Application Composer/npm graphs are unchanged. Native resource wrappers require Linux and fail closed when tools are absent. This does not assert production Git/PDF workload or release-distribution acceptance.
