<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Providers;

use JetpackSocialPostCustomizer\Contracts\ServiceProviderInterface;
use JetpackSocialPostCustomizer\Core\ServiceContainer;
use JetpackSocialPostCustomizer\Repositories\OptionRepository;
use JetpackSocialPostCustomizer\Repositories\LogRepository;
use JetpackSocialPostCustomizer\Repositories\PostRepository;
use JetpackSocialPostCustomizer\Services\PostContextBuilder;
use JetpackSocialPostCustomizer\Services\TemplateEngine;
use JetpackSocialPostCustomizer\Services\Builder;
use JetpackSocialPostCustomizer\Services\HashtagManager;
use JetpackSocialPostCustomizer\Services\Logger;
use JetpackSocialPostCustomizer\Services\MessageBuilder;
use JetpackSocialPostCustomizer\Services\PreviewEngine;

defined('ABSPATH') || exit;

final class JetpackServiceProvider implements ServiceProviderInterface
{
    public function register(ServiceContainer $container): void
    {
        
        $container->singleton(
        OptionRepository::class,
        fn() => new OptionRepository()
        );
        $container->singleton(LogRepository::class, fn()=>new LogRepository());
        $container->singleton(
        PostRepository::class,
        fn() => new PostRepository()
        );
        
        $container->singleton(
        PostContextBuilder::class,
        fn(ServiceContainer $c) => new PostContextBuilder(
        $c->get(PostRepository::class)
        )
        );
        $container->singleton(TemplateEngine::class, fn()=>new TemplateEngine());

        $container->singleton(Builder::class,
            fn(ServiceContainer $c)=>new Builder(
                $c->get(TemplateEngine::class),
                $c->get(OptionRepository::class)
            )
        );

        $container->singleton(HashtagManager::class,
            fn(ServiceContainer $c)=>new HashtagManager(
                $c->get(OptionRepository::class),
                $c->get(Logger::class)
            )
        );

        $container->singleton(Logger::class,
            fn(ServiceContainer $c)=>new Logger(
                $c->get(LogRepository::class),
                $c->get(OptionRepository::class)
            )
        );

        $container->singleton(MessageBuilder::class,
            fn(ServiceContainer $c)=>new MessageBuilder(
                $c->get(TemplateEngine::class),
                $c->get(HashtagManager::class),
                $c->get(OptionRepository::class),
                $c->get(Logger::class)
            )
        );

        $container->singleton(
        PreviewEngine::class,
        fn(ServiceContainer $c) => new PreviewEngine(
        $c->get(MessageBuilder::class),
        $c->get(OptionRepository::class)
        )
        );

    }
    
    /**
     * Boot services.
     */
    public function boot(
    ServiceContainer $container
    ): void {
        
        // No boot actions required.
        
    }
    
}