<?php
/**
 * Tools Renderer
 *
 * Renders the Tools admin module.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Tools Renderer.
 */
final class ToolsRenderer {
  
  /**
     * Views directory.
     */
  private const VIEW_PATH = __DIR__ . '/Views/';
  
  /**
     * Render tools page.
     *
     * @param array<string,mixed> $viewModel View model.
     *
     * @return void
     */
  public function render(
  array $viewModel
  ): void {
    
    $this->includeView(
    'page',
    $viewModel
    );
  }
  
  /**
     * Include a view.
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
      'View "%s" could not be loaded.',
      'social-post-customizer-for-jetpack-social'
      ),
      esc_html( $view )
      )
      );
      
      return;
    }
    
    extract(
    $viewModel,
    EXTR_SKIP
    );
    
    include $file;
  }
  
  /**
     * Check whether a view exists.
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
  
  
  
}
