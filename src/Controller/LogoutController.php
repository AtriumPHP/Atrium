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
