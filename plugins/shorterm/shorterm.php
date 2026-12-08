<?php
/**
 * Plugin Name: Shorterm – URL Shortener & Link Tracker
 * Plugin URI:  https://shorterm.eu/
 * Description: Create short links on your own domain with custom slugs, link cloaking and click tracking. Lightweight, private, no external services.
 * Version:     1.3.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author:      Sevis Dimitris
 * Author URI:  https://demedia.gr
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shorterm
 *
 * @package Shorterm
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHORTERM_VERSION', '1.3.0' );
// Version of the hooks that add-ons (such as Shorterm Pro) can rely on.
define( 'SHORTERM_API', 1 );
// Database Version (for upgrades).
define( 'SHORTERM_DB_VERSION', '1.2' );
define( 'SHORTERM_FILE', __FILE__ );
define( 'SHORTERM_PER_PAGE', 20 );

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

/**
 * Capability required to manage short links.
 *
 * @return string
 */
function shorterm_capability() {
	return apply_filters( 'shorterm_capability', 'manage_options' );
}

/**
 * Links table name.
 *
 * @return string
 */
function shorterm_links_table() {
	global $wpdb;
	return $wpdb->prefix . 'shorterm_links';
}

/**
 * Clicks table name.
 *
 * @return string
 */
function shorterm_clicks_table() {
	global $wpdb;
	return $wpdb->prefix . 'shorterm_link_clicks';
}

/**
 * Recount links and store the number in an autoloaded option.
 * It lets the redirect handler skip the database entirely when there are no links.
 */
function shorterm_refresh_link_total() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', shorterm_links_table() ) );
	update_option( 'shorterm_link_total', $total, true );
	return $total;
}

/* -------------------------------------------------------------------------
 * Install / upgrade
 * ---------------------------------------------------------------------- */

/**
 * Creates the custom tables needed by the plugin.
 */
function shorterm_create_table() {
	global $wpdb;
	$links_table_name  = shorterm_links_table();
	$clicks_table_name = shorterm_clicks_table();
	$charset_collate   = $wpdb->get_charset_collate();

	$sql_links = "CREATE TABLE $links_table_name (
  id int(11) NOT NULL AUTO_INCREMENT,
  original_url varchar(2048) NOT NULL,
  custom_slug varchar(100) NOT NULL,
  short_url varchar(255) NOT NULL,
  click_count int(11) DEFAULT 0,
  expiration_date datetime NULL,
  password varchar(255) NULL,
  link_options varchar(40) NOT NULL DEFAULT '',
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY custom_slug (custom_slug)
) $charset_collate;";

	$sql_clicks = "CREATE TABLE $clicks_table_name (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  link_id int(11) NOT NULL,
  click_time datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY link_id (link_id)
) $charset_collate;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql_links );
	dbDelta( $sql_clicks );

	update_option( 'shorterm_db_version', SHORTERM_DB_VERSION );
	shorterm_refresh_link_total();
}

/**
 * On activation: create tables and send the user to the dashboard once.
 */
function shorterm_activate() {
	shorterm_create_table();
	if ( false === get_option( 'shorterm_installed_at' ) ) {
		add_option( 'shorterm_installed_at', time(), '', false );
	}
	set_transient( 'shorterm_activation_redirect', 1, 60 );
}
register_activation_hook( __FILE__, 'shorterm_activate' );

/**
 * Checks if the database needs to be updated.
 */
function shorterm_update_db_check() {
	if ( get_option( 'shorterm_db_version' ) !== SHORTERM_DB_VERSION ) {
		shorterm_create_table();
	}
}
add_action( 'plugins_loaded', 'shorterm_update_db_check' );

/**
 * Redirect to the dashboard right after activation (not on bulk activation).
 */
function shorterm_activation_redirect() {
	if ( ! get_transient( 'shorterm_activation_redirect' ) ) {
		return;
	}
	delete_transient( 'shorterm_activation_redirect' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( shorterm_capability() ) ) {
		return;
	}
	wp_safe_redirect( admin_url( 'admin.php?page=shorterm-dashboard&welcome=1' ) );
	exit;
}
add_action( 'admin_init', 'shorterm_activation_redirect' );

/* -------------------------------------------------------------------------
 * Slugs and link creation
 * ---------------------------------------------------------------------- */

/**
 * Slugs that must never be used for short links.
 *
 * @return string[]
 */
function shorterm_reserved_slugs() {
	$reserved = array(
		'admin',
		'login',
		'logout',
		'register',
		'feed',
		'rss',
		'rss2',
		'atom',
		'embed',
		'search',
		'author',
		'category',
		'tag',
		'page',
		'comments',
		'trackback',
		'robots.txt',
		'favicon.ico',
		'sitemap.xml',
		'index.php',
		'xmlrpc.php',
		'cart',
		'checkout',
		'my-account',
		'shop',
	);
	return apply_filters( 'shorterm_reserved_slugs', $reserved );
}

/**
 * Checks whether a slug can be used.
 *
 * @param string $slug      Slug (already sanitized).
 * @param int    $ignore_id Link ID to ignore (when editing).
 * @return true|string True when available, otherwise a translated error message.
 */
function shorterm_validate_slug( $slug, $ignore_id = 0 ) {
	global $wpdb;

	if ( '' === $slug ) {
		return __( 'Please enter a valid slug (letters, numbers and dashes).', 'shorterm' );
	}
	if ( strlen( $slug ) > 100 ) {
		return __( 'The slug is too long (100 characters maximum).', 'shorterm' );
	}
	if ( 0 === strpos( $slug, 'wp-' ) || in_array( $slug, shorterm_reserved_slugs(), true ) ) {
		return __( 'This slug is reserved. Please choose another one.', 'shorterm' );
	}

	// An add-on can claim slugs for its own pages.
	if ( apply_filters( 'shorterm_slug_in_use', false, $slug, (int) $ignore_id ) ) {
		return __( 'This slug is already in use. Please choose another one.', 'shorterm' );
	}

	// A page, post or custom post with the same address already exists.
	$post_types = get_post_types( array( 'public' => true ) );
	if ( get_page_by_path( rawurldecode( $slug ), OBJECT, $post_types ) ) {
		return __( 'A page or post with this address already exists. Please choose another slug.', 'shorterm' );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE custom_slug = %s AND id <> %d', shorterm_links_table(), $slug, (int) $ignore_id ) );
	if ( $existing ) {
		return __( 'This slug is already in use. Please choose another one.', 'shorterm' );
	}

	return true;
}

/**
 * Generates a unique random slug.
 *
 * @param int $length Length of the slug.
 * @return string
 */
function shorterm_generate_random_slug( $length = 6 ) {
	global $wpdb;
	$characters        = '0123456789abcdefghijklmnopqrstuvwxyz';
	$characters_length = strlen( $characters );

	do {
		$random_slug = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$random_slug .= $characters[ wp_rand( 0, $characters_length - 1 ) ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE custom_slug = %s', shorterm_links_table(), $random_slug ) );
	} while ( $exists );

	return $random_slug;
}

/**
 * Normalises and validates a destination URL.
 *
 * @param string $url Raw URL.
 * @return string Clean URL or empty string when invalid.
 */
function shorterm_clean_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	// Be forgiving: "example.com/page" becomes "https://example.com/page".
	if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
		$url = 'https://' . ltrim( $url, '/' );
	}
	$url    = esc_url_raw( $url, array( 'http', 'https' ) );
	$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
	$host   = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! $url || ! in_array( $scheme, array( 'http', 'https' ), true ) || ! $host || false === strpos( $host, '.' ) && 'localhost' !== $host ) {
		return '';
	}
	if ( strlen( $url ) > 2048 ) {
		return '';
	}
	return $url;
}

