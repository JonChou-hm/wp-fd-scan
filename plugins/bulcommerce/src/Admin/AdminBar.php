<?php
/**
 * BulCommerce in WordPress's own toolbar: the plugin's name at the top of every screen, with the few
 * places a shop opens all day under it.
 *
 * The toolbar is on the front of the shop too, so a merchant looking at their own checkout reaches the
 * settings for it without going back to the dashboard first.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

final class AdminBar {

	private const ID = 'bulcommerce';

	/**
	 * The name alone, no icon: the toolbar's own rules win over a dashicon put in an ab-icon span, so the
	 * glyph came out empty and left a gap where an icon was meant to be. A name that reads is better.
	 */
	private const TITLE = 'BulCommerce';

	public function register(): void {
		add_action( 'admin_bar_menu', array( $this, 'menu' ), 80 );
	}

	/**
	 * The items under the plugin's name. The paid edition adds its own through the filter, so no free
	 * file names a paid class and an item it adds needs nothing here.
	 *
	 * @return list<array{id:string,title:string,href:string}>
	 */
	private static function items(): array {
		$items = array(
			array(
				'id'    => 'dashboard',
				'title' => __( 'Dashboard', 'bulcommerce' ),
				'href'  => AdminApp::url( AdminApp::PARENT ),
			),
			array(
				'id'    => 'couriers',
				'title' => __( 'Delivery methods', 'bulcommerce' ),
				'href'  => AdminApp::url( 'bulcom-couriers' ),
			),
			array(
				'id'    => 'addons',
				'title' => __( 'Add-ons', 'bulcommerce' ),
				'href'  => AdminApp::url( AddonsPage::SLUG ),
			),
			array(
				'id'    => 'settings',
				'title' => __( 'Settings', 'bulcommerce' ),
				'href'  => AdminApp::url( SettingsPage::SLUG ),
			),
		);

		/**
		 * The items under BulCommerce in the toolbar.
		 *
		 * @param list<array{id:string,title:string,href:string}> $items
		 */
		$items = apply_filters( 'bulcommerce_admin_bar_items', $items );

		return is_array( $items ) ? $items : array();
	}

	public function menu( \WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		// A locked admin has one screen it may open, so the toolbar offers that one and nothing else:
		// four items that all bounce back to the licence screen would be four ways to go nowhere.
		if ( AdminApp::locked() ) {
			$bar->add_node(
				array(
					'id'    => self::ID,
					'title' => self::TITLE,
					'href'  => AdminApp::url( 'bulcom-license' ),
				)
			);
			return;
		}

		$bar->add_node(
			array(
				'id'    => self::ID,
				'title' => self::TITLE,
				'href'  => AdminApp::url( AdminApp::PARENT ),
				'meta'  => array( 'title' => __( 'BulCommerce', 'bulcommerce' ) ),
			)
		);
		foreach ( self::items() as $item ) {
			if ( empty( $item['id'] ) || empty( $item['title'] ) || empty( $item['href'] ) ) {
				continue;
			}
			$bar->add_node(
				array(
					'parent' => self::ID,
					'id'     => self::ID . '-' . sanitize_key( (string) $item['id'] ),
					'title'  => (string) $item['title'],
					'href'   => (string) $item['href'],
				)
			);
		}
	}
}
