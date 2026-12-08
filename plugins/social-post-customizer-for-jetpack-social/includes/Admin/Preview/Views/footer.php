<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer and are intentionally unprefixed.
/**
 * Footer View
 *
 * Preview module footer.
 *
 * Available variables:
 *
 * @var string $generated
 * @var string $page_title
 * @var array  $analysis
 * @var array  $statistics
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$generated = isset( $generated ) ? (string) $generated : '';

$statistics = isset( $statistics ) && is_array( $statistics )
? $statistics
: array();

$analysis = isset( $analysis ) && is_array( $analysis )
? $analysis
: array();

$version = defined( 'JSPC_VERSION' )
? JSPC_VERSION
: '3.0.0';
?>

<hr class="jspc-footer-separator">

<div class="jspc-footer">
  
  <div class="jspc-footer-left">
    
    <strong>
      
      <?php esc_html_e(
      'Post Customizer for Jetpack Social',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </strong>
    
    <span class="jspc-version">
      
      v<?php echo esc_html( $version ); ?>
      
    </span>
    
  </div>
  
  <div class="jspc-footer-center">
    
    <?php if ( ! empty( $generated ) ) : ?>
    
    <span>
      
      <?php esc_html_e(
      'Last Generated:',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      <strong>
        
        <?php echo esc_html( $generated ); ?>
        
      </strong>
      
    </span>
    
    <?php endif; ?>
    
  </div>
  
  <div class="jspc-footer-right">
    
    <span>
      
      <?php esc_html_e(
      'Preview Module',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </span>
    
  </div>
  
</div>

<?php if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) : ?>

<div class="jspc-debug-panel">
  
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
      'Plugin Version',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( $version ); ?>
        
      </td>
      
    </tr>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'PHP Version',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( PHP_VERSION ); ?>
        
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
        
        <?php echo esc_html( get_bloginfo( 'version' ) ); ?>
        
      </td>
      
    </tr>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'Characters',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( (string) ( $statistics['characters'] ?? 0 ) ); ?>
        
      </td>
      
    </tr>
    
    <tr>
      
      <th>
      
      <?php esc_html_e(
      'Overall Score',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
      </th>
      
      <td>
        
        <?php echo esc_html( (string) ( $analysis['overall'] ?? 0 ) ); ?>/100
        
      </td>
      
    </tr>
    
    </tbody>
    
  </table>
  
</div>

<?php endif; ?>