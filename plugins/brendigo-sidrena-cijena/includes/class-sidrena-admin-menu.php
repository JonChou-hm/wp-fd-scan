<?php
/**
 * Sidrena source file.
 *
 * @package Sidrena
 * @author Brendigo
 * @link https://brendigo.com/sidrene-cijene/
 * @see https://brendigo.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the small WordPress.org-friendly Sidrena admin sidebar.
 *
 * Only task-oriented pages are registered in the WordPress sidebar. Secondary
 * diagnostics and documentation are rendered as sections inside those pages,
 * so the plugin does not register hidden or duplicate admin menu screens.
 */
final class Sidrena_Admin_Menu {
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 9 );
	}

	public static function items() {
		$catalog_label = Sidrena_Utils::is_woocommerce_edition() ? __( 'Proizvodi', 'brendigo-sidrena-cijena' ) : __( 'Katalog', 'brendigo-sidrena-cijena' );

		return array(
			array( 'sidrena', __( 'Pregled', 'brendigo-sidrena-cijena' ), __( 'Pregled', 'brendigo-sidrena-cijena' ) ),
			array( 'sidrena-catalog', $catalog_label, $catalog_label ),
			array( Sidrena_Admin_UX::SERVICE_MENU_SLUG, __( 'Usluge', 'brendigo-sidrena-cijena' ), __( 'Usluge', 'brendigo-sidrena-cijena' ) ),
			array( 'sidrena-files', __( 'Cjenici', 'brendigo-sidrena-cijena' ), __( 'Cjenici', 'brendigo-sidrena-cijena' ) ),
			array( 'sidrena-locations', __( 'Lokacije', 'brendigo-sidrena-cijena' ), __( 'Lokacije', 'brendigo-sidrena-cijena' ) ),
			array( 'sidrena-settings', __( 'Postavke', 'brendigo-sidrena-cijena' ), __( 'Postavke', 'brendigo-sidrena-cijena' ) ),
			array( 'sidrena-support', __( 'Pomoć', 'brendigo-sidrena-cijena' ), __( 'Pomoć', 'brendigo-sidrena-cijena' ) ),
		);
	}

	public function register_menu() {
		$capability = Sidrena_Utils::admin_menu_capability();

		add_menu_page(
			'Sidrena',
			'Sidrena',
			$capability,
			'sidrena',
			array( Sidrena_Admin::instance(), 'page' ),
			'dashicons-tag',
			58
		);

		foreach ( self::items() as $item ) {
			if ( Sidrena_Admin_UX::SERVICE_MENU_SLUG === $item[0] ) {
				continue;
			}

			add_submenu_page(
				'sidrena',
				$item[1],
				$item[2],
				$capability,
				$item[0],
				array( Sidrena_Admin::instance(), 'page' )
			);
		}
	}
}
