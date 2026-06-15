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