/**
 * Builds the public short URL for a slug.
 *
 * @param string $slug Slug.
 * @return string
 */
function shorterm_build_short_url( $slug ) {
	return home_url( '/' . $slug );
}

/**
 * Builds the stored options string (nofollow / sponsored) from request data.
 *
 * @param bool $nofollow  Nofollow flag.
 * @param bool $sponsored Sponsored flag.
 * @return string
 */
function shorterm_options_string( $nofollow, $sponsored ) {
	$options = array();
	if ( $nofollow ) {
		$options[] = 'nofollow';
	}
	if ( $sponsored ) {
		$options[] = 'sponsored';
	}
	return implode( ',', $options );
}

/**
 * Shortens a URL and stores it in the database.
 *
 * @param string $original_url Destination URL.
 * @param string $custom_slug  Optional slug.
 * @param string $options      Stored options ("nofollow", "sponsored" or both, comma separated).
 * @return string|WP_Error Short URL or error.
 */
function shorterm_generate_link( $original_url, $custom_slug = '', $options = '' ) {
	global $wpdb;

	$original_url = shorterm_clean_url( $original_url );
	if ( '' === $original_url ) {
		return new WP_Error( 'shorterm_url', __( 'Please enter a valid URL, for example https://example.com/page.', 'shorterm' ) );
	}

	$custom_slug = trim( (string) $custom_slug );
	if ( '' !== $custom_slug ) {
		$custom_slug = sanitize_title( $custom_slug );
		$check       = shorterm_validate_slug( $custom_slug );
		if ( true !== $check ) {
			return new WP_Error( 'shorterm_slug', $check );
		}
	} else {
		$custom_slug = shorterm_generate_random_slug();
	}

	$short_url = shorterm_build_short_url( $custom_slug );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	$result = $wpdb->insert(
		shorterm_links_table(),
		array(
			'original_url' => $original_url,
			'custom_slug'  => $custom_slug,
			'short_url'    => $short_url,
			'link_options' => $options,
		),
		array( '%s', '%s', '%s', '%s' )
	);

	if ( false === $result ) {
		return new WP_Error( 'shorterm_db', __( 'Database error. Could not create the short link.', 'shorterm' ) );
	}

	$link_id = (int) $wpdb->insert_id;
	shorterm_refresh_link_total();
	wp_cache_delete( 'shorterm_link_' . md5( $custom_slug ), 'shorterm' );

	/**
	 * Fires after a short link was created.
	 *
	 * @param int    $link_id      Link ID.
	 * @param string $custom_slug  Slug.
	 * @param string $original_url Destination.
	 */
	do_action( 'shorterm_link_created', $link_id, $custom_slug, $original_url );

	return $short_url;
}

/* -------------------------------------------------------------------------
 * Redirect
 * ---------------------------------------------------------------------- */

/**
 * Extracts the first path segment of the current request, relative to the site home.
 * Returns an empty string for anything that cannot be a short link.
 *
 * @param string $request_uri Request URI.
 * @param string $home_path   Path part of the home URL.
 * @return string
 */
function shorterm_extract_slug( $request_uri, $home_path = '' ) {
	$path = wp_parse_url( $request_uri, PHP_URL_PATH );
	if ( ! is_string( $path ) ) {
		return '';
	}
	$path      = trim( $path, '/' );
	$home_path = trim( $home_path, '/' );

	if ( '' !== $home_path ) {
		if ( 0 === strpos( $path, $home_path . '/' ) ) {
			$path = substr( $path, strlen( $home_path ) + 1 );
		} else {
			return '';
		}
	}

	// A short link is exactly one clean segment.
	if ( '' === $path || strlen( $path ) > 200 || ! preg_match( '/^[A-Za-z0-9%_.\-]+$/', $path ) ) {
		return '';
	}
	return $path;
}

/**
 * Handles the redirection when a short URL is visited.
 */
function shorterm_redirect_link() {
	global $wpdb;

	if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || empty( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	// No links yet: nothing to look up (unless an add-on serves its own addresses).
	if ( 0 === (int) get_option( 'shorterm_link_total', 1 ) && ! apply_filters( 'shorterm_has_extra_slugs', false ) ) {
		return;
	}

	$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	$home_path   = (string) wp_parse_url( home_url(), PHP_URL_PATH );
	$slug        = shorterm_extract_slug( $request_uri, $home_path );
	if ( '' === $slug || 0 === strpos( $slug, 'wp-' ) ) {
		return;
	}

	$cache_key = 'shorterm_link_' . md5( $slug );
	$link      = wp_cache_get( $cache_key, 'shorterm' );
	if ( false === $link ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$link = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE custom_slug = %s', shorterm_links_table(), $slug ) );
		wp_cache_set( $cache_key, $link ? $link : 0, 'shorterm', 5 * MINUTE_IN_SECONDS );
	}
	if ( ! $link ) {
		/**
		 * Fires when the address is not a short link, so an add-on can answer it.
		 *
		 * @param string $slug Requested slug.
		 */
		do_action( 'shorterm_unknown_slug', $slug );
		return;
	}

	/**
	 * Fires before a short link is processed. An add-on can show its own page and exit.
	 *
	 * @param object $link Link row.
	 */
	do_action( 'shorterm_before_redirect', $link );

	if ( $link->expiration_date && strtotime( $link->expiration_date ) < time() ) {
		$expired_url = (string) apply_filters( 'shorterm_expired_redirect_url', '', $link );
		if ( '' !== $expired_url ) {
			nocache_headers();
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			wp_redirect( esc_url_raw( $expired_url, array( 'http', 'https' ) ), 302, 'Shorterm' );
			exit;
		}
		wp_die( esc_html__( 'This link has expired.', 'shorterm' ), esc_html__( 'Link Expired', 'shorterm' ), array( 'response' => 410 ) );
	}

	// Count the click (not for HEAD requests, which are often link checkers).
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
	if ( apply_filters( 'shorterm_count_click', 'HEAD' !== strtoupper( $method ), $link ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			shorterm_clicks_table(),
			array(
				'link_id'    => (int) $link->id,
				'click_time' => current_time( 'mysql', true ),
			),
			array( '%d', '%s' )
		);
		$click_id = (int) $wpdb->insert_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET click_count = click_count + 1 WHERE id = %d', shorterm_links_table(), (int) $link->id ) );

		/**
		 * Fires after a click was stored.
		 *
		 * @param int    $click_id Click ID.
		 * @param object $link     Link row.
		 */
		do_action( 'shorterm_click_recorded', $click_id, $link );
	}

	$status = (int) get_option( 'shorterm_redirect_code', 302 );
	if ( ! in_array( $status, array( 301, 302, 307 ), true ) ) {
		$status = 302;
	}
	$status = (int) apply_filters( 'shorterm_redirect_status', $status, $link );

	// An add-on can choose another destination (country, device, A/B test...).
	$destination = (string) apply_filters( 'shorterm_redirect_destination', $link->original_url, $link );

	$options = array_filter( explode( ',', isset( $link->link_options ) ? (string) $link->link_options : '' ) );
	nocache_headers();
	header( 'X-Robots-Tag: ' . ( in_array( 'nofollow', $options, true ) ? 'noindex, nofollow' : 'noindex' ), true );
	if ( in_array( 'sponsored', $options, true ) ) {
		header( 'Link: <' . esc_url_raw( $destination, array( 'http', 'https' ) ) . '>; rel="sponsored"', false );
	}
	// The destination was validated (http/https only) when the link was saved.
	// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
	wp_redirect( esc_url_raw( $destination, array( 'http', 'https' ) ), $status, 'Shorterm' );
	exit;
}
add_action( 'init', 'shorterm_redirect_link', 1 );

/* -------------------------------------------------------------------------
 * AJAX
 * ---------------------------------------------------------------------- */

/**
 * Capability check for admin AJAX requests (the nonce is verified in every handler).
 */
function shorterm_ajax_guard() {
	if ( ! current_user_can( shorterm_capability() ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'shorterm' ) ), 403 );
	}
}

