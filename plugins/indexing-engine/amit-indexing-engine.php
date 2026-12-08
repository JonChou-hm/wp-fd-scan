<?php
/**
 * Plugin Name: Amit Indexing Engine
 * Description: Notify Google, Bing, and Yandex about your pages. Auto-submits 10 URLs daily via IndexNow.
 * Version: 2.0.0
 * Author: Amit Rajdev
 * Author URI: https://www.devotioncommerce.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: amit-indexing-engine
 * Requires at least: 6.0
 * Tested up to: 6.9
 * Requires PHP: 7.4
 *
 * @package AmitIndexingEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMITINEN_VER', '2.0.0' );
define( 'AMITINEN_DIR', plugin_dir_path( __FILE__ ) );

register_activation_hook( __FILE__, 'amitinen_activate' );
register_deactivation_hook( __FILE__, 'amitinen_deactivate' );

function amitinen_activate() {
	amitinen_create_tables();
	flush_rewrite_rules();
}

function amitinen_deactivate() {
	wp_clear_scheduled_hook( 'amitinen_cron_daily' );
	flush_rewrite_rules();
}

function amitinen_create_tables() {
	global $wpdb;
	$charset = $wpdb->get_charset_collate();
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		"CREATE TABLE IF NOT EXISTS {$wpdb->prefix}amitinen_log (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			url varchar(500) NOT NULL,
			engine varchar(80) NOT NULL,
			status varchar(30) DEFAULT 'submitted',
			response text DEFAULT '',
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id)
		) $charset;"
	);
	dbDelta(
		"CREATE TABLE IF NOT EXISTS {$wpdb->prefix}amitinen_tracker (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			url varchar(500) NOT NULL,
			post_id bigint(20) DEFAULT 0,
			post_type varchar(50) DEFAULT '',
			title varchar(500) DEFAULT '',
			priority int DEFAULT 50,
			submitted_at datetime DEFAULT NULL,
			indexed tinyint(1) DEFAULT 0,
			status varchar(20) DEFAULT 'pending',
			notes text DEFAULT '',
			PRIMARY KEY (id),
			UNIQUE KEY url (url(191))
		) $charset;"
	);
}

add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'amitinen_db_ver' ) !== AMITINEN_VER ) {
			amitinen_create_tables();
			update_option( 'amitinen_db_ver', AMITINEN_VER );
		}
	}
);

function amitinen_key() {
	return substr( md5( 'amitinen_' . home_url() ), 0, 32 );
}

add_action(
	'init',
	function () {
		add_rewrite_rule( amitinen_key() . '\.txt$', 'index.php?amitinen_key_file=1', 'top' );
		if ( ! wp_next_scheduled( 'amitinen_cron_daily' ) ) {
			wp_schedule_event( strtotime( 'tomorrow 3:00 AM' ), 'daily', 'amitinen_cron_daily' );
		}
	}
);

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'amitinen_key_file';
		return $vars;
	}
);

add_action(
	'template_redirect',
	function () {
		if ( ! get_query_var( 'amitinen_key_file' ) ) {
			return;
		}
		header( 'Content-Type: text/plain' );
		echo esc_html( amitinen_key() );
		exit;
	}
);

add_action(
	'admin_menu',
	function () {
		$hook = add_menu_page( 'Amit Indexing Engine', 'Indexing Engine', 'manage_options', 'amit-indexing-engine', 'amitinen_page', 'dashicons-search', 31 );
		add_action( 'load-' . $hook, 'amitinen_sync' );
		add_action(
			'admin_enqueue_scripts',
			function ( $current_hook ) use ( $hook ) {
				if ( $current_hook !== $hook ) {
					return;
				}
				wp_enqueue_style( 'amitinen-admin-css', plugins_url( 'assets-admin.css', __FILE__ ), array(), AMITINEN_VER );
				wp_enqueue_script( 'amitinen-admin-js', plugins_url( 'assets-admin.js', __FILE__ ), array(), AMITINEN_VER, true );
				wp_localize_script(
					'amitinen-admin-js',
					'amitinen_vars',
					array(
						'nonce'    => wp_create_nonce( 'amitinen_n' ),
						'ajax_url' => esc_url( admin_url( 'admin-ajax.php' ) ),
					)
				);
			}
		);
	}
);

add_action(
	'admin_bar_menu',
	function ( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$tracker_table = $wpdb->prefix . 'amitinen_tracker';
		$pending = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$tracker_table} WHERE status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'pending'
			)
		);
		if ( $pending > 0 ) {
			$bar->add_node(
				array(
					'id'    => 'aie-p',
					'title' => esc_html( $pending . ' URLs pending' ),
					'href'  => esc_url( admin_url( 'admin.php?page=amit-indexing-engine' ) ),
				)
			);
		}
	},
	100
);

/* -- Helpers -- */

