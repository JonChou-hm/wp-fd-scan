<?php
/**
 * The yellow "Upgrade" links at the bottom of the admin submenu.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds outlined yellow submenu links under "All-In-One Utilities" that
 * open the WordTenance store: "Upgrade to Pro" while Pro isn't active,
 * and "Get Woo Add-on" on a WooCommerce store while the add-on isn't
 * active. Each disappears once its plugin is active.
 */
final class UpgradeMenu {

	public const PRO_URL = 'https://wordtenance.com/plugins/all-in-one-utilities-pro/';

	public const WOO_URL = 'https://wordtenance.com/plugins/all-in-one-utilities-woo-addon/';

	public const TOOLS_URL = 'https://wordtenance.com/plugins/all-in-one-utilities-tools/';

	public const CHAT_URL = 'https://wordtenance.com/plugins/all-in-one-utilities-chat/';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		// After Menu::reorder_submenu() (999), so the links stay at the bottom.
		add_action( 'admin_menu', array( self::class, 'add_links' ), 1000 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The links to show, as id => label and store URL. The id picks the
	 * style: 'pro' is solid yellow, the others yellow-outlined.
	 *
	 * @return array<string,array{label:string,url:string}>
	 */
	public static function items(): array {

		$items = array();

		if ( ! defined( 'AIOU_PRO_VERSION' ) ) {
			$items['pro'] = array(
				'label' => __( 'Upgrade to Pro', 'all-in-one-utilities' ),
				'url'   => self::PRO_URL,
			);
		}

		if ( class_exists( 'WooCommerce' ) && ! defined( 'AIOU_WOO_VERSION' ) ) {
			$items['woo'] = array(
				'label' => __( 'Get Woo Add-on', 'all-in-one-utilities' ),
				'url'   => self::WOO_URL,
			);
		}

		/**
		 * Filters the yellow upgrade links under the admin menu.
		 *
		 * @param array<string,array{label:string,url:string}> $items Id => label and URL.
		 */
		return (array) apply_filters( 'aiou_upgrade_menu_items', $items );
	}

	/**
	 * Add the links. A full URL as the menu slug makes WordPress link
	 * straight to it.
	 *
	 * @return void
	 */
	public static function add_links(): void {
		foreach ( self::items() as $id => $item ) {
			$label = $item['label'];
			add_submenu_page(
				Menu::SLUG,
				$label,
				'<span class="aiou-upgrade-link aiou-upgrade-link--' . sanitize_html_class( (string) $id ) . '">' . esc_html( $label ) . '</span>',
				'manage_options',
				esc_url_raw( $item['url'] )
			);
		}
	}

	/**
	 * Style the links on every admin screen (the menu is everywhere) and
	 * open them in a new tab.
	 *
	 * @return void
	 */
	public static function enqueue(): void {

		if ( ! current_user_can( 'manage_options' ) || ! self::items() ) {
			return;
		}

		wp_add_inline_style(
			'admin-menu',
			'#adminmenu .wp-submenu a:has(> .aiou-upgrade-link){padding-top:4px;padding-bottom:4px}'
			// Outlined: black with a yellow border, turning yellow on hover.
			. '#adminmenu .aiou-upgrade-link{background:#111;border:1px solid #ffd400;border-radius:5px;box-sizing:border-box;color:#ffd400;display:block;font-weight:600;line-height:1.4;padding:4px 10px;text-align:center;transition:background-color .15s ease,color .15s ease}'
			. '#adminmenu a:hover > .aiou-upgrade-link,#adminmenu a:focus > .aiou-upgrade-link{background:#ffd400;color:#111}'
			// Pro: solid yellow, turning black with yellow text on hover.
			. '#adminmenu .aiou-upgrade-link--pro{background:#ffd400;color:#111}'
			. '#adminmenu a:hover > .aiou-upgrade-link--pro,#adminmenu a:focus > .aiou-upgrade-link--pro{background:#111;color:#ffd400}'
		);

		wp_add_inline_script(
			'common',
			'document.querySelectorAll("#adminmenu .aiou-upgrade-link").forEach(function(s){var a=s.parentNode;a.target="_blank";a.rel="noopener noreferrer";});'
		);
	}
}