/**
 * Prepares one link row for the admin list.
 *
 * @param object $link Database row.
 * @return array
 */
function shorterm_format_link( $link ) {
	$item = array(
		'id'       => (int) $link->id,
		'short'    => esc_url_raw( $link->short_url ),
		'label'    => rawurldecode( preg_replace( '#^https?://#i', '', $link->short_url ) ),
		'slug'     => rawurldecode( $link->custom_slug ),
		'original' => esc_url_raw( $link->original_url ),
		'clicks'   => (int) $link->click_count,
		'nofollow'  => false !== strpos( (string) $link->link_options, 'nofollow' ),
		'sponsored' => false !== strpos( (string) $link->link_options, 'sponsored' ),
		'created'  => get_date_from_gmt( $link->created_at, get_option( 'date_format' ) ),
	);
	return apply_filters( 'shorterm_link_item', $item, $link );
}

/**
 * AJAX: create a short link.
 */
function shorterm_ajax_create_link() {
	check_ajax_referer( 'shorterm_admin', 'nonce' );
	shorterm_ajax_guard();

	$original_url = isset( $_POST['original_url'] ) ? sanitize_text_field( wp_unslash( $_POST['original_url'] ) ) : '';
	$custom_slug  = isset( $_POST['custom_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_slug'] ) ) : '';

	$options = shorterm_options_string( ! empty( $_POST['nofollow'] ), ! empty( $_POST['sponsored'] ) );
	$result  = shorterm_generate_link( $original_url, $custom_slug, $options );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( array( 'short_url' => esc_url_raw( $result ) ) );
}
add_action( 'wp_ajax_shorterm_create_link', 'shorterm_ajax_create_link' );

/**
 * AJAX: update a short link (destination and slug).
 */
