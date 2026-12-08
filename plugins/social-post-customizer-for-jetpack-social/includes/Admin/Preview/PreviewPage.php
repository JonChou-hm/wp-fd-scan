<?php
/**
 * Preview Page
 *
 * Admin page for previewing Jetpack Social messages.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Preview;

use JetpackSocialPostCustomizer\Contracts\HookableInterface;
use JetpackSocialPostCustomizer\Services\MessageBuilder;
use JetpackSocialPostCustomizer\Repositories\OptionRepository;
use JetpackSocialPostCustomizer\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Preview Page.
 */
final class PreviewPage implements HookableInterface {
  
  /**
     * Page slug.
     */
  public const PAGE_SLUG = 'jspc-preview';
  
  /**
     * Required capability.
     */
  private const CAPABILITY = 'manage_options';
  
  /**
     * Parent menu slug.
     */
  private const PARENT_SLUG = 'social-post-customizer-for-jetpack';
  
  /**
     * Preview controller.
     *
     * @var PreviewController
     */
  private PreviewController $controller;
  
  /**
     * Preview renderer.
     *
     * @var PreviewRenderer
     */
  private PreviewRenderer $renderer;
  
  /**
     * Message builder.
     *
     * @var MessageBuilder
     */
  private MessageBuilder $messageBuilder;
  
  /**
     * Option repository.
     *
     * @var OptionRepository
     */
  private OptionRepository $options;
  
  /**
     * Constructor.
     *
     * @param PreviewController $controller Preview controller.
     * @param PreviewRenderer   $renderer   Preview renderer.
     * @param MessageBuilder    $builder    Message builder.
     * @param OptionRepository  $options    Option repository.
     */
  public function __construct(
  PreviewController $controller,
  PreviewRenderer $renderer,
  MessageBuilder $builder,
  OptionRepository $options
  ) {
    
    $this->controller     = $controller;
    $this->renderer       = $renderer;
    $this->messageBuilder = $builder;
    $this->options        = $options;
  }
  public function register(): void
  {
    add_action(
    'admin_enqueue_scripts',
    array($this, 'enqueueAssets')
    );
  }
  
  /**
     * Render preview page.
     *
     * @return void
     */
  public function render(): void {
    
    if ( ! current_user_can( self::CAPABILITY ) ) {
      wp_die(
      esc_html__(
      'You do not have permission to access this page.',
      'social-post-customizer-for-jetpack-social'
      )
      );
    }
    
    $previousLocale = Plugin::beginSelectedLocale();

    try {
      
      $viewData = $this->buildViewData();
      
      $this->renderPage( $viewData );
      
    } catch ( \Throwable $exception ) {
      
      printf(
      '<div class="notice notice-error"><p>%s</p></div>',
      esc_html( $exception->getMessage() )
      );
    } finally {
      Plugin::endSelectedLocale( $previousLocale );
    }
  }
  
  /**
     * Build view data.
     *
     * @return array<string,mixed>
     */
  private function buildViewData(): array {
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    $postId = isset( $_GET['post'] )
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    ? absint( wp_unslash( $_GET['post'] ) )
    : 0;

    // Dashboard/Help links do not have a post context. Use the newest
    // published post so the Preview screen is useful instead of rendering
    // an empty message area. A post-specific URL still always wins.
    if ( $postId < 1 ) {
      $latest = get_posts(
        array(
          'post_type'      => 'post',
          'post_status'    => 'publish',
          'posts_per_page' => 1,
          'orderby'        => 'date',
          'order'          => 'DESC',
          'no_found_rows'  => true,
        )
      );

      if ( ! empty( $latest ) && $latest[0] instanceof \WP_Post ) {
        $postId = (int) $latest[0]->ID;
      }
    }
    
    $data = $this->controller->build(
    $postId
    );
    
    // Let PreviewRenderer translate the page title at the final render locale.
    unset( $data['page_title'] );
    
    $data['nonce'] = wp_create_nonce(
    'jspc_preview'
    );
    
    $data['rest_url'] = esc_url_raw(
    rest_url( 'jspc/v1/' )
    );
    
    $data['page_slug'] = self::PAGE_SLUG;
    
    $data['settings'] = $this->options->all();
    
    return $data;
  }
  
  /**
     * Render page.
     *
     * @param array<string,mixed> $data View data.
     *
     * @return void
     */
  private function renderPage(
  array $data
  ): void {

    $this->renderer->render(
    $data
    );
  }
  /**
     * Get current preview post ID.
     *
     * @return int
     */
  private function currentPostId(): int {
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    if ( isset( $_GET['post'] ) ) {
      return absint(
      wp_unslash(
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
      $_GET['post']
      )
      );
    }
    
    return 0;
  }
  
  /**
     * Get current admin URL.
     *
     * @return string
     */
  private function currentUrl(): string {
    
    return add_query_arg(
    array(
    'page' => self::PAGE_SLUG,
    ),
    admin_url( 'admin.php' )
    );
  }
  /**
     * Enqueue admin assets.
     *
     * @param string $hook_suffix Current admin page hook.
     *
     * @return void
     */
  public function enqueueAssets(
  string $hook_suffix
  ): void {
    
    if ( ! $this->isCurrentPage() ) {
      return;
    }
    wp_enqueue_style( 'jspc-admin' );
}
  
  /**
     * Determine whether the current page is the preview page.
     *
     * @return bool
     */
  private function isCurrentPage(): bool {
    
    if ( ! is_admin() ) {
      return false;
    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    $page = isset( $_GET['page'] )
    ? sanitize_key(
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    wp_unslash( $_GET['page'] )
    )
    : '';
    
    return self::PAGE_SLUG === $page;
  }
  
  /**
     * Return admin screen ID.
     *
     * @return string
     */
  public function getScreenId(): string {
    
    return self::PARENT_SLUG . '_page_' . self::PAGE_SLUG;
  }
  
  /**
     * Return page slug.
     *
     * @return string
     */
  public function getPageSlug(): string {
    
    return self::PAGE_SLUG;
  }
  
  /**
     * Return page capability.
     *
     * @return string
     */
  public function getCapability(): string {
    
    return self::CAPABILITY;
  }
  
  /**
     * Return page title.
     *
     * @return string
     */
  public function getPageTitle(): string {
    
    return __(
    'Preview',
    'social-post-customizer-for-jetpack-social'
    );
  }
  
  /**
     * Return parent menu slug.
     *
     * @return string
     */
  public function getParentSlug(): string {
    
    return self::PARENT_SLUG;
  }
  
  /**
     * Return preview controller.
     *
     * @return PreviewController
     */
  public function controller(): PreviewController {
    
    return $this->controller;
  }
  
  /**
     * Return preview renderer.
     *
     * @return PreviewRenderer
     */
  public function renderer(): PreviewRenderer {
    
    return $this->renderer;
  }
  
  /**
     * Return message builder.
     *
     * @return MessageBuilder
     */
  public function messageBuilder(): MessageBuilder {
    
    return $this->messageBuilder;
  }
  
  /**
     * Return option repository.
     *
     * @return OptionRepository
     */
  public function options(): OptionRepository {
    
    return $this->options;
  }
}
