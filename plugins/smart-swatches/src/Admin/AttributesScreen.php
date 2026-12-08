<?php
/**
 * Products › Attributes with Smart Swatches (docs/redevelopment/PLAN.md Phase 8; appendix D §2).
 *
 * WooCommerce's own screen stays the page: its form, table, nonces and CRUD keep working, also
 * without JavaScript. Smart Swatches adds:
 * - the swatch settings as real form fields (shape, shape size, product / shop display styles,
 *   tooltip type) in the Add form and as rows of the Edit form, saved with their own nonce into the
 *   1.x option (Domain\AttributeSettings); attributes created elsewhere (REST, CLI, import) are left
 *   alone, and a deleted attribute's option is removed;
 * - resources/js/admin/attributes (bundle `admin/attributes`): the design's panel and controls over
 *   those fields, the table styling, the "Smart Swatches Settings" link, Import / Export, the row
 *   Export action and the inline Delete confirmation (WooCommerce's `confirm()` stays the fallback).
 *
 * Replaces the 1.x settings framework's attribute fields while the 2.0 interface flag is on.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Admin;

use ShapedPlugin\SmartSwatches\Core\Assets;
use ShapedPlugin\SmartSwatches\Core\Edition;
use ShapedPlugin\SmartSwatches\Domain\AttributeSettings;
use ShapedPlugin\SmartSwatches\Rest\AttributesController;
use ShapedPlugin\SmartSwatches\Rest\SettingsController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attributes screen.
 */
final class AttributesScreen {

	/**
	 * WooCommerce's screen id.
	 */
	const SCREEN = 'product_page_product_attributes';

	/**
	 * Posted field group and nonce.
	 */
	const FIELD = 'ssw_attribute';
	const NONCE = 'ssw_attribute_nonce';

