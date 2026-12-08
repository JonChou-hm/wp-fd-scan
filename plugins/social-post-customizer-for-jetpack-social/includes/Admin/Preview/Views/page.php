<?php
/**
 * Preview Page View
 *
 * Main layout for the Preview module.
 *
 * Available variables:
 *
 * @var array  $statistics
 * @var array  $analysis
 * @var array  $context
 * @var string $message
 * @var string $hashtags
 * @var string $template
 * @var string $generated
 * @var string $page_title
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;
?>

<div class="wrap jspc-preview-page">
  
  <header class="jspc-page-header">
    
    <h1 class="wp-heading-inline">
      
      <?php
      echo esc_html(
      $page_title
      ?? (
        __( 'Social Message Preview', 'social-post-customizer-for-jetpack-social' )
      )
      );
      ?>
      
    </h1>
    
    <?php if ( ! empty( $generated ) ) : ?>
    
    <p class="description">
      
      <?php esc_html_e( 'Generated:', 'social-post-customizer-for-jetpack-social' ); ?>
      
      <strong>
        
        <?php echo esc_html( (string) $generated ); ?>
        
      </strong>
      
    </p>
    
    <?php endif; ?>
    
  </header>
  
  <?php
  /**
     * Toolbar
     */
  $this->includeView(
  'toolbar',
  get_defined_vars()
  );
  ?>
  
  <div class="jspc-preview-grid">
    
    <section class="jspc-preview-main">
      
      <?php
      $this->includeView(
      'preview',
      get_defined_vars()
      );
      ?>
      
      <?php
      $this->includeView(
      'template',
      get_defined_vars()
      );
      ?>
      
    </section>
    
    <aside class="jspc-preview-sidebar">
      
      <?php
      $this->includeView(
      'statistics',
      get_defined_vars()
      );
      ?>
      
      <?php
      $this->includeView(
      'variables',
      get_defined_vars()
      );
      ?>
      
    </aside>
    
  </div>
  
  <?php
  /**
     * Optional footer.
     */
  $this->includeView(
  'footer',
  get_defined_vars()
  );
  ?>
  
</div>