<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer and are intentionally unprefixed.
/**
 * Preview View
 *
 * Displays the generated social message preview.
 *
 * Available variables:
 *
 * @var string      $message
 * @var string      $hashtags
 * @var string      $permalink
 * @var string      $title
 * @var array       $statistics
 * @var array       $analysis
 * @var string      $generated
 * @var int         $post_id
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$message    = isset( $message ) ? (string) $message : '';
$hashtags   = isset( $hashtags ) ? (string) $hashtags : '';
$title      = isset( $title ) ? (string) $title : '';
$permalink  = isset( $permalink ) ? (string) $permalink : '';
$generated  = isset( $generated ) ? (string) $generated : '';

$statistics = isset( $statistics ) && is_array( $statistics )
? $statistics
: array();

$analysis = isset( $analysis ) && is_array( $analysis )
? $analysis
: array();

$characters = (int) ( $statistics['characters'] ?? mb_strlen( $message ) );
$hashtagsCount = (int) ( $statistics['hashtags'] ?? 0 );
$urls = (int) ( $statistics['urls'] ?? 0 );
?>

<div class="jspc-card jspc-preview-card">
  
  <div class="jspc-card-header">
    
    <h2>
      
      <?php esc_html_e(
      'Generated Social Message',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </h2>
    
    <div class="jspc-preview-meta">
      
      <?php if ( ! empty( $generated ) ) : ?>
      
      <span class="jspc-generated">
        
        <strong>
          
          <?php esc_html_e(
          'Generated:',
          'social-post-customizer-for-jetpack-social'
          ); ?>
          
        </strong>
        
        <?php echo esc_html( $generated ); ?>
        
      </span>
      
      <?php endif; ?>
      
    </div>
    
  </div>
  
  <div class="jspc-preview-body">
    
    <?php if ( ! empty( $title ) ) : ?>
    
    <div class="jspc-preview-title">
      
      <strong>
        
        <?php echo esc_html( $title ); ?>
        
      </strong>
      
    </div>
    
    <?php endif; ?>
    
    <textarea
    id="jspc-preview-message"
    class="large-text code"
    rows="14"
    readonly><?php echo esc_textarea( $message ); ?></textarea>
    
  </div>
  
  <div class="jspc-preview-summary">
    
    <table class="widefat striped">
      
      <tbody>
      
      <tr>
        
        <th>
        
        <?php esc_html_e(
        'Characters',
        'social-post-customizer-for-jetpack-social'
        ); ?>
        
        </th>
        
        <td>
          
          <?php echo esc_html( (string) $characters ); ?>
          
        </td>
        
      </tr>
      
      <tr>
        
        <th>
        
        <?php esc_html_e(
        'Hashtags',
        'social-post-customizer-for-jetpack-social'
        ); ?>
        
        </th>
        
        <td>
          
          <?php echo esc_html( (string) $hashtagsCount ); ?>
          
        </td>
        
      </tr>
      
      <tr>
        
        <th>
        
        <?php esc_html_e(
        'URLs',
        'social-post-customizer-for-jetpack-social'
        ); ?>
        
        </th>
        
        <td>
          
          <span class="jspc-url-count"><?php echo esc_html( (string) $urls ); ?></span>
          
        </td>
        
      </tr>
      
      </tbody>
      
    </table>
    
  </div>
  
  <?php if ( ! empty( $permalink ) ) : ?>
  
  <div class="jspc-preview-url">
    
    <label>
      
      <strong>
        
        <?php esc_html_e(
        'Article URL',
        'social-post-customizer-for-jetpack-social'
        ); ?>
        
      </strong>
      
    </label>
    
    <input
    type="text"
    class="regular-text code"
    readonly
    value="<?php echo esc_attr( $permalink ); ?>">
    
  </div>
  
  <?php endif; ?>
  
  <?php if ( ! empty( $hashtags ) ) : ?>
  
  <div class="jspc-preview-hashtags">
    
    <h3>
      
      <?php esc_html_e(
      'Generated Hashtags',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </h3>
    
    <textarea
    class="large-text code"
    rows="4"
    readonly><?php echo esc_textarea( $hashtags ); ?></textarea>
    
  </div>
  
  <?php endif; ?>
  
  <?php if ( ! empty( $analysis ) ) : ?>
  
  <div class="jspc-preview-score">
    
    <h3>
      
      <?php esc_html_e(
      'Social Network Scores',
      'social-post-customizer-for-jetpack-social'
      ); ?>
      
    </h3>
    
    <table class="widefat striped">
      
      <tbody>
      
      <?php foreach ( $analysis as $key => $value ) : ?>
      
      <?php if ( is_scalar( $value ) ) : ?>
      
      <tr>
        
        <th>
        
        <?php echo esc_html(
        ucwords(
        str_replace(
        '_',
        ' ',
        (string) $key
        )
        )
        ); ?>
        
        </th>
        
        <td>
          
          <?php echo esc_html( (string) $value ); ?>
          
        </td>
        
      </tr>
      
      <?php endif; ?>
      
      <?php endforeach; ?>
      
      </tbody>
      
    </table>
    
  </div>
  
  <?php endif; ?>
  
</div>