function amitinen_get_urls() {
	$urls   = array();
	$urls[] = array(
		'url'   => home_url( '/' ),
		'id'    => 0,
		'type'  => 'home',
		'title' => get_bloginfo( 'name' ) . ' — Home',
		'pri'   => 100,
	);
	foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $pg ) {
		if ( in_array( $pg->post_name, array( 'thank-you', 'cart', 'checkout', 'my-account' ), true ) ) {
			continue;
		}
		$pri = 50;
		$s   = $pg->post_name;
		if ( in_array( $s, array( 'about', 'about-us', 'contact', 'contact-us', 'services' ), true ) ) {
			$pri = 95;
		} elseif ( $pg->post_parent > 0 ) {
			$pri = 90;
		} elseif ( in_array( $s, array( 'case-studies', 'portfolio', 'testimonials', 'pricing' ), true ) ) {
			$pri = 85;
		} elseif ( in_array( $s, array( 'blog', 'news', 'faq' ), true ) ) {
			$pri = 75;
		}
		$urls[] = array(
			'url'   => get_permalink( $pg->ID ),
			'id'    => $pg->ID,
			'type'  => 'page',
			'title' => $pg->post_title,
			'pri'   => $pri,
		);
	}
	foreach ( get_post_types( array( 'public' => true, '_builtin' => false ) ) as $cpt ) {
		foreach ( get_posts( array( 'numberposts' => 500, 'post_type' => $cpt, 'post_status' => 'publish' ) ) as $p ) {
			$urls[] = array(
				'url'   => get_permalink( $p->ID ),
				'id'    => $p->ID,
				'type'  => $cpt,
				'title' => $p->post_title,
				'pri'   => 80,
			);
		}
	}
	foreach ( get_posts( array( 'numberposts' => 2000, 'post_status' => 'publish' ) ) as $po ) {
		$urls[] = array(
			'url'   => get_permalink( $po->ID ),
			'id'    => $po->ID,
			'type'  => 'post',
			'title' => $po->post_title,
			'pri'   => 60,
		);
	}
	return $urls;
}

function amitinen_sitemap_url() {
	$custom = home_url( '/sitemap.xml' );
	$check  = wp_remote_head( $custom, array( 'timeout' => 3 ) );
	if ( ! is_wp_error( $check ) && 200 === wp_remote_retrieve_response_code( $check ) ) {
		return $custom;
	}
	return home_url( '/wp-sitemap.xml' );
}

function amitinen_submit_indexnow( $list ) {
	if ( empty( $list ) ) {
		return 0;
	}
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$key  = amitinen_key();
	$resp = wp_remote_post(
		'https://api.indexnow.org/indexnow',
		array(
			'timeout' => 20,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'host'        => $host,
					'key'         => $key,
					'keyLocation' => home_url( '/' . $key . '.txt' ),
					'urlList'     => array_values( $list ),
				)
			),
		)
	);
	return wp_remote_retrieve_response_code( $resp );
}

function amitinen_log( $url, $engine, $status, $response ) {
	global $wpdb;
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prefix . 'amitinen_log',
		array(
			'url'      => $url,
			'engine'   => $engine,
			'status'   => $status,
			'response' => $response,
		),
		array( '%s', '%s', '%s', '%s' )
	);
}

/* -- Sync Tracker -- */

function amitinen_sync() {
	global $wpdb;
	$tracker_table = $wpdb->prefix . 'amitinen_tracker';
	$urls          = amitinen_get_urls();
	foreach ( $urls as $u ) {
		$exists = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT id FROM {$tracker_table} WHERE url = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$u['url']
			)
		);
		if ( ! $exists ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$tracker_table,
				array(
					'url'       => $u['url'],
					'post_id'   => $u['id'],
					'post_type' => $u['type'],
					'title'     => $u['title'],
					'priority'  => $u['pri'],
					'status'    => 'pending',
				),
				array( '%s', '%d', '%s', '%s', '%d', '%s' )
			);
		}
	}
	return count( $urls );
}

