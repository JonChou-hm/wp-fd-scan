<?php
/**
 * Tools Assets
 *
 * Loads CSS and JavaScript for the Tools page.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Tools;

defined( 'ABSPATH' ) || exit;

final class ToolsAssets {
  
  /**
     * Register hooks.
     */
  public function register(): void {
    
    add_action(
    'admin_enqueue_scripts',
    [ $this, 'enqueueAssets' ]
    );
  }
  
  /**
     * Enqueue assets.
     *
     * @param string $hook_suffix Current admin page hook.
     */
  public function enqueueAssets( string $hook_suffix ): void {
    
    if (
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
      'jspc-tools' !== sanitize_key( wp_unslash( $_GET['page'] ?? '' ) )
    ) {
      return;
    }
    
    wp_enqueue_style( 'jspc-admin' );
    
  }
}
