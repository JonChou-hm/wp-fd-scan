<?php
/**
 * Plugin singleton — wires the components.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

use CatcodeMia\Admin\Page;
use CatcodeMia\Admin\ProductUi;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	/** @var bool */
	private $booted = false;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'maybe_upgrade' ), 5 );

		Scanner::register_live_updates();

		if ( is_admin() ) {
			( new Page() )->register();
			( new ProductUi() )->register();
			add_filter( 'plugin_action_links_' . CATCODE_MIA_BASENAME, array( $this, 'action_links' ) );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli::register();
		}
	}


	/** Keep the tables in step after an update. */
	public function maybe_upgrade(): void {
		if ( Installer::schema() !== get_option( Installer::VERSION_OPTION ) ) {
			Installer::create_tables();
			update_option( Installer::VERSION_OPTION, Installer::schema(), false );
		}
	}

	/**
	 * @param array<int,string> $links Plugin row links.
	 * @return array<int,string>
	 */
	public function action_links( $links ) {
		if ( ! is_array( $links ) ) {
			$links = array();
		}
		array_unshift(
			$links,
			'<a href="' . esc_url( Page::url() ) . '">' . esc_html__( 'Open the audit', 'catcode-merchant-image-audit-for-woocommerce' ) . '</a>'
		);
		return $links;
	}
}
