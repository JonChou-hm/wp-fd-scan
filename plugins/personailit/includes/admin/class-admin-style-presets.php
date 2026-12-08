<?php
/**
 * PersoNailit admin menu's "Element Sets" tab: lists the saved sets
 * (PersoNailit_Style_Presets) and lets the store owner delete them.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-registers on the 'personailit_admin_tabs' filter (see
 * PersoNailit_Admin_Menu), the same way
 * PersoNailit_Admin_Global_Settings and
 * PersoNailit_Admin_Element_Settings already do — the menu class never
 * needs to know this tab exists.
 *
 * Only deletion lives here: saving a new set is done from the product
 * panel (see
 * PersoNailit_Products_Style_Presets::ajax_save_preset()), never from
 * this page.
 */
class PersoNailit_Admin_Style_Presets {

	const NONCE_ACTION = 'personailit_delete_style_preset';
	const NONCE_NAME   = 'personailit_delete_style_preset_nonce';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_filter( 'personailit_admin_tabs', array( $this, 'register_tab' ) );
		add_action( 'admin_init', array( $this, 'maybe_delete' ) );
	}

	/**
	 * Registers this tab on the central filter, in the format
	 * PersoNailit_Admin_Menu::get_registered_tabs() expects.
	 *
	 * @param array $tabs Tabs already registered by other classes.
	 * @return array
	 */
	public function register_tab( $tabs ) {

		$tabs[] = array(
			'label'           => __( 'Element Sets', 'personailit' ),
			'target'          => 'style-presets',
			'priority'        => 20,
			'render_callback' => array( $this, 'render' ),
		);

		return $tabs;
	}

	/**
	 * Processes the request to delete a set, if any. Extracted from
	 * render() so it can run on admin_init (before any output),
	 * allowing a post-save redirect instead of resubmission on page
	 * refresh — same pattern as
	 * PersoNailit_Admin_Global_Settings::maybe_save().
	 *
	 * @return void
	 */
	public function maybe_delete() {

		if ( empty( $_GET['personailit_delete_preset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$preset_id = sanitize_text_field( wp_unslash( $_GET['personailit_delete_preset'] ) );

		PersoNailit_Style_Presets::delete_preset( $preset_id );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => PersoNailit_Admin_Menu::PAGE_SLUG,
					'tab'     => 'style-presets',
					'deleted' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Renders the list of saved sets. Called by the render_callback
	 * registered in register_tab() — no arguments, as
	 * PersoNailit_Admin_Menu expects.
	 *
	 * @return void
	 */
	public function render() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! empty( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Set deleted.', 'personailit' ) . '</p></div>';
		}

		$presets = PersoNailit_Style_Presets::get_presets();

		echo '<p>' . esc_html__( 'Sets saved from a product\'s "Save Element Set" button. Apply them to other products from the PersoNailit tab on the product editor ("Add Set").', 'personailit' ) . '</p>';

		if ( empty( $presets ) ) {
			echo '<p>' . esc_html__( 'No sets saved yet.', 'personailit' ) . '</p>';
			return;
		}

		echo '<table class="wp-list-table widefat fixed striped">';

		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Name', 'personailit' ) . '</th>';
		echo '<th>' . esc_html__( 'Elements', 'personailit' ) . '</th>';
		echo '<th>' . esc_html__( 'Action', 'personailit' ) . '</th>';
		echo '</tr></thead>';

		echo '<tbody>';

		foreach ( $presets as $preset ) {
			$this->render_row( $preset );
		}

		echo '</tbody>';

		echo '</table>';
	}

	/**
	 * One table row: name, summary of the element types it contains
	 * (e.g. "Text, Color"), and the delete link.
	 *
	 * @param array $preset A set (id, name, elements).
	 * @return void
	 */
	private function render_row( $preset ) {

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'                       => PersoNailit_Admin_Menu::PAGE_SLUG,
					'tab'                        => 'style-presets',
					'personailit_delete_preset' => $preset['id'],
				),
				admin_url( 'admin.php' )
			),
			self::NONCE_ACTION,
			self::NONCE_NAME
		);

		echo '<tr>';

		echo '<td>' . esc_html( $preset['name'] ) . '</td>';
		echo '<td>' . esc_html( $this->summarize_element_types( $preset ) ) . '</td>';

		echo '<td>';
		echo '<a href="' . esc_url( $delete_url ) . '" class="personailit-delete-style-preset" onclick="return confirm(\'' . esc_js( __( 'Delete this set? This cannot be undone.', 'personailit' ) ) . '\');">';
		esc_html_e( 'Delete', 'personailit' );
		echo '</a>';
		echo '</td>';

		echo '</tr>';
	}

	/**
	 * Readable summary of the element types contained in a set (e.g.
	 * "Text, Color, Color" — repeats the type once per element, to
	 * give a real sense of what the set adds, not just the distinct
	 * types). Uses each type's registered label
	 * (PersoNailit_Elements::get_element_options()) instead of the
	 * internal slug.
	 *
	 * @param array $preset A set (id, name, elements).
	 * @return string
	 */
	private function summarize_element_types( $preset ) {

		if ( empty( $preset['elements'] ) || ! is_array( $preset['elements'] ) ) {
			return __( '(empty)', 'personailit' );
		}

		$registry = new PersoNailit_Elements();
		$options  = $registry->get_element_options();

		$labels = array();

		foreach ( $preset['elements'] as $element ) {

			$type = isset( $element['type'] ) ? $element['type'] : '';

			$labels[] = isset( $options[ $type ] ) ? $options[ $type ] : $type;
		}

		return implode( ', ', $labels );
	}
}
