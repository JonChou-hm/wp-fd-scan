<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer and are intentionally unprefixed.
/**
 * Statistics View
 *
 * Displays message statistics and analysis.
 *
 * Available variables:
 *
 * @var array $statistics
 * @var array $analysis
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$statistics = isset( $statistics ) && is_array( $statistics )
? $statistics
: array();

$analysis = isset( $analysis ) && is_array( $analysis )
? $analysis
: array();

$labels = array(
'characters' => __( 'Characters', 'social-post-customizer-for-jetpack-social' ),
'words'      => __( 'Words', 'social-post-customizer-for-jetpack-social' ),
'hashtags'   => __( 'Hashtags', 'social-post-customizer-for-jetpack-social' ),
'urls'       => __( 'URLs', 'social-post-customizer-for-jetpack-social' ),
'lines'      => __( 'Lines', 'social-post-customizer-for-jetpack-social' ),
);

$network_labels = array(
'facebook'  => __( 'Facebook', 'social-post-customizer-for-jetpack-social' ),
'instagram' => __( 'Instagram', 'social-post-customizer-for-jetpack-social' ),
'linkedin'  => __( 'LinkedIn', 'social-post-customizer-for-jetpack-social' ),
'threads'   => __( 'Threads', 'social-post-customizer-for-jetpack-social' ),
'mastodon'  => __( 'Mastodon', 'social-post-customizer-for-jetpack-social' ),
'nextdoor'  => __( 'Nextdoor', 'social-post-customizer-for-jetpack-social' ),
'tumblr'    => __( 'Tumblr', 'social-post-customizer-for-jetpack-social' ),
'bluesky'   => __( 'Bluesky', 'social-post-customizer-for-jetpack-social' ),
'overall'   => __( 'Overall', 'social-post-customizer-for-jetpack-social' ),
);
?>

<div class="jspc-card jspc-statistics-card">
  
  <div class="jspc-card-header">
    <h2><?php esc_html_e( 'Message Statistics', 'social-post-customizer-for-jetpack-social' ); ?></h2>
  </div>
  
  <div class="jspc-card-body">
    
    <table class="widefat striped jspc-statistics-table">
      
      <tbody>
      
      <?php foreach ( $labels as $key => $label ) : ?>
      
      <tr>
        
        <th scope="row">
        <?php echo esc_html( $label ); ?>
        </th>
        
        <td>
          <?php echo esc_html( (string) ( $statistics[ $key ] ?? 0 ) ); ?>
        </td>
        
      </tr>
      
      <?php endforeach; ?>
      
      </tbody>
      
    </table>
    
  </div>
  
</div>

<div class="jspc-card jspc-score-card">
  
  <div class="jspc-card-header">
    <h2><?php esc_html_e( 'Social Network Scores', 'social-post-customizer-for-jetpack-social' ); ?></h2>
  </div>
  
  <div class="jspc-card-body">
    
    <table class="widefat striped">
      
      <tbody>
      
      <?php foreach ( $network_labels as $key => $label ) : ?>
      
      <tr>
        
        <th scope="row">
        <?php echo esc_html( $label ); ?>
        </th>
        
        <td>
          
          <?php
          $score = (int) ( $analysis[ $key ] ?? 0 );
          
          echo esc_html(
          sprintf(
          '%d / 100',
          $score
          )
          );
          ?>
          
        </td>
        
      </tr>
      
      <?php endforeach; ?>
      
      </tbody>
      
    </table>
    
  </div>
  
</div>

<?php if ( ! empty( $analysis['recommendation'] ) && is_array( $analysis['recommendation'] ) ) : ?>

<div class="jspc-card jspc-recommendation-card">
  
  <div class="jspc-card-header">
    <h2><?php esc_html_e( 'Recommendations', 'social-post-customizer-for-jetpack-social' ); ?></h2>
  </div>
  
  <div class="jspc-card-body">
    
    <ul class="jspc-recommendations">
      
      <?php foreach ( $analysis['recommendation'] as $recommendation ) : ?>
      
      <li>
      
      <?php echo esc_html( (string) $recommendation ); ?>
      
      </li>
      
      <?php endforeach; ?>
      
    </ul>
    
  </div>
  
</div>

<?php endif; ?>