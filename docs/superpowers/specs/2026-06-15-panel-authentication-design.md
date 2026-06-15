# Panel Authentication (PNL-05) — Design

Status: approved (brainstorming) · Date: 2026-06-15 · PRD refs: PNL-05, AUT-01/02

## Summary

Add login/authentication to the Atrium admin panel as a **thin ergonomic layer
over Symfony Security**. The host's Symfony firewall does all real authentication
(credential verification, sessions, remember-me, OAuth/LDAP/SSO). Atrium
contributes only what a *panel* needs — a themed login screen, a user menu +
logout, a secure-by-default access guard, and a current-user accessor — and every
piece **degrades gracefully when `symfony/security-*` is not installed** (the
panel still boots open for local dev).

This is the idiomatic, maximally flexible choice: any Symfony authenticator works
unchanged; Atrium never reinvents Security and never leaks a required dependency
into core.

## Decisions (from brainstorming)

1. **Positioning:** thin layer over Symfony Security (delegate all real auth).
2. **Identity:** optional `AtriumUser` contract with a safe fallback to
   `UserInterface::getUserIdentifier()` (no required coupling, no config closures).
3. **Scope (all four in):** themed login screen, user menu + logout,
   require-auth default + docs, hide nav the user cannot see.
4. **Guard default:** secure-by-default, auto-detected — require an authenticated
   user *when a firewall/Security is present*; inert when Security is not
   installed so the panel never bricks.

## Non-negotiables honored

- **No hard dependency on Security in core.** `symfony/security-core` /
  `security-http` stay in `require-dev` + `suggest`. The panel boots without them.
- **Server-driven, no separate API.** Login is a plain themed form posting to
  Symfony `form_login`; no JS framework, no JSON API.
- **No Doctrine types in core.** Identity flows through Symfony `UserInterface`
  and the optional `AtriumUser` contract only.
- **Dependencies point downward.** The new `Atrium\Security\` seam is consumed by
  the panel shell/controller; it does not depend sideways on builder packages.

## Components — new `Atrium\Security\` seam

### `AtriumUser` (interface — public API)
Optional contract a host's User *may* implement:

```php
interface AtriumUser
{
    public function getDisplayName(): string;
    public function getAvatarUrl(): ?string;
}
```

Nothing is required of the host. Implementing it just gives a nicer user menu.

### `CurrentUser` (accessor — `@internal`)
Wraps Symfony's `Security` helper, injected as `?Security` (null when Security is
absent). Surface:

- `isAuthenticated(): bool`
- `getUser(): ?UserInterface`
- display name / avatar resolution: **if the user implements `AtriumUser`, use
  it; otherwise fall back to `getUserIdentifier()`** (avatar → null).

Surfaced to templates as a `user` nav-context key, not as a class.

### `LoginController` + `atrium_login` route
- Path: `%atrium.path_prefix%/login`.
- Renders themed `@Atrium/security/login.html.twig`: identifier + password +
  CSRF token (`authenticate`) + last-error / last-username via
  `AuthenticationUtils`. Posts to itself as `form_login`'s `check_path`.
- Template is overridable (`atrium.security.login_template`).
- **Degrades:** when Security is not wired / `AuthenticationUtils` is unavailable,
  renders a "configure a firewall" notice instead of erroring; route can be
  disabled via `atrium.security.login_route_enabled: false`.

### `atrium_logout` route
A declared route the firewall intercepts (host sets `logout.path: atrium_logout`).
The user menu links to it; Symfony performs the actual logout.

### `PanelAccessGuard` (request subscriber)
Scoped to Atrium routes. **Secure-by-default, auto-detected:**

- If Security is present **and** `require_authentication` (default `true`) **and**
  there is no authenticated user → throw `AccessDenied` (the firewall's entry
  point redirects to login). The login route itself is excluded.
- If Security is **not** installed → inert (no-op).
- Escape hatch: `atrium.security.require_authentication: false`.

This is belt-and-suspenders on top of the host's `access_control`, so a host that
forgets `access_control` over `/admin` is not left wide open.

### User menu UI
A block in `templates/admin/layout.html.twig`: avatar / display name + logout
link, shown only when authenticated (driven by the `user` nav context).

## Config surface (`atrium.security`)

- `require_authentication` (bool, default `true`)
- `login_route_enabled` (bool, default `true`)
- `login_template` (string|null, override the login template)

The firewall, user providers, and authenticators live in the host's
`security.yaml` — not in Atrium config.

## Authorization wiring (connect + document, not rebuild)

Nav already filters by `canAccess()` (see `AdminController::panel()`); the page
boundary already calls `denyUnless(...->canViewAny()/canEdit()/...)`. This work
**connects those existing hooks to the real authenticated user** and documents
the pattern: the host overrides `canViewAny()`/`canCreate()`/`canEdit()`/… using
Symfony voters / `isGranted`. Authorization stays **default-open** (host opts in);
authentication is the secure-by-default part. Net new authorization code is
minimal.

## Data flow

```
GET /admin/*
  → PanelAccessGuard: authenticated?  ── no ──▶ AccessDenied
        │ yes                                      │
        ▼                                          ▼ firewall entry_point
   AdminController renders shell              redirect → atrium_login
   · user menu from CurrentUser                    │
   · nav filtered by canAccess()/voters       themed login form
        │                                          │ host form_login authenticates
   logout link → atrium_logout ◀───────────────────┘
        → firewall clears session
```

## Error handling / degradation

- **No Security installed:** guard inert, login route shows a config notice (or is
  disabled), user menu hidden, panel boots open (dev).
- **Bad credentials:** error surfaced in the themed template via
  `AuthenticationUtils`.
- **`AtriumUser` not implemented:** display falls back to the user identifier;
  avatar omitted.

## Testing

Functional (test kernel **with** a firewall + in-memory user):
- anonymous request to `/admin` redirects to the login page;
- login page renders with a CSRF token;
- bad credentials show the error;
- authenticated user reaches the panel and the user menu shows the display name;
- logout works;
- a resource with `canViewAny()`/`canAccess()` denied disappears from the nav.

Functional (test kernel **without** Security): panel boots open, guard is inert,
no user menu.

Unit: `CurrentUser` identity resolution — `AtriumUser` contract vs. fallback to
`getUserIdentifier()` vs. null `Security`.

## Public surface & docs

- **New public API:** `Atrium\Security\AtriumUser`; config keys `atrium.security.*`;
  routes `atrium_login` / `atrium_logout`.
- **Integration guide (new module `docs/integration-guide/security/`):**
  - `authentication.md` — copy-paste `security.yaml` recipe (firewall pointing at
    `atrium_login` / `atrium_logout`, a user provider), login/logout wiring,
    the `AtriumUser` contract, the guard config keys, and the SSO/custom-firewall
    note (just point your own firewall at the panel).
  - `authorization.md` — the voter-backed `can*()` hooks on `AdminResource`.
- Flag PNL-05 / AUT in `CHANGELOG.md`; update PRD Phase 4 status.

## Out of scope (YAGNI)

No shipped User entity, no registration / password reset, no 2FA / magic-link, no
user-management CRUD. These are the host app's or a future plugin's job — the
firewall delegation keeps them all possible without Atrium owning them.

## Process note

After the implementation plan is written, spawn a dedicated review agent to
review the plan before execution (requested by the user).
