<?php
/**
 * The Setup Wizard's "More Tools" step (design of 2026-10-16): ShapedPlugin's free plugins from
 * WordPress.org that pair with Smart Swatches, installed and activated on request.
 *
 * - offered(): every plugin with its state (active ones are listed as Active, design of 2026-10-26)
 *   while at least one can still be installed or activated. Nothing is offered when all are active,
 *   or to someone who may not install and activate plugins (this also covers DISALLOW_FILE_MODS,
 *   which removes `install_plugins`), so the step is skipped for them.
 * - install(): installs one plugin from WordPress.org (or uses the copy already on the site) and
 *   activates it. One plugin per request, so a slow download never runs into another one's time.
 *
 * Any edition of a plugin already active (e.g. its Pro version) counts as active: it is matched by
 * its directory or by its ShapedPlugin name.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recommended plugins.
 */
final class RecommendedPlugins {

	/**
	 * Plugins in the design's order: key => WordPress.org slug and a name pattern for other editions.
	 */
	const PLUGINS = array(
		'gallery'   => array(
			'slug'  => 'gallery-slider-for-woocommerce',
			'match' => '/WooGallery|Reno Product Gallery|Product Gallery Slider/i',
		),
		'recommend' => array(
			'slug'  => 'shaped-recommend',
			'match' => '/Shaped ?Recommend/i',
		),
		'cart'      => array(
			'slug'  => 'reno-cart',
			'match' => '/Shaped ?Cart|Reno ?Cart/i',
		),
		'tabs'      => array(
			'slug'  => 'wp-expand-tabs-free',
			'match' => '/WP Tabs|Smart Tabs|Product Tabs/i',
		),
	);

	/**
	 * Wording of each plugin.
	 *
	 * @return array key => { name, description }.
	 */
	private static function texts() {
		return array(
			'gallery'   => array(
				'name'        => __( 'Reno Product Gallery', 'smart-swatches' ),
				'description' => __( 'Zoom, video and thumbnail sliders for product images.', 'smart-swatches' ),
			),
			'recommend' => array(
				'name'        => __( 'Shaped Recommendation', 'smart-swatches' ),
				'description' => __( 'Show related products and smart suggestions that lift order value.', 'smart-swatches' ),
			),
			'cart'      => array(
				'name'        => __( 'Shaped Cart', 'smart-swatches' ),
				'description' => __( 'A slide-out cart so shoppers keep browsing after adding to cart.', 'smart-swatches' ),
			),
			'tabs'      => array(
				'name'        => __( 'Product Tabs for WooCommerce', 'smart-swatches' ),
				'description' => __( 'Custom tabs for specs, size guides, shipping info and FAQs.', 'smart-swatches' ),
			),
		);
	}

	/**
	 * Whether the current user may install and activate plugins here.
	 *
	 * @return bool
	 */
	public static function can_install() {
		return current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' );
	}

	/**
	 * Plugins to offer: { key, name, description, status: 'active' | 'inactive' | 'missing' }, in
	 * order; none when every one is active.
	 *
	 * @return array[]
	 */
	public static function offered() {
		if ( ! self::can_install() ) {
			return array();
		}
		$texts   = self::texts();
		$offered = array();
		foreach ( array_keys( self::PLUGINS ) as $key ) {
			$offered[] = array(
				'key'         => $key,
				'name'        => $texts[ $key ]['name'],
				'description' => $texts[ $key ]['description'],
				'status'      => self::status( $key ),
			);
		}

		/**
		 * Filter the plugins the Setup Wizard offers in its "More Tools" step.
		 *
		 * @since 2.0.0
		 *
		 * @param array[] $offered { key, name, description, status }.
		 */
		$offered = (array) apply_filters( 'smart_swatches_recommended_plugins', $offered );
		foreach ( $offered as $plugin ) {
			if ( 'active' !== $plugin['status'] ) {
				return $offered;
			}
		}
		return array(); // Every tool is active already: the step is skipped.
	}

	/**
	 * State of a plugin on this site.
	 *
	 * @param string $key Plugin key.
	 * @return string 'active' | 'inactive' | 'missing'.
	 */
	public static function status( $key ) {
		self::load_admin_functions();
		$file = self::installed_file( $key );
		if ( '' === $file ) {
			return 'missing';
		}
		foreach ( self::editions( $key ) as $edition ) {
			if ( is_plugin_active( $edition ) ) {
				return 'active';
			}
		}
		return 'inactive';
	}

