<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer and are intentionally unprefixed.
/**
 * Template View
 *
 * Displays the active template and available placeholders.
 *
 * Available variables:
 *
 * @var string $template
 * @var array  $context
 * @var string $message
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$template = isset( $template )
? (string) $template
: '';

$context = isset( $context ) && is_array( $context )
? $context
: array();

$message = isset( $message )
? (string) $message
: '';
?>

<div class="jspc-card jspc-template-card">
  
  <div class="jspc-card-header">
    
    <h2>
      
      <?php esc_html_e(
      'Template',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </h2>
    
  </div>
  
  <div class="jspc-card-body">
    
    <p class="description">
      
      <?php esc_html_e(
      'Current template used to generate the social message.',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </p>
    
    <textarea
    class="large-text code"
    rows="8"
    readonly><?php echo esc_textarea( $template ); ?></textarea>
    
  </div>
  
</div>

<div class="jspc-card jspc-placeholder-card">
  
  <div class="jspc-card-header">
    
    <h2>
      
      <?php esc_html_e(
      'Available Placeholders',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </h2>
    
  </div>
  
  <div class="jspc-card-body">
    
    <table class="widefat striped">
      
      <thead>
      
      <tr>
        
        <th width="35%">
        
        <?php esc_html_e(
        'Placeholder',
        'social-post-customizer-for-jetpack-social'
        ); ?>
        
        </th>
        
        <th>
        
        <?php esc_html_e(
        'Current Value',
        'social-post-customizer-for-jetpack-social'
        ); ?>
        
        </th>
        
      </tr>
      
      </thead>
      
      <tbody>
      
      <?php foreach ( $context as $placeholder => $value ) : ?>
      <?php
      $placeholder_labels = array(
        'post_id'        => __( 'Post ID', 'social-post-customizer-for-jetpack-social' ),
        'post'           => __( 'Post', 'social-post-customizer-for-jetpack-social' ),
        'title'          => __( 'Title', 'social-post-customizer-for-jetpack-social' ),
        'excerpt'        => __( 'Excerpt', 'social-post-customizer-for-jetpack-social' ),
        'url'            => __( 'URL', 'social-post-customizer-for-jetpack-social' ),
        'short_url'      => __( 'Short URL', 'social-post-customizer-for-jetpack-social' ),
        'author'         => __( 'Author', 'social-post-customizer-for-jetpack-social' ),
        'author_id'      => __( 'Author ID', 'social-post-customizer-for-jetpack-social' ),
        'date'           => __( 'Published Date', 'social-post-customizer-for-jetpack-social' ),
        'time'           => __( 'Time', 'social-post-customizer-for-jetpack-social' ),
        'datetime'       => __( 'Date & Time', 'social-post-customizer-for-jetpack-social' ),
        'slug'           => __( 'Slug', 'social-post-customizer-for-jetpack-social' ),
        'status'         => __( 'Status', 'social-post-customizer-for-jetpack-social' ),
        'type'           => __( 'Post Type', 'social-post-customizer-for-jetpack-social' ),
        'site_name'      => __( 'Site Name', 'social-post-customizer-for-jetpack-social' ),
        'site_url'       => __( 'Site URL', 'social-post-customizer-for-jetpack-social' ),
        'featured_image' => __( 'Featured Image', 'social-post-customizer-for-jetpack-social' ),
        'category'       => __( 'Category', 'social-post-customizer-for-jetpack-social' ),
        'categories'     => __( 'Categories', 'social-post-customizer-for-jetpack-social' ),
        'tag'            => __( 'Tag', 'social-post-customizer-for-jetpack-social' ),
        'tags'           => __( 'Tags', 'social-post-customizer-for-jetpack-social' ),
        'featured'       => __( 'Featured', 'social-post-customizer-for-jetpack-social' ),
        'modified'       => __( 'Modified', 'social-post-customizer-for-jetpack-social' ),
      );
      $placeholder_key = (string) $placeholder;
      $placeholder_label = $placeholder_labels[ $placeholder_key ] ?? '';
      $placeholder_display = $placeholder_label
        ? $placeholder_key . '（' . $placeholder_label . '）'
        : $placeholder_key;
      ?>
      
      <tr>
        
        <td>
          
          <code>
            
            <?php echo esc_html( $placeholder_display ); ?>
            
          </code>
          
        </td>
        
        <td>
          
          <?php
          if ( is_scalar( $value ) || null === $value ) {
            
            echo esc_html(
            (string) $value
            );
            
          } else {
            
            echo esc_html(
            wp_json_encode(
            $value,
            JSON_UNESCAPED_UNICODE
            )
            );
            
          }
          ?>
          
        </td>
        
      </tr>
      
      <?php endforeach; ?>
      
      </tbody>
      
    </table>
    
  </div>
  
</div>

<div class="jspc-card jspc-result-card">
  
  <div class="jspc-card-header">
    
    <h2>
      
      <?php esc_html_e(
      'Rendered Result',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </h2>
    
  </div>
  
  <div class="jspc-card-body">
    
    <textarea
    class="large-text code"
    rows="12"
    readonly><?php echo esc_textarea( $message ); ?></textarea>
    
  </div>
  
</div>