<?php
/**
 * Plugin Name:       Unmodel AI Photoshoot
 * Plugin URI:        https://unmodel.ai/woocommerce
 * Description:       AI model photoshoots for your WooCommerce products. Connect your store to Unmodel, pick products, and send the finished photos straight back to them — nothing on your store is ever removed.
 * Version:           1.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Unmodel
 * Author URI:        https://unmodel.ai
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       unmodel-ai-photoshoot
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 *
 * This plugin adds WooCommerce → Unmodel AI Photoshoot, whose Connect button opens Unmodel with this
 * store's address filled in. Unmodel then asks WooCommerce's own approval page (wc-auth) for a
 * Read/Write REST API key. After each send, and on connecting, Unmodel posts a short summary (recent
 * sends and the account's credit balance) to this plugin's REST route with that key, and the page
 * shows it. The plugin keeps that summary as its one option (not autoloaded), never calls Unmodel
 * itself, and runs nothing on the storefront.
 *
 * @package Unmodel_AI_Photoshoot
 */

defined( 'ABSPATH' ) || exit;

define( 'UNMODEL_AI_PHOTOSHOOT_VERSION', '1.2.0' );
define( 'UNMODEL_AI_PHOTOSHOOT_APP', 'https://unmodel.ai' );

/** Unmodel's keys, as WooCommerce's approval page names them ("Unmodel - API (date)"). */
define( 'UNMODEL_AI_PHOTOSHOOT_KEY_PREFIX', 'Unmodel - API' );

/** Where Unmodel posts its summary, signed in with its WooCommerce REST API key. */
define( 'UNMODEL_AI_PHOTOSHOOT_REST_NAMESPACE', 'unmodel-ai-photoshoot/v1' );

/** The plugin's one option: the last summary Unmodel posted. */
define( 'UNMODEL_AI_PHOTOSHOOT_STATUS_OPTION', 'unmodel_ai_photoshoot_status' );

/** A summary keeps at most this many sends, and this many products per send. */
define( 'UNMODEL_AI_PHOTOSHOOT_MAX_SENDS', 10 );
define( 'UNMODEL_AI_PHOTOSHOOT_MAX_PRODUCTS', 20 );

// The plugin never touches orders, so it works with WooCommerce's order tables and cart blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/** This store's address, as Unmodel should reach its REST API. */
function unmodel_ai_photoshoot_store_url() {
	return untrailingslashit( home_url() );
}

/** Where the Connect button goes: Unmodel's stores page with this address filled in. */
function unmodel_ai_photoshoot_connect_url() {
	return add_query_arg(
		array( 'woo_connect' => rawurlencode( unmodel_ai_photoshoot_store_url() ) ),
		UNMODEL_AI_PHOTOSHOOT_APP . '/settings/stores'
	);
}

/** The most recent key Unmodel holds for this store, or null (read-only; never the key itself). */
function unmodel_ai_photoshoot_connected_key() {
	global $wpdb;
	$table = $wpdb->prefix . 'woocommerce_api_keys';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's own key table has no API for this.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT key_id, truncated_key, permissions, last_access FROM {$table} WHERE description LIKE %s ORDER BY key_id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->esc_like( UNMODEL_AI_PHOTOSHOOT_KEY_PREFIX ) . '%'
		)
	);
	return $row ? $row : null;
}

/** How many keys Unmodel has on this store (each reconnect makes a new one). */
function unmodel_ai_photoshoot_key_count() {
	global $wpdb;
	$table = $wpdb->prefix . 'woocommerce_api_keys';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's own key table.
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE description LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->esc_like( UNMODEL_AI_PHOTOSHOOT_KEY_PREFIX ) . '%'
		)
	);
}

/** Older keys are kept if used in this many days (another Unmodel account may use one). */
define( 'UNMODEL_AI_PHOTOSHOOT_KEEP_USED_DAYS', 7 );

/**
 * "Remove older Unmodel keys": deletes Unmodel's keys other than the newest one (the one Unmodel
 * uses after a reconnect), except keys used in the last week. Store managers only, with a nonce.
 */
