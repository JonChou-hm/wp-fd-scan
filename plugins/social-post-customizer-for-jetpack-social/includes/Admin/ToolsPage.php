<?php
/**
 * Tools Page
 *
 * Admin entry point for the Tools module.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin;

use JetpackSocialPostCustomizer\Core\Plugin;

use JetpackSocialPostCustomizer\Contracts\HookableInterface;
use JetpackSocialPostCustomizer\Admin\Tools\ToolsController;
use JetpackSocialPostCustomizer\Admin\Tools\ToolsRenderer;
use JetpackSocialPostCustomizer\Admin\Tools\ToolsAssets;

defined( 'ABSPATH' ) || exit;

/**
 * Tools Page.
 */
final class ToolsPage {
  
  /**
     * Page slug.
     */
  public const PAGE_SLUG = 'jspc-tools';
  
  /**
     * Parent menu slug.
     */
  private const PARENT_SLUG = 'social-post-customizer-for-jetpack';
  
  /**
     * Required capability.
     */
  private const CAPABILITY = 'manage_options';
  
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
  }

  /**
     * Render page.
     *
     * @return void
     */
  public function render(): void {

    // Load the selected JSPC locale before building/rendering any UI strings.
    Plugin::beginSelectedLocale();
    
    if ( ! current_user_can( self::CAPABILITY ) ) {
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
     * Return page slug.
     *
     * @return string
     */
  public function getPageSlug(): string {
    
    return self::PAGE_SLUG;
  }
}