# I11 private workspace shell

Sprint 05, #11. Base: Sprint 04 merge `44628e1de4c6f61604742823c93c7528ed41ca19`.
This slice extends the existing English Core workspace and its slate/white visual
system. It does not implement #12 resume editing, #13 media, application tracking
or deployed ProjectForge integration.

The owner's subsequent light/dark-mode instruction adds both palettes to current
Core pages and the Forge entry page. Global Appearance controls and semantic color
tokens replace fixed white/slate surface/action classes. Each independent app has
its own local theme component, head initializer and storage key. A saved explicit
choice wins; otherwise the OS preference applies. Read/write storage exceptions
are contained, with an in-memory current-page choice. Same-app storage events
update other tabs; system changes do not replace a saved explicit choice. No auth
cookie, token, resource grant or profile content is stored by this feature.

## Server contract and authority

`/workspace` and the allowlisted `/workspace/{section}` routes retain current
account/session and second-factor middleware, encrypted Inertia history and private
no-store responses. `ShareWorkspace` runs only after those admission checks. It
shares the current account's label, administrator-duty flag and Forge navigation
state, never a User model, credential, session record or professional content.
Public responses reset that context to null. The context is always included even
on partial Inertia reloads so refreshed role/entitlement changes cannot leave old
navigation props behind. All actual resource actions retain their own policies;
menu visibility never grants access.

The dashboard looks up a profile only through the current owner's binary ID. It
returns a count and `empty`, `ready` or `unavailable`, with no profile text/IDs or
another owner's fallback. Missing profile is unavailable, not zero records.
Unimplemented sections name their actual unavailable state and offer an existing
safe navigation action; they contain no fabricated lists/counts or mutating action.

## ProjectForge navigation

Optional `PROJECTFORGE_WEB_URL` is an explicitly configured browser origin. Only
an absolute HTTPS URL with host, no credentials/query/fragment and no path beyond
`/` is accepted. Its host must differ from both the request host and configured
Core host (case/trailing-dot normalized); another port is not a separate host.
Deployment must retain host-only, independent application cookie configuration.
Unentitled users receive no destination even if configured.
Entitled users with no valid destination receive `unavailable`; otherwise the link
is available for navigation. This is not a remote health/SSO/session/permission
claim. It opens a new tab with noopener/noreferrer/no-referrer and no Core tokens,
return URL, cookie copying or browser service bearer. Forge must independently
authenticate and authorize every resource under #39/#20.

## Shared interaction

The shell is an Inertia persistent layout for workspace, profile, account,
two-factor and administrator pages. It wraps each page's existing main landmark;
there are no nested mains. Public authentication pages retain their existing layout.
An administrator completing initial factor setup receives no admitted shell yet.

Wide screens use persistent section navigation; narrow screens use native details/
summary disclosure. Both have visible current-page semantics, natural keyboard
order and labelled destinations. The skip link and successful page navigation move
focus to the content region. Controls have visible focus, navigation targets at
least 44 CSS pixels, readable wrapping and no fixed text-height truncation. No
overlay/sticky element obscures focus.

A pending visit exposes aria-busy on content and a live loading message outside
that busy subtree. Sign-out is disabled during an outstanding visit. Network or
non-Inertia HTTP failure retains the current view, names the unconfirmed response
and offers a GET reload; it does not claim a save/sign-out/external effect completed
or automatically repeat a mutation. Server authority is checked again on reload.

English interface language is distinct from later manually authored EN/DE material.
No translation selector or unsupported language behavior is implied.

See [execution evidence](../../05-Agile-Iterative-Development/Sprints/Sprint-05/Evidence/I11-T01.md).
