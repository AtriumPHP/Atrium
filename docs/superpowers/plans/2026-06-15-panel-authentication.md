# Panel Authentication (PNL-05) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add login/authentication to the Atrium panel as a thin, optional layer over Symfony Security — themed login screen, user menu + logout, a secure-by-default access guard, and a current-user accessor — degrading gracefully when Security is not installed.

**Architecture:** A new `Atrium\Security\` seam. `CurrentUser` wraps Symfony's `Security` helper (injected `?Security`, null when absent). `AtriumUser` is an optional identity contract with a fallback to `getUserIdentifier()`. `PanelAccessGuard` (a `kernel.request` subscriber) enforces authentication on `atrium_*` routes only when Security is present and `require_authentication` is on. `LoginController` renders a themed form wired to Symfony `form_login`; logout is a firewall-intercepted route. The host's firewall does all real authentication.

**Tech Stack:** PHP 8.4, Symfony 8.1 (FrameworkBundle, SecurityBundle/security-core/security-http — optional), Twig, PHPUnit, PHPStan (max), PHP-CS-Fixer (Symfony ruleset).

**Spec:** `docs/superpowers/specs/2026-06-15-panel-authentication-design.md`

---

## File Structure

**Create:**
- `src/Security/AtriumUser.php` — optional public identity contract.
- `src/Security/CurrentUser.php` — `@internal` accessor over `?Security`.
- `src/Security/PanelAccessGuard.php` — `@internal` `kernel.request` subscriber.
- `src/Controller/LoginController.php` — renders the themed login form.
- `src/Controller/LogoutController.php` — firewall-intercepted stub.
- `templates/admin/security/login.html.twig` — themed login page.
- `tests/Security/CurrentUserTest.php` — unit tests for identity resolution.
- `tests/Security/PanelAccessGuardTest.php` — unit tests for the guard.
- `tests/Functional/SecuredTestKernel.php` — test kernel WITH a firewall + in-memory user.
- `tests/Functional/SecurityFlowTest.php` — end-to-end auth functional tests.
- `tests/Functional/Fixtures/Security/DisplayNameUser.php` — fixture user implementing `AtriumUser` (unit-level).
- `docs/integration-guide/security/authentication.md`
- `docs/integration-guide/security/authorization.md`

**Modify:**
- `src/AtriumBundle.php` — add the `security` config node; set params; register `CurrentUser`/guard via services.php.
- `config/services.php` — wire `CurrentUser`, `PanelAccessGuard`, `LoginController`, `LogoutController`; pass `CurrentUser` to `AdminController`.
- `config/routes.php` — add `atrium_login` / `atrium_logout` BEFORE the `atrium_page` catch-all.
- `src/Controller/AdminController.php` — accept `CurrentUser`; add a `user` key to the `panel()` context.
- `templates/admin/layout.html.twig` — render the user menu + logout in the sidebar footer.
- `tests/Functional/PanelTest.php` — add the no-Security degradation assertion (guard inert, panel open).
- `composer.json` — add `symfony/security-bundle` to `require-dev` + a `suggest` line.
- `CHANGELOG.md`, `docs/PRDs/PRD.md` — flag PNL-05/AUT.

---

## Task 1: `AtriumUser` contract + `CurrentUser` accessor (pure unit)

**Files:**
- Create: `src/Security/AtriumUser.php`
- Create: `src/Security/CurrentUser.php`
- Create: `tests/Functional/Fixtures/Security/DisplayNameUser.php`
- Test: `tests/Security/CurrentUserTest.php`

- [ ] **Step 1: Write the `AtriumUser` interface**

`src/Security/AtriumUser.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Security;

/**
 * Optional identity contract. A host's User MAY implement this to give the panel
 * shell a friendly display name and avatar. Implementing it is never required:
 * {@see CurrentUser} falls back to the Symfony user identifier when absent.
 *
 * Public API (PNL-05).
 */
interface AtriumUser
{
    /** Human-friendly name shown in the panel's user menu. */
    public function getDisplayName(): string;

    /** Absolute URL to an avatar image, or null to show initials/none. */
    public function getAvatarUrl(): ?string;
}
```

- [ ] **Step 2: Write the failing unit test**

`tests/Security/CurrentUserTest.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Security;

use Atrium\Security\CurrentUser;
use Atrium\Tests\Functional\Fixtures\Security\DisplayNameUser;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class CurrentUserTest extends TestCase
{
    public function testUnauthenticatedWhenNoSecurity(): void
    {
        $current = new CurrentUser(null);

        self::assertFalse($current->isAuthenticated());
        self::assertNull($current->getUser());
        self::assertNull($current->getDisplayName());
        self::assertNull($current->getAvatarUrl());
    }

    public function testUnauthenticatedWhenSecurityHasNoUser(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(null);

        self::assertFalse((new CurrentUser($security))->isAuthenticated());
    }

    public function testFallsBackToUserIdentifier(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('alice', null));

        $current = new CurrentUser($security);

        self::assertTrue($current->isAuthenticated());
        self::assertSame('alice', $current->getDisplayName());
        self::assertNull($current->getAvatarUrl());
    }

    public function testUsesAtriumUserContractWhenImplemented(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(new DisplayNameUser('Alice Doe', 'https://x/a.png'));

        $current = new CurrentUser($security);

        self::assertSame('Alice Doe', $current->getDisplayName());
        self::assertSame('https://x/a.png', $current->getAvatarUrl());
    }
}
```

`tests/Functional/Fixtures/Security/DisplayNameUser.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Security;

