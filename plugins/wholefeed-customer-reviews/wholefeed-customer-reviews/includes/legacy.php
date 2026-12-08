<?php
/**
 * Sites that used this plugin before 4.0.0, under its earlier names
 * (Candid Reviews, WP Reviews).
 *
 * Their reviews, settings and Google connection are moved to the new names
 * once, and the names that live outside the plugin keep working there:
 * shortcodes and blocks in pages, developer filters, wp-config.php constants
 * and the Google sign-in address registered in Google Cloud. None of this is
 * registered on a site that never had the earlier version.
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// wp-config.php constants set for earlier versions.
foreach ( array( 'ENCRYPTION_KEY', 'ENCRYPTION_KEY_PREVIOUS', 'GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET' ) as $wholefeed_constant ) {
	if ( ! defined( 'WHOLEFEED_' . $wholefeed_constant ) && defined( 'IF_REVIEWS_' . $wholefeed_constant ) ) {
		define( 'WHOLEFEED_' . $wholefeed_constant, constant( 'IF_REVIEWS_' . $wholefeed_constant ) );
	}
}
unset( $wholefeed_constant );

/**
 * Whether this site's data came from an earlier version.
 *
 * @return bool
 */
function wholefeed_is_legacy_site() {
	return 'yes' === get_option( 'wholefeed_legacy' );
}

/**
 * Whether data from an earlier version is still waiting to be moved. While
 * it is, nothing may store default settings or run version upgrades: those
 * could land on top of the real ones.
 *
 * @param bool|null $set Set the state; null to read it.
 * @return bool
 */
function wholefeed_legacy_pending( $set = null ) {
	static $pending = false;

	if ( null !== $set ) {
		$pending = (bool) $set;
	}

	return $pending;
}

/**
 * Whether the database holds data under the earlier names.
 *
 * @return bool
 */
