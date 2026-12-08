<?php
/**
 * Event label taxonomy.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-term-image-fields.php';

/**
 * Event label taxonomy.
 */
class Event_Label {

	use Term_Image_Fields;

	/**
	 * Bootstrap.
	 *
	 * @return void
	 */
	public static function init() {
		new self();
	}

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register_taxonomy' ] );

		add_action( 'zozo_event_label_add_form_fields', [ $this, 'zozo_add_term_icon_image_fields' ] );
		add_action( 'zozo_event_label_edit_form_fields', [ $this, 'zozo_edit_term_icon_image_fields' ] );
		add_action( 'created_zozo_event_label', [ $this, 'zozo_save_term_icon_image_fields' ] );
		add_action( 'edited_zozo_event_label', [ $this, 'zozo_save_term_icon_image_fields' ] );

		add_action( 'zozo_event_label_add_form_fields', [ $this, 'add_label_color_field' ] );
		add_action( 'zozo_event_label_edit_form_fields', [ $this, 'edit_label_color_field' ] );
		add_action( 'created_zozo_event_label', [ $this, 'save_label_color' ] );
		add_action( 'edited_zozo_event_label', [ $this, 'save_label_color' ] );

		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_color_picker' ] );

		add_action( 'update_option_zozo_eventcalendar', [ $this, 'zozo_flush_rewrite_rules_on_settings_update' ], 10, 3 );
	}

	/**
	 * Register taxonomy.
	 *
	 * @return void
	 */
	public function register_taxonomy() {

		$settings = get_option( 'zozo_eventcalendar', array() );

		$label_slug = ! empty( $settings['zozo_labels_rewrite_slug'] )
			? sanitize_title( $settings['zozo_labels_rewrite_slug'] )
			: 'event-label';
		register_taxonomy(
			'zozo_event_label',
			'zozo_event',
			[
				'labels'            => [
					'name'          => __( 'Labels', 'zeventra' ),
					'singular_name' => __( 'Event Label', 'zeventra' ),
					'menu_name'     => __( 'Labels', 'zeventra' ),
					'search_items'  => __( 'Search Labels', 'zeventra' ),
					'all_items'     => __( 'All Labels', 'zeventra' ),
					'edit_item'     => __( 'Edit Label', 'zeventra' ),
					'update_item'   => __( 'Update Label', 'zeventra' ),
					'add_new_item'  => __( 'Add Label', 'zeventra' ),
					'new_item_name' => __( 'New Label Name', 'zeventra' ),
					'not_found'     => __( 'No labels found.', 'zeventra' ),
				],
				'hierarchical'      => true,
				'show_admin_column' => true,
				'show_ui'           => true,
				'rewrite'           => [ 'slug' => $label_slug ],
				'capabilities'      => [
					'manage_terms' => 'publish_labels',
					'edit_terms'   => 'edit_event_labels',
					'delete_terms' => 'delete_event_labels',
					'assign_terms' => 'spectate_labels',
				],
			]
		);
	}

	/**
	 * Flush rewrite rules when label slug changes.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $old_value Previous option value.
	 * @param mixed  $value     New option value.
	 * @return void
	 */
	public function zozo_flush_rewrite_rules_on_settings_update( $option, $old_value, $value ) {

		if ( 'zozo_eventcalendar' !== $option ) {
			return;
		}

		$old_slug = ! empty( $old_value['zozo_labels_rewrite_slug'] )
			? sanitize_title( $old_value['zozo_labels_rewrite_slug'] )
			: 'event-label';

		$new_slug = ! empty( $value['zozo_labels_rewrite_slug'] )
			? sanitize_title( $value['zozo_labels_rewrite_slug'] )
			: 'event-label';

		if ( $old_slug !== $new_slug ) {
			flush_rewrite_rules();
		}
	}

	/**
	 * Add color field.
	 *
	 * @return void
	 */
	public function add_label_color_field() {
		wp_nonce_field( 'zozo_save_label_color', 'zozo_event_label_color_nonce' );
		echo '<div class="form-field">
			<label for="term_color">' . esc_html__( 'Label Color', 'zeventra' ) . '</label>
			<input type="color" name="term_color" id="term_color" value="#2196f3">
		</div>';
	}

	/**
	 * Edit color field.
	 *
	 * @param \WP_Term $term Term.
	 * @return void
	 */
	public function edit_label_color_field( $term ) {
		$color = get_term_meta( $term->term_id, 'term_color', true ) ?: '#2196f3';
		echo '<tr class="form-field">
			<th><label for="term_color">' . esc_html__( 'Label Color', 'zeventra' ) . '</label></th>
			<td>';
		wp_nonce_field( 'zozo_save_label_color', 'zozo_event_label_color_nonce' );
		echo '<input type="color" name="term_color" id="term_color" value="' . esc_attr( $color ) . '"></td>
		</tr>';
	}

	/**
	 * Save label color.
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public function save_label_color( $term_id ) {
		if (
			! isset( $_POST['zozo_event_label_color_nonce'] ) ||
			! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['zozo_event_label_color_nonce'] ) ),
				'zozo_save_label_color'
			)
		) {
			return;
		}

		if ( isset( $_POST['term_color'] ) ) {
			update_term_meta( $term_id, 'term_color', sanitize_hex_color( wp_unslash( $_POST['term_color'] ) ) );
		}
	}

	/**
	 * Enqueue color picker on term screens.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function enqueue_color_picker( $hook ) {
		if ( false !== strpos( $hook, 'edit-tags.php' ) || false !== strpos( $hook, 'term.php' ) ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'wp-color-picker' );
		}
	}

	/**
	 * Get label color (BC helper).
	 *
	 * @param int $term_id Term ID.
	 * @return string
	 */
	public static function get_label_color( $term_id ) {
		return get_term_meta( $term_id, 'term_color', true ) ?: '#2196f3';
	}

}

Event_Label::init();