add_action(
	'admin_post_unmodel_ai_photoshoot_tidy_keys',
	static function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'unmodel-ai-photoshoot' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'unmodel_ai_photoshoot_tidy_keys' );
		global $wpdb;
		$table   = $wpdb->prefix . 'woocommerce_api_keys';
		$newest  = unmodel_ai_photoshoot_connected_key();
		$removed = 0;
		if ( $newest ) {
			// WooCommerce records last_access in the site's time zone.
			$cutoff = wp_date( 'Y-m-d H:i:s', time() - UNMODEL_AI_PHOTOSHOOT_KEEP_USED_DAYS * DAY_IN_SECONDS );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's own key table.
			$removed = (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE description LIKE %s AND key_id < %d AND ( last_access IS NULL OR last_access < %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$wpdb->esc_like( UNMODEL_AI_PHOTOSHOOT_KEY_PREFIX ) . '%',
					(int) $newest->key_id,
					$cutoff
				)
			);
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => 'unmodel-ai-photoshoot',
					'unmodel_tidied' => max( 0, $removed ),
					'_wpnonce'       => wp_create_nonce( 'unmodel_ai_photoshoot_tidied' ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
);

// WooCommerce accepts its REST API keys only on its own routes (wc/…). This adds the plugin's
// namespace, so the summary route takes the key Unmodel already holds. Other routes are unchanged,
// and only the address's path counts (never its query string).
add_filter(
	'woocommerce_rest_is_request_to_rest_api',
	static function ( $is_request_to_rest_api ) {
		if ( $is_request_to_rest_api || empty( $_SERVER['REQUEST_URI'] ) ) {
			return $is_request_to_rest_api;
		}
		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		return false !== strpos( $path, '/' . trailingslashit( rest_get_url_prefix() ) . UNMODEL_AI_PHOTOSHOOT_REST_NAMESPACE . '/' );
	}
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			UNMODEL_AI_PHOTOSHOOT_REST_NAMESPACE,
			'/status',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => 'unmodel_ai_photoshoot_rest_save_status',
					'permission_callback' => 'unmodel_ai_photoshoot_rest_permission',
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => 'unmodel_ai_photoshoot_rest_clear_status',
					'permission_callback' => 'unmodel_ai_photoshoot_rest_permission',
				),
			)
		);
	}
);

/**
 * Who may post or clear the summary: someone who manages this store. For Unmodel, that's the user
 * its WooCommerce key belongs to.
 *
 * @return bool
 */
function unmodel_ai_photoshoot_rest_permission() {
	return current_user_can( 'manage_woocommerce' );
}

/**
 * POST …/status: keep Unmodel's summary, reduced to what the page shows. A summary older than the
 * one kept (two that arrived out of order) is not kept.
 *
 * @param WP_REST_Request $request The request. Its JSON body is the summary.
 * @return WP_REST_Response|WP_Error
 */
function unmodel_ai_photoshoot_rest_save_status( $request ) {
	$status = unmodel_ai_photoshoot_clean_status( $request->get_json_params() );
	if ( null === $status ) {
		return new WP_Error( 'unmodel_ai_photoshoot_bad_summary', __( 'This isn’t a summary the plugin can show.', 'unmodel-ai-photoshoot' ), array( 'status' => 400 ) );
	}
	$kept  = unmodel_ai_photoshoot_saved_status();
	$saved = null === $kept || $kept['updated'] <= $status['updated'];
	if ( $saved ) {
		update_option( UNMODEL_AI_PHOTOSHOOT_STATUS_OPTION, $status, false );
	}
	return rest_ensure_response(
		array(
			'saved'  => $saved,
			'plugin' => UNMODEL_AI_PHOTOSHOOT_VERSION,
		)
	);
}

/**
 * DELETE …/status: forget the summary. Unmodel calls this when the store is disconnected.
 *
 * @return WP_REST_Response
 */
function unmodel_ai_photoshoot_rest_clear_status() {
	delete_option( UNMODEL_AI_PHOTOSHOOT_STATUS_OPTION );
	return rest_ensure_response( array( 'cleared' => true ) );
}

/**
 * Unmodel's summary as the page uses it: when it was sent, the credit balance, and per send its
 * times, counts, outcome and a short note. Anything else is dropped.
 *
 * @param mixed $raw The decoded JSON body.
 * @return array|null Null when it isn't a summary.
 */
