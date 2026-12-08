<?php
/**
 * Preview Controller
 *
 * Coordinates all services required to build the Preview page.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Preview;

use JetpackSocialPostCustomizer\Core\Plugin;

use JetpackSocialPostCustomizer\Services\TemplateEngine;
use JetpackSocialPostCustomizer\Repositories\OptionRepository;
use JetpackSocialPostCustomizer\Services\HashtagManager;
use JetpackSocialPostCustomizer\Services\MessageBuilder;
use JetpackSocialPostCustomizer\Services\PostContextBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Preview controller.
 *
 * Builds the complete ViewModel used by PreviewRenderer.
 *
 * @since 3.0.0
 */
final class PreviewController {
  
  /**
     * Message builder.
     *
     * @var MessageBuilder
     */
  private MessageBuilder $messageBuilder;
  
  /**
     * Post context builder.
     *
     * @var PostContextBuilder
     */
  private PostContextBuilder $contextBuilder;

  /**
     * Hashtag manager.
     *
     * @var HashtagManager
     */
  private HashtagManager $hashtagManager;
  
  /**
 * Template engine.
 *
 * @var TemplateEngine
 */
  private TemplateEngine $templateEngine;
  
  /**
     * Preview analyzer.
     *
     * @var PreviewAnalyzer
     */
  private PreviewAnalyzer $analyzer;
  
  /**
     * Option repository.
     *
     * @var OptionRepository
     */
  private OptionRepository $options;
  
  /**
     * Constructor.
     *
     * @param MessageBuilder     $messageBuilder Message builder.
     * @param PostContextBuilder $contextBuilder Context builder.
     * @param TemplateEngine     $templateEngine Template engine.
     * @param HashtagManager     $hashtagManager Hashtag manager.
     * @param PreviewAnalyzer    $analyzer       Preview analyzer.
     * @param OptionRepository   $options        Option repository.
     */
  public function __construct(
  MessageBuilder $messageBuilder,
  PostContextBuilder $contextBuilder,
  HashtagManager $hashtagManager,
  TemplateEngine $templateEngine,
  PreviewAnalyzer $analyzer,
  OptionRepository $options
  ){
    
    $this->messageBuilder = $messageBuilder;
    $this->contextBuilder = $contextBuilder;
    $this->hashtagManager = $hashtagManager;
    $this->templateEngine = $templateEngine;
    $this->analyzer       = $analyzer;
    $this->options        = $options;
  }
  /**
     * Build preview ViewModel.
     *
     * @param int $postId WordPress post ID.
     *
     * @return array<string,mixed>
     */
  public function build(
   int $postId,
   ?bool $showUrl = null
   ): array {

    /*
     * Fix62: Preview data generation is a locale boundary. All translated
     * values in the ViewModel are produced while the selected JSPC locale is
     * active, preventing another locale from leaking into analysis data.
     */
    $previousLocale = Plugin::beginSelectedLocale();

    try {
      return $this->buildLocalized(
      $postId,
      $showUrl
      );
    } finally {
      Plugin::endSelectedLocale( $previousLocale );
    }
  }

  private function buildLocalized(
   int $postId,
   ?bool $showUrl = null
   ): array {
    
    if ( ! $this->validatePost( $postId ) ) {
      return $this->emptyViewModel();
    }
    
    $post = get_post( $postId );
    
    if ( ! $post instanceof \WP_Post ) {
      return $this->emptyViewModel();
    }
    
    if ( null === $showUrl ) {
      $showUrl = (bool) $this->options->get(
      'show_url',
      false
      );
    }

    $message = $this->messageBuilder->build(
    $postId,
    $showUrl
    );
    
    $context = $this->contextBuilder->build( $postId );
    
    $hashtags = $this->hashtagManager->build( $postId );

    /*
     * Fix83: Keep the existing common Preview message/hashtags untouched.
     * Build separate hashtag counts only for SNS analysis so each network
     * can be evaluated against its own configured maximum.
     */
    $analysisNetworks = array(
      'facebook',
      'instagram',
      'linkedin',
      'threads',
      'mastodon',
      'nextdoor',
      'tumblr',
      'bluesky',
    );

    $networkHashtagCounts = array();
    foreach ( $analysisNetworks as $network ) {
      $networkHashtags = $this->hashtagManager->build( $postId, $network );
      $networkHashtagCounts[ $network ] = '' !== trim( $networkHashtags )
        ? (int) preg_match_all( '/#[^\s#]+/u', $networkHashtags )
        : 0;
    }
    
    $analysis = $this->analyzer->analyze(
    $message,
    $hashtags,
    $showUrl,
    $networkHashtagCounts
    );
    
    $template = (string) $this->options->get(
    'template',
    "{title}\n\n{excerpt}\n\n{url}\n\n{hashtags}"
    );
    
    $statistics = $this->collectStatistics(
    $message,
    $showUrl
    );

    if ( '' !== trim( $hashtags ) ) {
      $statistics['hashtags'] = preg_match_all(
      '/#[^\s#]+/u',
      $hashtags
      );
    }
    
    $metadata = $this->collectMetadata( $post );
    
    return $this->buildViewModel(
    $post,
    $message,
    $context,
    $hashtags,
    $analysis,
    $template,
    $statistics,
    $metadata,
    $showUrl
    );
  }
  
