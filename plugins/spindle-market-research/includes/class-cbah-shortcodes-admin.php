<?php
/**
 * Research Hub "Shortcodes & Help" screen (admin only).
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CBAH_Shortcodes_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 25 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu() {
		add_submenu_page( CBAH_Admin_Dashboard::MENU_SLUG, __( 'Shortcodes & Help', 'spindle-market-research' ), __( 'Shortcodes & Help', 'spindle-market-research' ), 'edit_posts', 'cbah-shortcodes', array( $this, 'render' ) );
	}

	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'cbah-shortcodes' ) ) {
			return;
		}
		wp_enqueue_script( 'cbah-shortcode-copy', CBAH_PLUGIN_URL . 'admin/js/cbah-shortcodes.js', array(), cbah_asset_version( 'admin/js/cbah-shortcodes.js' ), true );
		wp_localize_script(
			'cbah-shortcode-copy',
			'CBAH_SHORTCODE_I18N',
			array(
				'copied'     => __( 'Copied', 'spindle-market-research' ),
				'copyPrompt' => __( 'Copy shortcode:', 'spindle-market-research' ),
			)
		);
	}

	/**
	 * Shortcodes offered to editors: tag, component name, purpose.
	 *
	 * @return array<int,array{0:string,1:string,2:string}>
	 */
	private function get_shortcodes() {
		return array(
			array( 'market_research_dashboard', __( 'Full Market Research dashboard', 'spindle-market-research' ), __( 'Insert on a dedicated Research page; includes charts, tabs and downloadable reports.', 'spindle-market-research' ) ),
			array( 'market_research_home_snapshot', __( 'Homepage market snapshot', 'spindle-market-research' ), __( 'Compact market summary for a homepage or landing page.', 'spindle-market-research' ) ),
			array( 'market_research_price_ticker', __( 'Scrolling price ticker', 'spindle-market-research' ), __( 'A ticker suitable for a page, widget or shortcode-compatible block.', 'spindle-market-research' ) ),
		);
	}

	public function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'spindle-market-research' ) );
		}
		$codes = $this->get_shortcodes();
		require CBAH_PLUGIN_PATH . 'views/admin-shortcodes.php';
	}
}