	/**
	 * Install (when missing) and activate a plugin.
	 *
	 * @param string $key Plugin key.
	 * @return array|WP_Error { key, status: 'active' }.
	 */
	public static function install( $key ) {
		$key = (string) $key;
		if ( ! isset( self::PLUGINS[ $key ] ) ) {
			return new WP_Error( 'ssw_plugin_unknown', __( 'That plugin is not one of the recommended tools.', 'smart-swatches' ), array( 'status' => 400 ) );
		}
		if ( ! self::can_install() ) {
			return new WP_Error( 'ssw_plugin_forbidden', __( 'Sorry, you are not allowed to install plugins on this site.', 'smart-swatches' ), array( 'status' => 403 ) );
		}
		$status = self::status( $key );
		if ( 'active' === $status ) {
			return array(
				'key'    => $key,
				'status' => 'active',
			);
		}

		// The free plugin's own folder first; otherwise the one other edition installed (e.g. Pro). With
		// several editions installed, which one is meant isn't known: none is guessed.
		$file = self::file_in( self::PLUGINS[ $key ]['slug'] );
		if ( '' === $file ) {
			$editions = self::editions( $key );
			if ( count( $editions ) > 1 ) {
				$texts = self::texts();
				return new WP_Error(
					'ssw_plugin_editions',
					/* translators: %s: plugin name. */
					sprintf( __( 'More than one edition of %s is installed. Activate the one you want on the Plugins screen.', 'smart-swatches' ), isset( $texts[ $key ]['name'] ) ? $texts[ $key ]['name'] : $key ),
					array( 'status' => 409 )
				);
			}
			$file = $editions ? $editions[0] : '';
		}
		if ( '' === $file ) {
			$file = self::download( self::PLUGINS[ $key ]['slug'] );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
		}

		$activated = activate_plugin( $file );
		if ( is_wp_error( $activated ) ) {
			return new WP_Error( 'ssw_plugin_activate', $activated->get_error_message(), array( 'status' => 500 ) );
		}
		return array(
			'key'    => $key,
			'status' => 'active',
		);
	}

	/**
	 * Install a plugin from WordPress.org.
	 *
	 * @param string $slug WordPress.org slug.
	 * @return string|WP_Error Plugin file.
	 */
	private static function download( $slug ) {
		self::load_admin_functions();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$api = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'sections'    => false,
					'banners'     => false,
					'icons'       => false,
					'reviews'     => false,
					'screenshots' => false,
				),
			)
		);
		if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
			return new WP_Error( 'ssw_plugin_api', __( 'WordPress.org could not be reached. Please try again later.', 'smart-swatches' ), array( 'status' => 502 ) );
		}

		$skin = new \WP_Ajax_Upgrader_Skin();

		/**
		 * Filter the installer used by the Setup Wizard's "More Tools" step (tests replace it).
		 *
		 * @since 2.0.0
		 *
		 * @param object $upgrader \Plugin_Upgrader.
		 */
		$upgrader = apply_filters( 'smart_swatches_recommended_plugins_upgrader', new \Plugin_Upgrader( $skin ) );
		$result   = $upgrader->install( $api->download_link );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'ssw_plugin_install', $result->get_error_message(), array( 'status' => 500 ) );
		}
		if ( true !== $result ) {
			$errors = $skin->get_errors();
			return new WP_Error(
				'ssw_plugin_install',
				$errors->has_errors() ? $errors->get_error_message() : __( 'The plugin could not be installed. Check that WordPress can write to the plugins folder.', 'smart-swatches' ),
				array( 'status' => 500 )
			);
		}

		wp_clean_plugins_cache();
		$file = self::file_in( $slug );
		if ( '' === $file && method_exists( $upgrader, 'plugin_info' ) ) {
			$file = (string) $upgrader->plugin_info();
		}
		if ( '' === $file ) {
			return new WP_Error( 'ssw_plugin_install', __( 'The plugin was downloaded, but its main file was not found.', 'smart-swatches' ), array( 'status' => 500 ) );
		}
		return $file;
	}

	/**
	 * The free plugin's main file when it is installed, else ''.
	 *
	 * @param string $key Plugin key.
	 * @return string
	 */
	private static function installed_file( $key ) {
		$file = self::file_in( self::PLUGINS[ $key ]['slug'] );
		if ( '' !== $file ) {
			return $file;
		}
		// Another edition (e.g. Pro) installed under its own folder.
		$editions = self::editions( $key );
		return $editions ? $editions[0] : '';
	}

	/**
	 * Installed plugin files of every edition (the free folder and ShapedPlugin plugins of that name).
	 *
	 * @param string $key Plugin key.
	 * @return string[]
	 */
	private static function editions( $key ) {
		$plugin = self::PLUGINS[ $key ];
		$files  = array();
		foreach ( get_plugins() as $file => $data ) {
			$in_folder = 0 === strpos( $file, $plugin['slug'] . '/' );
			$by_name   = false !== stripos( (string) $data['Author'], 'ShapedPlugin' ) && preg_match( $plugin['match'], (string) $data['Name'] );
			if ( $in_folder || $by_name ) {
				$files[] = $file;
			}
		}
		return $files;
	}

	/**
	 * Main file of the plugin in a folder, else ''.
	 *
	 * @param string $slug Folder.
	 * @return string
	 */
	private static function file_in( $slug ) {
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( 0 === strpos( $file, $slug . '/' ) ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Make get_plugins() and is_plugin_active() available (REST requests do not load them).
	 */
	private static function load_admin_functions() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}
}