  /**
     * Build the ViewModel consumed by PreviewRenderer.
     *
     * @param \WP_Post           $post       WordPress post.
     * @param string             $message    Generated message.
     * @param array<string,mixed> $context   Template context.
     * @param string             $hashtags   Generated hashtags.
     * @param array<string,mixed> $analysis  Analysis result.
     * @param string             $template   Active template.
     * @param array<string,mixed> $statistics Statistics.
     * @param array<string,mixed> $metadata  Post metadata.
     * @param bool                $showUrl   Whether the article URL is displayed.
     *
     * @return array<string,mixed>
     */
  private function buildViewModel(
  \WP_Post $post,
  string $message,
  array $context,
  string $hashtags,
  array $analysis,
  string $template,
  array $statistics,
  array $metadata,
  bool $showUrl
  ): array {
    
    return array(
    'post'        => $post,
    'post_id'     => $post->ID,
    'title'       => get_the_title( $post ),
    'permalink'   => get_permalink( $post ),
    'status'      => get_post_status( $post ),
    'author'      => get_the_author_meta(
    'display_name',
    (int) $post->post_author
    ),
    
    'message'     => $message,
    'context'     => $context,
    'hashtags'    => $hashtags,
    'analysis'    => $analysis,
    'statistics'  => $statistics,
    'template'    => $template,
    'metadata'    => $metadata,
    'show_url'    => (bool) $showUrl,
    'locale'      => Plugin::selectedLocale(),
    
    'generated'   => current_time( 'mysql' ),
    );
  }
  
  /**
     * Create an empty ViewModel.
     *
     * @return array<string,mixed>
     */
  private function emptyViewModel(): array {
    
    return array(
    'post'        => null,
    'post_id'     => 0,
    'title'       => '',
    'permalink'   => '',
    'status'      => '',
    'author'      => '',
    
    'message'     => '',
    'context'     => array(),
    'hashtags'    => '',
    'analysis'    => array(),
    'statistics'  => array(),
    'template'    => '',
    'metadata'    => array(),
    'locale'      => Plugin::selectedLocale(),
    
    'generated'   => current_time( 'mysql' ),
    );
  }
  /**
     * Build preview data as JSON.
     *
     * @param int $postId WordPress post ID.
     *
     * @return string
     */
  public function buildJson( int $postId ): string {
    
    return (string) wp_json_encode(
    $this->build( $postId ),
    JSON_PRETTY_PRINT
    | JSON_UNESCAPED_UNICODE
    | JSON_UNESCAPED_SLASHES
    );
  }
  
  /**
     * Refresh preview.
     *
     * @param int $postId WordPress post ID.
     *
     * @return array<string,mixed>
     */
  public function refresh( int $postId ): array {
    
    return $this->build( $postId );
  }
  
  /**
     * Build debug information.
     *
     * @param int $postId WordPress post ID.
     *
     * @return array<string,mixed>
     */
  public function debug( int $postId ): array {
    
    $post = get_post( $postId );
    
    return array(
    'post_id'      => $postId,
    'post_exists'  => $post instanceof \WP_Post,
    'post_status'  => $post instanceof \WP_Post
    ? $post->post_status
    : '',
    'message'      => $this->messageBuilder->build( $postId ),
    'context'      => $this->contextBuilder->build( $postId ),
    'hashtags'     => $this->hashtagManager->build( $postId ),
    'template'     => (string) $this->options->get(
    'template',
    ''
    ),
    'options'      => $this->options->all(),
    'generated_at' => current_time( 'mysql' ),
    );
  }
  
