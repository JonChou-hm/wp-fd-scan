<?php
defined( 'ABSPATH' ) || exit;

class DHCD_Menu_Hider {

	private DHCD_Experience $store;

	public function __construct( DHCD_Experience $store ) {
		$this->store = $store;
	}

	public function register_hooks(): void {
		add_action( 'admin_menu', [ $this, 'hide_menus' ], 9999 );
		add_action( 'admin_bar_menu', [ $this, 'hide_admin_bar' ], 999 );
	}

	public function hide_menus(): void {
		$exp = $this->store->get_for_current_user();
		if ( ! $exp ) {
			return;
		}

		$view_as = class_exists( 'DHCD_View_As', false ) && DHCD_View_As::is_active();

		foreach ( $exp['hidden_menus'] ?? [] as $slug ) {
			// Keep Settings so admins can open Client Dashboard and exit view-as.
			if ( $view_as && 'options-general.php' === $slug ) {
				continue;
			}
			remove_menu_page( $slug );
		}

		global $submenu;
		if ( ! is_array( $submenu ) ) {
			return;
		}

		$hidden_subs = $exp['hidden_submenus'] ?? [];
		foreach ( $submenu as $parent => $items ) {
			foreach ( $items as $item ) {
				$slug = $item[2] ?? '';
				if ( $view_as && 'deskhush-client-dashboard' === $slug ) {
					continue;
				}
				if ( in_array( $slug, $hidden_subs, true ) ) {
					remove_submenu_page( $parent, $slug );
				}
			}
		}
	}

	public function hide_admin_bar( $wp_admin_bar ): void {
		$exp = $this->store->get_for_current_user();
		if ( ! $exp ) {
			return;
		}

		$wp_admin_bar->remove_node( 'updates' );
		$wp_admin_bar->remove_node( 'customize' );
		$wp_admin_bar->remove_node( 'themes' );
	}
}
