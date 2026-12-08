<?php
/**
 * Preview Ajax
 *
 * AJAX bridge for the Preview module.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Preview;

use JetpackSocialPostCustomizer\Contracts\HookableInterface;
use JetpackSocialPostCustomizer\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Preview AJAX handler.
 */
final class PreviewAjax implements HookableInterface {
  
  /**
     * Controller.
     *
     * @var PreviewController
     */
  private PreviewController $controller;
  
  /**
     * Constructor.
     *
     * @param PreviewController $controller Preview controller.
     */
  public function __construct(
  PreviewController $controller
  ) {
    $this->controller = $controller;
  }
  
  /**
     * Register hooks.
     *
     * @return void
     */
  public function register(): void {
    
    add_action(
    'wp_ajax_jspc_preview_generate',
    array( $this, 'generate' )
    );
    
    add_action(
    'wp_ajax_jspc_preview_debug',
    array( $this, 'debug' )
    );
    
    add_action(
    'wp_ajax_jspc_preview_json',
    array( $this, 'json' )
    );
  }
  
  /**
     * Generate preview.
     *
     * @return void
     */
  public function generate(): void {

    $this->authorize();
    $previousLocale = $this->beginRequestLocale();

    try {
      $postId = $this->postId();

      wp_send_json_success(
      $this->controller->build( $postId )
      );
    } finally {
      Plugin::endSelectedLocale( $previousLocale );
    }
  }
  
  /**
     * Return preview JSON.
     *
     * @return void
     */
  public function json(): void {

    $this->authorize();
    $previousLocale = $this->beginRequestLocale();

    try {
      $postId = $this->postId();

      wp_send_json_success(
      array(
      'json' => $this->controller->buildJson( $postId ),
      )
      );
    } finally {
      Plugin::endSelectedLocale( $previousLocale );
    }
  }
  
  /**
     * Return debug information.
     *
     * @return void
     */
  public function debug(): void {

    $this->authorize();
    $previousLocale = $this->beginRequestLocale();

    try {
      $postId = $this->postId();

      wp_send_json_success(
      $this->controller->debug( $postId )
      );
    } finally {
      Plugin::endSelectedLocale( $previousLocale );
    }
  }
  
  /**
     * Enter the canonical Preview locale for this request.
     *
     * The browser-supplied locale is only a consistency hint. The stored
     * JSPC user locale remains authoritative, and the selected catalog is
     * reloaded before gettext executes.
     *
     * @return string Previous locale.
     */
  private function beginRequestLocale(): string {
    $selectedLocale = Plugin::selectedLocale();
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the enclosing AJAX authorization method before request data is processed.
    $requestedLocale = isset( $_POST['locale'] )
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the enclosing AJAX authorization method before request data is processed.
      ? sanitize_text_field( wp_unslash( $_POST['locale'] ) )
      : '';

    if ( $requestedLocale !== $selectedLocale ) {
      $requestedLocale = $selectedLocale;
    }

    return Plugin::beginLocale( $requestedLocale );
  }

  /**
     * Authorize request.
     *
     * @return void
     */
  private function authorize(): void {
    
    check_ajax_referer(
    'jspc_preview',
    'nonce'
    );
    
    if ( ! current_user_can( 'manage_options' ) ) {
      
      wp_send_json_error(
      array(
      'message' => __(
      'Permission denied.',
      'social-post-customizer-for-jetpack-social'
      ),
      ),
      403
      );
    }
  }
  
  /**
     * Return current post ID.
     *
     * @return int
     */
  private function postId(): int {
    
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the enclosing AJAX authorization method before request data is processed.
    return isset( $_POST['post_id'] )
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the enclosing AJAX authorization method before request data is processed.
    ? absint( wp_unslash( $_POST['post_id'] ) )
    : 0;
  }
}