  /**
     * Validate preview target post.
     *
     * @param int $postId WordPress post ID.
     *
     * @return bool
     */
  public function validatePost( int $postId ): bool {
    
    if ( $postId <= 0 ) {
      return false;
    }
    
    $post = get_post( $postId );
    
    if ( ! $post instanceof \WP_Post ) {
      return false;
    }
    
    $allowed_statuses = array(
    'publish',
    'future',
    'draft',
    'pending',
    'private',
    );
    
    if ( ! in_array( $post->post_status, $allowed_statuses, true ) ) {
      return false;
    }
    
    /**
         * Allow developers to customize preview eligibility.
         *
         * @since 3.0.0
         */
    return (bool) apply_filters(
    'jspc_preview_validate_post',
    true,
    $post
    );
  }
  
  /**
     * Collect statistics for the generated preview message.
     *
     * @param string $message Generated message.
     *
     * @return array<string,mixed>
     */
  private function collectStatistics(
  string $message,
  ?bool $showUrl = null
  ): array {
    
    if ( method_exists( $this->analyzer, 'statistics' ) ) {
      /** @phpstan-ignore-next-line */
      return $this->analyzer->statistics(
      $message,
      $showUrl
      );
    }
    
    return array(
    'characters' => mb_strlen( $message ),
    'words'      => str_word_count(
    wp_strip_all_tags( $message )
    ),
    'hashtags'   => preg_match_all(
    '/#[^\s#]+/u',
    $message
    ),
    'urls'       => preg_match_all(
    '#https?://[^\s]+#i',
    $message
    ),
    'lines'      => substr_count(
    $message,
    PHP_EOL
    ) + 1,
    );
  }
  /**
     * Collect metadata for the current post.
     *
     * @param \WP_Post $post WordPress post.
     *
     * @return array<string,mixed>
     */
  private function collectMetadata( \WP_Post $post ): array {
    
    return array(
    'id'              => (int) $post->ID,
    'post_type'       => $post->post_type,
    'post_status'     => $post->post_status,
    'post_name'       => $post->post_name,
    'post_title'      => get_the_title( $post ),
    'post_excerpt'    => get_the_excerpt( $post ),
    'post_date'       => $post->post_date,
    'post_modified'   => $post->post_modified,
    'author_id'       => (int) $post->post_author,
    'author_name'     => get_the_author_meta(
    'display_name',
    (int) $post->post_author
    ),
    'permalink'       => get_permalink( $post ),
    'comment_status'  => $post->comment_status,
    'ping_status'     => $post->ping_status,
    'menu_order'      => (int) $post->menu_order,
    'featured_image'  => get_the_post_thumbnail_url(
    $post,
    'full'
    ) ?: '',
    'categories'      => wp_get_post_categories(
    $post->ID,
    array(
    'fields' => 'names',
    )
    ),
    'tags'            => wp_get_post_tags(
    $post->ID,
    array(
    'fields' => 'names',
    )
    ),
    );
  }
  
  /**
     * Get MessageBuilder instance.
     *
     * @return MessageBuilder
     */
  public function messageBuilder(): MessageBuilder {
    
    return $this->messageBuilder;
  }
  
  /**
     * Get PostContextBuilder instance.
     *
     * @return PostContextBuilder
     */
  public function contextBuilder(): PostContextBuilder {
    
    return $this->contextBuilder;
  }

  
  /**
     * Get HashtagManager instance.
     *
     * @return HashtagManager
     */
  public function hashtagManager(): HashtagManager {
    
    return $this->hashtagManager;
  }
  
  /**
     * Get PreviewAnalyzer instance.
     *
     * @return PreviewAnalyzer
     */
  public function analyzer(): PreviewAnalyzer {
    
    return $this->analyzer;
  }
  
  /**
     * Get OptionRepository instance.
     *
     * @return OptionRepository
     */
  public function options(): OptionRepository {
    
    return $this->options;
  }
}
