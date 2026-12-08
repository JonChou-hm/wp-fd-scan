<?php
/**
 * Hook Loader
 *
 * Registers WordPress hooks for plugin components.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Hook Loader.
 */
final class HookLoader {
  
  /**
     * Registered components.
     *
     * @var array<int,object>
     */
  private array $components = array();
  
  /**
     * Register a component.
     *
     * Components may implement one or more of:
     * - register()
     * - boot()
     * - hooks()
     *
     * @param object $component Component instance.
     *
     * @return self
     */
  public function register( object $component ): self {
    
    if (!in_array($component, $this->components, true)) {
      $this->components[] = $component;
    }
    
    return $this;
  }
  
  /**
     * Boot all registered components.
     *
     * @return void
     */
  public function boot(): void {
    
    foreach ( $this->components as $component ) {
      
      if ( method_exists( $component, 'register' ) ) {
        $component->register();
      }
      
      if ( method_exists( $component, 'boot' ) ) {
        $component->boot();
      }
      
      if ( method_exists( $component, 'hooks' ) ) {
        $component->hooks();
      }
    }
    
    /**
         * Fires after all plugin hooks have been registered.
         */
    do_action( 'jspc_hooks_loaded' );
  }
  
  /**
     * Get registered components.
     *
     * @return array<int,object>
     */
  public function all(): array {
    
    return $this->components;
  }
  
  /**
     * Get registered component count.
     *
     * @return int
     */
  public function count(): int {
    
    return count( $this->components );
  }
  
  /**
     * Remove all registered components.
     *
     * @return void
     */
  public function flush(): void {
    
    $this->components = array();
  }
}