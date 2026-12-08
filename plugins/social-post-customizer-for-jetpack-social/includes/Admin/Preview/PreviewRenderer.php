<?php
/**
 * Preview Renderer
 *
 * Renders the Preview admin page.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Preview;

use JetpackSocialPostCustomizer\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Preview Renderer.
 *
 * Responsible for rendering the Preview admin screen.
 *
 * @since 3.0.0
 */
final class PreviewRenderer {
  
  /**
     * Views directory.
     */
  private const VIEW_PATH = __DIR__ . '/Views/';
  
  /**
     * Render preview page.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  public function render(
  array $viewModel
  ): void {

    /*
     * Fix62: Rendering is a locale boundary. Use the locale that produced
     * this ViewModel and reload the JSPC domain before any gettext call.
     */
    $locale = isset( $viewModel['locale'] )
      && is_string( $viewModel['locale'] )
      ? $viewModel['locale']
      : Plugin::selectedLocale();

    $previousLocale = Plugin::beginLocale( $locale );

    try {
      $this->renderHeader(
      $viewModel
      );

      $this->renderToolbar(
      $viewModel
      );

      echo '<div class="jspc-preview-layout">';

      $this->renderContent(
      $viewModel
      );

      echo '</div>';

      $this->renderFooter(
      $viewModel
      );
    } finally {
      Plugin::endSelectedLocale( $previousLocale );
    }
  }

  /**
     * Render page header.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderHeader(
  array $viewModel
  ): void {
    
    echo '<div class="wrap jspc-preview-page">';
    
    echo '<h1 class="wp-heading-inline">';
    
    echo esc_html(
    (string) (
    $viewModel['page_title']
    ?? __(
    'Social Message Preview',
    'social-post-customizer-for-jetpack-social'
    )
    )
    );
    
    echo '</h1>';
    
    if ( ! empty( $viewModel['generated'] ) ) {
      
      printf(
      '<p class="description">%s %s</p>',
      esc_html__(
      'Generated:',
      'social-post-customizer-for-jetpack-social'
      ),
      esc_html(
      (string) $viewModel['generated']
      )
      );
      
    }
    
    echo '</div>';
  }
  
  /**
     * Render toolbar.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderToolbar(
  array $viewModel
  ): void {
    
    $this->includeView(
    'toolbar',
    $viewModel
    );
  }
  
  /**
     * Render page content.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderContent(
  array $viewModel
  ): void {
    
    echo '<div class="jspc-preview-content">';
    
    $this->renderPreview(
    $viewModel
    );
    
    // Free edition preview shows only the generated social message.
    // Statistics, hashtag summary, network analysis, template source and
    // template variables are not part of the Free preview UI.
    echo '</div>';
  }
  /**
     * Render page footer.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderFooter(
  array $viewModel
  ): void {
    
    $this->includeView(
    'footer',
    $viewModel
    );
  }
  
  /**
     * Include a view file.
     *
     * @param string              $view      View name.
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function includeView(
  string $view,
  array $viewModel = array()
  ): void {
    
    $file = self::VIEW_PATH . $view . '.php';
    
    if ( ! $this->viewExists( $file ) ) {
      
      printf(
      '<div class="notice notice-error"><p>%s</p></div>',
      sprintf(
                  /* translators: %s: view name. */
      esc_html__(
      'View "%s" was not found.',
      'social-post-customizer-for-jetpack-social'
      ),
      esc_html( $view )
      )
      );
      
      return;
    }
    
    /**
         * Expose ViewModel variables.
         */
    extract(
    $viewModel,
    EXTR_SKIP
    );
    
    include $file;
  }
  
  /**
     * Determine whether a view exists.
     *
     * @param string $file View file.
     *
     * @return bool
     */
  private function viewExists(
  string $file
  ): bool {
    
    return is_readable( $file );
  }
  
  
  /**
     * Format a value for display.
     *
     * @param mixed $value Value.
     *
     * @return string
     */
  private function formatValue(
  mixed $value
  ): string {

    if ( is_bool( $value ) ) {

      return $value
      ? __( 'Yes', 'social-post-customizer-for-jetpack-social' )
      : __( 'No', 'social-post-customizer-for-jetpack-social' );
    }

    if ( is_array( $value ) ) {

      return implode(
      ', ',
      array_map(
      fn ( $item ): string => $this->formatValue( $item ),
      $value
      )
      );
    }

    if ( null === $value ) {
      return '';
    }

    if ( is_object( $value ) ) {

      if ( $value instanceof \WP_Post ) {

        return sprintf(
        'WP_Post #%d: %s',
        (int) $value->ID,
        (string) $value->post_title
        );
      }

      return sprintf(
      'Object: %s',
      get_class( $value )
      );
    }

    return (string) $value;
  }

  /**
     * Get the views directory.
     *
     * @return string
     */
  public function getViewPath(): string {
    
    return self::VIEW_PATH;
  }

  /**
     * Render preview message.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderPreview(
  array $viewModel
  ): void {
    
    echo '<div class="jspc-card jspc-preview-card">';
    
    echo '<h2>';
    $sectionTitle = __(
    'Social Message Preview',
    'social-post-customizer-for-jetpack-social'
    );
    echo esc_html( $sectionTitle );
    echo '</h2>';
    
    if ( ! empty( $viewModel['title'] ) ) {
      
      printf(
      '<p class="jspc-preview-featured-image-label">《%s》</p>',
      esc_html__(
      'Featured Image',
      'social-post-customizer-for-jetpack-social'
      )
      );
      
      
      printf(
      '<p class="jspc-preview-title"><strong>%s</strong></p>',
      esc_html(
      (string) $viewModel['title']
      )
      );
    }
    
    if ( ! empty( $viewModel['permalink'] ) ) {
      
      printf(
      '<p class="jspc-preview-url"><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>',
      esc_url(
      (string) $viewModel['permalink']
      ),
      esc_html(
      (string) $viewModel['permalink']
      )
      );
    }
    
    echo '<textarea';
    echo ' class="large-text code jspc-preview-message"';
    echo ' rows="14"';
    echo ' readonly>';
    
    echo esc_textarea(
    (string) (
    $viewModel['message']
    ?? ''
    )
    );
    
    echo '</textarea>';
    
    echo '</div>';
  }
  
  /**
     * Render statistics.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderStatistics(
  array $viewModel
  ): void {
    
    $statistics = $viewModel['statistics'] ?? array();
    
    echo '<div class="jspc-card jspc-statistics-card">';
    
    echo '<h2>';
    esc_html_e(
    'Statistics',
    'social-post-customizer-for-jetpack-social'
    );
    echo '</h2>';
    
    if ( empty( $statistics ) ) {
      
      echo '<p>';
      
      esc_html_e(
      'No statistics available.',
      'social-post-customizer-for-jetpack-social'
      );
      
      echo '</p>';
      echo '</div>';
      
      return;
    }
    
    echo '<table class="widefat striped">';
    
    $statisticLabels = array(
      'characters' => __( 'Characters', 'social-post-customizer-for-jetpack-social' ),
      'words'      => __( 'Words', 'social-post-customizer-for-jetpack-social' ),
      'hashtags'   => __( 'Hashtags', 'social-post-customizer-for-jetpack-social' ),
      'urls'       => __( 'URLs', 'social-post-customizer-for-jetpack-social' ),
      'lines'      => __( 'Lines', 'social-post-customizer-for-jetpack-social' ),
    );

    foreach ( $statistics as $label => $value ) {
      
      echo '<tr>';
      
      $displayLabel = $statisticLabels[ $label ] ?? ucwords(
        str_replace(
          '_',
          ' ',
          (string) $label
        )
      );
      
      printf(
      '<th>%s</th>',
      esc_html( $displayLabel )
      );
      
      printf(
      '<td>%s</td>',
      'urls' === $label
      ? '<span class="jspc-url-count">' . esc_html( $this->formatValue( $value ) ) . '</span>'
      : esc_html( $this->formatValue( $value ) )
      );
      
      echo '</tr>';
    }
    
    echo '</table>';
    
    echo '<p class="description jspc-statistics-note">';
    esc_html_e(
      'The hashtag count in these statistics and the "Hashtags" section are reference values based on the current common Preview message (Facebook-based). For actual values for each social network, see the "SNS Analysis" section below.',
      'social-post-customizer-for-jetpack-social'
    );
    echo '</p>';
    
    echo '</div>';
  }
  
  /**
     * Render hashtags.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderHashtags(
  array $viewModel
  ): void {
    
    echo '<div class="jspc-card jspc-hashtags-card">';
    
    echo '<h2>';
    
    esc_html_e(
    'Hashtags',
    'social-post-customizer-for-jetpack-social'
    );
    
    echo '</h2>';
    
    $hashtags = (string) (
    $viewModel['hashtags']
    ?? ''
    );
    
    if ( '' === trim( $hashtags ) ) {
      
      echo '<p>';
      
      esc_html_e(
      'No hashtags generated.',
      'social-post-customizer-for-jetpack-social'
      );
      
      echo '</p>';
      
    } else {
      
      echo '<pre class="jspc-preview-hashtags">';
      
      echo esc_html(
      $hashtags
      );
      
      echo '</pre>';
    }
    
    echo '</div>';
  }
  /**
     * Render template variables.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderVariables(
  array $viewModel
  ): void {
    
    $context = $viewModel['context'] ?? array();
    
    echo '<div class="jspc-card jspc-variables-card">';
    
    echo '<h2>';
    
    esc_html_e(
    'Template Variables',
    'social-post-customizer-for-jetpack-social'
    );
    
    echo '</h2>';
    
    if ( empty( $context ) ) {
      
      echo '<p>';
      
      esc_html_e(
      'No template variables available.',
      'social-post-customizer-for-jetpack-social'
      );
      
      echo '</p>';
      echo '</div>';
      
      return;
    }
    
    echo '<table class="widefat striped">';
    
          $labels = array(
      'post_id'        => __( 'Post ID', 'social-post-customizer-for-jetpack-social' ),
      'post'           => __( 'Post', 'social-post-customizer-for-jetpack-social' ),
      'title'          => __( 'Title', 'social-post-customizer-for-jetpack-social' ),
      'excerpt'        => __( 'Excerpt', 'social-post-customizer-for-jetpack-social' ),
      'content'        => __( 'Content', 'social-post-customizer-for-jetpack-social' ),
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
      'hashtags'       => __( 'Hashtags', 'social-post-customizer-for-jetpack-social' ),
      );
      
foreach ( $context as $key => $value ) {
      
      $key = (string) $key;

      
      $label = $labels[ $key ] ?? __( 'Template Variable', 'social-post-customizer-for-jetpack-social' );
      
      echo '<tr>';
      
      printf(
      '<th><code>%s</code></th>',
      esc_html( $key . '（' . $label . '）' )
      );
      
      printf(
      '<td>%s</td>',
      esc_html(
      $this->formatValue( $value )
      )
      );
      
      echo '</tr>';
    }
    
    echo '</table>';
    
    echo '</div>';
  }
  
  /**
     * Render analysis results.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderNetworks(
  array $viewModel
  ): void {
    
    $analysis = $viewModel['analysis'] ?? array();
    
    echo '<div class="jspc-card jspc-networks-card">';
    
    echo '<h2>';
    
    esc_html_e(
    'Network Analysis',
    'social-post-customizer-for-jetpack-social'
    );
    
    echo '</h2>';
    
    if ( empty( $analysis ) ) {
      
      echo '<p>';
      
      esc_html_e(
      'No analysis available.',
      'social-post-customizer-for-jetpack-social'
      );
      
      echo '</p>';
      echo '</div>';
      
      return;
    }
    
    echo '<table class="widefat striped">';
    
    $analysisLabels = array(
      'statistics'     => __( 'Statistics', 'social-post-customizer-for-jetpack-social' ),
      'facebook'       => 'Facebook',
      'instagram'      => 'Instagram',
      'linkedin'       => 'LinkedIn',
      'threads'        => 'Threads',
      'mastodon'       => 'Mastodon',
      'nextdoor'       => 'Nextdoor',
      'tumblr'         => 'Tumblr',
      'bluesky'        => 'Bluesky',
      'overall'        => __( 'Overall Score', 'social-post-customizer-for-jetpack-social' ),
      'recommendation' => __( 'Recommendations', 'social-post-customizer-for-jetpack-social' ),
    );

    foreach ( $analysis as $key => $value ) {

      // Network Statistics is internal data used by the SNS-specific details.
      // Do not render it as a separate row in the user-facing analysis table.
      if ( 'network_statistics' === strtolower( (string) $key ) ) {
        continue;
      }

      echo '<tr>';

      $labelKey = strtolower( (string) $key );
      $label    = $analysisLabels[ $labelKey ] ?? ucwords( str_replace( '_', ' ', (string) $key ) );

      printf(
      '<th>%s</th>',
      esc_html( $label )
      );

      if ( in_array(
      $labelKey,
      array(
      'facebook',
      'instagram',
      'linkedin',
      'threads',
      'mastodon',
      'nextdoor',
      'tumblr',
      'bluesky',
      ),
      true
      ) ) {

        printf(
        '<td><strong class="jspc-network-score" data-network="%s">%s / 100</strong>',
        esc_attr( $labelKey ),
        esc_html( (string) (int) $value )
        );

        $this->renderNetworkDetails(
        $labelKey,
        $viewModel
        );

        echo '</td>';

      } else {

        printf(
        '<td%s>%s</td>',
        'recommendation' === $labelKey
        ? ' class="jspc-network-recommendation-summary"'
        : ( 'overall' === $labelKey ? ' class="jspc-network-score-overall"' : '' ),
        'recommendation' === $labelKey
        ? wp_kses_post( $this->renderNetworkRecommendationSummary( $viewModel ) )
        : esc_html(
        $this->formatValue( $value )
        )
        );
      }

      echo '</tr>';
    }

    echo '</table>';
    
    echo '</div>';
  }
  
  /**
   * Render SNS-specific recommendation summary.
   *
   * @param array<string,mixed> $viewModel View model.
   *
   * @return string
   */
  private function renderNetworkRecommendationSummary(
  array $viewModel
  ): string {
    $statistics = $viewModel['statistics'] ?? array();
    $networkStatistics = $viewModel['analysis']['network_statistics'] ?? array();

    if ( ! is_array( $statistics ) ) {
      $statistics = array();
    }
    if ( ! is_array( $networkStatistics ) ) {
      $networkStatistics = array();
    }

    $networks = array(
      'facebook'  => 'Facebook',
      'instagram' => 'Instagram',
      'linkedin'  => 'LinkedIn',
      'threads'   => 'Threads',
      'mastodon'  => 'Mastodon',
      'nextdoor'  => 'Nextdoor',
      'tumblr'    => 'Tumblr',
      'bluesky'   => 'Bluesky',
    );

    $characterLimits = array(
      'facebook'  => 250,
      'linkedin'  => 3000,
      'threads'   => 255,
      'mastodon'  => 500,
      'tumblr'    => 4096,
      'bluesky'   => 300,
    );

    $hashtagLimits = $this->getConfiguredHashtagLimits();

    $urlRequired = array(
      'facebook', 'instagram', 'linkedin', 'nextdoor',
    );

    $characters = (int) ( $statistics['characters'] ?? 0 );
    $hashtags   = (int) ( $statistics['hashtags'] ?? 0 );
    $urls       = (int) ( $statistics['urls'] ?? 0 );
    $showUrl    = array_key_exists( 'show_url', $viewModel )
      ? (bool) $viewModel['show_url']
      : false;

    $html = '';

    foreach ( $networks as $network => $name ) {
      $messages = array();
      $networkStat = isset( $networkStatistics[ $network ] ) && is_array( $networkStatistics[ $network ] )
        ? $networkStatistics[ $network ]
        : $statistics;
      $networkHashtags = (int) ( $networkStat['hashtags'] ?? 0 );

      if (
        isset( $characterLimits[ $network ] )
        && $characters > $characterLimits[ $network ]
      ) {
        $messages[] = sprintf(
          /* translators: %d: recommended character count. */
          __( 'Character count exceeds the recommended value of %d characters.', 'social-post-customizer-for-jetpack-social' ),
          $characterLimits[ $network ]
        );
      }

      if (
        isset( $hashtagLimits[ $network ] )
        && $networkHashtags > $hashtagLimits[ $network ]
      ) {
        $messages[] = sprintf(
          /* translators: %d: recommended hashtag count. */
          __( 'We recommend reducing the number of hashtags to %d or fewer.', 'social-post-customizer-for-jetpack-social' ),
          $hashtagLimits[ $network ]
        );
      }

      if ( $showUrl && in_array( $network, $urlRequired, true ) && 0 === $urls ) {
        $messages[] = __(
          'We recommend adding the article URL.',
          'social-post-customizer-for-jetpack-social'
        );
      }

      if ( empty( $messages ) ) {
        $messages[] = __(
          'This social network message is well balanced.',
          'social-post-customizer-for-jetpack-social'
        );
      }

      $hashtagSummary = isset( $hashtagLimits[ $network ] )
        ? sprintf(
          /* translators: 1: recommended hashtag count, 2: current hashtag count. */
          __( 'Hashtag Count: Recommended %1$d / Current %2$d', 'social-post-customizer-for-jetpack-social' ),
          $hashtagLimits[ $network ],
          $networkHashtags
        )
        : sprintf(
          /* translators: %d: current hashtag count. */
          __( 'Hashtag Count: No recommendation / Current %d', 'social-post-customizer-for-jetpack-social' ),
          $networkHashtags
        );

      $html .= '<div class="jspc-network-recommendation">';
      $html .= '<strong>' . esc_html( $name ) . '：</strong> ';
      $html .= esc_html( $hashtagSummary );
      $html .= ' — ';
      $html .= esc_html( implode( ' ', $messages ) );
      $html .= '</div>';
    }

    return $html;
  }

  /**
     * Render platform-specific analysis details.
     *
     * @param string              $network Network key.
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  private function renderNetworkDetails(
  string $network,
  array $viewModel
  ): void {

    $statistics = $viewModel['statistics'] ?? array();
    $networkStatistics = $viewModel['analysis']['network_statistics'] ?? array();

    if ( ! is_array( $statistics ) ) {
      $statistics = array();
    }
    if ( ! is_array( $networkStatistics ) ) {
      $networkStatistics = array();
    }

    if ( isset( $networkStatistics[ $network ] ) && is_array( $networkStatistics[ $network ] ) ) {
      $statistics = array_merge( $statistics, $networkStatistics[ $network ] );
    }

    $limits = array(
    'facebook'  => 63206,
    'instagram' => null,
    'linkedin'  => 3000,
    'threads'   => 255,
    'mastodon'  => 500,
    'nextdoor'  => null,
    'tumblr'    => 4096,
    'bluesky'   => 300,
    );

    $limit      = $limits[ $network ] ?? null;
    $characters = (int) ( $statistics['characters'] ?? 0 );
    $hashtags   = (int) ( $statistics['hashtags'] ?? 0 );
    $urls       = (int) ( $statistics['urls'] ?? 0 );

    echo '<details class="jspc-network-details" data-network="' . esc_attr( $network ) . '">';
    echo '<summary>';
    esc_html_e(
    'Detailed Analysis',
    'social-post-customizer-for-jetpack-social'
    );
    echo '</summary>';

    echo '<ul class="jspc-network-detail-list">';

    echo '<li><strong>';
    esc_html_e( 'Characters', 'social-post-customizer-for-jetpack-social' );
    echo ':</strong> ';
    echo esc_html( (string) $characters );

    if ( null !== $limit ) {
      echo ' / ';
      echo esc_html( (string) $limit );
      echo ' ';
      esc_html_e( 'Character Limit', 'social-post-customizer-for-jetpack-social' );

      if ( $characters > $limit ) {
        echo ' ⚠️ ';
        esc_html_e( 'Over the Limit', 'social-post-customizer-for-jetpack-social' );
      } else {
        echo ' ✓ ';
        esc_html_e( 'Within the Limit', 'social-post-customizer-for-jetpack-social' );
      }
    } else {
      echo ' / ';
      esc_html_e( 'Official limit not confirmed', 'social-post-customizer-for-jetpack-social' );
    }
    echo '</li>';

    $detailHashtagLimits = $this->getConfiguredHashtagLimits();

    echo '<li><strong>';
    esc_html_e( 'Hashtag Count', 'social-post-customizer-for-jetpack-social' );
    echo ':</strong> ';

    if ( isset( $detailHashtagLimits[ $network ] ) ) {
      printf(
        /* translators: 1: recommended hashtag count, 2: current hashtag count. */
        esc_html__( 'Hashtag Count: Recommended %1$d / Current %2$d', 'social-post-customizer-for-jetpack-social' ),
        esc_html( (string) (int) $detailHashtagLimits[ $network ] ),
        esc_html( (string) (int) $hashtags )
      );
    } else {
      printf(
        /* translators: %d: current hashtag count. */
        esc_html__( 'Hashtag Count: No Recommendation / Current %d', 'social-post-customizer-for-jetpack-social' ),
        esc_html( (string) (int) $hashtags )
      );
    }

    echo '</li>';

    echo '<li><strong>';
    esc_html_e( 'URL Count', 'social-post-customizer-for-jetpack-social' );
    echo ':</strong> ';
    echo '<span class="jspc-url-count">' . esc_html( (string) $urls ) . '</span>';
    echo ' ';
    esc_html_e( 'Current Value (count)', 'social-post-customizer-for-jetpack-social' );
    echo '</li>';

    echo '</ul>';

    /*
     * Platform-specific recommendation.
     *
     * Keep this separate from the global recommendation so each SNS is
     * judged against its own limits/thresholds and the user's current
     * Preview statistics. Unknown official limits are not treated as errors.
     */
    $recommendations = array();

    $characterLimits = array(
      'facebook'  => 250,
      'linkedin'  => 3000,
      'threads'   => 255,
      'mastodon'  => 500,
      'tumblr'    => 4096,
      'bluesky'   => 300,
    );

    $hashtagLimits = $this->getConfiguredHashtagLimits();

    $urlLimits = array(
      'facebook'  => 1,
      'instagram' => 1,
      'linkedin'  => 1,
      'nextdoor'  => 1,
    );

    if (
      isset( $characterLimits[ $network ] )
      && $characters > $characterLimits[ $network ]
    ) {
      $recommendations[] = sprintf(
        /* translators: %d: character limit. */
        __( 'Character count exceeds the recommended value of %d characters.', 'social-post-customizer-for-jetpack-social' ),
        $characterLimits[ $network ]
      );
    }

    if (
      isset( $hashtagLimits[ $network ] )
      && $hashtags > $hashtagLimits[ $network ]
    ) {
      $recommendations[] = sprintf(
        /* translators: %d: hashtag limit. */
        __( 'We recommend reducing the number of hashtags to %d or fewer.', 'social-post-customizer-for-jetpack-social' ),
        $hashtagLimits[ $network ]
      );
    }

    $showUrl = array_key_exists( 'show_url', $viewModel )
      ? (bool) $viewModel['show_url']
      : false;

    if ( $showUrl && isset( $urlLimits[ $network ] ) ) {
      if ( 0 === $urls ) {
        $recommendations[] = __(
          'We recommend adding the article URL.',
          'social-post-customizer-for-jetpack-social'
        );
      } elseif ( $urls > $urlLimits[ $network ] ) {
        $recommendations[] = sprintf(
          /* translators: %d: URL limit. */
          __( 'We recommend reducing the number of URLs to %d or fewer.', 'social-post-customizer-for-jetpack-social' ),
          $urlLimits[ $network ]
        );
      }
    }

    echo '<li class="jspc-network-detail-recommendation"><strong>';
    esc_html_e( 'Recommendations', 'social-post-customizer-for-jetpack-social' );
    echo ':</strong> ';

    if ( empty( $recommendations ) ) {
      esc_html_e(
        'This social network message is well balanced.',
        'social-post-customizer-for-jetpack-social'
      );
    } else {
      echo esc_html( implode( ' ', $recommendations ) );
    }

    echo '</li>';

    echo '<p class="description">';
    esc_html_e(
    'The character limit is based on official Jetpack Social documentation. When no official limit is confirmed for hashtag or URL counts, only the current value is displayed.',
    'social-post-customizer-for-jetpack-social'
    );
    echo '</p>';

    echo '</details>';
  }

  /**
     * Render template source.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  /**
   * Get configured per-network hashtag limits.
   *
   * @return array<string,int>
   */
  private function getConfiguredHashtagLimits(): array {
    // Fix82: Keep analysis recommendations aligned with the per-network
    // defaults/settings used by the Settings page.
    $defaults = array(
      'facebook'  => 2,
      'instagram' => 5,
      'linkedin'  => 3,
      'threads'   => 1,
      'mastodon'  => 4,
      'nextdoor'  => 2,
      'tumblr'    => 10,
      'bluesky'   => 2,
    );
    $options = get_option( 'jspc_options', array() );
    $limits = is_array( $options ) && isset( $options['network_hashtag_limits'] ) && is_array( $options['network_hashtag_limits'] )
      ? $options['network_hashtag_limits'] : array();
    foreach ( $defaults as $network => $default ) {
      $defaults[ $network ] = isset( $limits[ $network ] )
        ? max( 0, min( 30, (int) $limits[ $network ] ) )
        : $default;
    }
    return $defaults;
  }

  private function renderTemplate(
  array $viewModel
  ): void {
    
    echo '<div class="jspc-card jspc-template-card">';
    
    echo '<h2>';
    
    esc_html_e(
    'Template',
    'social-post-customizer-for-jetpack-social'
    );
    
    echo '</h2>';
    
    $template = (string) (
    $viewModel['template']
    ?? ''
    );
    
    if ( '' === trim( $template ) ) {
      
      echo '<p>';
      
      esc_html_e(
      'No template configured.',
      'social-post-customizer-for-jetpack-social'
      );
      
      echo '</p>';
      
    } else {
      
      echo '<pre class="jspc-template-source">';
      
      echo esc_html( $template );
      
      echo '</pre>';
    }
    
    echo '</div>';
  }
}
