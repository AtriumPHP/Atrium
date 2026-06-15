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
