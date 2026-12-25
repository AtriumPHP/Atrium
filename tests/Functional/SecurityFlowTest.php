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
        $client->request('GET', '/admin/login');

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

        self::assertSelectorExists('[data-atrium-error]');
    }

    public function testSuccessfulLoginReachesPanelWithUserMenu(): void
    {
        $client = self::createClient();
        $this->logIn($client);

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-atrium-user]', 'admin');
        self::assertSelectorExists('aside [data-atrium-logout]');
        // The sidebar is hidden on small screens; the header menu must offer the same.
        self::assertSelectorExists('[data-atrium-mobile-menu] [data-atrium-logout]');
        self::assertSelectorExists('[data-atrium-mobile-menu] nav a');
    }

    public function testLogoutRouteIsHandledByFirewall(): void
    {
        $client = self::createClient();
        $this->logIn($client);

        $client->request('GET', '/admin/logout');

        // The firewall intercepts and redirects to its logout target; the
        // LogoutController never runs.
        self::assertResponseRedirects('/admin/login');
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
