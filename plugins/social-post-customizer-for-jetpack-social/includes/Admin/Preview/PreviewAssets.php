<?php
/**
 * Preview Assets
 *
 * Registers and enqueues assets for the Preview module.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Preview;

defined( 'ABSPATH' ) || exit;

/**
 * Preview Assets.
 */
final class PreviewAssets {
  
  /**
     * Script handle.
     */
  private const SCRIPT_HANDLE = 'jspc-preview';
  
  /**
     * Style handle.
     */
  private const STYLE_HANDLE = 'jspc-preview';
  
  /**
     * Page slug.
     */
  private const PAGE_SLUG = 'jspc-preview';
  
  /**
     * Enqueue assets.
     *
     * @return void
     */
  public function enqueue(): void {
    
    if ( ! $this->isPreviewScreen() ) {
      return;
    }
    
    $this->enqueueStyles();
    
    $this->enqueueScripts();
    
    $this->localize();
  }
  
  /**
     * Enqueue styles.
     *
     * @return void
     */
  private function enqueueStyles(): void {
    
    wp_enqueue_style( 'jspc-admin' );
  }
  
  /**
     * Enqueue scripts.
     *
     * @return void
     */
  /**
     * Enqueue the existing admin script on the Preview screen.
     *
     * @return void
     */
  private function enqueueScripts(): void {

    wp_enqueue_script(
      'jspc-admin',
      JSPC_PLUGIN_URL . 'assets/admin.js',
      array( 'jquery' ),
      JSPC_VERSION,
      true
    );
  }

  /**
     * Localize script.
     *
     * @return void
     */
  private function localize(): void {
    
    wp_localize_script(
    'jspc-admin',
    'jspcAdmin',
    array(
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'nonce' => wp_create_nonce( 'jspc_admin' ),
    'version' => JSPC_VERSION,
    'pluginUrl' => JSPC_PLUGIN_URL,
    'i18n' => array(
    'preview' => __(
    'Generating preview...',
    'social-post-customizer-for-jetpack-social'
    ),
    'error' => __(
    'An unexpected error occurred.',
    'social-post-customizer-for-jetpack-social'
    ),
    ),
    )
    );

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    $postId = isset( $_GET['post'] )
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    ? absint( wp_unslash( $_GET['post'] ) )
    : 0;

    wp_localize_script(
    'jspc-admin',
    'jspcPreview',
    array(
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'postId' => $postId,
    'restUrl' => esc_url_raw(
    rest_url( 'jspc/v1/' )
    ),
    'nonce' => wp_create_nonce( 'wp_rest' ),
    'previewNonce' => wp_create_nonce( 'jspc_preview' ),
    'page' => self::PAGE_SLUG,
    'version' => JSPC_VERSION,
    /*
     * Fix62: expose the server-authoritative selected locale to Preview JS.
     * AJAX still treats the stored user locale as canonical.
     */
    'locale' => \JetpackSocialPostCustomizer\Core\Plugin::selectedLocale(),
    'debug' => defined( 'WP_DEBUG' ) && WP_DEBUG,
    'i18n' => array(
    'generate' => __(
    'Generate Preview',
    'social-post-customizer-for-jetpack-social'
    ),
    'copy' => __(
    'Copy',
    'social-post-customizer-for-jetpack-social'
    ),
    'copied' => __(
    'Copied.',
    'social-post-customizer-for-jetpack-social'
    ),
    'loading' => __(
    'Generating preview...',
    'social-post-customizer-for-jetpack-social'
    ),
    'error' => __(
    'An unexpected error occurred.',
    'social-post-customizer-for-jetpack-social'
    ),
    'success' => __(
    'Preview updated.',
    'social-post-customizer-for-jetpack-social'
    ),
    ),
    )
    );

  }
  /**
     * Determine whether current screen is Preview.
     *
     * @return bool
     */
  private function isPreviewScreen(): bool {
    
    if ( ! is_admin() ) {
      return false;
    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    $page = isset( $_GET['page'] )
    ? sanitize_key(
    wp_unslash(
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing/asset selection; this GET parameter is not a state-changing form submission.
    $_GET['page']
    )
    )
    : '';
    
    return self::PAGE_SLUG === $page;
  }
  
  /**
     * Register hooks.
     *
     * @return void
     */
  public function register(): void {
    
    add_action(
    'admin_enqueue_scripts',
    array(
    $this,
    'enqueue',
    )
    );
  }
  
  /**
     * Return script handle.
     *
     * @return string
     */
  public function scriptHandle(): string {
    
    return self::SCRIPT_HANDLE;
  }
  
  /**
     * Return style handle.
     *
     * @return string
     */
  public function styleHandle(): string {
    
    return self::STYLE_HANDLE;
  }
}