function unmodel_ai_photoshoot_clean_status( $raw ) {
	if ( ! is_array( $raw ) || empty( $raw['version'] ) || ! isset( $raw['sentAt'] ) ) {
		return null;
	}
	$updated = unmodel_ai_photoshoot_clean_time( $raw['sentAt'] );
	if ( 0 === $updated ) {
		return null;
	}
	$sends     = array();
	$raw_sends = isset( $raw['sends'] ) && is_array( $raw['sends'] ) ? $raw['sends'] : array();
	foreach ( array_slice( $raw_sends, 0, UNMODEL_AI_PHOTOSHOOT_MAX_SENDS ) as $raw_send ) {
		$send = unmodel_ai_photoshoot_clean_send( $raw_send );
		if ( null !== $send ) {
			$sends[] = $send;
		}
	}
	return array(
		'updated' => $updated,
		'credits' => isset( $raw['credits'] ) && is_numeric( $raw['credits'] ) ? unmodel_ai_photoshoot_clean_count( $raw['credits'] ) : null,
		'sends'   => $sends,
	);
}

/**
 * One finished send from the summary.
 *
 * @param mixed $raw The send.
 * @return array|null Null when it isn't a finished send.
 */
function unmodel_ai_photoshoot_clean_send( $raw ) {
	if ( ! is_array( $raw ) || ! isset( $raw['status'], $raw['finishedAt'] ) || ! is_string( $raw['status'] ) ) {
		return null;
	}
	$status   = sanitize_key( $raw['status'] );
	$finished = unmodel_ai_photoshoot_clean_time( $raw['finishedAt'] );
	if ( 0 === $finished || ! in_array( $status, array( 'done', 'failed', 'cancelled' ), true ) ) {
		return null;
	}
	$items     = array();
	$raw_items = isset( $raw['items'] ) && is_array( $raw['items'] ) ? $raw['items'] : array();
	foreach ( array_slice( $raw_items, 0, UNMODEL_AI_PHOTOSHOOT_MAX_PRODUCTS ) as $raw_item ) {
		$product_id = is_array( $raw_item ) && isset( $raw_item['productId'] ) ? unmodel_ai_photoshoot_clean_count( $raw_item['productId'] ) : 0;
		if ( $product_id > 0 ) {
			$items[] = array(
				'product_id' => $product_id,
				'added'      => isset( $raw_item['added'] ) ? unmodel_ai_photoshoot_clean_count( $raw_item['added'] ) : 0,
				'failed'     => ! empty( $raw_item['failed'] ),
			);
		}
	}
	$note = isset( $raw['note'] ) && is_string( $raw['note'] ) ? sanitize_text_field( $raw['note'] ) : '';
	return array(
		'finished' => $finished,
		'status'   => $status,
		'products' => isset( $raw['products'] ) ? max( count( $items ), unmodel_ai_photoshoot_clean_count( $raw['products'] ) ) : count( $items ),
		'added'    => isset( $raw['added'] ) ? unmodel_ai_photoshoot_clean_count( $raw['added'] ) : 0,
		'skipped'  => isset( $raw['skipped'] ) ? unmodel_ai_photoshoot_clean_count( $raw['skipped'] ) : 0,
		'failed'   => isset( $raw['failed'] ) ? unmodel_ai_photoshoot_clean_count( $raw['failed'] ) : 0,
		'note'     => mb_substr( $note, 0, 240 ),
		'items'    => $items,
	);
}

/**
 * A time from the summary (Unix seconds), or 0 when it isn't a plausible one: before 2024, or
 * more than a week ahead of this server's clock.
 *
 * @param mixed $value The time.
 * @return int
 */
function unmodel_ai_photoshoot_clean_time( $value ) {
	$time = is_numeric( $value ) ? (int) $value : 0;
	return ( $time >= 1704067200 && $time <= time() + WEEK_IN_SECONDS ) ? $time : 0;
}

/**
 * A count from the summary: a whole number from 0 to a billion.
 *
 * @param mixed $value The count.
 * @return int
 */
function unmodel_ai_photoshoot_clean_count( $value ) {
	return is_numeric( $value ) ? (int) min( 1000000000, max( 0, (int) $value ) ) : 0;
}

/**
 * The last summary Unmodel posted, or null before the first one (or after Unmodel cleared it).
 *
 * @return array|null
 */
function unmodel_ai_photoshoot_saved_status() {
	$status = get_option( UNMODEL_AI_PHOTOSHOOT_STATUS_OPTION );
	if ( ! is_array( $status ) || empty( $status['updated'] ) || ! isset( $status['sends'] ) || ! is_array( $status['sends'] ) ) {
		return null;
	}
	return $status;
}

