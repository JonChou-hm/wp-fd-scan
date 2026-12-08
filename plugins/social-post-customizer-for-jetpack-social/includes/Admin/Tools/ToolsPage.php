<?php
/**
 * Tools Page
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Tools page.
 */
final class ToolsPage {
  
  /**
     * Controller.
     *
     * @var ToolsController
     */
  private ToolsController $controller;
  
  /**
     * Renderer.
     *
     * @var ToolsRenderer
     */
  private ToolsRenderer $renderer;
  
  /**
     * Assets.
     *
     * @var ToolsAssets
     */
  private ToolsAssets $assets;
  
  /**
     * Constructor.
     *
     * @param ToolsController $controller Controller.
     * @param ToolsRenderer   $renderer   Renderer.
     * @param ToolsAssets     $assets     Assets.
     */
  public function __construct(
  ToolsController $controller,
  ToolsRenderer $renderer,
  ToolsAssets $assets
  ) {
    $this->controller = $controller;
    $this->renderer   = $renderer;
    $this->assets     = $assets;
    
    $this->assets->register();
  }
  
  /**
     * Render page.
     *
     * @return void
     */
  public function render(): void {
    
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die(
      esc_html__(
      'You do not have permission to access this page.',
      'social-post-customizer-for-jetpack-social'
      )
      );
    }
    
    $viewModel = $this->controller->build();
    
    $this->renderer->render( $viewModel );
  }
  
  /**
     * Return admin page slug.
     *
     * @return string
     */
  public function getPageSlug(): string {
    
    return 'jspc-tools';
  }
}