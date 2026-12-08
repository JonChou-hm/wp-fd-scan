<?php
/**
 * Integration Service Provider
 *
 * Registers integration services.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Providers;

use JetpackSocialPostCustomizer\Contracts\ServiceProviderInterface;
use JetpackSocialPostCustomizer\Core\ServiceContainer;
use JetpackSocialPostCustomizer\Integrations\JetpackAdapter;
use JetpackSocialPostCustomizer\Integrations\JetpackDetector;
use JetpackSocialPostCustomizer\Integrations\JetpackHooks;
use JetpackSocialPostCustomizer\Services\MessageBuilder;
use JetpackSocialPostCustomizer\Services\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Registers all integration services.
 */
final class IntegrationServiceProvider implements ServiceProviderInterface {
  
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
    
    $container->singleton(
    
    JetpackDetector::class,
    
    static fn() => new JetpackDetector()
    
    );
    
    $container->singleton(
    
    JetpackAdapter::class,
    
    static fn( ServiceContainer $c ) => new JetpackAdapter(
    
    $c->get( MessageBuilder::class ),
    $c->get( Logger::class )
    
    )
    
    );
    
    $container->singleton(
    
    JetpackHooks::class,
    
    static fn( ServiceContainer $c ) => new JetpackHooks(
    
    $c->get(
    JetpackDetector::class
    ),
    
    $c->get(
    JetpackAdapter::class
    )
    
    )
    
    );
  }
  public function boot(
  ServiceContainer $container
  ): void {
    
    $container
    ->get(JetpackHooks::class)
    ->register();
    
  }
  
}