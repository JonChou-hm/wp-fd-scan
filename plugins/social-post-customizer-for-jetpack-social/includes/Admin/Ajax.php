<?php
/**
 * AJAX Controller
 *
 * Handles all admin AJAX requests.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin;

use JetpackSocialPostCustomizer\Core\Application;
use JetpackSocialPostCustomizer\Admin\Preview\PreviewController;
use JetpackSocialPostCustomizer\Helpers\Security;
use JetpackSocialPostCustomizer\Helpers\Sanitizer;
use JetpackSocialPostCustomizer\Services\Builder;
use JetpackSocialPostCustomizer\Services\Logger;
use JetpackSocialPostCustomizer\Services\PreviewEngine;

defined( 'ABSPATH' ) || exit;

/**
 * AJAX Controller.
 */
final class Ajax {
  
  /**
     * Preview engine.
     *
     * @var PreviewEngine
     */
  private PreviewEngine $preview;
  
  /**
     * Builder.
     *
     * @var Builder
     */
  private Builder $builder;
  
  /**
     * Logger.
     *
     * @var Logger
     */
  private Logger $logger;
  
  /**
     * Constructor.
     */
  public function __construct(
    PreviewEngine $preview,
    Builder $builder,
    Logger $logger
  ) {
    $this->preview = $preview;
    $this->builder = $builder;
    $this->logger = $logger;
  }
  
  /**
     * Register AJAX hooks.
     *
     * @return void
     */
  public function register(): void {
    
    add_action(
    'wp_ajax_jspc_preview',
    array( $this, 'preview' )
    );
    
    add_action(
    'wp_ajax_jspc_build_message',
    array( $this, 'buildMessage' )
    );
    
}
  
  /**
     * Generate preview.
     *
     * @return void
     */
  public function preview(): void {
    
    $this->authorize();
    
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the enclosing AJAX authorization method before request data is processed.
    $postId = absint( $_POST['post_id'] ?? 0 );

    if ( $postId < 1 ) {
      wp_send_json_error(
      array(
      'message' => __( 'Invalid post ID.', 'social-post-customizer-for-jetpack-social' ),
      ),
      400
      );
    }

    $controller = Application::instance()
    ->container()
    ->get( PreviewController::class );

    if ( ! $controller instanceof PreviewController ) {
      wp_send_json_error(
      array(
      'message' => __( 'Preview controller is unavailable.', 'social-post-customizer-for-jetpack-social' ),
      ),
      500
      );
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the enclosing AJAX authorization method before request data is processed.
    $showUrl = isset( $_POST['show_url'] )
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the enclosing AJAX authorization method before request data is processed.
    ? ! empty( $_POST['show_url'] )
    : null;

    $data = $controller->build(
    $postId,
    $showUrl
    );

    $this->logger->info(
    'Preview generated.',
    array(
    'post_id' => $postId,
    )
    );

    wp_send_json_success( $data );
  }
  
  /**
     * Build message only.
     *
     * @return void
     */
  public function buildMessage(): void {
    
    $this->authorize();
    
    $message = $this->builder->build(
    $this->getContext()
    );
    
    wp_send_json_success(
    array(
    'message' => $message,
    )
    );
  }
  
  /**
     * Authorize AJAX request.
     *
     * @return void
     */
  private function authorize(): void {
    
    if ( ! Security::currentUserCan() ) {
      wp_send_json_error(
      array(
      'message' => __( 'Permission denied.', 'social-post-customizer-for-jetpack-social' ),
      ),
      403
      );
    }
    
    if ( ! Security::verifyRequestNonce( 'nonce', 'jspc_admin' ) ) {
      wp_send_json_error(
      array(
      'message' => __( 'Invalid security token.', 'social-post-customizer-for-jetpack-social' ),
      ),
      403
      );
    }
  }
  
  /**
     * Build context from request.
     *
     * @return array<string,mixed>
     */
  private function getContext(): array {
    
    return array(
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the enclosing AJAX authorization method before request data is processed.
    'post_id'   => absint( $_POST['post_id'] ?? 0 ),
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Request is authorized above and value is passed immediately through the plugin Sanitizer.
    'title'     => Sanitizer::text( wp_unslash( $_POST['title'] ?? '' ) ),
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Request is authorized above and value is passed immediately through the plugin Sanitizer.
    'excerpt'   => Sanitizer::textarea( wp_unslash( $_POST['excerpt'] ?? '' ) ),
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Request is authorized above and value is passed immediately through the plugin Sanitizer.
    'url'       => Sanitizer::url( wp_unslash( $_POST['url'] ?? '' ) ),
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by authorize() before request data is processed.
    'hashtags'  => sanitize_text_field(
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by authorize() before request data is processed.
      wp_unslash( (string) ( $_POST['hashtags'] ?? '' ) )
    ),
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Request is authorized above and value is passed immediately through the plugin Sanitizer.
    'network'   => Sanitizer::text( wp_unslash( $_POST['network'] ?? 'facebook' ) ),
    );
  }
}
