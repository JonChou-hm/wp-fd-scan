<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every actual write a migrator performs against WordPress core or
 * FluentCart's own tables funnels through here instead of calling
 * wp_insert_post()/$wpdb->insert()/etc directly. In dry-run mode every
 * method below becomes a no-op that returns a believable fake ID, so
 * the exact same migrator code — the same decisions about what to
 * create, skip, or warn on — runs identically in both modes. Only the
 * moment of persistence differs. This never affects WooCommerce either
 * way; migrators only ever read from WooCommerce, live or dry-run.
 */
class PXWFCM_Writer {

	protected static $dry_run = false;
	protected static $fake_id = 0;

	public static function set_dry_run( $on ) {
		self::$dry_run = (bool) $on;
		self::$fake_id = 0;
	}

	public static function is_dry_run() {
		return self::$dry_run;
	}

	/** Obviously-fake, always-negative ID — can never collide with a real one, and stays stable within a single request. */
	protected static function next_fake_id() {
		self::$fake_id--;
		return self::$fake_id;
	}

	/** Replaces wp_insert_post(). Returns the new post ID (or 0 on real failure) — never a WP_Error, to match how migrators already use the return value. */
	public static function insert_post( array $postarr ) {
		if ( self::$dry_run ) {
			return self::next_fake_id();
		}
		$id = wp_insert_post( $postarr, true );
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/** Replaces update_post_meta(). */
	public static function update_post_meta( $post_id, $key, $value ) {
		if ( self::$dry_run ) {
			return true;
		}
		return update_post_meta( $post_id, $key, $value );
	}

	/** Replaces wp_update_post(). */
	public static function update_post( array $postarr ) {
		if ( self::$dry_run ) {
			return true;
		}
		$id = wp_update_post( $postarr, true );
		return ! is_wp_error( $id );
	}

	/** Replaces $wpdb->insert($table, $data). Returns the new row's insert ID. */
	public static function db_insert( $table, array $data ) {
		if ( self::$dry_run ) {
			return self::next_fake_id();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is always built from PXWFCM_Helper::table() or a fixed prefix, never user input; the single funnel point for every migrator write.
		$wpdb->insert( $table, $data );
		return (int) $wpdb->insert_id;
	}

	/** Replaces $wpdb->update($table, $data, $where). */
	public static function db_update( $table, array $data, array $where ) {
		if ( self::$dry_run ) {
			return true;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is always built from PXWFCM_Helper::table() or a fixed prefix, never user input; the single funnel point for every migrator write.
		return $wpdb->update( $table, $data, $where );
	}
}
