<?php
/**
 * Bootstrap and shared settings.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class SynWP_CT_Plugin {

	/**
	 * Meta keys that are never exported or imported.
	 */
	const META_BLOCKLIST = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_elementor_css',
		'_elementor_page_assets',
		'_elementor_element_cache',
		'_thumbnail_id',
	);

	/**
	 * Meta key prefixes that are never exported or imported.
	 */
	const META_BLOCKLIST_PREFIXES = array(
		'_oembed_',
		'_wp_trash_meta_',
	);

	/**
	 * Meta keys stored in dedicated parts of the export file instead of `meta`.
	 */
	const META_HANDLED = array(
		'_elementor_data',
		'_elementor_page_settings',
		'_elementor_edit_mode',
		'_elementor_template_type',
		'_elementor_version',
		'_wp_page_template',
	);

	/**
	 * Option holding the version whose data migrations have run.
	 */
	const DB_VERSION_OPTION = 'synwp_ct_db_version';

	/**
	 * Prefix used before the plugin was renamed.
	 */
	const LEGACY_OPTION_PREFIX = 'synwp_pt_';

	/**
	 * Hooks everything up.
	 */
	public static function init() {
		// Activation hooks don't run on updates, so migrate here too when needed.
		if ( get_option( self::DB_VERSION_OPTION ) !== SYNWP_CT_VERSION ) {
			self::migrate();
		}

		// Translations load automatically from translate.wordpress.org (WordPress 4.6+).
		if ( is_admin() ) {
			SynWP_CT_Admin::register();
		}
	}

	/**
	 * One-time migration from the old `synwp_pt_` names: copies each option to
	 * its `synwp_ct_` name (unless that already exists), then deletes the old one.
	 * Transients are short-lived and are simply dropped.
	 */
	public static function migrate() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration; there is no API to list options by prefix.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( self::LEGACY_OPTION_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_' . self::LEGACY_OPTION_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::LEGACY_OPTION_PREFIX ) . '%'
			)
		);

		foreach ( (array) $names as $name ) {
			if ( 0 === strpos( $name, self::LEGACY_OPTION_PREFIX ) ) {
				$new_name = 'synwp_ct_' . substr( $name, strlen( self::LEGACY_OPTION_PREFIX ) );

				if ( false === get_option( $new_name ) ) {
					// get_option() returns the unserialized value, which update_option() stores again as is.
					update_option( $new_name, get_option( $name ) );
				}
			}

			delete_option( $name );
		}

		update_option( self::DB_VERSION_OPTION, SYNWP_CT_VERSION );
	}

	/**
	 * Post types that are never exported or imported: media, revisions, menu
	 * items and the Site Editor's internal types.
	 */
	const EXCLUDED_POST_TYPES = array(
		'attachment',
		'revision',
		'nav_menu_item',
		'custom_css',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_navigation',
		'wp_font_family',
		'wp_font_face',
	);

	/**
	 * Post types that get the export and import actions: every post type with
	 * an admin screen (pages, posts, custom post types, Elementor templates),
	 * apart from the excluded ones.
	 *
	 * @return string[]
	 */
	public static function supported_post_types() {
		$default = array_values( array_diff( get_post_types( array( 'show_ui' => true ) ), self::EXCLUDED_POST_TYPES ) );

		/**
		 * Filters the post types that can be exported and imported, for example
		 * to hide the actions on some of them.
		 *
		 * Only types with an admin UI are kept; the excluded types never are.
		 *
		 * @param string[] $types Post type names. Default: every post type with an admin UI.
		 */
		$types = (array) apply_filters( 'synwp_ct_supported_post_types', $default );

		$supported = array();
		foreach ( array_unique( $types ) as $type ) {
			$object = is_string( $type ) ? get_post_type_object( $type ) : null;

			if ( $object && $object->show_ui && ! in_array( $type, self::EXCLUDED_POST_TYPES, true ) ) {
				$supported[] = $type;
			}
		}

		return $supported;
	}

	/**
	 * Whether a post type is supported.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public static function is_supported_post_type( $post_type ) {
		return in_array( $post_type, self::supported_post_types(), true );
	}

	/**
	 * Whether a meta key must be skipped on export and import.
	 *
	 * @param mixed $key Meta key.
	 * @return bool
	 */
	public static function is_meta_key_excluded( $key ) {
		if ( ! is_string( $key ) || '' === $key || strlen( $key ) > 255 ) {
			return true;
		}

		if ( in_array( $key, self::META_HANDLED, true ) ) {
			return true;
		}

		/**
		 * Filters the meta keys that are never exported or imported.
		 *
		 * @param string[] $blocklist Meta keys.
		 */
		$blocklist = (array) apply_filters( 'synwp_ct_meta_blocklist', self::META_BLOCKLIST );
		if ( in_array( $key, $blocklist, true ) ) {
			return true;
		}

		foreach ( self::META_BLOCKLIST_PREFIXES as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Largest import file accepted, in bytes.
	 *
	 * @return int
	 */
	public static function max_upload_size() {
		/**
		 * Filters the maximum import file size in bytes.
		 *
		 * @param int $size Default 20 MB.
		 */
		$limit = (int) apply_filters( 'synwp_ct_max_upload_size', 20 * MB_IN_BYTES );

		return (int) min( $limit, wp_max_upload_size() );
	}

	/**
	 * Where the plugin links for Content Transfer Pro and the docs.
	 */
	const PRO_URL  = 'https://synapsewp.com/pricing/content-transfer-for-elementor/';
	const DOCS_URL = 'https://synapsewp.com/content-transfer-for-elementor/docs/';

	/**
	 * Whether the Content Transfer Pro add-on is loaded.
	 *
	 * @return bool
	 */
	public static function is_pro_active() {
		return defined( 'SYNWP_CTP_VERSION' );
	}

	/**
	 * Link to Content Transfer Pro, tagged with where in the plugin it was clicked.
	 *
	 * @param string $placement Where the link is shown, for example "plugins-list".
	 * @return string
	 */
	public static function pro_url( $placement ) {
		return add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => 'content-transfer-free',
				'utm_campaign' => sanitize_key( $placement ),
			),
			self::PRO_URL
		);
	}

	/**
	 * URL of the import screen.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function import_page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => SynWP_CT_Admin::PAGE_SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * URL the "Import" buttons on list screens point to. Add-ons with their
	 * own import screen can send users there instead.
	 *
	 * @param string $post_type Post type of the list screen.
	 * @return string
	 */
	public static function import_button_url( $post_type ) {
		/**
		 * Filters the URL of the import button on list screens.
		 *
		 * @param string $url       Default: the import screen under Tools.
		 * @param string $post_type Post type of the list screen.
		 */
		return (string) apply_filters( 'synwp_ct_import_button_url', self::import_page_url(), $post_type );
	}
}