function shorterm_ajax_update_link() {
	global $wpdb;
	check_ajax_referer( 'shorterm_admin', 'nonce' );
	shorterm_ajax_guard();

	$id           = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$original_url = isset( $_POST['original_url'] ) ? shorterm_clean_url( sanitize_text_field( wp_unslash( $_POST['original_url'] ) ) ) : '';
	$custom_slug  = isset( $_POST['custom_slug'] ) ? sanitize_title( sanitize_text_field( wp_unslash( $_POST['custom_slug'] ) ) ) : '';

	if ( ! $id ) {
		wp_send_json_error( array( 'message' => __( 'Link not found.', 'shorterm' ) ) );
	}
	if ( '' === $original_url ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a valid URL, for example https://example.com/page.', 'shorterm' ) ) );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$old_slug = $wpdb->get_var( $wpdb->prepare( 'SELECT custom_slug FROM %i WHERE id = %d', shorterm_links_table(), $id ) );
	if ( null === $old_slug ) {
		wp_send_json_error( array( 'message' => __( 'Link not found.', 'shorterm' ) ) );
	}

	$check = shorterm_validate_slug( $custom_slug, $id );
	if ( true !== $check ) {
		wp_send_json_error( array( 'message' => $check ) );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$updated = $wpdb->update(
		shorterm_links_table(),
		array(
			'original_url' => $original_url,
			'custom_slug'  => $custom_slug,
			'short_url'    => shorterm_build_short_url( $custom_slug ),
			'link_options' => shorterm_options_string( ! empty( $_POST['nofollow'] ), ! empty( $_POST['sponsored'] ) ),
		),
		array( 'id' => $id ),
		array( '%s', '%s', '%s', '%s' ),
		array( '%d' )
	);
	if ( false === $updated ) {
		wp_send_json_error( array( 'message' => __( 'Database error. Could not save the link.', 'shorterm' ) ) );
	}

	wp_cache_delete( 'shorterm_link_' . md5( $old_slug ), 'shorterm' );
	wp_cache_delete( 'shorterm_link_' . md5( $custom_slug ), 'shorterm' );
	do_action( 'shorterm_link_updated', $id );
	wp_send_json_success();
}
add_action( 'wp_ajax_shorterm_update_link', 'shorterm_ajax_update_link' );

/**
 * AJAX: delete a short link.
 */
function shorterm_ajax_delete_link() {
	global $wpdb;
	check_ajax_referer( 'shorterm_admin', 'nonce' );
	shorterm_ajax_guard();

	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	if ( ! $id ) {
		wp_send_json_error( array( 'message' => __( 'Link not found.', 'shorterm' ) ) );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$slug = $wpdb->get_var( $wpdb->prepare( 'SELECT custom_slug FROM %i WHERE id = %d', shorterm_links_table(), $id ) );

	do_action( 'shorterm_link_deleted', $id );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete( shorterm_clicks_table(), array( 'link_id' => $id ), array( '%d' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete( shorterm_links_table(), array( 'id' => $id ), array( '%d' ) );

	if ( $slug ) {
		wp_cache_delete( 'shorterm_link_' . md5( $slug ), 'shorterm' );
	}
	shorterm_refresh_link_total();
	wp_send_json_success();
}
add_action( 'wp_ajax_shorterm_delete_link', 'shorterm_ajax_delete_link' );

/**
 * Click insights for the dashboard.
 *
 * @param string $start Start date (Y-m-d, site time zone) or empty for the last 30 days.
 * @param string $end   End date (Y-m-d, site time zone) or empty for today.
 * @return array
 */
function shorterm_insights( $start = '', $end = '' ) {
	global $wpdb;
	$clicks = shorterm_clicks_table();
	$links  = shorterm_links_table();
	$tz     = wp_timezone();
	$utc    = new DateTimeZone( 'UTC' );
	$today  = new DateTimeImmutable( 'today', $tz );

	try {
		$to   = '' !== $end ? new DateTimeImmutable( $end, $tz ) : $today;
		$from = '' !== $start ? new DateTimeImmutable( $start, $tz ) : $to->modify( '-29 days' );
	} catch ( Exception $e ) {
		$to   = $today;
		$from = $to->modify( '-29 days' );
	}
	if ( $to > $today ) {
		$to = $today;
	}
	if ( $from > $to ) {
		$from = $to;
	}
	if ( $from->diff( $to )->days > 3650 ) {
		$from = $to->modify( '-3650 days' );
	}

	$from_utc = $from->setTime( 0, 0, 0 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
	$to_utc   = $to->setTime( 23, 59, 59 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
	$offset   = (int) $tz->getOffset( $to );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(DATE_ADD(click_time, INTERVAL %d SECOND)) AS d, COUNT(*) AS c FROM %i WHERE click_time BETWEEN %s AND %s GROUP BY d', $offset, $clicks, $from_utc, $to_utc ) );
	$by_day = array();
	foreach ( (array) $rows as $row ) {
		$by_day[ $row->d ] = (int) $row->c;
	}

	$span  = $from->diff( $to )->days + 1;
	$group = $span > 365 ? 'month' : ( $span > 120 ? 'week' : 'day' );
	$show_year = $span > 150 || $from->format( 'Y' ) !== $to->format( 'Y' );

	$buckets = array();
	$total   = 0;
	for ( $day = $from; $day <= $to; $day = $day->modify( '+1 day' ) ) {
		$count = isset( $by_day[ $day->format( 'Y-m-d' ) ] ) ? $by_day[ $day->format( 'Y-m-d' ) ] : 0;
		$total += $count;
		if ( 'month' === $group ) {
			$key   = $day->format( 'Y-m' );
			$first = $day->modify( 'first day of this month' );
		} elseif ( 'week' === $group ) {
			$first = $day->modify( 'monday this week' );
			$key   = $first->format( 'Y-m-d' );
		} else {
			$first = $day;
			$key   = $day->format( 'Y-m-d' );
		}
		if ( ! isset( $buckets[ $key ] ) ) {
			$buckets[ $key ] = array(
				'first' => $first,
				'count' => 0,
			);
		}
		$buckets[ $key ]['count'] += $count;
	}

	$chart = array();
	foreach ( $buckets as $bucket ) {
		$ts = $bucket['first']->setTime( 12, 0, 0 )->getTimestamp();
		if ( 'month' === $group ) {
			$label = wp_date( 'M y', $ts );
		} else {
			$label = wp_date( $show_year ? 'j M y' : 'j M', $ts );
		}
		$chart[] = array(
			'label' => $label,
			'count' => (int) $bucket['count'],
		);
	}

	// Fixed counters: today and the last 7 days.
	$today_utc = $today->setTime( 0, 0, 0 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
	$week_utc  = $today->modify( '-6 days' )->setTime( 0, 0, 0 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$today_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE click_time >= %s', $clicks, $today_utc ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$week_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE click_time >= %s', $clicks, $week_utc ) );

	// Top links inside the selected period.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$top_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT l.*, COUNT(c.id) AS period_clicks FROM %i c INNER JOIN %i l ON l.id = c.link_id WHERE c.click_time BETWEEN %s AND %s GROUP BY l.id ORDER BY period_clicks DESC, l.id DESC LIMIT 5', $clicks, $links, $from_utc, $to_utc ) );
	$top      = array();
	foreach ( (array) $top_rows as $row ) {
		$item           = shorterm_format_link( $row );
		$item['clicks'] = (int) $row->period_clicks;
		$top[]          = $item;
	}

	return array(
		'today' => $today_count,
		'week'  => $week_count,
		'total' => $total,
		'from'  => wp_date( get_option( 'date_format' ), $from->setTime( 12, 0, 0 )->getTimestamp() ),
		'to'    => wp_date( get_option( 'date_format' ), $to->setTime( 12, 0, 0 )->getTimestamp() ),
		'chart' => $chart,
		'group' => $group,
		'top'   => $top,
	);
}

/**
 * AJAX: list links (search + pagination) and totals.
 */
function shorterm_ajax_list_links() {
	global $wpdb;
	check_ajax_referer( 'shorterm_admin', 'nonce' );
	shorterm_ajax_guard();

	$paged  = isset( $_POST['paged'] ) ? max( 1, absint( $_POST['paged'] ) ) : 1;
	$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
	$sort   = ( isset( $_POST['sort'] ) && 'clicks' === $_POST['sort'] ) ? 'clicks' : 'newest';
	$table  = shorterm_links_table();
	$offset = ( $paged - 1 ) * SHORTERM_PER_PAGE;
	$like   = '%' . $wpdb->esc_like( $search ) . '%';

	// An add-on can limit the list to some link IDs (for example a tag filter).
	$ids     = apply_filters( 'shorterm_list_ids', null );
	$ids_csv = '';
	if ( is_array( $ids ) ) {
		$ids     = array_filter( array_map( 'absint', $ids ) );
		$ids_csv = $ids ? implode( ',', $ids ) : '0';
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( custom_slug LIKE %s OR original_url LIKE %s ) AND ( %s = '' OR FIND_IN_SET( id, %s ) )", $table, $like, $like, $ids_csv, $ids_csv ) );
	if ( 'clicks' === $sort ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( custom_slug LIKE %s OR original_url LIKE %s ) AND ( %s = '' OR FIND_IN_SET( id, %s ) ) ORDER BY click_count DESC, id DESC LIMIT %d OFFSET %d", $table, $like, $like, $ids_csv, $ids_csv, SHORTERM_PER_PAGE, $offset ) );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( custom_slug LIKE %s OR original_url LIKE %s ) AND ( %s = '' OR FIND_IN_SET( id, %s ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $table, $like, $like, $ids_csv, $ids_csv, SHORTERM_PER_PAGE, $offset ) );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$totals = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS links, COALESCE(SUM(click_count),0) AS clicks FROM %i', $table ) );

	$links = array();
	foreach ( (array) $rows as $row ) {
		$links[] = shorterm_format_link( $row );
	}

	$range = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : '30';
	$start = '';
	$end   = '';
	if ( 'custom' === $range ) {
		$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to   = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
			$start = $from;
			$end   = $to;
		}
	} elseif ( in_array( $range, array( '7', '14', '90' ), true ) ) {
		$start = wp_date( 'Y-m-d', time() - ( (int) $range - 1 ) * DAY_IN_SECONDS );
	} elseif ( 'this_month' === $range ) {
		$start = wp_date( 'Y-m-01' );
	} elseif ( 'last_month' === $range ) {
		$first = new DateTimeImmutable( 'first day of last month', wp_timezone() );
		$start = $first->format( 'Y-m-01' );
		$end   = $first->format( 'Y-m-t' );
	} elseif ( 'all' === $range ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$min = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(click_time) FROM %i', shorterm_clicks_table() ) );
		if ( $min ) {
			$start = get_date_from_gmt( $min, 'Y-m-d' );
		}
	}
	$insights = shorterm_insights( $start, $end );

	wp_send_json_success(
		apply_filters(
			'shorterm_list_response',
			array(
				'links'        => $links,
				'total'        => $total,
				'pages'        => max( 1, (int) ceil( $total / SHORTERM_PER_PAGE ) ),
				'paged'        => $paged,
				'total_links'  => $totals ? (int) $totals->links : 0,
				'total_clicks' => $totals ? (int) $totals->clicks : 0,
				'insights'     => $insights,
			)
		)
	);
}
add_action( 'wp_ajax_shorterm_list_links', 'shorterm_ajax_list_links' );

/**
 * Exports all links as a CSV file.
 */
function shorterm_handle_export() {
	global $wpdb;
	check_admin_referer( 'shorterm_export' );
	if ( ! current_user_can( shorterm_capability() ) ) {
		wp_die( esc_html__( 'You do not have permission to perform this action.', 'shorterm' ), '', array( 'response' => 403 ) );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT custom_slug, short_url, original_url, click_count, link_options, created_at FROM %i ORDER BY id ASC', shorterm_links_table() ), ARRAY_A );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="shorterm-links-' . gmdate( 'Y-m-d' ) . '.csv"' );

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	$out = fopen( 'php://output', 'w' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel reads Greek correctly.
	fputcsv( $out, array( 'slug', 'short_url', 'original_url', 'clicks', 'options', 'created_at_utc' ) );
	foreach ( (array) $rows as $row ) {
		foreach ( $row as $key => $value ) {
			// Prevent spreadsheet formula injection.
			if ( is_string( $value ) && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
				$row[ $key ] = "'" . $value;
			}
		}
		fputcsv( $out, $row );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	fclose( $out );
	exit;
}
add_action( 'admin_post_shorterm_export', 'shorterm_handle_export' );

/**
 * Imports links from an uploaded CSV file (columns: original_url or url, optional slug).
 */
function shorterm_handle_import() {
	check_admin_referer( 'shorterm_import' );
	if ( ! current_user_can( shorterm_capability() ) ) {
		wp_die( esc_html__( 'You do not have permission to perform this action.', 'shorterm' ), '', array( 'response' => 403 ) );
	}

	$back   = admin_url( 'admin.php?page=shorterm-dashboard' );
	$notice = 'shorterm_notice_' . get_current_user_id();

	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$file = isset( $_FILES['shorterm_csv'] ) && is_array( $_FILES['shorterm_csv'] ) ? $_FILES['shorterm_csv'] : array();
	$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
	$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
	$err  = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
	$size = isset( $file['size'] ) ? (int) $file['size'] : 0;

	if ( UPLOAD_ERR_OK !== $err || '' === $tmp || ! is_uploaded_file( $tmp ) || 'csv' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) || $size > MB_IN_BYTES ) {
		set_transient( $notice, array( 'error', __( 'Please choose a .csv file smaller than 1 MB.', 'shorterm' ) ), 120 );
		wp_safe_redirect( $back );
		exit;
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	$handle = fopen( $tmp, 'r' );
	if ( ! $handle ) {
		set_transient( $notice, array( 'error', __( 'The file could not be read.', 'shorterm' ) ), 120 );
		wp_safe_redirect( $back );
		exit;
	}

	$url_col  = 0;
	$slug_col = 1;
	$added    = 0;
	$skipped  = 0;
	$line     = 0;
	$max      = 1000;

	// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
	while ( false !== ( $row = fgetcsv( $handle, 4096 ) ) ) {
		++$line;
		if ( 1 === $line ) {
			$row[0] = isset( $row[0] ) ? preg_replace( '/^\xEF\xBB\xBF/', '', $row[0] ) : '';
			$head   = array_map( 'strtolower', array_map( 'trim', $row ) );
			$u      = array_search( 'original_url', $head, true );
			if ( false === $u ) {
				$u = array_search( 'url', $head, true );
			}
			if ( false !== $u ) {
				$url_col  = (int) $u;
				$s        = array_search( 'slug', $head, true );
				$slug_col = false !== $s ? (int) $s : -1;
				continue; // Header row.
			}
		}
		if ( $added + $skipped >= $max ) {
			break;
		}
		$url  = isset( $row[ $url_col ] ) ? sanitize_text_field( $row[ $url_col ] ) : '';
		$slug = ( $slug_col >= 0 && isset( $row[ $slug_col ] ) ) ? sanitize_text_field( $row[ $slug_col ] ) : '';
		if ( '' === $url ) {
			continue;
		}
		$result = shorterm_generate_link( $url, $slug );
		if ( is_wp_error( $result ) ) {
			++$skipped;
		} else {
			++$added;
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	fclose( $handle );

	set_transient(
		$notice,
		array(
			'info',
			sprintf(
				/* translators: 1: number of imported links, 2: number of skipped rows. */
				__( 'Import finished: %1$d links added, %2$d rows skipped (invalid address or slug already in use).', 'shorterm' ),
				$added,
				$skipped
			),
		),
		120
	);
	wp_safe_redirect( $back );
	exit;
}
add_action( 'admin_post_shorterm_import', 'shorterm_handle_import' );

/**
 * AJAX: dismiss the review request.
 */
function shorterm_ajax_dismiss_review() {
	check_ajax_referer( 'shorterm_admin', 'nonce' );
	shorterm_ajax_guard();
	update_user_meta( get_current_user_id(), 'shorterm_review_dismissed', time() );
	wp_send_json_success();
}
add_action( 'wp_ajax_shorterm_dismiss_review', 'shorterm_ajax_dismiss_review' );

/* -------------------------------------------------------------------------
 * "Short link" action in the Posts / Pages lists
 * ---------------------------------------------------------------------- */

/**
 * Adds a "Short link" row action for published content.
 *
 * @param array   $actions Row actions.
 * @param WP_Post $post    Post.
 * @return array
 */
function shorterm_row_action( $actions, $post ) {
	if ( 'publish' !== $post->post_status || ! current_user_can( shorterm_capability() ) ) {
		return $actions;
	}
	$url = wp_nonce_url(
		admin_url( 'admin-post.php?action=shorterm_quick&post=' . (int) $post->ID ),
		'shorterm_quick_' . (int) $post->ID
	);

	$actions['shorterm'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Short link', 'shorterm' ) . '</a>';
	return $actions;
}
add_filter( 'post_row_actions', 'shorterm_row_action', 10, 2 );
add_filter( 'page_row_actions', 'shorterm_row_action', 10, 2 );

/**
 * Creates (or finds) the short link for a post and shows it in a notice.
 */
function shorterm_handle_quick_link() {
	global $wpdb;

	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	check_admin_referer( 'shorterm_quick_' . $post_id );
	if ( ! current_user_can( shorterm_capability() ) || ! $post_id ) {
		wp_die( esc_html__( 'You do not have permission to perform this action.', 'shorterm' ), '', array( 'response' => 403 ) );
	}

	$permalink = get_permalink( $post_id );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$existing = $permalink ? $wpdb->get_var( $wpdb->prepare( 'SELECT short_url FROM %i WHERE original_url = %s ORDER BY id ASC LIMIT 1', shorterm_links_table(), $permalink ) ) : '';

	if ( $existing ) {
		$short = $existing;
	} else {
		$short = $permalink ? shorterm_generate_link( $permalink ) : new WP_Error( 'shorterm_url', __( 'Could not read the address of this content.', 'shorterm' ) );
	}

	if ( is_wp_error( $short ) ) {
		set_transient( 'shorterm_notice_' . get_current_user_id(), array( 'error', $short->get_error_message() ), 120 );
	} else {
		set_transient( 'shorterm_notice_' . get_current_user_id(), array( 'success', $short ), 120 );
	}

	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url( 'edit.php' ) );
	exit;
}
add_action( 'admin_post_shorterm_quick', 'shorterm_handle_quick_link' );

/**
 * Shows the result of the quick action.
 */
function shorterm_quick_notice() {
	$key    = 'shorterm_notice_' . get_current_user_id();
	$notice = get_transient( $key );
	if ( ! $notice || ! current_user_can( shorterm_capability() ) ) {
		return;
	}
	delete_transient( $key );

	if ( 'info' === $notice[0] ) {
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $notice[1] ) );
	} elseif ( 'success' === $notice[0] ) {
		printf(
			'<div class="notice notice-success is-dismissible"><p>%1$s <a href="%2$s" target="_blank" rel="noopener"><strong>%3$s</strong></a></p></div>',
			esc_html__( 'Short link ready:', 'shorterm' ),
			esc_url( $notice[1] ),
			esc_html( rawurldecode( preg_replace( '#^https?://#i', '', $notice[1] ) ) )
		);
	} else {
		printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $notice[1] ) );
	}
}
add_action( 'admin_notices', 'shorterm_quick_notice' );

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

/**
 * Registers the plugin settings.
 */
function shorterm_register_settings() {
	register_setting(
		'shorterm_settings',
		'shorterm_redirect_code',
		array(
			'type'              => 'integer',
			'default'           => 302,
			'sanitize_callback' => function ( $value ) {
				$value = (int) $value;
				return in_array( $value, array( 301, 302, 307 ), true ) ? $value : 302;
			},
		)
	);
	register_setting(
		'shorterm_settings',
		'shorterm_delete_data',
		array(
			'type'              => 'boolean',
			'default'           => false,
			'sanitize_callback' => function ( $value ) {
				return $value ? 1 : 0;
			},
		)
	);
}
add_action( 'admin_init', 'shorterm_register_settings' );

/* -------------------------------------------------------------------------
 * Admin page
 * ---------------------------------------------------------------------- */

/**
 * Adds the admin menu page.
 */
function shorterm_menu() {
	add_menu_page(
		__( 'Shorterm', 'shorterm' ),
		__( 'Shorterm', 'shorterm' ),
		shorterm_capability(),
		'shorterm-dashboard',
		'shorterm_dashboard',
		'dashicons-admin-links',
		30
	);
}
add_action( 'admin_menu', 'shorterm_menu' );

/**
 * Add a Settings / Pro link on the plugins screen.
 *
 * @param array $links Action links.
 * @return array
 */
function shorterm_plugin_links( $links ) {
	$custom = array(
		'<a href="' . esc_url( admin_url( 'admin.php?page=shorterm-dashboard' ) ) . '">' . esc_html__( 'Dashboard', 'shorterm' ) . '</a>',
	);
	return array_merge( $custom, $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'shorterm_plugin_links' );

/**
 * Should we ask for a review? Only after real use, once, and never nagging.
 *
 * @return bool
 */
function shorterm_should_ask_review() {
	global $wpdb;
	if ( get_user_meta( get_current_user_id(), 'shorterm_review_dismissed', true ) ) {
		return false;
	}
	$installed = (int) get_option( 'shorterm_installed_at', 0 );
	if ( ! $installed || ( time() - $installed ) < 3 * DAY_IN_SECONDS ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$clicks = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(click_count),0) FROM %i', shorterm_links_table() ) );
	return $clicks >= 10;
}

/**
 * Displays the main dashboard page.
 */
function shorterm_dashboard() {
	if ( ! current_user_can( shorterm_capability() ) ) {
		return;
	}
	$pro_url    = 'https://shorterm.eu/?utm_source=plugin&utm_medium=dashboard&utm_campaign=free';
	$review_url = 'https://wordpress.org/support/plugin/shorterm/reviews/#new-post';
	$is_pro     = (bool) apply_filters( 'shorterm_is_pro_active', false );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$welcome = isset( $_GET['welcome'] );
	?>
	<div class="wrap shorterm-wrap">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Shorterm', 'shorterm' ); ?></h1>
		<?php settings_errors(); ?>
		<div class="shorterm-app" id="shorterm-app">

			<header class="shorterm-header">
				<div class="shorterm-brand">
					<span class="shorterm-logo dashicons dashicons-admin-links" aria-hidden="true"></span>
					<div>
						<h2 class="shorterm-title"><?php esc_html_e( 'Shorterm', 'shorterm' ); ?></h2>
						<p class="shorterm-subtitle"><?php esc_html_e( 'Short links on your own domain', 'shorterm' ); ?></p>
					</div>
				</div>
				<?php if ( $is_pro ) : ?>
					<?php do_action( 'shorterm_dashboard_header' ); ?>
				<?php else : ?>
					<a class="shorterm-pro-link" href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'shorterm' ); ?></a>
				<?php endif; ?>
			</header>

			<?php if ( $welcome ) : ?>
				<section class="shorterm-card shorterm-welcome" id="shorterm-welcome">
					<h3><?php esc_html_e( 'Welcome! Your first short link takes 10 seconds.', 'shorterm' ); ?></h3>
					<ol>
						<li><?php esc_html_e( 'Paste any long address in the box below.', 'shorterm' ); ?></li>
						<li><?php esc_html_e( 'Optional: type your own ending, for example "summer-sale".', 'shorterm' ); ?></li>
						<li><?php esc_html_e( 'Press "Create short link" and copy the result.', 'shorterm' ); ?></li>
					</ol>
					<p class="description"><?php esc_html_e( 'Tip: in Posts and Pages you will also find a "Short link" action under every title.', 'shorterm' ); ?></p>
				</section>
			<?php endif; ?>

			<?php if ( shorterm_should_ask_review() ) : ?>
				<section class="shorterm-card shorterm-review" id="shorterm-review">
					<p>
						<?php esc_html_e( 'Your links have been clicked. If Shorterm is useful to you, a short review helps other people find it.', 'shorterm' ); ?>
					</p>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( $review_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'shorterm' ); ?></a>
						<button type="button" class="button shorterm-dismiss-review"><?php esc_html_e( 'No thanks', 'shorterm' ); ?></button>
					</p>
				</section>
			<?php endif; ?>

			<section class="shorterm-stats" aria-label="<?php esc_attr_e( 'Statistics', 'shorterm' ); ?>">
				<div class="shorterm-stat">
					<span class="shorterm-stat-number" id="shorterm-stat-links">0</span>
					<span class="shorterm-stat-label"><?php esc_html_e( 'Short links', 'shorterm' ); ?></span>
				</div>
				<div class="shorterm-stat">
					<span class="shorterm-stat-number" id="shorterm-stat-clicks">0</span>
					<span class="shorterm-stat-label"><?php esc_html_e( 'Total clicks', 'shorterm' ); ?></span>
				</div>
				<div class="shorterm-stat">
					<span class="shorterm-stat-number" id="shorterm-stat-week">0</span>
					<span class="shorterm-stat-label"><?php esc_html_e( 'Clicks, last 7 days', 'shorterm' ); ?></span>
				</div>
				<div class="shorterm-stat">
					<span class="shorterm-stat-number" id="shorterm-stat-today">0</span>
					<span class="shorterm-stat-label"><?php esc_html_e( 'Clicks today', 'shorterm' ); ?></span>
				</div>
			</section>

			<div class="shorterm-grid">
				<section class="shorterm-card shorterm-grid-main">
					<div class="shorterm-chart-head">
						<h3 class="shorterm-card-title"><?php esc_html_e( 'Clicks', 'shorterm' ); ?></h3>
						<div class="shorterm-range">
							<label class="screen-reader-text" for="shorterm-range"><?php esc_html_e( 'Period', 'shorterm' ); ?></label>
							<select id="shorterm-range" class="shorterm-input shorterm-sort">
								<option value="7"><?php esc_html_e( 'Last 7 days', 'shorterm' ); ?></option>
								<option value="14"><?php esc_html_e( 'Last 14 days', 'shorterm' ); ?></option>
								<option value="30" selected><?php esc_html_e( 'Last 30 days', 'shorterm' ); ?></option>
								<option value="90"><?php esc_html_e( 'Last 90 days', 'shorterm' ); ?></option>
								<option value="this_month"><?php esc_html_e( 'This month', 'shorterm' ); ?></option>
								<option value="last_month"><?php esc_html_e( 'Last month', 'shorterm' ); ?></option>
								<option value="all"><?php esc_html_e( 'All time', 'shorterm' ); ?></option>
								<option value="custom"><?php esc_html_e( 'Custom range', 'shorterm' ); ?></option>
							</select>
							<span class="shorterm-range-custom" id="shorterm-range-custom" hidden>
								<label class="screen-reader-text" for="shorterm-from"><?php esc_html_e( 'From', 'shorterm' ); ?></label>
								<input type="date" id="shorterm-from" class="shorterm-input shorterm-date" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
								<span aria-hidden="true">–</span>
								<label class="screen-reader-text" for="shorterm-to"><?php esc_html_e( 'To', 'shorterm' ); ?></label>
								<input type="date" id="shorterm-to" class="shorterm-input shorterm-date" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
							</span>
						</div>
					</div>
					<p class="shorterm-range-summary" id="shorterm-range-summary"></p>
					<div class="shorterm-chart" id="shorterm-chart" role="img" aria-label="<?php esc_attr_e( 'Clicks per day', 'shorterm' ); ?>"></div>
				</section>
				<section class="shorterm-card">
					<h3 class="shorterm-card-title"><?php esc_html_e( 'Top links', 'shorterm' ); ?></h3>
					<ol class="shorterm-top" id="shorterm-top"><li class="shorterm-empty-li"><?php esc_html_e( 'No clicks yet.', 'shorterm' ); ?></li></ol>
				</section>
			</div>

			<section class="shorterm-card">
				<h3 class="shorterm-card-title"><?php esc_html_e( 'Create a short link', 'shorterm' ); ?></h3>
				<form class="shorterm-form" id="shorterm-form" novalidate>
					<div class="shorterm-field">
						<label for="original_url"><?php esc_html_e( 'Long URL', 'shorterm' ); ?></label>
						<input type="text" id="original_url" name="original_url" class="shorterm-input" required placeholder="https://example.com/a-very-long-address" autocomplete="off" inputmode="url">
					</div>
					<details class="shorterm-utm">
						<summary><?php esc_html_e( 'Add campaign tracking (UTM)', 'shorterm' ); ?></summary>
						<div class="shorterm-utm-grid">
							<input type="text" class="shorterm-input shorterm-utm-field" data-utm="utm_source" placeholder="<?php esc_attr_e( 'Source (newsletter)', 'shorterm' ); ?>" aria-label="utm_source">
							<input type="text" class="shorterm-input shorterm-utm-field" data-utm="utm_medium" placeholder="<?php esc_attr_e( 'Medium (email)', 'shorterm' ); ?>" aria-label="utm_medium">
							<input type="text" class="shorterm-input shorterm-utm-field" data-utm="utm_campaign" placeholder="<?php esc_attr_e( 'Campaign (summer-sale)', 'shorterm' ); ?>" aria-label="utm_campaign">
							<input type="text" class="shorterm-input shorterm-utm-field" data-utm="utm_term" placeholder="<?php esc_attr_e( 'Term (optional)', 'shorterm' ); ?>" aria-label="utm_term">
							<input type="text" class="shorterm-input shorterm-utm-field" data-utm="utm_content" placeholder="<?php esc_attr_e( 'Content (optional)', 'shorterm' ); ?>" aria-label="utm_content">
						</div>
					</details>
					<div class="shorterm-field">
						<label for="custom_slug">
							<?php esc_html_e( 'Custom ending', 'shorterm' ); ?>
							<span class="shorterm-hint"><?php esc_html_e( '(optional)', 'shorterm' ); ?></span>
						</label>
						<div class="shorterm-prefix-wrap">
							<span class="shorterm-prefix"><?php echo esc_html( preg_replace( '#^https?://#i', '', home_url( '/' ) ) ); ?></span>
							<input type="text" id="custom_slug" name="custom_slug" class="shorterm-input" placeholder="summer-sale" autocomplete="off">
						</div>
					</div>
					<div class="shorterm-field shorterm-checks">
						<label><input type="checkbox" id="shorterm_nofollow"> <?php esc_html_e( 'Nofollow', 'shorterm' ); ?></label>
						<label><input type="checkbox" id="shorterm_sponsored"> <?php esc_html_e( 'Sponsored (affiliate link)', 'shorterm' ); ?></label>
					</div>
					<?php do_action( 'shorterm_create_form_fields' ); ?>
					<?php if ( ! $is_pro ) : ?>
					<div class="shorterm-locked" aria-label="<?php esc_attr_e( 'Pro features', 'shorterm' ); ?>">
						<a href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-lock" aria-hidden="true"></span> <?php esc_html_e( 'Password', 'shorterm' ); ?> · <?php esc_html_e( 'Expiry date', 'shorterm' ); ?> · <?php esc_html_e( 'Detailed analytics', 'shorterm' ); ?> · <?php esc_html_e( 'Export', 'shorterm' ); ?> <em>Pro</em></a>
					</div>
					<?php endif; ?>
					<div class="shorterm-actions">
						<button type="submit" class="shorterm-btn shorterm-btn-primary" id="shorterm-submit"><?php esc_html_e( 'Create short link', 'shorterm' ); ?></button>
					</div>
					<div id="shorterm-messages" role="status" aria-live="polite"></div>
				</form>
			</section>

			<?php do_action( 'shorterm_dashboard_before_links' ); ?>

			<section class="shorterm-card">
				<div class="shorterm-list-head">
					<h3 class="shorterm-card-title"><?php esc_html_e( 'Your links', 'shorterm' ); ?></h3>
					<label class="screen-reader-text" for="shorterm-search"><?php esc_html_e( 'Search links', 'shorterm' ); ?></label>
					<div class="shorterm-list-tools">
						<label class="screen-reader-text" for="shorterm-sort"><?php esc_html_e( 'Sort links', 'shorterm' ); ?></label>
						<select id="shorterm-sort" class="shorterm-input shorterm-sort">
							<option value="newest"><?php esc_html_e( 'Newest first', 'shorterm' ); ?></option>
							<option value="clicks"><?php esc_html_e( 'Most clicks', 'shorterm' ); ?></option>
						</select>
						<input type="search" id="shorterm-search" class="shorterm-input shorterm-search" placeholder="<?php esc_attr_e( 'Search…', 'shorterm' ); ?>">
						<?php do_action( 'shorterm_list_tools' ); ?>
						<a class="shorterm-btn shorterm-btn-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shorterm_export' ), 'shorterm_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'shorterm' ); ?></a>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="shorterm-import-form" id="shorterm-import-form">
							<input type="hidden" name="action" value="shorterm_import">
							<?php wp_nonce_field( 'shorterm_import' ); ?>
							<label class="shorterm-btn shorterm-btn-link" for="shorterm_csv"><?php esc_html_e( 'Import CSV', 'shorterm' ); ?></label>
							<input type="file" id="shorterm_csv" name="shorterm_csv" accept=".csv,text/csv" class="screen-reader-text">
						</form>
					</div>
				</div>
				<div class="shorterm-table-wrap">
					<table class="shorterm-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Short link', 'shorterm' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Goes to', 'shorterm' ); ?></th>
								<th scope="col" class="shorterm-col-num"><?php esc_html_e( 'Clicks', 'shorterm' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Created', 'shorterm' ); ?></th>
								<th scope="col" class="shorterm-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'shorterm' ); ?></span></th>
							</tr>
						</thead>
						<tbody id="shorterm-links-body">
							<tr><td colspan="5" class="shorterm-empty"><?php esc_html_e( 'Loading…', 'shorterm' ); ?></td></tr>
						</tbody>
					</table>
				</div>
				<div class="shorterm-pager" id="shorterm-pager"></div>
			</section>

			<section class="shorterm-card shorterm-settings">
				<h3 class="shorterm-card-title"><?php esc_html_e( 'Settings', 'shorterm' ); ?></h3>
				<form method="post" action="options.php">
					<?php settings_fields( 'shorterm_settings' ); ?>
					<div class="shorterm-field">
						<label for="shorterm_redirect_code"><?php esc_html_e( 'Redirect type', 'shorterm' ); ?></label>
						<select id="shorterm_redirect_code" name="shorterm_redirect_code" class="shorterm-input">
							<?php $code = (int) get_option( 'shorterm_redirect_code', 302 ); ?>
							<option value="302" <?php selected( $code, 302 ); ?>><?php esc_html_e( '302 – Temporary (recommended, every click is counted)', 'shorterm' ); ?></option>
							<option value="307" <?php selected( $code, 307 ); ?>><?php esc_html_e( '307 – Temporary (keeps the request method)', 'shorterm' ); ?></option>
							<option value="301" <?php selected( $code, 301 ); ?>><?php esc_html_e( '301 – Permanent (browsers may cache it and skip counting)', 'shorterm' ); ?></option>
						</select>
					</div>
					<div class="shorterm-field shorterm-check">
						<label for="shorterm_delete_data">
							<input type="checkbox" id="shorterm_delete_data" name="shorterm_delete_data" value="1" <?php checked( (int) get_option( 'shorterm_delete_data', 0 ), 1 ); ?>>
							<?php esc_html_e( 'Delete all links and statistics when the plugin is deleted', 'shorterm' ); ?>
						</label>
					</div>
					<div class="shorterm-actions">
						<button type="submit" class="shorterm-btn"><?php esc_html_e( 'Save settings', 'shorterm' ); ?></button>
					</div>
				</form>
			</section>

			<?php if ( ! $is_pro ) : ?>
				<p class="shorterm-footer">
					<?php
					printf(
						/* translators: %s: link to the Pro version. */
						esc_html__( 'Need passwords, expiring links and detailed analytics? %s', 'shorterm' ),
						'<a href="' . esc_url( $pro_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Shorterm Pro', 'shorterm' ) . '</a>'
					);
					?>
				</p>
			<?php endif; ?>
		</div>

		<div class="shorterm-dialog-backdrop" id="shorterm-qr-dialog" hidden>
			<div class="shorterm-dialog shorterm-dialog-qr" role="dialog" aria-modal="true" aria-labelledby="shorterm-qr-title">
				<h3 id="shorterm-qr-title"><?php esc_html_e( 'QR code', 'shorterm' ); ?></h3>
				<canvas id="shorterm-qr-canvas" width="280" height="280"></canvas>
				<p class="shorterm-qr-link" id="shorterm-qr-link"></p>
				<div class="shorterm-actions shorterm-actions-center">
					<button type="button" class="shorterm-btn shorterm-btn-primary" id="shorterm-qr-download"><?php esc_html_e( 'Download PNG', 'shorterm' ); ?></button>
					<button type="button" class="shorterm-btn" id="shorterm-qr-close"><?php esc_html_e( 'Close', 'shorterm' ); ?></button>
				</div>
			</div>
		</div>

		<div class="shorterm-dialog-backdrop" id="shorterm-edit-dialog" hidden>
			<div class="shorterm-dialog" role="dialog" aria-modal="true" aria-labelledby="shorterm-edit-title">
				<h3 id="shorterm-edit-title"><?php esc_html_e( 'Edit link', 'shorterm' ); ?></h3>
				<form id="shorterm-edit-form" novalidate>
					<input type="hidden" id="shorterm-edit-id">
					<div class="shorterm-field">
						<label for="shorterm-edit-url"><?php esc_html_e( 'Long URL', 'shorterm' ); ?></label>
						<input type="text" id="shorterm-edit-url" class="shorterm-input" inputmode="url">
					</div>
					<div class="shorterm-field">
						<label for="shorterm-edit-slug"><?php esc_html_e( 'Custom ending', 'shorterm' ); ?></label>
						<input type="text" id="shorterm-edit-slug" class="shorterm-input">
					</div>
					<div class="shorterm-field shorterm-checks">
						<label><input type="checkbox" id="shorterm-edit-nofollow"> <?php esc_html_e( 'Nofollow', 'shorterm' ); ?></label>
						<label><input type="checkbox" id="shorterm-edit-sponsored"> <?php esc_html_e( 'Sponsored (affiliate link)', 'shorterm' ); ?></label>
					</div>
					<?php do_action( 'shorterm_edit_form_fields' ); ?>
					<div id="shorterm-edit-message" role="alert"></div>
					<div class="shorterm-actions">
						<button type="submit" class="shorterm-btn shorterm-btn-primary"><?php esc_html_e( 'Save', 'shorterm' ); ?></button>
						<button type="button" class="shorterm-btn" id="shorterm-edit-cancel"><?php esc_html_e( 'Cancel', 'shorterm' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php do_action( 'shorterm_dashboard_end' ); ?>
	</div>
	<?php
}

/**
 * Registers the styles and scripts so add-ons can load them on their own pages.
 */
function shorterm_register_assets() {
	// The file time is part of the asset version so browsers and cache plugins never serve outdated files.
	$css_ver = SHORTERM_VERSION . '.' . (int) filemtime( plugin_dir_path( __FILE__ ) . 'assets/css/admin-styles.css' );
	$js_ver  = SHORTERM_VERSION . '.' . (int) filemtime( plugin_dir_path( __FILE__ ) . 'assets/js/admin-scripts.js' );
	wp_register_style( 'shorterm-admin-styles', plugin_dir_url( __FILE__ ) . 'assets/css/admin-styles.css', array( 'dashicons' ), $css_ver );
	wp_register_script( 'shorterm-qrcode', plugin_dir_url( __FILE__ ) . 'assets/js/qrcode.js', array(), SHORTERM_VERSION, true );
	wp_register_script( 'shorterm-admin-scripts', plugin_dir_url( __FILE__ ) . 'assets/js/admin-scripts.js', array( 'jquery', 'shorterm-qrcode' ), $js_ver, true );
}
add_action( 'admin_enqueue_scripts', 'shorterm_register_assets', 5 );

/**
 * Enqueues assets.
 *
 * @param string $hook_suffix Current admin page.
 */
function shorterm_enqueue_admin_assets( $hook_suffix ) {
	if ( 'toplevel_page_shorterm-dashboard' !== $hook_suffix ) {
		return;
	}
	wp_enqueue_style( 'shorterm-admin-styles' );
	wp_enqueue_script( 'shorterm-qrcode' );
	wp_enqueue_script( 'shorterm-admin-scripts' );
	wp_localize_script(
		'shorterm-admin-scripts',
		'shorterm_ajax_object',
		array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'shorterm_admin' ),
			'i18n'     => array(
				'copy'          => __( 'Copy', 'shorterm' ),
				'copied'        => __( 'Copied!', 'shorterm' ),
				'edit'          => __( 'Edit', 'shorterm' ),
				'delete'        => __( 'Delete', 'shorterm' ),
				'confirmDelete' => __( 'Delete this short link and its statistics? This cannot be undone.', 'shorterm' ),
				'noLinks'       => __( 'No short links yet. Create your first one above!', 'shorterm' ),
				'noResults'     => __( 'No links match your search.', 'shorterm' ),
				'created'       => __( 'Short link created:', 'shorterm' ),
				'ajaxError'     => __( 'Something went wrong. Please reload the page and try again.', 'shorterm' ),
				'prev'          => __( 'Previous', 'shorterm' ),
				'next'          => __( 'Next', 'shorterm' ),
				'page'          => __( 'Page', 'shorterm' ),
				'of'            => __( 'of', 'shorterm' ),
				'saving'        => __( 'Saving…', 'shorterm' ),
				'creating'      => __( 'Creating…', 'shorterm' ),
				'create'        => __( 'Create short link', 'shorterm' ),
				'noClicks'      => __( 'No clicks yet.', 'shorterm' ),
				'inPeriod'      => __( 'clicks in this period', 'shorterm' ),
				'perWeek'       => __( 'Each bar = one week', 'shorterm' ),
				'perMonth'      => __( 'Each bar = one month', 'shorterm' ),
				'qr'            => __( 'QR', 'shorterm' ),
				'nofollow'      => __( 'nofollow', 'shorterm' ),
				'sponsored'     => __( 'sponsored', 'shorterm' ),
				'clicksWord'    => __( 'clicks', 'shorterm' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'shorterm_enqueue_admin_assets' );