/**
 * A time from the summary in the site's own date and time format.
 *
 * @param int $time Unix seconds.
 * @return string
 */
function unmodel_ai_photoshoot_format_time( $time ) {
	return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
}

/**
 * How a send ended, in a few words.
 *
 * @param array $send One send from the summary.
 * @return string Plain text, not escaped.
 */
function unmodel_ai_photoshoot_send_result( $send ) {
	if ( 'cancelled' === $send['status'] ) {
		return __( 'You stopped this send in Unmodel.', 'unmodel-ai-photoshoot' );
	}
	if ( 'failed' === $send['status'] ) {
		if ( '' === $send['note'] ) {
			return __( 'Stopped before it finished.', 'unmodel-ai-photoshoot' );
		}
		/* translators: %s: why the send stopped, as Unmodel said it */
		return sprintf( __( 'Stopped: %s', 'unmodel-ai-photoshoot' ), $send['note'] );
	}
	if ( $send['failed'] > 0 ) {
		return sprintf(
			/* translators: %d: number of products */
			_n( 'Done. %d product didn’t take the photos.', 'Done. %d products didn’t take the photos.', $send['failed'], 'unmodel-ai-photoshoot' ),
			$send['failed']
		);
	}
	return __( 'Done.', 'unmodel-ai-photoshoot' );
}

add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'woocommerce',
			__( 'Unmodel AI Photoshoot', 'unmodel-ai-photoshoot' ),
			__( 'Unmodel AI Photoshoot', 'unmodel-ai-photoshoot' ),
			'manage_woocommerce',
			'unmodel-ai-photoshoot',
			'unmodel_ai_photoshoot_render_page'
		);
	},
	60
);

// "Connect" beside Deactivate on the Plugins screen.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$page = admin_url( 'admin.php?page=unmodel-ai-photoshoot' );
		array_unshift( $links, '<a href="' . esc_url( $page ) . '">' . esc_html__( 'Connect', 'unmodel-ai-photoshoot' ) . '</a>' );
		return $links;
	}
);

/**
 * WooCommerce → Unmodel AI Photoshoot: connect, see the key Unmodel holds, remove older keys, and see
 * the credit balance and recent sends from Unmodel's last summary. Reads only this site's database.
 */