function wholefeed_legacy_data_exists() {
	global $wpdb;

	foreach ( array( 'if_reviews_options', 'if_reviews_google', 'if_reviews_version' ) as $option ) {
		if ( false !== get_option( $option ) ) {
			return true;
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- runs until the answer is stored, once per site.
	return (bool) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'if_review' LIMIT 1" );
}

/**
 * Move everything stored by an earlier version to the new names, once.
 * Every step can be repeated, so a move that is interrupted carries on at
 * the next request.
 */
function wholefeed_legacy_migrate() {
	global $wpdb;

	if ( false !== get_option( 'wholefeed_legacy' ) ) {
		return;
	}

	// The earlier version is still active beside this one and using its
	// data: wait until it is deactivated.
	if ( defined( 'IF_REVIEWS_VERSION' ) ) {
		wholefeed_legacy_pending( true );
		return;
	}

	if ( ! wholefeed_legacy_data_exists() ) {
		update_option( 'wholefeed_legacy', 'no', true );
		return;
	}

	wholefeed_legacy_pending( true );

	if ( ! wholefeed_legacy_lock() ) {
		return; // Another request is moving the data right now.
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off rename of the plugin's own rows; the cache is flushed below.
	$ok = false !== $wpdb->query( "UPDATE {$wpdb->posts} SET post_type = 'wholefeed_review' WHERE post_type = 'if_review'" )
		&& false !== $wpdb->query( "UPDATE {$wpdb->term_taxonomy} SET taxonomy = 'wholefeed_review_category' WHERE taxonomy = 'if_review_category'" );

	$keys = array( 'reviewer_name', 'review_date', 'rating', 'review_text', 'source', 'source_label', 'review_url', 'display_on_website', 'hidden_reason', 'pinned', 'google_review_id', 'google_updated', 'google_missing' );

	foreach ( $keys as $key ) {
		$ok = $ok && false !== $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id SET m.meta_key = %s WHERE m.meta_key = %s AND p.post_type = 'wholefeed_review'",
				'_wholefeed_' . $key,
				'_if_' . $key
			)
		);
	}
	// phpcs:enable

	if ( $ok ) {
		wp_cache_flush();

		$options = array(
			'if_reviews_options'               => array( 'wholefeed_options', true ),
			'if_reviews_google'                => array( 'wholefeed_google', false ),
			'if_reviews_rating_filter_removed' => array( 'wholefeed_rating_filter_removed', false ),
			// Kept at the earlier version, so the upgrade steps since then run.
			'if_reviews_version'               => array( 'wholefeed_version', true ),
		);

		foreach ( $options as $old => $new ) {
			$value = get_option( $old, null );

			if ( null !== $value ) {
				update_option( $new[0], $value, $new[1] );
				$ok = $ok && get_option( $new[0] ) == $value; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- numbers come back as strings.

				if ( $ok ) {
					delete_option( $old );
				}
			}
		}
	}

	if ( $ok ) {
		wp_clear_scheduled_hook( 'if_reviews_google_sync_event' );

		$google = get_option( 'wholefeed_google' );
		if ( is_array( $google ) && ! empty( $google['auto_sync'] ) ) {
			wholefeed_google_schedule( true );
		}

		delete_transient( 'if_reviews_review_cache' );
		delete_transient( 'if_reviews_stats_cache' );
		delete_option( 'if_reviews_google_sync_lock' );

		update_option( 'wholefeed_legacy', 'yes', true );
		wholefeed_legacy_pending( false );
	}

	wholefeed_legacy_unlock();
}
add_action( 'plugins_loaded', 'wholefeed_legacy_migrate', 0 );

/**
 * Take the move's lock: a row only one request can insert, taken over after
 * ten minutes if the request that held it died.
 *
 * @return bool
 */
function wholefeed_legacy_lock() {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- an atomic insert is the lock; a cached read could not be.
	for ( $attempt = 0; $attempt < 2; $attempt++ ) {
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( 'wholefeed_legacy_lock', %s, 'no' )", (string) time() ) ) ) {
			return true;
		}

		$since = (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'wholefeed_legacy_lock'" );

		if ( (int) $since > time() - 10 * MINUTE_IN_SECONDS ) {
			return false;
		}

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = 'wholefeed_legacy_lock' AND option_value = %s", $since ) );
	}
	// phpcs:enable

	return false;
}

/**
 * Release the move's lock.
 */
function wholefeed_legacy_unlock() {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name = 'wholefeed_legacy_lock'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the lock row is never cached.
}

/**
 * Earlier shortcode names, for pages written with them.
 *
 * @return array<string, string> Earlier name => current name.
 */
function wholefeed_legacy_shortcodes() {
	return array(
		'if_reviews'         => 'wholefeed_reviews',
		'if_review'          => 'wholefeed_review',
		'if_reviews_buttons' => 'wholefeed_buttons',
		'if_reviews_rating'  => 'wholefeed_rating',
	);
}

/**
 * On a site that had an earlier version: keep its shortcodes and blocks
 * working.
 */
function wholefeed_legacy_names() {
	global $shortcode_tags;

	if ( ! wholefeed_is_legacy_site() ) {
		return;
	}

	foreach ( wholefeed_legacy_shortcodes() as $old => $new ) {
		if ( isset( $shortcode_tags[ $new ] ) && ! shortcode_exists( $old ) ) {
			add_shortcode( $old, $shortcode_tags[ $new ] );
		}
	}

	$registry = WP_Block_Type_Registry::get_instance();

	foreach ( array( 'reviews', 'featured', 'rating' ) as $name ) {
		$block = $registry->get_registered( 'wholefeed/' . $name );

		if ( ! $block || $registry->is_registered( 'if-reviews/' . $name ) ) {
			continue;
		}

		register_block_type(
			'if-reviews/' . $name,
			array(
				'api_version'           => $block->api_version,
				'title'                 => $block->title,
				'category'              => $block->category,
				'icon'                  => $block->icon,
				'description'           => $block->description,
				'attributes'            => $block->attributes,
				// Existing blocks keep working; new ones use the current name.
				'supports'              => array_merge( (array) $block->supports, array( 'inserter' => false ) ),
				'editor_script_handles' => $block->editor_script_handles,
				'editor_style_handles'  => $block->editor_style_handles,
				'render_callback'       => $block->render_callback,
			)
		);

		foreach ( $block->editor_script_handles as $handle ) {
			wp_add_inline_script( $handle, 'window.wholefeedLegacy = true;', 'before' );
		}
	}
}
// After the blocks are registered (init, 20).
add_action( 'init', 'wholefeed_legacy_names', 21 );

/**
 * On a site that had an earlier version: keep running its developer filters.
 * Early, before anything (such as the update checker) asks them.
 */
function wholefeed_legacy_filters() {

	if ( ! wholefeed_is_legacy_site() ) {
		return;
	}

	$filters = array( 'sources', 'source_has_badge', 'reviews', 'date_format', 'show_more_label', 'batch_size', 'crypto_available', 'cta_buttons', 'cta_help', 'google_fetched_reviews', 'update_checker_enabled' );

	foreach ( $filters as $name ) {
		if ( has_filter( 'if_reviews_' . $name ) ) {
			add_filter(
				'wholefeed_' . $name,
				function ( ...$args ) use ( $name ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the same filter under its name before 4.0.0, for sites that use it.
					return apply_filters_ref_array( 'if_reviews_' . $name, $args );
				},
				10,
				9
			);
		}
	}
}
add_action( 'init', 'wholefeed_legacy_filters', 1 );

/**
 * Both versions active: say why the reviews have not moved yet. Only where
 * it can be acted on: the Plugins screen and the Reviews list.
 */
function wholefeed_legacy_notice() {

	$screen = get_current_screen();

	if ( ! defined( 'IF_REVIEWS_VERSION' ) || ! $screen || ! in_array( $screen->id, array( 'plugins', 'edit-wholefeed_review' ), true ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Wholefeed Customer Reviews replaces the earlier version of this plugin (Candid Reviews or WP Reviews), which is still active. Deactivate the earlier one and your reviews, settings and Google connection move across automatically.', 'wholefeed-customer-reviews' ) . '</p></div>';
}
add_action( 'admin_notices', 'wholefeed_legacy_notice' );

/**
 * The address Google sends people back to after signing in. A site connected
 * under the earlier name has that address registered in its Google Cloud
 * project, so it stays the same there.
 *
 * @return string admin-post action.
 */
function wholefeed_google_callback_action() {
	return wholefeed_is_legacy_site() ? 'if_reviews_google_callback' : 'wholefeed_google_callback';
}

/**
 * Listen on the earlier sign-in address.
 */
function wholefeed_legacy_callback() {
	if ( wholefeed_is_legacy_site() ) {
		add_action( 'admin_post_if_reviews_google_callback', 'wholefeed_google_handle_callback' );
		add_action( 'admin_post_nopriv_if_reviews_google_callback', 'auth_redirect' );
	}
}
add_action( 'admin_init', 'wholefeed_legacy_callback' );

/**
 * Pages saved in a cache before the update still ask the earlier address for
 * more reviews.
 */
function wholefeed_legacy_rest_route() {
	$routes = wholefeed_is_legacy_site() ? rest_get_server()->get_routes( 'wholefeed/v1' ) : array();

	if ( isset( $routes['/wholefeed/v1/cards'][0] ) ) {
		register_rest_route(
			'if-reviews/v1',
			'/cards',
			array(
				'methods'             => 'GET',
				'callback'            => $routes['/wholefeed/v1/cards'][0]['callback'],
				'permission_callback' => '__return_true',
				'args'                => $routes['/wholefeed/v1/cards'][0]['args'],
			)
		);
	}
}
add_action( 'rest_api_init', 'wholefeed_legacy_rest_route', 20 );
