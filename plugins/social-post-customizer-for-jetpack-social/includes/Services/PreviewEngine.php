<?php
/**
 * Preview Engine
 *
 * Generates preview messages for social networks.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Services;

use JetpackSocialPostCustomizer\Repositories\OptionRepository;
use JetpackSocialPostCustomizer\Services\MessageBuilder;
defined( 'ABSPATH' ) || exit;

/**
 * Preview Engine.
 */
final class PreviewEngine {
  
  /**
     * Builder service.
     *
     * @var Builder
     */
  private MessageBuilder $builder;
  
  /**
     * Options repository.
     *
     * @var OptionRepository
     */
  private OptionRepository $options;
  
  /**
     * Constructor.
     *
     * @param Builder            $builder Builder service.
     * @param OptionRepository   $options Option repository.
     */
  public function __construct(
  MessageBuilder $builder,
  OptionRepository $options
  ) {
    $this->builder = $builder;
    $this->options = $options;
  }
  
  /**
     * Generate preview.
     *
     * @param array<string,mixed> $context Context data.
     *
     * @return array<string,mixed>
     */
  public function generate( array $context ): array {
    
    $postId = (int) ( $context['post_id'] ?? 0 );
    
    $message = $postId > 0
    ? $this->builder->build( $postId )
    : '';
    
    return array(
    'message'     => $message,
    'length'      => mb_strlen( $message ),
    'hashtags'    => $this->countHashtags( $message ),
    'network'     => $this->options->get( 'preview.network', 'facebook' ),
    'generatedAt' => current_time( 'mysql' ),
    'valid'       => '' !== trim( $message ),
    );
  }
  
  /**
     * Count hashtags in the message.
     *
     * @param string $message Message.
     *
     * @return int
     */
  private function countHashtags( string $message ): int {
    
    preg_match_all( '/#[^\s#]+/u', $message, $matches );
    
    return count( $matches[0] );
  }
  
  /**
     * Get preview as HTML.
     *
     * @param array<string,mixed> $preview Preview data.
     *
     * @return string
     */
  public function renderHtml( array $preview ): string {
    
    ob_start();
    ?>
    <div class="jspc-preview">
      <div class="jspc-preview__network">
        <strong><?php echo esc_html( ucfirst( (string) $preview['network'] ) ); ?></strong>
      </div>
      
      <div class="jspc-preview__message">
        <?php echo nl2br( esc_html( (string) $preview['message'] ) ); ?>
      </div>
      
      <div class="jspc-preview__meta">
        <span>
          <?php
          printf(
          /* translators: %d: character count. */
          esc_html__( 'Characters: %d', 'social-post-customizer-for-jetpack-social' ),
          (int) $preview['length']
          );
          ?>
        </span>
        
        <span>
          <?php
          printf(
          /* translators: %d: hashtag count. */
          esc_html__( 'Hashtags: %d', 'social-post-customizer-for-jetpack-social' ),
          (int) $preview['hashtags']
          );
          ?>
        </span>
      </div>
    </div>
    <?php
    
    return (string) ob_get_clean();
  }
}
