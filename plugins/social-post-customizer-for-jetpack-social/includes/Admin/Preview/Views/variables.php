<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer and are intentionally unprefixed.
/**
 * Variables View
 *
 * Displays all template variables available to TemplateEngine.
 *
 * Available variables:
 *
 * @var array $context
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$context = isset( $context ) && is_array( $context )
? $context
: array();

/**
 * Variable descriptions.
 *
 * Developers may extend this list using the
 * jspc_preview_variable_labels filter.
 */
$labels = apply_filters(
'jspc_preview_variable_labels',
array(
'title'      => __( 'Post Title', 'social-post-customizer-for-jetpack-social' ),
'excerpt'    => __( 'Excerpt', 'social-post-customizer-for-jetpack-social' ),
'content'    => __( 'Content', 'social-post-customizer-for-jetpack-social' ),
'url'        => __( 'Permalink', 'social-post-customizer-for-jetpack-social' ),
'short_url'  => __( 'Short URL', 'social-post-customizer-for-jetpack-social' ),
'hashtags'   => __( 'Generated Hashtags', 'social-post-customizer-for-jetpack-social' ),
'category'   => __( 'Category', 'social-post-customizer-for-jetpack-social' ),
'categories' => __( 'Categories', 'social-post-customizer-for-jetpack-social' ),
'tag'        => __( 'Tag', 'social-post-customizer-for-jetpack-social' ),
'tags'       => __( 'Tags', 'social-post-customizer-for-jetpack-social' ),
'author'     => __( 'Author', 'social-post-customizer-for-jetpack-social' ),
'date'       => __( 'Publish Date', 'social-post-customizer-for-jetpack-social' ),
'time'       => __( 'Publish Time', 'social-post-customizer-for-jetpack-social' ),
'site_name'  => __( 'Site Name', 'social-post-customizer-for-jetpack-social' ),
'site_url'   => __( 'Site URL', 'social-post-customizer-for-jetpack-social' ),
)
);
?>

<div class="jspc-card jspc-variables-card">
  
  <div class="jspc-card-header">
    
    <h2>
      
      <?php esc_html_e(
      'Template Variables',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </h2>
    
  </div>
  
  <div class="jspc-card-body">
    
    <p class="description">
      
      <?php esc_html_e(
      'These values are available when rendering message templates.',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </p>
    
    <table class="widefat striped fixed">
      
      <thead>
      
      <tr>
        
        <th style="width:25%;">
        
        <?php esc_html_e(
        'Variable',
        'social-post-customizer-for-jetpack-social'
        ); ?>
        
        </th>
        
        <th style="width:25%;">
        
        <?php esc_html_e(
        'Description',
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
      
      <?php if ( empty( $context ) ) : ?>
      
      <tr>
        
        <td colspan="3">
          
          <?php esc_html_e(
          'No template variables available.',
          'social-post-customizer-for-jetpack-social'
          ); ?>
          
        </td>
        
      </tr>
      
      <?php else : ?>
      
      <?php foreach ( $context as $key => $value ) : ?>
      
      <tr>
        
        <td>
          
          <code>
            
            <?php
            echo esc_html(
            '{' . (string) $key . '}'
            );
            ?>
            
          </code>
          
        </td>
        
        <td>
          
          <?php
          echo esc_html(
          $labels[ $key ] ?? '-'
          );
          ?>
          
        </td>
        
        <td>
          
          <?php
          if ( is_bool( $value ) ) {
            
            echo $value
            ? esc_html__( 'Yes', 'social-post-customizer-for-jetpack-social' )
            : esc_html__( 'No', 'social-post-customizer-for-jetpack-social' );
            
          } elseif ( is_array( $value ) ) {
            
            echo '<code>';
            
            echo esc_html(
            implode(
            ', ',
            array_map(
            'strval',
            $value
            )
            )
            );
            
            echo '</code>';
            
          } elseif ( null === $value ) {
            
            echo '&mdash;';
            
          } else {
            
            echo '<code>';
            
            echo esc_html(
            (string) $value
            );
            
            echo '</code>';
            
          }
          ?>
          
        </td>
        
      </tr>
      
      <?php endforeach; ?>
      
      <?php endif; ?>
      
      </tbody>
      
    </table>
    
  </div>
  
</div>