/* -- Daily Cron -- */

add_action( 'amitinen_cron_daily', 'amitinen_run_daily' );

function amitinen_run_daily() {
	global $wpdb;
	$tracker_table = $wpdb->prefix . 'amitinen_tracker';
	amitinen_sync();

	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prepare(
			"SELECT * FROM {$tracker_table} WHERE submitted_at IS NULL AND status != %s ORDER BY priority DESC, id ASC LIMIT 10", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'indexed'
		)
	);

	if ( empty( $rows ) ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"UPDATE {$tracker_table} SET submitted_at = NULL WHERE submitted_at < DATE_SUB(NOW(), INTERVAL 30 DAY) AND indexed = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				0
			)
		);
		return;
	}

	$batch = array();
	$sm    = amitinen_sitemap_url();

	foreach ( $rows as $row ) {
		$batch[] = $row->url;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$tracker_table,
			array(
				'submitted_at' => current_time( 'mysql' ),
				'status'       => 'submitted',
				'notes'        => 'Auto ' . current_time( 'Y-m-d H:i' ),
			),
			array( 'id' => $row->id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
		amitinen_log( $row->url, 'Auto-Daily', 'submitted', 'Priority: ' . $row->priority );
	}

	amitinen_submit_indexnow( $batch );
	wp_remote_get( 'https://www.google.com/ping?sitemap=' . rawurlencode( $sm ), array( 'timeout' => 5, 'blocking' => false ) );
	wp_remote_get( 'https://www.bing.com/ping?sitemap=' . rawurlencode( $sm ), array( 'timeout' => 5, 'blocking' => false ) );
	amitinen_log( 'DAILY: ' . count( $batch ) . ' URLs', 'Scheduler', 'submitted', count( $batch ) . ' pushed' );
}

/* -- Auto-publish -- */

add_action(
	'transition_post_status',
	function ( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		$url = get_permalink( $post->ID );
		amitinen_submit_indexnow( array( $url ) );
		wp_remote_get( 'https://www.google.com/ping?sitemap=' . rawurlencode( amitinen_sitemap_url() ), array( 'timeout' => 5, 'blocking' => false ) );
		amitinen_log( $url, 'Auto-Publish', 'submitted', 'On publish' );
	},
	10,
	3
);

/* -- Nonce check -- */

function amitinen_verify() {
	check_ajax_referer( 'amitinen_n', 'n' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Unauthorized' );
	}
}

/* -- AJAX Endpoints -- */

add_action(
	'wp_ajax_amitinen_ping_g',
	function () {
		amitinen_verify();
		$sm   = amitinen_sitemap_url();
		$resp = wp_remote_get( 'https://www.google.com/ping?sitemap=' . rawurlencode( $sm ), array( 'timeout' => 10 ) );
		$code = wp_remote_retrieve_response_code( $resp );
		amitinen_log( $sm, 'Google Ping', ( $code >= 200 && $code < 300 ) ? 'submitted' : 'error', 'HTTP ' . $code );
		wp_send_json_success( array( 'code' => $code ) );
	}
);

add_action(
	'wp_ajax_amitinen_ping_b',
	function () {
		amitinen_verify();
		$sm   = amitinen_sitemap_url();
		$resp = wp_remote_get( 'https://www.bing.com/ping?sitemap=' . rawurlencode( $sm ), array( 'timeout' => 10 ) );
		$code = wp_remote_retrieve_response_code( $resp );
		amitinen_log( $sm, 'Bing Ping', ( $code >= 200 && $code < 300 ) ? 'submitted' : 'error', 'HTTP ' . $code );
		wp_send_json_success( array( 'code' => $code ) );
	}
);