function unmodel_ai_photoshoot_render_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'unmodel-ai-photoshoot' ) );
	}
	$store_url = unmodel_ai_photoshoot_store_url();
	$is_https  = 0 === strpos( $store_url, 'https://' );
	$key       = unmodel_ai_photoshoot_connected_key();
	$key_count = $key ? unmodel_ai_photoshoot_key_count() : 0;
	$status    = $key ? unmodel_ai_photoshoot_saved_status() : null;
	$create    = UNMODEL_AI_PHOTOSHOOT_APP . '/studio?mode=create';
	$tidied    = null;
	if ( isset( $_GET['unmodel_tidied'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'unmodel_ai_photoshoot_tidied' ) ) {
		$tidied = absint( wp_unslash( $_GET['unmodel_tidied'] ) );
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Unmodel AI Photoshoot', 'unmodel-ai-photoshoot' ); ?></h1>

		<?php if ( null !== $tidied ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of API keys removed */
						_n( 'Removed %d older Unmodel key.', 'Removed %d older Unmodel keys.', $tidied, 'unmodel-ai-photoshoot' ),
						$tidied
					)
				);
				?>
			</p></div>
		<?php endif; ?>
		<p style="max-width:42rem;font-size:14px">
			<?php esc_html_e( 'Turn your product photos — flat lays, mannequin or phone shots — into on-model photoshoots. Pick products from this store in Unmodel, and the finished photos come back to the same products. Nothing on your store is removed, and photos you sent before are never added twice.', 'unmodel-ai-photoshoot' ); ?>
		</p>

		<?php if ( ! $is_https ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'Your site address doesn’t start with https://. WooCommerce only approves apps over https — switch your site to https first (Settings → General).', 'unmodel-ai-photoshoot' ); ?>
			</p></div>
		<?php endif; ?>

		<div class="card" style="max-width:42rem">
			<?php if ( $key ) : ?>
				<h2><?php esc_html_e( 'Connected', 'unmodel-ai-photoshoot' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: 1: last characters of the API key, 2: permissions such as read_write */
						esc_html__( 'Unmodel has a key ending …%1$s (%2$s). You can revoke it any time in WooCommerce → Settings → Advanced → REST API.', 'unmodel-ai-photoshoot' ),
						esc_html( (string) $key->truncated_key ),
						esc_html( (string) $key->permissions )
					);
					?>
				</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $create ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Unmodel Create', 'unmodel-ai-photoshoot' ); ?></a>
					<a class="button" href="<?php echo esc_url( unmodel_ai_photoshoot_connect_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Reconnect', 'unmodel-ai-photoshoot' ); ?></a>
				</p>
				<?php if ( $key_count > 1 ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="unmodel_ai_photoshoot_tidy_keys" />
						<?php wp_nonce_field( 'unmodel_ai_photoshoot_tidy_keys' ); ?>
						<p class="description">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: number of keys, 2: number of days */
									__( 'Unmodel has %1$d keys on this store — each reconnect makes a new one, and only the newest is used. Older keys used in the last %2$d days are kept.', 'unmodel-ai-photoshoot' ),
									$key_count,
									UNMODEL_AI_PHOTOSHOOT_KEEP_USED_DAYS
								)
							);
							?>
						</p>
						<p><button type="submit" class="button"><?php esc_html_e( 'Remove older Unmodel keys', 'unmodel-ai-photoshoot' ); ?></button></p>
					</form>
				<?php endif; ?>
			<?php else : ?>
				<h2><?php esc_html_e( 'Connect your store', 'unmodel-ai-photoshoot' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Sign in to Unmodel (or create a free account).', 'unmodel-ai-photoshoot' ); ?></li>
					<li><?php esc_html_e( 'Press “Connect with WooCommerce” — your store address is already filled in.', 'unmodel-ai-photoshoot' ); ?></li>
					<li><?php esc_html_e( 'Approve Unmodel on this store’s own WooCommerce page (Read/Write, so photos can be added).', 'unmodel-ai-photoshoot' ); ?></li>
				</ol>
				<p>
					<a class="button button-primary<?php echo $is_https ? '' : ' disabled'; ?>" href="<?php echo esc_url( unmodel_ai_photoshoot_connect_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Connect to Unmodel', 'unmodel-ai-photoshoot' ); ?></a>
				</p>
				<p class="description">
					<?php
					printf(
						/* translators: %s: this store's address */
						esc_html__( 'Store address: %s', 'unmodel-ai-photoshoot' ),
						'<code>' . esc_html( $store_url ) . '</code>'
					);
					?>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( $key && null === $status ) : ?>
			<div class="card" style="max-width:42rem">
				<h2><?php esc_html_e( 'Credits and recent sends', 'unmodel-ai-photoshoot' ); ?></h2>
				<p><?php esc_html_e( 'Your Unmodel credit balance and your recent sends to this store show here after Unmodel’s next update. It sends one when you connect and after each send.', 'unmodel-ai-photoshoot' ); ?></p>
			</div>
		<?php elseif ( $key ) : ?>
			<div class="card" style="max-width:42rem">
				<h2><?php esc_html_e( 'Credits', 'unmodel-ai-photoshoot' ); ?></h2>
				<?php if ( null === $status['credits'] ) : ?>
					<p><?php esc_html_e( 'Unmodel couldn’t include your balance in its last update. You can always see it on unmodel.ai.', 'unmodel-ai-photoshoot' ); ?></p>
				<?php else : ?>
					<p style="font-size:1.5em;margin:0.6em 0">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of credits */
								_n( '%s credit', '%s credits', $status['credits'], 'unmodel-ai-photoshoot' ),
								number_format_i18n( $status['credits'] )
							)
						);
						?>
					</p>
					<?php if ( 0 === $status['credits'] ) : ?>
						<p><?php esc_html_e( 'You’re out of credits. Buy more to run photoshoots.', 'unmodel-ai-photoshoot' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
				<p class="description">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: how long ago, such as "2 hours" */
							__( 'Last update from Unmodel: %s ago. It sends one after each send, so your balance on unmodel.ai can be newer.', 'unmodel-ai-photoshoot' ),
							human_time_diff( $status['updated'] )
						)
					);
					?>
				</p>
				<p><a class="button" href="<?php echo esc_url( UNMODEL_AI_PHOTOSHOOT_APP . '/billing' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Buy credits', 'unmodel-ai-photoshoot' ); ?></a></p>
			</div>

			<h2><?php esc_html_e( 'Recent sends', 'unmodel-ai-photoshoot' ); ?></h2>
			<?php if ( array() === $status['sends'] ) : ?>
				<p style="max-width:42rem"><?php esc_html_e( 'No sends to this store yet. When a photoshoot is done, press “Send to WooCommerce” in Unmodel: the photos go to the same products, and the send shows here.', 'unmodel-ai-photoshoot' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:64rem">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Sent', 'unmodel-ai-photoshoot' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Products', 'unmodel-ai-photoshoot' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Photos', 'unmodel-ai-photoshoot' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Result', 'unmodel-ai-photoshoot' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $status['sends'] as $send ) : ?>
							<tr>
								<td><?php echo esc_html( unmodel_ai_photoshoot_format_time( $send['finished'] ) ); ?></td>
								<td>
									<?php
									$shown = array_slice( $send['items'], 0, 3 );
									foreach ( $shown as $index => $item ) {
										// Named and linked only when it's still a product on this store.
										$is_product = in_array( get_post_type( $item['product_id'] ), array( 'product', 'product_variation' ), true );
										$title      = $is_product ? get_the_title( $item['product_id'] ) : '';
										$edit       = $is_product ? get_edit_post_link( $item['product_id'], 'raw' ) : null;
										if ( '' === $title ) {
											/* translators: %d: product ID */
											$title = sprintf( __( 'Product #%d', 'unmodel-ai-photoshoot' ), $item['product_id'] );
										}
										if ( $index > 0 ) {
											echo ', ';
										}
										if ( $edit ) {
											echo '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>';
										} else {
											echo esc_html( $title );
										}
									}
									$more = $send['products'] - count( $shown );
									if ( $more > 0 ) {
										echo ' ' . esc_html(
											sprintf(
												/* translators: %d: number of other products */
												_n( 'and %d more', 'and %d more', $more, 'unmodel-ai-photoshoot' ),
												$more
											)
										);
									}
									?>
								</td>
								<td>
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: number of photos added */
											_n( '%d added', '%d added', $send['added'], 'unmodel-ai-photoshoot' ),
											$send['added']
										)
									);
									if ( $send['skipped'] > 0 ) {
										echo '<br /><span class="description">' . esc_html(
											sprintf(
												/* translators: %d: number of photos the products already had */
												_n( '%d already there', '%d already there', $send['skipped'], 'unmodel-ai-photoshoot' ),
												$send['skipped']
											)
										) . '</span>';
									}
									?>
								</td>
								<td><?php echo esc_html( unmodel_ai_photoshoot_send_result( $send ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p class="description">
				<a href="<?php echo esc_url( UNMODEL_AI_PHOTOSHOOT_APP . '/settings/stores' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See every send on Unmodel', 'unmodel-ai-photoshoot' ); ?></a>
			</p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'How it works', 'unmodel-ai-photoshoot' ); ?></h2>
		<ul style="list-style:disc;padding-left:1.5rem;max-width:42rem">
			<li><?php esc_html_e( 'In Unmodel Create, choose “Pick from your store” to bring in products with their photos.', 'unmodel-ai-photoshoot' ); ?></li>
			<li><?php esc_html_e( 'Products you add to this store show up in Unmodel Create marked “New”, ready to pick.', 'unmodel-ai-photoshoot' ); ?></li>
			<li><?php esc_html_e( 'When the photoshoot is done, “Send to WooCommerce” adds the new photos to the same products — optionally first, as the main image.', 'unmodel-ai-photoshoot' ); ?></li>
			<li><?php esc_html_e( 'Variable products: the first new photo can also be set for one variation.', 'unmodel-ai-photoshoot' ); ?></li>
			<li><?php esc_html_e( 'After each send, Unmodel sends this page a short update: your credit balance and how the send went.', 'unmodel-ai-photoshoot' ); ?></li>
		</ul>
		<p class="description">
			<a href="https://unmodel.ai/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'unmodel-ai-photoshoot' ); ?></a>
			·
			<a href="https://unmodel.ai/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'unmodel-ai-photoshoot' ); ?></a>
			·
			<a href="https://unmodel.ai/contact" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'unmodel-ai-photoshoot' ); ?></a>
		</p>
	</div>
	<?php
}
