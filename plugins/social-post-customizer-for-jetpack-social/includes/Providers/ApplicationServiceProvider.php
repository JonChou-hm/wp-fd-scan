<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Providers;

use JetpackSocialPostCustomizer\Contracts\ServiceProviderInterface;
use JetpackSocialPostCustomizer\Core\ServiceContainer;
use JetpackSocialPostCustomizer\Core\Scheduler;
use JetpackSocialPostCustomizer\Core\Cache;
use JetpackSocialPostCustomizer\Repositories\LogRepository;

defined('ABSPATH') || exit;

final class ApplicationServiceProvider implements ServiceProviderInterface
{
    public function register(ServiceContainer $container): void
    {
        $container->singleton(
            Scheduler::class,
            static fn( ServiceContainer $c ): Scheduler => new Scheduler(
                $c->get( LogRepository::class ),
                new Cache()
            )
        );

        foreach (array_unique($this->providers()) as $provider) {
            if (!class_exists($provider)) {
                continue;
            }

            $instance = new $provider();

            if ($instance instanceof ServiceProviderInterface) {
                $instance->register($container);
            }
        }
    }

    public function boot(ServiceContainer $container): void
    {
        $container->get( Scheduler::class )->register();

        foreach (array_unique($this->providers()) as $provider) {
            if (!class_exists($provider)) {
                continue;
            }

            $instance = new $provider();

            if ($instance instanceof ServiceProviderInterface) {
                $instance->boot($container);
            }
        }
    }

    private function providers(): array
    {
        return [
        AdminServiceProvider::class,
        JetpackServiceProvider::class,
        IntegrationServiceProvider::class,
        RestServiceProvider::class,
        ];
    }
}
