<?php
/**
 * Deal list UI: bulk actions, toolbar actions, filters.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deal list registry.
 */
class WPEXT_Dealpulse_Deal_List_Registry {

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		add_filter( 'wpext_dealpulse_admin_localize', array( __CLASS__, 'add_localize' ) );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $localize Admin localize payload.
	 * @return array<string, mixed>
	 */
	public static function add_localize( $localize ) {
		$localize['deal_list'] = self::get_list_config();

		return $localize;
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function should_auto_refresh_on_end() {
		/**
		 * Filter auto-refresh when a deal countdown ends on the list screen.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'wpext_dealpulse_deal_list_auto_refresh_on_end', true );
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_bulk_actions() {
		$actions = array(
			array(
				'id'    => 'delete',
				'label' => __( 'Delete', 'dealpulse' ),
				'icon'  => 'trash',
			),
		);

		/**
		 * Bulk actions when rows are selected on the deals list.
		 *
		 * @param array<int, array<string, mixed>> $actions Actions.
		 */
		return apply_filters( 'wpext_dealpulse_deal_bulk_actions', $actions );
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_toolbar_actions() {
		$actions = array();

		/**
		 * Toolbar actions on the deals list (Import, etc.).
		 *
		 * @param array<int, array<string, mixed>> $actions Actions.
		 */
		return apply_filters( 'wpext_dealpulse_deal_toolbar_actions', $actions );
	}

	/**
	 * Summary.
	 * @return array<int, array<string, string>>
	 */
	public static function get_categories() {
		$categories = array(
			array(
				'value' => '',
				'label' => __( 'All Categories', 'dealpulse' ),
			),
		);

		/**
		 * Category filter options for the deals list.
		 *
		 * @param array<int, array<string, string>> $categories Categories.
		 */
		return apply_filters( 'wpext_dealpulse_deal_list_categories', $categories );
	}

	/**
	 * Summary.
	 * @return array<string, mixed>
	 */
	public static function get_list_config() {
		return array(
			'bulk_actions'        => self::get_bulk_actions(),
			'toolbar_actions'     => self::get_toolbar_actions(),
			'categories'          => self::get_categories(),
			'search_placeholder'  => __( 'Search…', 'dealpulse' ),
			'auto_refresh_on_end' => self::should_auto_refresh_on_end(),
		);
	}
}
