<?php
/**
 * Service Provider Interface
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Contracts;

use JetpackSocialPostCustomizer\Core\ServiceContainer;

defined('ABSPATH') || exit;

/**
 * Defines a service provider.
 */
interface ServiceProviderInterface
{
  /**
     * Register services into the container.
     */
  public function register(ServiceContainer $container): void;
  
  /**
     * Boot services after registration.
     */
  public function boot(ServiceContainer $container): void;
}