use Atrium\Security\AtriumUser;
use Symfony\Component\Security\Core\User\UserInterface;

final class DisplayNameUser implements UserInterface, AtriumUser
{
    public function __construct(
        private readonly string $displayName,
        private readonly ?string $avatarUrl = null,
    ) {
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function getAvatarUrl(): ?string
    {
        return $this->avatarUrl;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->displayName;
    }
}
```

- [ ] **Step 3: Run the test to verify it fails**

Run: `composer test -- --filter CurrentUserTest`
Expected: FAIL — `Atrium\Security\CurrentUser` not found.

- [ ] **Step 4: Implement `CurrentUser`**

`src/Security/CurrentUser.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Security;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Reads the currently authenticated user for the panel shell, decoupled from any
 * concrete User class. Wraps Symfony's Security helper, which is injected as null
 * when the Security component is not installed — so the panel boots open in dev.
 *
 * @internal Not part of the public API; the public contract is {@see AtriumUser}.
 */
final readonly class CurrentUser
{
    public function __construct(private ?Security $security = null)
    {
    }

    public function isAuthenticated(): bool
    {
        return null !== $this->getUser();
    }

    public function getUser(): ?UserInterface
    {
        return $this->security?->getUser();
    }

    public function getDisplayName(): ?string
    {
        $user = $this->getUser();

        if (null === $user) {
            return null;
        }

        return $user instanceof AtriumUser ? $user->getDisplayName() : $user->getUserIdentifier();
    }

    public function getAvatarUrl(): ?string
    {
        $user = $this->getUser();

        return $user instanceof AtriumUser ? $user->getAvatarUrl() : null;
    }
}
```

- [ ] **Step 5: Run the test to verify it passes**

Run: `composer test -- --filter CurrentUserTest`
Expected: PASS (4 tests).

- [ ] **Step 6: Run PHPStan + CS on the new files**

Run: `composer phpstan && composer cs`
Expected: no errors. (If CS rewrites the fixture, accept its formatting.)

- [ ] **Step 7: Commit**

```bash
git add src/Security/AtriumUser.php src/Security/CurrentUser.php tests/Security/CurrentUserTest.php tests/Functional/Fixtures/Security/DisplayNameUser.php
git commit -m "PNL-05: AtriumUser contract + CurrentUser accessor"
```

---

## Task 2: Security config node + params + service wiring

**Files:**
- Modify: `src/AtriumBundle.php:37-51` (config), `:95-100` (params/type)
- Modify: `config/services.php` (register `CurrentUser`)
- Test: `tests/Functional/SecurityConfigTest.php` (Create)

- [ ] **Step 1: Write the failing test**

`tests/Functional/SecurityConfigTest.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Atrium\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SecurityConfigTest extends KernelTestCase
{
    public function testSecurityParamsHaveSecureDefaults(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        self::assertTrue($container->getParameter('atrium.security.require_authentication'));
        self::assertTrue($container->getParameter('atrium.security.login_route_enabled'));
        self::assertNull($container->getParameter('atrium.security.login_template'));
    }

    public function testCurrentUserIsRegisteredAndInertWithoutSecurity(): void
    {
        self::bootKernel();
        // AtriumTestKernel has no SecurityBundle: the Security helper is absent,
        // so CurrentUser reports no authenticated user but is still wired.
        $current = self::getContainer()->get(CurrentUser::class);

        self::assertInstanceOf(CurrentUser::class, $current);
        self::assertFalse($current->isAuthenticated());
    }
}
```

Note: `CurrentUser` must be `public()` in services.php for `->get()` in the test.

- [ ] **Step 2: Run the test to verify it fails**

Run: `composer test -- --filter SecurityConfigTest`
Expected: FAIL — unknown parameter `atrium.security.require_authentication`.

- [ ] **Step 3: Add the `security` config node**

In `src/AtriumBundle.php`, inside `configure()`, add a `security` child after the `brand` node (before the closing `->end()->end()`):

```php
                ->arrayNode('security')
                    ->info('Panel authentication behaviour (thin layer over Symfony Security).')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('require_authentication')
                            ->info('Require an authenticated user for panel routes when a firewall is present.')
                            ->defaultTrue()
                        ->end()
                        ->booleanNode('login_route_enabled')
                            ->info('Whether the built-in themed login page is served.')
                            ->defaultTrue()
                        ->end()
                        ->scalarNode('login_template')
                            ->info('Override template for the login page (defaults to the bundled one).')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
```

- [ ] **Step 4: Set params + update the config type in `loadExtension`**

In `src/AtriumBundle.php`, change the `loadExtension` docblock type and add params. Replace:

```php
    /**
     * @param array{path_prefix: string, brand: string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter('atrium.path_prefix', $config['path_prefix']);
        $builder->setParameter('atrium.brand', $config['brand']);
```

with:

```php
    /**
     * @param array{
     *     path_prefix: string,
     *     brand: string,
     *     security: array{require_authentication: bool, login_route_enabled: bool, login_template: string|null}
     * } $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter('atrium.path_prefix', $config['path_prefix']);
        $builder->setParameter('atrium.brand', $config['brand']);
        $builder->setParameter('atrium.security.require_authentication', $config['security']['require_authentication']);
        $builder->setParameter('atrium.security.login_route_enabled', $config['security']['login_route_enabled']);
        $builder->setParameter('atrium.security.login_template', $config['security']['login_template']);
```

- [ ] **Step 5: Register `CurrentUser` in `config/services.php`**

Add the imports near the top of `config/services.php`:

```php
use Atrium\Security\CurrentUser;
```

Add the service registration before the `AdminController` block. The Security
helper is injected only if the Security component is installed — `ignoreOnInvalid()`
(the convention already used for `DataProviderInterface` at `config/services.php:68`)
omits the argument when the service is absent, so the `?Security $security = null`
default applies.

> **Autoload note (degradation):** `CurrentUser` keeps a `use
> Symfony\Bundle\SecurityBundle\Security;` and a `?UserInterface` return type. This
> is safe when `symfony/security-*` is NOT installed: PHP does not autoload classes
> named only in `use` statements or in nullable type hints when `null` is the value
> passed/returned. `CurrentUser` must stay **always-registered** (the shell depends
> on it), so it is not moved behind a conditional import like `config/doctrine.php`.
> The production-without-Security path relies on these PHP semantics, not on the
> package being present.

```php
    $services->set(CurrentUser::class)
        ->args([service('security.helper')->ignoreOnInvalid()])
        ->public();
```

- [ ] **Step 6: Run the test to verify it passes**

Run: `composer test -- --filter SecurityConfigTest`
Expected: PASS (2 tests).

- [ ] **Step 7: Run the full suite + gates (config change is global)**

Run: `composer test && composer phpstan && composer cs`
Expected: all green.

- [ ] **Step 8: Commit**

```bash
git add src/AtriumBundle.php config/services.php tests/Functional/SecurityConfigTest.php
git commit -m "PNL-05: atrium.security config node + CurrentUser service"
```

---

## Task 3: `PanelAccessGuard` request subscriber

**Files:**
- Create: `src/Security/PanelAccessGuard.php`
- Modify: `config/services.php`
- Test: `tests/Security/PanelAccessGuardTest.php`

- [ ] **Step 1: Write the failing unit test**

`tests/Security/PanelAccessGuardTest.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Security;

use Atrium\Security\PanelAccessGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class PanelAccessGuardTest extends TestCase
{
    private function event(string $route): RequestEvent
    {
        $request = new Request();
        $request->attributes->set('_route', $route);

        return new RequestEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
    }

    public function testInertWhenSecurityAbsent(): void
    {
        (new PanelAccessGuard(null, true))->__invoke($this->event('atrium_dashboard'));
        $this->expectNotToPerformAssertions();
    }

    public function testInertWhenRequirementDisabled(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(null);

        (new PanelAccessGuard($security, false))->__invoke($this->event('atrium_dashboard'));
        $this->expectNotToPerformAssertions();
    }

    public function testIgnoresNonAtriumRoutes(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(null);

        (new PanelAccessGuard($security, true))->__invoke($this->event('app_home'));
        $this->expectNotToPerformAssertions();
    }

    public function testAllowsLoginRouteWhileAnonymous(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(null);

        (new PanelAccessGuard($security, true))->__invoke($this->event('atrium_login'));
        $this->expectNotToPerformAssertions();
    }

    public function testAllowsAuthenticatedUser(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('a', null));

        (new PanelAccessGuard($security, true))->__invoke($this->event('atrium_dashboard'));
        $this->expectNotToPerformAssertions();
    }

    public function testDeniesAnonymousOnPanelRoute(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(null);

        $this->expectException(AccessDeniedException::class);
        (new PanelAccessGuard($security, true))->__invoke($this->event('atrium_dashboard'));
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `composer test -- --filter PanelAccessGuardTest`
Expected: FAIL — `Atrium\Security\PanelAccessGuard` not found.

- [ ] **Step 3: Implement the subscriber**

`src/Security/PanelAccessGuard.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Security;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Secure-by-default, auto-detected panel guard. On panel routes it requires an
 * authenticated user — but only when the Security component is installed and the
 * `atrium.security.require_authentication` flag is on. When Security is absent it
 * is wholly inert, so a Security-less app still boots the panel open.
 *
 * It runs after the firewall has populated the token (priority below the
 * firewall's), excludes the login/logout routes, and throws AccessDeniedException
 * so the host firewall's entry point performs the redirect to the login page.
 *
 * @internal
 */
final readonly class PanelAccessGuard implements EventSubscriberInterface
{
    private const ALLOWED_ROUTES = ['atrium_login', 'atrium_logout'];

    public function __construct(
        private ?Security $security,
        private bool $requireAuthentication,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (null === $this->security || !$this->requireAuthentication) {
            return;
        }

        if (!$event->isMainRequest()) {
            return;
        }

        $route = $event->getRequest()->attributes->get('_route');

        if (!\is_string($route) || !str_starts_with($route, 'atrium_')) {
            return;
        }

        if (\in_array($route, self::ALLOWED_ROUTES, true)) {
            return;
        }

        if (null === $this->security->getUser()) {
            throw new AccessDeniedException('Authentication is required to access the admin panel.');
        }
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function getSubscribedEvents(): array
    {
        // Priority 6: after Symfony's firewall listener (priority 8) has set the
        // token, before the controller is resolved.
        return [KernelEvents::REQUEST => ['__invoke', 6]];
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `composer test -- --filter PanelAccessGuardTest`
Expected: PASS (6 tests).

- [ ] **Step 5: Register the subscriber in `config/services.php`**

Add the import:

```php
use Atrium\Security\PanelAccessGuard;
```

Add after the `CurrentUser` registration:

```php
    $services->set(PanelAccessGuard::class)
        ->args([
            service('security.helper')->nullOnInvalid(),
            param('atrium.security.require_authentication'),
        ])
        ->tag('kernel.event_subscriber');
```

> **Why `nullOnInvalid()` here (not `ignoreOnInvalid()`):** the guard's nullable
> `?Security` is the FIRST constructor arg, followed by the required
> `bool $requireAuthentication`. `ignoreOnInvalid()` omits the positional slot and
> would shift the `bool` into position 0. `nullOnInvalid()` passes an explicit
> `null` and preserves positions. (Contrast `CurrentUser` / `LoginController`,
> where the optional service is the LAST arg with a `= null` default, so
> `ignoreOnInvalid()` — the codebase convention — is correct there.)

- [ ] **Step 6: Run the gates**

Run: `composer test -- --filter PanelAccessGuardTest && composer phpstan && composer cs`
Expected: all green.

- [ ] **Step 7: Commit**

```bash
git add src/Security/PanelAccessGuard.php config/services.php tests/Security/PanelAccessGuardTest.php
git commit -m "PNL-05: PanelAccessGuard secure-by-default request guard"
```

---

## Task 4: Login + logout routes, controllers, and themed template

**Files:**
- Create: `src/Controller/LoginController.php`, `src/Controller/LogoutController.php`
- Create: `templates/admin/security/login.html.twig`
- Modify: `config/routes.php`, `config/services.php`

- [ ] **Step 1: Add the routes (before the catch-all)**

In `config/routes.php`, add these two routes immediately after the `$prefix` assignment and BEFORE `atrium_dashboard` (so `/admin/login` is not swallowed by `atrium_page`'s `{slug}`):

```php
    // Authentication entry point (PNL-05). Declared before the parametric
    // resource/page routes so `/admin/login` and `/admin/logout` win over the
    // `{slug}` catch-all. `atrium_login` is form_login's login_path + check_path;
    // `atrium_logout` is intercepted by the host firewall's logout listener.
    $routes->add('atrium_login', $prefix.'/login')
        ->controller([\Atrium\Controller\LoginController::class, '__invoke'])
        ->methods(['GET', 'POST']);

    $routes->add('atrium_logout', $prefix.'/logout')
        ->controller([\Atrium\Controller\LogoutController::class, '__invoke']);
```

- [ ] **Step 2: Implement `LogoutController`**

`src/Controller/LogoutController.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Controller;

/**
 * Placeholder for the `atrium_logout` route. When the host firewall declares
 * `logout: { path: atrium_logout }`, Symfony's logout listener intercepts the
 * request before this controller runs. Reaching it means no firewall handled the
 * route — almost always a missing `logout` firewall key.
 *
 * @internal
 */
final class LogoutController
{
    public function __invoke(): never
    {
        throw new \LogicException('The atrium_logout route must be handled by the firewall. Add `logout: { path: atrium_logout }` to your firewall configuration.');
    }
}
```

- [ ] **Step 3: Implement `LoginController`**

`src/Controller/LoginController.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Twig\Environment;

/**
 * Renders the panel's themed login page (PNL-05). The form posts to itself as
 * Symfony form_login's check_path; this controller only displays the form and any
 * last authentication error. When the Security component is not installed (no
 * AuthenticationUtils) or the login page is disabled, it 404s.
 *
 * @internal
 */
final readonly class LoginController
{
    public function __construct(
        private Environment $twig,
        private string $brand,
        private bool $loginRouteEnabled,
        private ?string $loginTemplate,
        private ?AuthenticationUtils $authenticationUtils = null,
    ) {
    }

    public function __invoke(): Response
    {
        if (!$this->loginRouteEnabled || null === $this->authenticationUtils) {
            throw new NotFoundHttpException('The built-in login page is not available.');
        }

        $template = $this->loginTemplate ?? '@Atrium/admin/security/login.html.twig';

        return new Response($this->twig->render($template, [
            'brand' => $this->brand,
            'error' => $this->authenticationUtils->getLastAuthenticationError()?->getMessageKey(),
            'last_username' => $this->authenticationUtils->getLastUsername(),
        ]));
    }
}
```

- [ ] **Step 4: Create the themed login template**

`templates/admin/security/login.html.twig`:

```twig
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in · {{ brand }}</title>
    {{ atrium_stylesheet() }}
</head>
<body class="flex h-full items-center justify-center bg-gray-50 text-gray-900 antialiased dark:bg-gray-950 dark:text-gray-100">
    <main class="w-full max-w-sm px-6">
        <div class="mb-8 flex flex-col items-center gap-3">
            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-primary-400 to-primary-600 text-lg font-bold text-white shadow-sm shadow-primary-600/30">
                {{ brand|first|upper }}
            </span>
            <h1 class="text-lg font-semibold tracking-tight">Sign in to {{ brand }}</h1>
        </div>

        {% if error %}
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                {{ error|trans }}
            </div>
        {% endif %}

        <form method="post" action="{{ path('atrium_login') }}" class="space-y-4">
            <div>
                <label for="username" class="mb-1 block text-sm font-medium">Username</label>
                <input id="username" name="_username" value="{{ last_username }}" autocomplete="username" required autofocus
                       class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-900">
            </div>
            <div>
                <label for="password" class="mb-1 block text-sm font-medium">Password</label>
                <input id="password" name="_password" type="password" autocomplete="current-password" required
                       class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-900">
            </div>
            <input type="hidden" name="_csrf_token" value="{{ csrf_token('authenticate') }}">
            <button type="submit"
                    class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm shadow-primary-600/30 hover:bg-primary-700">
                Sign in
            </button>
        </form>
    </main>
</body>
</html>
```

- [ ] **Step 5: Register the controllers in `config/services.php`**

Add imports:

```php
use Atrium\Controller\LoginController;
use Atrium\Controller\LogoutController;
```

Add registrations after the `AdminController` block:

```php
    $services->set(LoginController::class)
        ->args([
            service('twig'),
            param('atrium.brand'),
            param('atrium.security.login_route_enabled'),
            param('atrium.security.login_template'),
            service('security.authentication_utils')->ignoreOnInvalid(),
        ])
        ->tag('controller.service_arguments');

    $services->set(LogoutController::class)
        ->tag('controller.service_arguments');
```

- [ ] **Step 6: Verify the panel still boots without Security (route present, login 404s)**

Run: `composer test -- --filter PanelTest`
Expected: PASS — existing tests unaffected; `/admin/login` exists but `LoginController` 404s because `AuthenticationUtils` is null under `AtriumTestKernel`.

- [ ] **Step 7: Run the gates**

Run: `composer phpstan && composer cs`
Expected: green.

- [ ] **Step 8: Commit**

```bash
git add src/Controller/LoginController.php src/Controller/LogoutController.php templates/admin/security/login.html.twig config/routes.php config/services.php
git commit -m "PNL-05: themed login page + login/logout routes"
```

---

## Task 5: User menu in the shell + `user` context from `AdminController`

**Files:**
- Modify: `src/Controller/AdminController.php` (constructor + `panel()`)
- Modify: `config/services.php` (pass `CurrentUser` to `AdminController`)
- Modify: `templates/admin/layout.html.twig` (sidebar footer)

- [ ] **Step 1: Inject `CurrentUser` into `AdminController`**

In `src/Controller/AdminController.php`, add the import:

```php
use Atrium\Security\CurrentUser;
```

Add a constructor parameter (after `$accessor`, before the nullable `$dataProvider` so the optional arg stays last):

```php
        private PropertyAccessorInterface $accessor,
        private CurrentUser $currentUser,
        private ?DataProviderInterface $dataProvider = null,
```

- [ ] **Step 2: Add the `user` key to the `panel()` context**

In `src/Controller/AdminController.php`, update the `panel()` return docblock and array. Change the return type docblock to append the `user` shape, and add the key. Replace the `return [` block at the end of `panel()`:

```php
        return [
            'brand' => $this->brand,
            'pathPrefix' => $this->pathPrefix,
            'dashboards' => $dashboards,
            'pages' => $pages,
            'resources' => $resources,
            'user' => [
                'authenticated' => $this->currentUser->isAuthenticated(),
                'name' => $this->currentUser->getDisplayName(),
                'avatar' => $this->currentUser->getAvatarUrl(),
                'logoutUrl' => $this->pathPrefix.'/logout',
            ],
        ];
```

Update the `panel()` PHPDoc `@return` to add the user shape at the end of the array shape:

```php
     *     resources: list<array{slug: string, label: string, group: string|null, icon: string|null, url: string, active: bool, badge: string|null, badgeColor: string, sort: int}>,
     *     user: array{authenticated: bool, name: string|null, avatar: string|null, logoutUrl: string}
     * }
```

(Keep the existing keys; only append `user` and close the brace.)

- [ ] **Step 3: Pass `CurrentUser` in `config/services.php`**

In the `AdminController` args array, insert `service(CurrentUser::class)` after `service('property_accessor')` and before the `DataProviderInterface` line:

```php
            service('property_accessor'),
            service(CurrentUser::class),
            service(DataProviderInterface::class)->ignoreOnInvalid(),
```

- [ ] **Step 4: Ship the `log-out` icon (it is NOT in the bundled set)**

`assets/icons/` ships 24 Lucide glyphs but no `log-out` — `atrium_icon('log-out', …)`
would throw `IconNotFoundException` for every authenticated render. Create
`assets/icons/log-out.svg` (Lucide `log-out`, MIT), matching the exact attribute
format of the shipped icons (no trailing newline manipulation needed):

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><polyline points="16 17 21 12 16 7" /><line x1="21" x2="9" y1="12" y2="12" /></svg>
```

Verify it resolves: `php bin/console ux:icons:search log-out` is not needed — just
confirm the file exists with `ls assets/icons/log-out.svg`.

- [ ] **Step 5: Render the user menu in the sidebar footer**

In `templates/admin/layout.html.twig`, replace the footer block (lines 66-68, the "Powered by" div):

```twig
        <div class="border-t border-gray-200/80 px-5 py-3 text-xs text-gray-400 dark:border-gray-800/80 dark:text-gray-500">
            Powered by {{ panel.brand }}
        </div>
```

with:

```twig
        {% if panel.user.authenticated %}
            <div class="flex items-center gap-3 border-t border-gray-200/80 px-4 py-3 dark:border-gray-800/80">
                {% if panel.user.avatar %}
                    <img src="{{ panel.user.avatar }}" alt="" class="h-8 w-8 shrink-0 rounded-full object-cover">
                {% else %}
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-200 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-200">
                        {{ panel.user.name|first|upper }}
                    </span>
                {% endif %}
                <span class="min-w-0 flex-1 truncate text-sm font-medium" data-atrium-user>{{ panel.user.name }}</span>
                <a href="{{ panel.user.logoutUrl }}" title="Sign out" data-atrium-logout
                   class="shrink-0 rounded-md p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-gray-200">
                    {{ atrium_icon('log-out', { class: 'h-4 w-4' }) }}
                </a>
            </div>
        {% else %}
            <div class="border-t border-gray-200/80 px-5 py-3 text-xs text-gray-400 dark:border-gray-800/80 dark:text-gray-500">
                Powered by {{ panel.brand }}
            </div>
        {% endif %}
```

(`log-out.svg` was shipped in Step 4, so `atrium_icon('log-out', …)` resolves.)

- [ ] **Step 6: Run the existing functional suite (anonymous shell still renders)**

Run: `composer test -- --filter PanelTest`
Expected: PASS — under `AtriumTestKernel` (no Security) `panel.user.authenticated` is false, so the footer shows "Powered by" exactly as before.

- [ ] **Step 7: Run the gates**

Run: `composer phpstan && composer cs`
Expected: green.

- [ ] **Step 8: Commit**

```bash
git add src/Controller/AdminController.php config/services.php templates/admin/layout.html.twig assets/icons/log-out.svg
git commit -m "PNL-05: user menu + logout in the panel shell"
```

---

## Task 6: Secured test kernel + end-to-end auth functional tests

**Files:**
- Modify: `composer.json` (require-dev + suggest)
- Create: `tests/Functional/SecuredTestKernel.php`
- Create: `tests/Functional/SecurityFlowTest.php`

- [ ] **Step 1: Add SecurityBundle to dev deps**

Run:

```bash
composer require --dev symfony/security-bundle:^8.1
```

Then add a `suggest` line in `composer.json` (keep the array sorted):

```json
        "symfony/security-bundle": "Enables panel authentication (themed login, user menu, secure-by-default guard)."
```

Expected: `composer.json` + `composer.lock` updated; `symfony/security-bundle` resolvable (already present transitively per the lock).

- [ ] **Step 2: Create the secured test kernel**

`tests/Functional/SecuredTestKernel.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The functional kernel WITH a Symfony firewall over /admin and a single
 * in-memory user (admin / pass). Proves the full authentication flow: anonymous
 * redirect to login, form_login sign-in, the user menu, and logout.
 */
final class SecuredTestKernel extends AtriumTestKernel
{
    /**
     * @return iterable<BundleInterface>
     */
    public function registerBundles(): iterable
    {
        // Spread the parent's array rather than `yield from` — keeping this a
        // plain array (not a generator) avoids a PHPStan return-type divergence
        // against the parent's non-generator `iterable` signature.
        return [...parent::registerBundles(), new SecurityBundle()];
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/atrium-tests/cache/secured-'.$this->environment;
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        // form_login stores the last error/username in the session, and
        // `enable_csrf: true` needs CSRF + a session. The base kernel configures
        // neither; add them here. A second `framework` extension block merges with
        // the parent's. Mock file session storage keeps tests isolated and fast.
        $container->extension('framework', [
            'csrf_protection' => ['enabled' => true],
            'session' => [
                'enabled' => true,
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);

        $container->extension('security', [
            'password_hashers' => [
                InMemoryUser::class => ['algorithm' => 'plaintext'],
            ],
            'providers' => [
                'in_memory' => [
                    'memory' => [
                        'users' => [
                            'admin' => ['password' => 'pass', 'roles' => ['ROLE_ADMIN']],
                        ],
                    ],
                ],
            ],
            'firewalls' => [
                'main' => [
                    'lazy' => true,
                    'provider' => 'in_memory',
                    'form_login' => [
                        'login_path' => 'atrium_login',
                        'check_path' => 'atrium_login',
                        'enable_csrf' => true,
                    ],
                    'logout' => [
                        'path' => 'atrium_logout',
                        'target' => 'atrium_login',
                    ],
                ],
            ],
            'access_control' => [
                ['path' => '^/admin/login', 'roles' => 'PUBLIC_ACCESS'],
                ['path' => '^/admin', 'roles' => 'ROLE_ADMIN'],
            ],
        ]);
    }
}
```

- [ ] **Step 3: Write the failing end-to-end test**

`tests/Functional/SecurityFlowTest.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SecurityFlowTest extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return SecuredTestKernel::class;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('/admin/login');
    }

    public function testLoginPageRendersWithCsrf(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/admin/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="_username"]');
        self::assertSelectorExists('input[name="_password"]');
        self::assertSelectorExists('input[name="_csrf_token"]');
    }

    public function testBadCredentialsShowError(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/admin/login');
        $form = $crawler->selectButton('Sign in')->form([
            '_username' => 'admin',
            '_password' => 'wrong',
        ]);
        $client->submit($form);
        $client->followRedirect();

        self::assertSelectorExists('.text-red-700');
    }

    public function testSuccessfulLoginReachesPanelWithUserMenu(): void
    {
        $client = self::createClient();
        $this->logIn($client);

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-atrium-user]', 'admin');
        self::assertSelectorExists('[data-atrium-logout]');
    }

    public function testLogoutRouteIsHandledByFirewall(): void
    {
        $client = self::createClient();
        $this->logIn($client);

        $client->request('GET', '/admin/logout');

        // The firewall intercepts and redirects; the LogoutController never runs.
        self::assertResponseRedirects();
    }

    private function logIn(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/admin/login');
        $form = $crawler->selectButton('Sign in')->form([
            '_username' => 'admin',
            '_password' => 'pass',
        ]);
        $client->submit($form);
        $client->followRedirect();
    }
}
```

- [ ] **Step 4: Run the test to verify it fails, then passes**

Run: `composer test -- --filter SecurityFlowTest`
Expected: PASS (5 tests). The `log-out` icon (Task 5 Step 4) and the session/CSRF
config (Step 2 above) are already in place, so the common failure modes are
covered. If a redirect assertion fails, confirm the firewall's `access_control`
allows `^/admin/login` before requiring `ROLE_ADMIN` on `^/admin`.

- [ ] **Step 5: Run the FULL suite (two kernels now exist; ensure no cross-talk)**

Run: `composer test`
Expected: all green. If a cache collision appears, confirm `SecuredTestKernel::getCacheDir()` differs from the base kernel's (it does, by the `secured-` prefix).

- [ ] **Step 6: Run the remaining gates**

Run: `composer phpstan && composer cs`
Expected: green.

- [ ] **Step 7: Commit**

```bash
git add composer.json composer.lock tests/Functional/SecuredTestKernel.php tests/Functional/SecurityFlowTest.php
git commit -m "PNL-05: secured test kernel + end-to-end auth flow tests"
```

---

## Task 7: No-Security degradation assertion

**Files:**
- Modify: `tests/Functional/PanelTest.php`

- [ ] **Step 1: Add the degradation test**

Append to `tests/Functional/PanelTest.php` (inside the class):

```php
    public function testPanelBootsOpenWithoutSecurity(): void
    {
        // AtriumTestKernel registers no SecurityBundle: the guard is inert, the
        // panel is reachable anonymously, and the shell shows no user menu.
        $client = self::createClient();
        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-atrium-user]'));
        self::assertStringContainsString('Powered by', $crawler->filter('aside')->text());
    }

    public function testLoginPageIs404WithoutSecurity(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/login');

        // No AuthenticationUtils → the built-in login page is unavailable.
        self::assertResponseStatusCodeSame(404);
    }
```

- [ ] **Step 2: Run the test**

Run: `composer test -- --filter PanelTest`
Expected: PASS (existing + 2 new).

- [ ] **Step 3: Commit**

```bash
git add tests/Functional/PanelTest.php
git commit -m "PNL-05: prove panel degrades open without Security"
```

---

## Task 8: Docs — integration guide, CHANGELOG, PRD

**Files:**
- Create: `docs/integration-guide/security/authentication.md`, `docs/integration-guide/security/authorization.md`
- Modify: `CHANGELOG.md`, `docs/PRDs/PRD.md`

- [ ] **Step 1: Write `docs/integration-guide/security/authentication.md`**

Follow the canonical template in `docs/integration-guide/README.md` (one-line summary, "When to use", copy-pasteable PHP/YAML example, API reference). It MUST include:
- A one-line summary and a "When to use".
- A copy-paste `config/packages/security.yaml` recipe: a user provider, a `main` firewall with `form_login` (`login_path: atrium_login`, `check_path: atrium_login`, `enable_csrf: true`), `logout: { path: atrium_logout }`, and `access_control` allowing `^/admin/login` then requiring a role on `^/admin`.
- The `Atrium\Security\AtriumUser` contract with a User example implementing `getDisplayName()`/`getAvatarUrl()`.
- The `atrium.security` config keys table: `require_authentication` (bool, default true), `login_route_enabled` (bool, default true), `login_template` (string|null, default null).
- A "Custom authenticator / SSO" note: point any Symfony authenticator at the panel; the themed login page is optional and ignored when unused.
- A "Degradation" note: with no Security component the panel boots open and the guard is inert (dev only — never ship the panel without a firewall).

Verify the exact template sections by reading `docs/integration-guide/README.md` first.

- [ ] **Step 2: Write `docs/integration-guide/security/authorization.md`**

Document the `AdminResource` authorization hooks (`canViewAny()`, `canCreate()`, `canEdit($record)`, `canDelete($record)`, `canView($record)`, plus `canAccess()` / `shouldRegisterNavigation()` for nav). Show a voter-backed example (`canEdit()` calling an injected `Security::isGranted()`), and explain: default-open (host opts in), enforced at the page boundary and reflected in nav. Reference `src/Resource/AdminResource.php:150-181` for the hook list.

- [ ] **Step 3: Update `CHANGELOG.md`**

Under the Unreleased/current section, add an entry referencing **PNL-05** and **AUT**:
- New: themed login page (`atrium_login`), logout route (`atrium_logout`), user menu in the shell, secure-by-default panel guard, `Atrium\Security\AtriumUser` contract, `atrium.security.*` config.
- Note the public API addition (`AtriumUser`, config keys, routes) per the BC policy.

- [ ] **Step 4: Update `docs/PRDs/PRD.md`**

In §10 Phase 4, mark `PNL-05` delivered (authentication entry point + access control on the panel) and note that `AUT-01/02` authorization hooks are wired to the shell and documented. Keep it a short status note consistent with the existing Phase 6 note style.

- [ ] **Step 5: Run the full gates one final time**

Run: `composer test && composer phpstan && composer cs && composer validate`
Expected: all green.

- [ ] **Step 6: Commit**

```bash
git add docs/integration-guide/security CHANGELOG.md docs/PRDs/PRD.md
git commit -m "PNL-05: authentication + authorization integration guide, CHANGELOG, PRD"
```

---

## Self-Review notes (completed by plan author)

- **Spec coverage:** themed login (Task 4) · user menu + logout (Task 5) · require-auth default + docs (Tasks 2, 3, 8) · hide nav user can't see (already via `canAccess()`; exercised/documented in Tasks 6, 8) · optional contract + fallback (Task 1) · secure-by-default auto-detected guard (Task 3) · graceful degradation (Tasks 6 step kernels, Task 7) · config surface (Task 2) — all mapped.
- **Type consistency:** `CurrentUser` methods (`isAuthenticated`, `getUser`, `getDisplayName`, `getAvatarUrl`) used identically in Tasks 1, 5; `panel.user` shape (`authenticated`/`name`/`avatar`/`logoutUrl`) defined in Task 5 and asserted by selectors `[data-atrium-user]`/`[data-atrium-logout]` in Tasks 6–7; route names `atrium_login`/`atrium_logout` consistent across routes, guard allow-list, firewall config, and tests; param names `atrium.security.*` consistent across Tasks 2–4.
- **Review fixes applied (review agent, 2026-06-15):**
  - `log-out` icon is confirmed ABSENT from `assets/icons/` — now shipped as a hard
    step (Task 5 Step 4) instead of a soft "verify/substitute" note.
  - Optional-service references: `ignoreOnInvalid()` for `CurrentUser` /
    `LoginController` (optional service is the LAST arg with a `= null` default,
    matching the `DataProviderInterface` precedent); `nullOnInvalid()` for
    `PanelAccessGuard` (nullable service precedes a required `bool`, so the position
    must be preserved). The reviewer's "use `ignoreOnInvalid()` everywhere" was
    corrected for the guard's signature.
  - `SecuredTestKernel`: session + CSRF framework config added (form_login needs
    both); `registerBundles()` returns a spread array, not a generator, to avoid a
    PHPStan return-type divergence.
  - Autoload-when-Security-absent: kept `CurrentUser` always-registered (the shell
    depends on it) with an accurate note that `use`/nullable-hint references do not
    autoload — the conditional-import (doctrine.php) pattern does not apply here.
```
