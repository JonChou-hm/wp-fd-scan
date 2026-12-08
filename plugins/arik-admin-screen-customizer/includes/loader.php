<?php
/**
 * The plugin loader file.
 *
 * This file is responsible for checking requirements and loading the main plugin class.
 *
 * @since      2.0.0
 * @package    Arik_Admin_Screen_Customizer
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declare WooCommerce HPOS (custom order tables) compatibility.
 *
 * @since 2.0.0
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ARIKASC_PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ARIKASC_PLUGIN_FILE, true );
		}
	}
);

/**
 * Loads the plugin translation files.
 *
 * Hooked to `init` because WordPress 6.7+ warns when a text domain is
 * loaded before that point.
 *
 * @since 2.0.2
 */
function arikasc_load_textdomain() {
	load_plugin_textdomain(
		'arik-admin-screen-customizer',
		false,
		dirname( ARIKASC_PLUGIN_BASENAME ) . '/languages'
	);
}
add_action( 'init', 'arikasc_load_textdomain' );

/**
 * The main function for returning the singleton instance of the class.
 *
 * @since  2.0.0
 * @return Arik_Admin_Screen_Customizer_Core|null The main instance of the plugin class.
 */
function arik_admin_screen_customizer_core() {
	if ( ! class_exists( 'Arik_Admin_Screen_Customizer_Core' ) ) {
		return null;
	}
	return Arik_Admin_Screen_Customizer_Core::instance();
}

/**
 * Returns the current WooCommerce version, or an empty string.
 *
 * @since  2.0.2
 * @return string
 */
function arikasc_get_wc_version() {
	if ( defined( 'WC_VERSION' ) ) {
		return WC_VERSION;
	}
	if ( function_exists( 'WC' ) && is_object( WC() ) && isset( WC()->version ) ) {
		return WC()->version;
	}
	return '';
}

/**
 * Initializes the plugin, checking for version compatibility first.
 *
 * @since 2.0.0
 */
function arikasc_init() {
	// Check for WordPress version. This is a hard requirement.
	if ( version_compare( get_bloginfo( 'version' ), ARIKASC_MIN_WP_VERSION, '<' ) ) {
		add_action( 'admin_notices', 'arikasc_wp_version_notice' );
		return;
	}

	/*
	 * WooCommerce is optional. An outdated copy only affects the WooCommerce
	 * specific options, so warn about it but keep the rest of the plugin
	 * running instead of shutting everything down.
	 */
	$wc_version = arikasc_get_wc_version();
	if ( '' !== $wc_version && version_compare( $wc_version, ARIKASC_MIN_WC_VERSION, '<' ) ) {
		add_action( 'admin_notices', 'arikasc_wc_version_notice' );
	}

	// If all checks pass, load the main plugin class.
	if ( ! class_exists( 'Arik_Admin_Screen_Customizer_Core' ) ) {
		require_once ARIKASC_PLUGIN_PATH . 'includes/class-arikasc-core.php';
	}

	// Get the plugin running.
	arik_admin_screen_customizer_core();
}
add_action( 'plugins_loaded', 'arikasc_init' );

/**
 * Displays an admin notice if the WordPress version is not sufficient.
 *
 * @since 2.0.0
 */
function arikasc_wp_version_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-error">
		<p>
			<?php
			printf(
				/* translators: 1: Plugin name, 2: Required WordPress version, 3: Current WordPress version */
				esc_html__( '%1$s requires WordPress version %2$s or later. You are running version %3$s.', 'arik-admin-screen-customizer' ),
				'<strong>' . esc_html__( 'Arik Admin Screen Customizer', 'arik-admin-screen-customizer' ) . '</strong>',
				esc_html( ARIKASC_MIN_WP_VERSION ),
				esc_html( get_bloginfo( 'version' ) )
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Displays an admin notice if the WooCommerce version is not sufficient.
 *
 * @since 2.0.0
 */
function arikasc_wc_version_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-warning">
		<p>
			<?php
			printf(
				/* translators: 1: Plugin name, 2: Required WooCommerce version, 3: Current WooCommerce version */
				esc_html__( '%1$s requires WooCommerce version %2$s or later for its WooCommerce related options. You are running version %3$s.', 'arik-admin-screen-customizer' ),
				'<strong>' . esc_html__( 'Arik Admin Screen Customizer', 'arik-admin-screen-customizer' ) . '</strong>',
				esc_html( ARIKASC_MIN_WC_VERSION ),
				esc_html( arikasc_get_wc_version() )
			);
			?>
		</p>
	</div>
	<?php
}
