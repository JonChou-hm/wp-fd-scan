<?php
/**
 * Tools Controller
 *
 * Builds the ViewModel for the Tools admin page.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Tools;


defined( 'ABSPATH' ) || exit;

/**
 * Tools Controller.
 */
final class ToolsController {
  
  /**
   * Build the Language Builder view model.
   *
   * @return array<string,mixed>
   */
  public function build(): array {
    return array(
      'page_title' => __( 'Language Builder', 'social-post-customizer-for-jetpack-social' ),
      'generated' => current_time( 'mysql' ),
      'language_builder' => $this->buildLanguageBuilder(),
    );
  }

  /**
     * Language Builder section.
     *
     * @return array<string,mixed>
     */
  private function buildLanguageBuilder(): array {
    return array(
    'available' => true,

    'pot_file' =>
    JSPC_PLUGIN_DIR . 'languages/social-post-customizer-for-jetpack-social.pot',

    'po_file' =>
    JSPC_PLUGIN_DIR . 'languages/social-post-customizer-for-jetpack-social-ja_JP.po',

    'mo_file' =>
    JSPC_PLUGIN_DIR . 'languages/social-post-customizer-for-jetpack-social-ja_JP.mo',

    'locales' =>
    array_intersect_key(
     \JetpackSocialPostCustomizer\Build\Services\LocaleCatalog::locales(),
     array_flip(\JetpackSocialPostCustomizer\Core\Plugin::supportedLocales())
     ),

    'current_locale' =>
    \JetpackSocialPostCustomizer\Core\Plugin::selectedLocale(),

    'build_nonce' => wp_create_nonce(
    'jspc_language_builder'
    ),
    );
  }
}