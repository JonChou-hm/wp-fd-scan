<?php
/**
 * Compatibility
 *
 * Environment compatibility checker.
 *
 * @package JetpackSocialPostCustomizer
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Compatibility Checker.
 */
final class Compatibility {
  
  /**
     * Minimum supported PHP version.
     */
  private const MINIMUM_PHP = '8.3';
  
  /**
     * Minimum supported WordPress version.
     */
  private const MINIMUM_WP = '6.8';
  
  /**
     * Required PHP extensions.
     *
     * @var string[]
     */
  private const REQUIRED_EXTENSIONS = array(
  'json',
  'mbstring',
  );
  
  /**
     * Performs all compatibility checks.
     *
     * @return bool
     */
  public static function check(): bool {
    
    if ( ! self::check_php() ) {
      return false;
    }
    
    if ( ! self::check_wordpress() ) {
      return false;
    }
    
    if ( ! self::check_extensions() ) {
      return false;
    }
    
    return true;
  }
  
  /**
     * Check PHP version.
     *
     * @return bool
     */
  private static function check_php(): bool {
    
    if ( version_compare( PHP_VERSION, self::MINIMUM_PHP, '>=' ) ) {
      return true;
    }
    
    add_action(
    'admin_notices',
    static function (): void {
      ?>
      <div class="notice notice-error">
        <p>
          <strong>
            <?php
            esc_html_e(
            'Post Customizer for Jetpack Social',
            'social-post-customizer-for-jetpack-social'
            );
            ?>
          </strong><br>
          
          <?php
          printf(
                              /* translators: %s: minimum required PHP version. */
          esc_html__(
          'Requires PHP %s or later.',
          'social-post-customizer-for-jetpack-social'
          ),
          esc_html( self::MINIMUM_PHP )
          );
          ?>
        </p>
      </div>
      <?php
    }
    );
    
    return false;
  }
  
  /**
     * Check WordPress version.
     *
     * @return bool
     */
  private static function check_wordpress(): bool {
    
    global $wp_version;
    
    if ( version_compare( (string) $wp_version, self::MINIMUM_WP, '>=' ) ) {
      return true;
    }
    
    add_action(
    'admin_notices',
    static function (): void {
      ?>
      <div class="notice notice-error">
        <p>
          <strong>
            <?php
            esc_html_e(
            'Post Customizer for Jetpack Social',
            'social-post-customizer-for-jetpack-social'
            );
            ?>
          </strong><br>
          
          <?php
          printf(
                              /* translators: %s: minimum required WordPress version. */
          esc_html__(
          'Requires WordPress %s or later.',
          'social-post-customizer-for-jetpack-social'
          ),
          esc_html( self::MINIMUM_WP )
          );
          ?>
        </p>
      </div>
      <?php
    }
    );
    
    return false;
  }
  
  /**
     * Check required PHP extensions.
     *
     * @return bool
     */
  private static function check_extensions(): bool {
    
    foreach ( self::REQUIRED_EXTENSIONS as $extension ) {
      
      if ( extension_loaded( $extension ) ) {
        continue;
      }
      
      add_action(
      'admin_notices',
      static function () use ( $extension ): void {
        ?>
        <div class="notice notice-error">
          <p>
            <strong>
              <?php
              esc_html_e(
              'Post Customizer for Jetpack Social',
              'social-post-customizer-for-jetpack-social'
              );
              ?>
            </strong><br>
            
            <?php
            esc_html_e(
            'Required PHP extension is missing:',
            'social-post-customizer-for-jetpack-social'
            );
            ?>
            
            <code><?php echo esc_html( $extension ); ?></code>
          </p>
        </div>
        <?php
      }
      );
      
      return false;
    }
    
    return true;
  }
  
  /**
     * Check whether Jetpack Social is available.
     *
     * This does not stop the plugin from loading.
     *
     * @return bool
     */
  public static function has_jetpack_social(): bool {
    
    return class_exists( '\Automattic\Jetpack\Social\Social' )
    || class_exists( '\Automattic\Jetpack\Connection\Manager' );
  }
}
