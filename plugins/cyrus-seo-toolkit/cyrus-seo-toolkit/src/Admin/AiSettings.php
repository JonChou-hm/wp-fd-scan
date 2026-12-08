<?php
/**
 * Admin status page for the plugin's AI features.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Admin;

use Seooptimierung\Toolkit\Support\Ai;

/**
 * A read-only status page. AI is provided by WordPress itself (the AI client in WordPress 7.0 and
 * later, with a provider connected under Settings → Connectors). This plugin
 * stores no API key and makes no request to an AI service of its own, so
 * there is nothing to configure here, only to explain and to check.
 */
final class AiSettings {

	/**
	 * Submenu page slug.
	 */
	private const PAGE_SLUG = 'seooptimierung-ai';

	/**
	 * Capability required to view this page.
	 */
	private const CAPABILITY = 'seo_wp_manage_settings';

	/**
	 * Registers the submenu page.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
	}

	/**
	 * Adds the AI submenu page.
	 */
	public function add_menu(): void {
		add_submenu_page(
			Settings::PAGE_SLUG,
			__( 'AI', 'cyrus-seo-toolkit' ),
			__( 'AI', 'cyrus-seo-toolkit' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Loads the shared admin stylesheet on this page only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function maybe_enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'seo-wp-admin', plugins_url( 'assets/admin/admin.css', \Seooptimierung\Toolkit\FILE ), array(), \Seooptimierung\Toolkit\VERSION );
	}

	/**
	 * Renders the status page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		echo '<div class="wrap seo-wp-ai-settings">';
		echo '<h1>' . esc_html__( 'Cyrus SEO Toolkit AI', 'cyrus-seo-toolkit' ) . '</h1>';
		echo '<p>' . esc_html__( 'AI is used only when you explicitly click an AI action (Bulk Editor suggestions and translations, image alt text). Nothing is called automatically. The requests go through the AI client built into WordPress; this plugin stores no API key and does not contact any AI service itself.', 'cyrus-seo-toolkit' ) . '</p>';

		if ( Ai::core_available() ) {
			echo '<p><span style="color:#00a32a;">&#10003;</span> ' . esc_html__( 'WordPress has an AI provider connected. The AI actions are available.', 'cyrus-seo-toolkit' ) . '</p>';
		} elseif ( function_exists( 'wp_ai_client_prompt' ) ) {
			echo '<p>' . esc_html__( 'This WordPress supports AI, but no provider is connected yet. Connect one under Settings → Connectors in WordPress; the AI actions then appear in the Bulk Editor and on the Image SEO screen.', 'cyrus-seo-toolkit' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'The AI actions need WordPress 7.0 or later, which can connect an AI provider once for the whole site. This site runs an older version, so the AI actions are not available here.', 'cyrus-seo-toolkit' ) . '</p>';
		}

		echo '</div>';
	}
}
