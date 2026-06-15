<?php

declare(strict_types=1);

use Atrium\Command\ListPluginsCommand;
use Atrium\Controller\AdminController;
use Atrium\Controller\LoginController;
use Atrium\Controller\LogoutController;
use Atrium\Security\CurrentUser;
use Atrium\Security\PanelAccessGuard;
use Atrium\Dashboard\DashboardRegistry;
use Atrium\DataProvider\DataProviderInterface;
use Atrium\Notification\Notifier;
use Atrium\Page\PanelPageRegistry;
use Atrium\Plugin\PluginRegistry;
use Atrium\Relation\ParentRelationResolver;
use Atrium\Relation\RelationResolver;
use Atrium\Resource\ResourceRegistry;
use Atrium\Twig\IconExtension;
use Atrium\Twig\PanelAssetsExtension;
use Atrium\Widget\WidgetRegistry;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/*
 * Core service wiring for the Atrium bundle.
 *
 * Resources are collected via the `atrium.resource` tag (autoconfigured in
 * AtriumBundle). The Doctrine data provider is registered separately and only
 * when DoctrineBundle is present (see config/doctrine.php).
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(ResourceRegistry::class)
        ->args([tagged_iterator('atrium.resource')])
        ->public();

    $services->set(WidgetRegistry::class)
        ->args([tagged_iterator('atrium.widget')])
        ->public();

    $services->set(DashboardRegistry::class)
        ->args([tagged_iterator('atrium.dashboard')])
        ->public();

    $services->set(PanelPageRegistry::class)
        ->args([tagged_iterator('atrium.page')])
        ->public();

    $services->set(PluginRegistry::class)
        ->args([tagged_iterator('atrium.plugin')])
        ->public();

    $services->set(ListPluginsCommand::class)
        ->args([service(PluginRegistry::class)])
        ->tag('console.command');

    $services->set(CurrentUser::class)
        ->args([service('security.helper')->ignoreOnInvalid()])
        ->public();

    $services->set(PanelAccessGuard::class)
        ->args([
            service('security.helper')->nullOnInvalid(),
            param('atrium.security.require_authentication'),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(AdminController::class)
        ->args([
            service('twig'),
            service(ResourceRegistry::class),
            service(DashboardRegistry::class),
            service(PanelPageRegistry::class),
            param('atrium.brand'),
            param('atrium.path_prefix'),
            service(ParentRelationResolver::class),
            service('property_accessor'),
            service(CurrentUser::class),
            service(DataProviderInterface::class)->ignoreOnInvalid(),
        ])
        ->tag('controller.service_arguments');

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

    $services->set(Notifier::class)
        ->args([service('request_stack')]);

    $services->set(RelationResolver::class)
        ->args([service(ResourceRegistry::class)]);

    $services->set(ParentRelationResolver::class)
        ->args([service(ResourceRegistry::class)]);

    $services->load('Atrium\\Twig\\Components\\', \dirname(__DIR__).'/src/Twig/Components/')
        ->autowire()
        ->autoconfigure();

    $services->set(PanelAssetsExtension::class)
        ->args([
            service('asset_mapper.importmap.renderer')->ignoreOnInvalid(),
            service('assets.packages')->ignoreOnInvalid(),
        ])
        ->tag('twig.extension');

    $services->set(IconExtension::class)
        ->args([service('.ux_icons.icon_renderer')])
        ->tag('twig.extension');
};
