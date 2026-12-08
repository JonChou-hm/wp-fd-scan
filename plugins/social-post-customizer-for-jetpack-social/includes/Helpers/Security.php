<?php
/**
 * Security Helper
 *
 * Security utilities.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Security Helper.
 */
final class Security {
  
  /**
     * Default nonce action.
     */
  private const NONCE_ACTION = 'jspc_action';
  
  /**
     * Default nonce field.
     */
  private const NONCE_FIELD = 'jspc_nonce';
  
  /**
     * Prevent instantiation.
     */
  private function __construct() {}
  
  /**
     * Output nonce field.
     *
     * @param string|null $action Nonce action.
     * @param string|null $name   Field name.
     *
     * @return void
     */
  public static function nonceField(
  ?string $action = null,
  ?string $name = null
  ): void {
    
    wp_nonce_field(
    $action ?? self::NONCE_ACTION,
    $name ?? self::NONCE_FIELD
    );
  }
  
  /**
     * Create nonce.
     *
     * @param string|null $action Action.
     *
     * @return string
     */
  public static function createNonce(
  ?string $action = null
  ): string {
    
    return wp_create_nonce(
    $action ?? self::NONCE_ACTION
    );
  }
  
  /**
     * Verify nonce.
     *
     * @param string      $nonce  Nonce value.
     * @param string|null $action Action.
     *
     * @return bool
     */
  public static function verifyNonce(
  string $nonce,
  ?string $action = null
  ): bool {
    
    return (bool) wp_verify_nonce(
    $nonce,
    $action ?? self::NONCE_ACTION
    );
  }
  
  /**
     * Verify request nonce.
     *
     * @param string|null $field  Request field.
     * @param string|null $action Action.
     *
     * @return bool
     */
  public static function verifyRequestNonce(
  ?string $field = null,
  ?string $action = null
  ): bool {
    
    $field = $field ?? self::NONCE_FIELD;
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verification helper reads the nonce request field; nonce verification is the purpose of this method.
    if ( empty( $_REQUEST[ $field ] ) ) {
      return false;
    }
    
    $nonce = sanitize_text_field(
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verification helper reads the nonce request field; nonce verification is the purpose of this method.
    wp_unslash( $_REQUEST[ $field ] )
    );
    
    return self::verifyNonce(
    $nonce,
    $action
    );
  }
  
  /**
     * Check capability.
     *
     * @param string $cap Capability.
     *
     * @return bool
     */
  public static function currentUserCan(
  string $cap = 'manage_options'
  ): bool {
    
    return current_user_can( $cap );
  }
  
  /**
     * Verify administrator access.
     *
     * @return bool
     */
  public static function verifyAdmin(): bool {
    
    if ( ! is_admin() ) {
      return false;
    }
    
    return self::currentUserCan();
  }
  
  /**
     * Verify AJAX request.
     *
     * @return bool
     */
  public static function verifyAjax(): bool {
    
    return wp_doing_ajax();
  }
  
  /**
     * Verify REST request.
     *
     * @return bool
     */
  public static function verifyRest(): bool {
    
    return defined( 'REST_REQUEST' ) && REST_REQUEST;
  }
  
  /**
     * Safe redirect.
     *
     * @param string $url URL.
     *
     * @return void
     */
  public static function redirect(
  string $url
  ): void {
    
    wp_safe_redirect(
    esc_url_raw( $url )
    );
    
    exit;
  }
}
