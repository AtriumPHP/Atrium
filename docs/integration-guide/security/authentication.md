# Authentication

> Wire Symfony Security to the Atrium panel — protect every panel route with a
> firewall, use the built-in themed login page, and optionally surface a
> display name and avatar in the user menu.

## When to use

Atrium ships **secure by default**: a `PanelAccessGuard` (an event subscriber)
checks that a user is authenticated on every panel route. Enable it by adding a
Symfony firewall over `/admin` in the host app. No Atrium-specific security
abstraction is required — any standard Symfony setup (entity provider,
`InMemoryUser`, or a custom authenticator) works.

If your host app already has a firewall that covers the panel, the guard picks it
up automatically. Reach for the per-resource hooks in
[Authorization](authorization.md) when you need finer-grained control over which
records and actions a user may access.

> **No Security component?** The panel boots open and the guard is wholly inert —
> nothing breaks. Never run a panel without a firewall in production; the open
> mode is a convenience for local development only.

## Example

### `config/packages/security.yaml`

```yaml
security:
    providers:
        # Replace with your entity provider for a real app.
        app_user_provider:
            entity:
                class: App\Entity\User
                property: email

    firewalls:
        # Allow the login page (and the logout route) anonymously.
        # Must come before the `main` firewall.
        dev:
            pattern: ^/(_(profiler|wdt)|css|images|js)/
            security: false

        main:
            lazy: true
            provider: app_user_provider
            form_login:
                login_path: atrium_login      # Atrium's built-in login route
                check_path: atrium_login      # form posts back to the same route
                enable_csrf: true
            logout:
                path: atrium_logout           # Atrium's built-in logout route
                target: atrium_login          # redirect here after logout

    access_control:
        # Public: the login page must remain accessible before authentication.
        - { path: ^/admin/login, roles: PUBLIC_ACCESS }
        # Require a role for every other panel URL.
        - { path: ^/admin, roles: ROLE_ADMIN }
        # The panel's tables and forms post here, outside the panel prefix. Narrow
        # this rule if the app also has Live Components on public pages.
        - { path: ^/_components, roles: ROLE_ADMIN }
```

Adjust `ROLE_ADMIN` to whatever role your app assigns to panel users. If your
panel lives at a different prefix (see
[Customising the panel](../panel/customization.md#changing-the-url-the-panel-lives-at)),
update the paths accordingly.

### Entity user with `AtriumUser`

```php
namespace App\Entity;

use Atrium\Security\AtriumUser;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
class User implements UserInterface, PasswordAuthenticatedUserInterface, AtriumUser
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private int $id;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    #[ORM\Column]
    private string $displayName;

    #[ORM\Column(nullable: true)]
    private ?string $avatarUrl = null;

    // … constructor, getters, setters …

    // -- UserInterface ----------------------------------------------------------

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return ['ROLE_ADMIN'];
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function eraseCredentials(): void {}

    // -- AtriumUser (optional) --------------------------------------------------

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function getAvatarUrl(): ?string
    {
        return $this->avatarUrl;
    }
}
```

Implementing `AtriumUser` is **optional**. When absent, the panel falls back to
the Symfony user identifier (e.g. the email address) in the user menu.

## Custom authenticator / SSO

Any Symfony authenticator works — point your firewall at the panel and Atrium
defers to it. The built-in `atrium_login` route and its themed form are an
opt-in convenience for apps using Symfony's `form_login`. You can:

- **Use your own login page:** set `login_route_enabled: false` in
  `atrium.security` and point `form_login.login_path` / `check_path` at your
  own route.
- **Use SSO or an API token authenticator:** configure the firewall accordingly;
  Atrium's panel routes are just Symfony routes — the guard fires after the
  firewall populates the token.
- **Use the themed page but override its template:** set `login_template` to a
  Twig template path that extends `@Atrium/security/login.html.twig`.

## API reference

### `atrium.security` config keys

| Key | Type | Default | Description |
| --- | --- | --- | --- |
| `require_authentication` | `bool` | `true` | Require an authenticated user on panel routes when Security is installed. Set to `false` only in development. |
| `login_route_enabled` | `bool` | `true` | Serve the built-in themed login page at `atrium_login`. Disable when you provide your own login screen. |
| `login_template` | `string\|null` | `null` | Override the Twig template rendered for the login page (e.g. `security/my_login.html.twig`). `null` uses the bundled template. |

Example — disable the built-in login page when using a custom SSO flow:

```yaml
# config/packages/atrium.yaml
atrium:
    security:
        login_route_enabled: false
```

### Routes

| Route | Path | Purpose |
| --- | --- | --- |
| `atrium_login` | `/admin/login` | Renders the login form (GET) and handles the `form_login` credential check (POST). Point your firewall's `login_path` and `check_path` here. |
| `atrium_logout` | `/admin/logout` | Intercepted by the Symfony firewall's logout listener; point your firewall's `logout.path` here. |

Both routes are declared before the parametric resource routes so they are
matched first and the `{slug}` catch-all never shadows them.

### `Atrium\Security\AtriumUser` interface

| Method | Returns | Description |
| --- | --- | --- |
| `getDisplayName(): string` | `string` | Human-friendly name shown in the panel's user menu. |
| `getAvatarUrl(): ?string` | `?string` | Absolute URL to an avatar image. Return `null` to show initials or no image. |

Implementing this interface is optional. The panel works with any
`UserInterface` implementation; `AtriumUser` is only consulted to enrich the
user menu.

### `PanelAccessGuard`

`@internal`. An event subscriber that runs at `KernelEvents::REQUEST` priority 6
(after the firewall, before the controller) and throws `AccessDeniedException`
when no user is authenticated on a panel route. The host firewall's entry point
handles the redirect to the login page. It is wholly inert when Security is not
installed or when `require_authentication` is `false`.

When your firewall's `access_control` already covers `^/admin` (as in the recipe
above), that rule redirects anonymous users first and the guard never fires — the
guard is then a **backstop** that keeps the panel closed even if a firewall is
present but its `access_control` is missing or misscoped. It is not a replacement
for `access_control`; configure both.

## Degradation

When `symfony/security-bundle` is **not installed** the panel boots open: the
`PanelAccessGuard` is not registered, the user menu is absent, and the login /
logout routes are still declared (so a misconfigured firewall that expects them
won't break routing). This is intentional for local development; never ship the
panel without a firewall in production.

## See also

- [Authorization](authorization.md) — per-resource and per-record access gates
- [Customising the panel](../panel/customization.md) — `path_prefix` and the
  panel URL
- [Resources](../resources/overview.md) — `AdminResource` and the full hook
  reference
