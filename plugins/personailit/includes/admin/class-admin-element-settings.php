<?php
/**
 * PersoNailit admin menu's "Element Settings" tab: one sub-tab per
 * element type, to configure its global default values.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-registers on the 'personailit_admin_tabs' filter (see
 * PersoNailit_Admin_Menu), the same way
 * PersoNailit_Admin_Global_Settings does.
 *
 * Walks PersoNailit_Elements::get_elements() and uses instanceof
 * PersoNailit_Element_Defaults_Interface to decide which types get a
 * sub-tab here — an element (yours or third-party) that doesn't
 * implement the interface simply doesn't show up, with no hardcoded
 * list of configurable types needed.
 *
 * Reuses the existing PersoNailit_Field_Renderer and delegates all
 * validation to the element's own sanitize_default_settings(), via
 * PersoNailit_Settings::save_element_defaults() — this class never
 * decides on its own what a valid value is for an element.
 */
class PersoNailit_Admin_Element_Settings {

	const NONCE_ACTION = 'personailit_save_element_defaults';
	const NONCE_NAME   = 'personailit_element_defaults_nonce';
	const SUBMIT_NAME  = 'personailit_element_defaults_submit';
	const TYPE_FIELD   = 'personailit_element_defaults_type';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_filter( 'personailit_admin_tabs', array( $this, 'register_tab' ) );
		add_action( 'admin_init', array( $this, 'maybe_save' ) );
	}

	/**
	 * Registers this tab on the central filter. Priority 20 (after
	 * "Global Settings", at 10) so "Global Settings" stays the default
	 * tab when the page opens.
	 *
	 * @param array $tabs Tabs already registered by other classes.
	 * @return array
	 */
	public function register_tab( $tabs ) {

		$tabs[] = array(
			'label'           => __( 'Element Settings', 'personailit' ),
			'target'          => 'element-settings',
			'priority'        => 20,
			'render_callback' => array( $this, 'render' ),
		);

		return $tabs;
	}

	/**
	 * Element types with configurable defaults: the ones implementing
	 * PersoNailit_Element_Defaults_Interface, in the order returned by
	 * get_elements(). Map of type => label.
	 *
	 * @param PersoNailit_Elements|object|null $registry Element registry to use (injectable for tests; any object with get_elements() works).
	 * @return array
	 */
	public static function get_configurable_types( $registry = null ) {

		if ( null === $registry ) {
			$registry = new PersoNailit_Elements();
		}

		$configurable = array();

		foreach ( $registry->get_elements() as $type => $definition ) {

			$class = isset( $definition['class'] ) ? $definition['class'] : '';

			if ( ! $class || ! class_exists( $class ) ) {
				continue;
			}

			$instance = new $class();

			if ( $instance instanceof PersoNailit_Element_Defaults_Interface ) {
				$configurable[ $type ] = isset( $definition['label'] ) ? $definition['label'] : $type;
			}
		}

		return $configurable;
	}

	/**
	 * Resolves which sub-tab (element type) should be active: the
	 * value requested in ?element=, if it matches a configurable type;
	 * otherwise the first configurable type; otherwise '' (no
	 * configurable type).
	 *
	 * @param array  $types     Map of type => label (get_configurable_types()).
	 * @param string $requested Raw value of $_GET['element'] (not yet sanitized).
	 * @return string
	 */
	public static function get_active_type( $types, $requested = '' ) {

		$requested = is_string( $requested ) ? sanitize_key( $requested ) : '';

		if ( isset( $types[ $requested ] ) ) {
			return $requested;
		}

		$keys = array_keys( $types );

		return isset( $keys[0] ) ? $keys[0] : '';
	}

	/**
	 * Processes the form submission, if any. One form per sub-tab, each
	 * with a hidden field identifying the type — only that type gets
	 * saved, the others stay untouched.
	 *
	 * @return void
	 */
	public function maybe_save() {

		if ( ! isset( $_POST[ self::SUBMIT_NAME ] ) ) {
			return;
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$type = isset( $_POST[ self::TYPE_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::TYPE_FIELD ] ) ) : '';

		if ( '' !== $type ) {

			$raw = isset( $_POST['personailit_element_defaults'][ $type ] )
				? wp_unslash( $_POST['personailit_element_defaults'][ $type ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
				: array();

			PersoNailit_Settings::save_element_defaults( $type, $raw );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => PersoNailit_Admin_Menu::PAGE_SLUG,
					'tab'     => 'element-settings',
					'element' => $type,
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Renders the sub-navigation (one sub-tab per configurable type)
	 * and the active type's form. Called by the render_callback
	 * registered in register_tab() — no arguments, as
	 * PersoNailit_Admin_Menu expects.
	 *
	 * @return void
	 */
	public function render() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$types = self::get_configurable_types();

		if ( empty( $types ) ) {
			echo '<p>' . esc_html__( 'No element type currently has configurable defaults.', 'personailit' ) . '</p>';
			return;
		}

		$requested   = isset( $_GET['element'] ) ? wp_unslash( $_GET['element'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_type = self::get_active_type( $types, $requested );

		if ( ! empty( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Element defaults saved.', 'personailit' ) . '</p></div>';
		}

		$this->render_sub_nav( $types, $active_type );
		$this->render_form( $active_type );
	}

	/**
	 * Sub-navigation between types, with the same look
	 * (nav-tab-wrapper) as the menu's main navigation.
	 *
	 * @param array  $types       Map of type => label.
	 * @param string $active_type Active type.
	 * @return void
	 */
	private function render_sub_nav( $types, $active_type ) {

		echo '<h2 class="nav-tab-wrapper personailit-element-settings-subnav">';

		foreach ( $types as $type => $label ) {

			$url = add_query_arg(
				array(
					'page'    => PersoNailit_Admin_Menu::PAGE_SLUG,
					'tab'     => 'element-settings',
					'element' => $type,
				),
				admin_url( 'admin.php' )
			);

			$classes = 'nav-tab' . ( $active_type === $type ? ' nav-tab-active' : '' );

			echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $classes ) . '">';
			echo esc_html( $label );
			echo '</a>';
		}

		echo '</h2>';
	}

	/**
	 * The active type's defaults form: pre-populated with
	 * PersoNailit_Settings::get_element_defaults() (the element's
	 * fallback + whatever is already saved) and reuses the
	 * field-renderer.
	 *
	 * @param string $type Active type.
	 * @return void
	 */
	private function render_form( $type ) {

		$registry = new PersoNailit_Elements();
		$class    = $registry->get_element_class( $type );

		if ( ! $class || ! class_exists( $class ) ) {
			return;
		}

		$instance = new $class();

		if ( ! $instance instanceof PersoNailit_Element_Defaults_Interface ) {
			return;
		}

		$values = PersoNailit_Settings::get_element_defaults( $type );
		$fields = $instance->get_default_settings_fields( $values );
		$renderer = new PersoNailit_Field_Renderer();

		echo '<form method="post">';

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		echo '<input type="hidden" name="' . esc_attr( self::TYPE_FIELD ) . '" value="' . esc_attr( $type ) . '" />';

		foreach ( $fields as $field ) {
			$renderer->render( $field, $values );
		}

		submit_button( __( 'Save Defaults', 'personailit' ), 'primary', self::SUBMIT_NAME );

		echo '</form>';
	}
}