	/**
	 * Script entry.
	 */
	const ENTRY = 'admin/attributes';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_after_add_attribute_fields', array( __CLASS__, 'render_add_fields' ) );
		add_action( 'woocommerce_after_edit_attribute_fields', array( __CLASS__, 'render_edit_fields' ) );
		add_action( 'woocommerce_attribute_added', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_attribute_updated', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Field definitions (labels, options, help) shared by both forms and the script.
	 *
	 * @return array
	 */
	public static function fields() {
		$styles = array(
			'default'           => __( 'Default', 'smart-swatches' ),
			'wrap'              => __( 'Wrap (+N more)', 'smart-swatches' ),
			'slider'            => __( 'Slider', 'smart-swatches' ),
			'accordion'         => __( 'Accordion', 'smart-swatches' ),
			'vertical_scroll'   => __( 'Vertical Scrollbar', 'smart-swatches' ),
			'horizontal_scroll' => __( 'Horizontal Scrollbar', 'smart-swatches' ),
		);
		$fields = array(
			'shape'         => array(
				'label'   => __( 'Attribute Shape', 'smart-swatches' ),
				'options' => array(
					'square' => __( 'Square', 'smart-swatches' ),
					'radius' => __( 'Rounded', 'smart-swatches' ),
					'circle' => __( 'Circle', 'smart-swatches' ),
				),
			),
			'size'          => array(
				'label' => __( 'Shape Size', 'smart-swatches' ),
			),
			'product_style' => array(
				'label'   => __( 'Product Page Display Styles', 'smart-swatches' ),
				'options' => $styles,
			),
			'shop_style'    => array(
				'label'   => __( 'Shop Page Display Styles', 'smart-swatches' ),
				'options' => $styles,
			),
			'tooltip'       => array(
				'label'   => __( 'Tooltip Type', 'smart-swatches' ),
				'options' => array(
					'none'       => __( 'None', 'smart-swatches' ),
					'text'       => __( 'Text', 'smart-swatches' ),
					'image'      => __( 'Image', 'smart-swatches' ),
					'text_image' => __( 'Text & Image', 'smart-swatches' ),
				),
			),
		);
		// Shop page display styles are a Pro feature: the free design leaves the field out.
		if ( ! Edition::is_pro() ) {
			unset( $fields['shop_style'] );
		}
		return $fields;
	}

	/**
	 * Add form: the swatch fields in a panel after WooCommerce's fields.
	 */
	public static function render_add_fields() {
		$values = AttributeSettings::fresh();
		echo '<div class="ssw-attr-panel" data-ssw-attr-panel="add">';
		echo '<div class="ssw-attr-panel__head"><span class="ssw-attr-panel__brand">' . esc_html__( 'Smart Swatches', 'smart-swatches' ) . '</span>';
		echo '<a class="ssw-attr-panel__link" href="' . esc_url( self::settings_url() ) . '"><span class="ssw-link-label">' . esc_html__( 'Settings', 'smart-swatches' ) . '</span></a></div>';
		echo '<div class="ssw-attr-panel__body">';
		foreach ( self::fields() as $key => $field ) {
			echo '<div class="form-field ssw-attr-field" data-ssw-field="' . esc_attr( $key ) . '">';
			self::label( $key, $field );
			self::control( $key, $field, $values[ $key ] );
			echo '</div>';
		}
		echo '</div>';
		wp_nonce_field( self::FIELD, self::NONCE );
		echo '</div>';
	}

	/**
	 * Edit form: one table row per swatch field.
	 */
	public static function render_edit_fields() {
		$id     = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce's own edit link.
		$values = AttributeSettings::get( $id );
		$fields = self::fields();
		// The edit form spells the size out, as the design does.
		$fields['size']['label'] = __( 'Attribute Shape Size', 'smart-swatches' );
		foreach ( $fields as $key => $field ) {
			echo '<tr class="form-field ssw-attr-field" data-ssw-field="' . esc_attr( $key ) . '"><th scope="row" valign="top">';
			self::label( $key, $field );
			echo '</th><td>';
			self::control( $key, $field, $values[ $key ] );
			if ( 'tooltip' === $key ) {
				wp_nonce_field( self::FIELD, self::NONCE );
			}
			echo '</td></tr>';
		}
	}

	/**
	 * A field label.
	 *
	 * @param string $key   Field key.
	 * @param array  $field Field.
	 */
	private static function label( $key, array $field ) {
		if ( 'shape' === $key ) {
			echo '<span class="ssw-attr-field__label" id="ssw-attr-shape-label">' . esc_html( $field['label'] ) . '</span>';
			return;
		}
		echo '<label class="ssw-attr-field__label" for="ssw-attr-' . esc_attr( $key ) . '">' . esc_html( $field['label'] ) . '</label>';
	}

	/**
	 * A plain form control (the script draws the design's controls over it).
	 *
	 * @param string $key   Field key.
	 * @param array  $field Field.
	 * @param mixed  $value Value.
	 */
	private static function control( $key, array $field, $value ) {
		$name = self::FIELD . '[' . $key . ']';
		if ( 'shape' === $key ) {
			echo '<div class="ssw-attr-shapes" role="radiogroup" aria-labelledby="ssw-attr-shape-label">';
			foreach ( $field['options'] as $option => $label ) {
				echo '<label class="ssw-attr-shape"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $option ) . '"' . checked( $value, $option, false ) . ' /> ' . esc_html( $label ) . '</label>';
			}
			echo '</div>';
			return;
		}
		if ( 'size' === $key ) {
			echo '<span class="ssw-attr-size"><input type="number" id="ssw-attr-size" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" min="' . absint( AttributeSettings::SIZE_MIN ) . '" max="' . absint( AttributeSettings::SIZE_MAX ) . '" step="1" /> <span class="ssw-attr-size__unit">px</span></span>';
			return;
		}
		echo '<select id="ssw-attr-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $field['options'] as $option => $label ) {
			echo '<option value="' . esc_attr( $option ) . '"' . selected( $value, $option, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Save the swatch fields of an attribute created or updated from this screen.
	 *
	 * @param int $attribute_id Attribute id.
	 */
	public static function save( $attribute_id ) {
		// Attributes created or updated through REST, CLI or imports post nothing: leave them alone.
		if ( ! isset( $_POST[ self::FIELD ], $_POST[ self::NONCE ] ) || ! is_array( $_POST[ self::FIELD ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::FIELD ) || ! current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		$posted = map_deep( wp_unslash( $_POST[ self::FIELD ] ), 'sanitize_text_field' );
		AttributeSettings::save( $attribute_id, array_intersect_key( $posted, self::fields() ) );
	}

	/**
	 * Enqueue the screen's script and styles.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( self::SCREEN !== $hook_suffix ) {
			return;
		}
		Assets::enqueue(
			self::ENTRY,
			array(
				'settingsUrl' => self::settings_url(),
				'restPath'    => '/' . SettingsController::REST_NAMESPACE . AttributesController::ROUTE,
				'fields'      => self::fields(),
				'editing'     => isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
			)
		);
	}


	/**
	 * `admin_body_class`: scope the screen's styles.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && self::SCREEN === $screen->id ? $classes . ' ssw-attributes-screen' : $classes;
	}

	/**
	 * The Smart Swatches settings page.
	 *
	 * @return string
	 */
	private static function settings_url() {
		return admin_url( 'admin.php?page=' . Menu::SLUG . '#tab=general' );
	}
}