add_action(
	'wp_ajax_amitinen_ix_single',
	function () {
		amitinen_verify();
		if ( ! isset( $_POST['url'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_send_json_error( 'No URL' );
		}
		$url = esc_url_raw( wp_unslash( $_POST['url'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $url ) ) {
			wp_send_json_error( 'Invalid URL' );
		}
		$code = amitinen_submit_indexnow( array( $url ) );
		amitinen_log( $url, 'IndexNow', ( $code >= 200 && $code < 300 ) ? 'submitted' : 'error', 'HTTP ' . $code );
		wp_send_json_success( array( 'code' => $code ) );
	}
);

add_action(
	'wp_ajax_amitinen_ix_bulk',
	function () {
		amitinen_verify();
		$urls = amitinen_get_urls();
		$flat = array_column( $urls, 'url' );
		$ok   = 0;
		$err  = 0;
		foreach ( array_chunk( $flat, 100 ) as $batch ) {
			$code = amitinen_submit_indexnow( $batch );
			if ( $code >= 200 && $code < 300 ) {
				$ok += count( $batch );
			} else {
				$err += count( $batch );
			}
		}
		amitinen_log( 'BULK: ' . count( $flat ), 'IndexNow Bulk', $err ? 'partial' : 'submitted', $ok . ' ok, ' . $err . ' err' );
		wp_send_json_success( array( 'total' => count( $flat ), 'ok' => $ok, 'err' => $err ) );
	}
);

add_action(
	'wp_ajax_amitinen_run_now',
	function () {
		amitinen_verify();
		amitinen_run_daily();
		wp_send_json_success( array( 'msg' => '10 URLs submitted' ) );
	}
);

add_action(
	'wp_ajax_amitinen_sync',
	function () {
		amitinen_verify();
		$count = amitinen_sync();
		wp_send_json_success( array( 'count' => $count ) );
	}
);

add_action(
	'wp_ajax_amitinen_tracker',
	function () {
		amitinen_verify();
		global $wpdb;
		$tracker_table = $wpdb->prefix . 'amitinen_tracker';
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT * FROM {$tracker_table} WHERE 1=%d ORDER BY priority DESC, submitted_at ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				1
			)
		);
		$stats = array( 'total' => 0, 'pending' => 0, 'submitted' => 0, 'indexed' => 0 );
		foreach ( $rows as $row ) {
			$stats['total']++;
			if ( isset( $stats[ $row->status ] ) ) {
				$stats[ $row->status ]++;
			}
		}
		$next    = wp_next_scheduled( 'amitinen_cron_daily' );
		$offset  = (int) get_option( 'gmt_offset', 0 );
		$next_ts = $next ? gmdate( 'M j, g:i A', $next + $offset * 3600 ) : 'Not scheduled';
		wp_send_json_success( array( 'rows' => $rows, 'stats' => $stats, 'next' => $next_ts ) );
	}
);

add_action(
	'wp_ajax_amitinen_mark',
	function () {
		amitinen_verify();
		if ( ! isset( $_POST['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_send_json_error( 'No ID' );
		}
		$id = absint( wp_unslash( $_POST['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $id ) {
			wp_send_json_error( 'Invalid ID' );
		}
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prefix . 'amitinen_tracker',
			array( 'indexed' => 1, 'status' => 'indexed' ),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		wp_send_json_success();
	}
);

add_action(
	'wp_ajax_amitinen_reset',
	function () {
		amitinen_verify();
		if ( ! isset( $_POST['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_send_json_error( 'No ID' );
		}
		$id = absint( wp_unslash( $_POST['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $id ) {
			wp_send_json_error( 'Invalid ID' );
		}
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prefix . 'amitinen_tracker',
			array( 'indexed' => 0, 'submitted_at' => null, 'status' => 'pending', 'notes' => 'Reset' ),
			array( 'id' => $id ),
			array( '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);
		wp_send_json_success();
	}
);

add_action(
	'wp_ajax_amitinen_clear_log',
	function () {
		amitinen_verify();
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}amitinen_log WHERE 1=%d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				1
			)
		);
		wp_send_json_success();
	}
);

add_action(
	'wp_ajax_amitinen_urls',
	function () {
		amitinen_verify();
		wp_send_json_success( amitinen_get_urls() );
	}
);

/* ================================================================== */
/*  ADMIN PAGE                                                         */
/* ================================================================== */

function amitinen_page() {
	global $wpdb;
	$logs = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}amitinen_log WHERE 1=%d ORDER BY created_at DESC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			1
		)
	);
	$total = count( amitinen_get_urls() );
	$pages = (int) wp_count_posts( 'page' )->publish;
	$posts = (int) wp_count_posts( 'post' )->publish;
	$cpts  = 0;
	foreach ( get_post_types( array( 'public' => true, '_builtin' => false ) ) as $ct ) {
		$cpts += (int) wp_count_posts( $ct )->publish;
	}
	$site  = get_bloginfo( 'name' );
	$host  = wp_parse_url( home_url(), PHP_URL_HOST );
	require AMITINEN_DIR . 'admin-view.php';
}
