<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer and are intentionally unprefixed.
/**
 * Preview Toolbar View
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$post_id = isset( $post_id ) ? (int) $post_id : 0;
?>

<div class="jspc-toolbar">
  
  <div class="jspc-toolbar__left">
    
    <?php
    $edit_url = $post_id > 0 ? get_edit_post_link( $post_id ) : '';
    if ( $edit_url ) :
      ?>
      <a
        class="button button-secondary"
        href="<?php echo esc_url( $edit_url ); ?>"
      >
        <span class="dashicons dashicons-arrow-left-alt2"></span>
        <?php esc_html_e(
        'Back to Post Editor',
        'social-post-customizer-for-jetpack-social'
        ); ?>
      </a>
      <?php
    endif;
    ?>
    
    <button
      type="button"
      class="button button-primary"
      id="jspc-generate-preview"
      data-post-id="<?php echo esc_attr( (string) $post_id ); ?>">
      
      <span class="dashicons dashicons-update"></span>
      
      <?php esc_html_e(
      'Generate Preview',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </button>
    

    
  </div>
  
  
</div>

<div
  id="jspc-preview-notice"
  class="notice inline"
  style="display:none;">
</div>

<div
  id="jspc-preview-loading"
  class="jspc-loading"
  style="display:none;">
  
  <span class="spinner is-active"></span>
  
  <span class="jspc-loading-text">
    
    <?php esc_html_e(
    'Generating preview...',
    'social-post-customizer-for-jetpack-social'
    ); ?>
    
  </span>
  
</div>