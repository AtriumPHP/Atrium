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
