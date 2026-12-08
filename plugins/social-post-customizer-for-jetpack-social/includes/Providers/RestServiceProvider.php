<?php
/**
 * REST Service Provider
 *
 * Registers REST API services.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Providers;

use JetpackSocialPostCustomizer\Contracts\ServiceProviderInterface;
use JetpackSocialPostCustomizer\Core\ServiceContainer;

use JetpackSocialPostCustomizer\REST\Pipeline;
use JetpackSocialPostCustomizer\REST\ResponseFactory;
use JetpackSocialPostCustomizer\REST\RestController;
use JetpackSocialPostCustomizer\REST\Routes;

use JetpackSocialPostCustomizer\REST\Middleware\LoggingMiddleware;
use JetpackSocialPostCustomizer\REST\Middleware\MaintenanceMiddleware;
use JetpackSocialPostCustomizer\REST\Middleware\NonceMiddleware;
use JetpackSocialPostCustomizer\REST\Middleware\PermissionMiddleware;
use JetpackSocialPostCustomizer\REST\Middleware\RateLimitMiddleware;
use JetpackSocialPostCustomizer\REST\Middleware\ValidationMiddleware;

use JetpackSocialPostCustomizer\Services\Logger;
use JetpackSocialPostCustomizer\Services\MessageBuilder;
use JetpackSocialPostCustomizer\Repositories\PostRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Registers REST services.
 */
final class RestServiceProvider implements ServiceProviderInterface {
  
  /**
     * Register services.
     *
     * @param ServiceContainer $container Container.
     *
     * @return void
     */
  public function register(
  ServiceContainer $container
  ): void {
    
    /*
         * Pipeline
         */
    $container->singleton(
    Pipeline::class,
    static fn() => new Pipeline()
    );
    
    /*
         * Response Factory
         */
    $container->singleton(
    ResponseFactory::class,
    static fn() => new ResponseFactory()
    );
    
    /*
         * Middleware
         */
    $container->singleton(
    PermissionMiddleware::class,
    static fn() => new PermissionMiddleware()
    );
    
    $container->singleton(
    NonceMiddleware::class,
    static fn() => new NonceMiddleware()
    );
    
    $container->singleton(
    ValidationMiddleware::class,
    static fn() => new ValidationMiddleware()
    );
    
    $container->singleton(
    RateLimitMiddleware::class,
    static fn() => new RateLimitMiddleware()
    );
    
    $container->singleton(
    MaintenanceMiddleware::class,
    static fn() => new MaintenanceMiddleware()
    );
    
    $container->singleton(
    LoggingMiddleware::class,
    static fn( ServiceContainer $c ) => new LoggingMiddleware(
    $c->get( Logger::class )
    )
    );
    
    /*
         * Controller
         */
    $container->singleton(
    RestController::class,
    static fn( ServiceContainer $c ) => new RestController(
      $c->get( PostRepository::class ),
      $c->get( MessageBuilder::class )
    )
    );
    
    /*
         * Routes
         */
    $container->singleton(
    Routes::class,
    static fn( ServiceContainer $c ) => new Routes(
    $c->get( RestController::class )
    )
    );
  }


    /**
     * Boot services.
     */
    public function boot(ServiceContainer $container): void
    {
        // No boot actions required.
    }

}