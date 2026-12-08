<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer and are intentionally unprefixed.
/**
 * Footer View
 *
 * Tools module footer.
 *
 * Available variables:
 *
 * @var string $generated
 * @var array  $system
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$generated = isset( $generated )
? (string) $generated
: '';

$system = isset( $system ) && is_array( $system )
? $system
: array();

$plugin_version = (string) (
$system['plugin_version']
?? ( defined( 'JSPC_VERSION' ) ? JSPC_VERSION : '3.0.0' )
);

$wp_version = (string) (
$system['wordpress']
?? get_bloginfo( 'version' )
);

$php_version = (string) (
$system['php_version']
?? PHP_VERSION
);

?>

<hr class="jspc-footer-separator">

<footer class="jspc-tools-footer">
  
  <div class="jspc-footer-left">
    
    <strong>
      
      <?php esc_html_e(
      'Post Customizer for Jetpack Social',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </strong>
    
    <span class="jspc-version">
      
      v<?php echo esc_html( $plugin_version ); ?>
      
    </span>
    
  </div>
  
  <div class="jspc-footer-center">
    
    <?php if ( ! empty( $generated ) ) : ?>
    
    <span>
      
      <?php esc_html_e(
      'Generated:',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      <strong>
        
        <?php echo esc_html( $generated ); ?>
        
      </strong>
      
    </span>
    
    <?php endif; ?>
    
  </div>
  
  <div class="jspc-footer-right">
    
    <button
      type="button"
      class="button button-small"
      id="jspc-copy-system-info">
      
      <span class="dashicons dashicons-clipboard"></span>
      
      <?php esc_html_e(
      'Copy System Info',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </button>
    
    <button
      type="button"
      class="button button-small"
      id="jspc-refresh-tools">
      
      <span class="dashicons dashicons-update"></span>
      
      <?php esc_html_e(
      'Refresh',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </button>
    
  </div>
  
</footer>

<?php if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) : ?>

<div class="jspc-debug-card">
  
  <h3>
    
    <?php esc_html_e(
    'Debug Information',
    'social-post-customizer-for-jetpack-social'
    ); ?>
    
  </h3>
  
  <table class="widefat striped">
    
    <tbody>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'Plugin',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( $plugin_version ); ?>
        
      </td>
      
    </tr>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'WordPress',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( $wp_version ); ?>
        
      </td>
      
    </tr>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'PHP',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( $php_version ); ?>
        
      </td>
      
    </tr>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'Memory Limit',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( ini_get( 'memory_limit' ) ); ?>
        
      </td>
      
    </tr>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'Locale',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( get_locale() ); ?>
        
      </td>
      
    </tr>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'Timezone',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( wp_timezone_string() ); ?>
        
      </td>
      
    </tr>
    
    </tbody>
    
  </table>
  
</div>

<?php endif; ?>