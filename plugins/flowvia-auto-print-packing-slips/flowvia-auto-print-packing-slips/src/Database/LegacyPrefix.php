<?php
/**
 * One-time move from the generic "flowvia_apps" prefix used up to 1.0.5 to the plugin's own
 * prefix: renames the two tables, moves the settings and version options and the order marker,
 * and removes background tasks scheduled under the old name. Runs before the migrations, and
 * only on sites that still have the old version option.
 *
 * Jobs that were still waiting when the site was updated stay in the queue and can be reprinted.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Database;

defined( 'ABSPATH' ) || exit;

final class LegacyPrefix {

	public const OLD = 'flowvia_apps';

	/** Options moved to the new prefix. The version option goes last, after the tables. */
	private const OPTIONS = array( '_settings', '_activated_at', '_db_version' );

	private const TABLES = array( 'printers', 'jobs' );

	public static function upgrade( string $prefix ): void {
		if ( self::OLD === $prefix || false === get_option( self::OLD . '_db_version', false ) ) {
			return;
		}
		global $wpdb;

		foreach ( self::TABLES as $name ) {
			$old = $wpdb->prefix . self::OLD . '_' . $name;
			$new = $wpdb->prefix . $prefix . '_' . $name;
			if ( self::table_exists( $old ) && ! self::table_exists( $new ) ) {
				$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time rename of the plugin's own tables.
			}
		}

		foreach ( self::OPTIONS as $suffix ) {
			$value = get_option( self::OLD . $suffix, null );
			if ( null === $value ) {
				continue;
			}
			if ( false === get_option( $prefix . $suffix, false ) ) {
				update_option( $prefix . $suffix, $value, '_settings' === $suffix );
			}
			delete_option( self::OLD . $suffix );
		}

		// The marker that stops an order from being printed automatically twice.
		$old_key = '_' . self::OLD . '_auto_queued';
		$new_key = '_' . $prefix . '_auto_queued';
		foreach ( array( $wpdb->postmeta, $wpdb->prefix . 'wc_orders_meta' ) as $table ) {
			if ( self::table_exists( $table ) ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = %s WHERE meta_key = %s', $table, $new_key, $old_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time rename of the plugin's own meta key.
			}
		}

		// Background tasks scheduled under the old name have no handler any more. Action
		// Scheduler is only ready after init.
		if ( did_action( 'init' ) ) {
			self::unschedule_old();
		} else {
			add_action( 'init', array( self::class, 'unschedule_old' ), 30 );
		}
	}

	public static function unschedule_old(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::OLD );
		}
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( str_starts_with( (string) $hook, self::OLD . '_job_' ) ) {
					wp_unschedule_hook( $hook );
				}
			}
		}
		delete_transient( self::OLD . '_recurring_checked' );
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check during the one-time upgrade.
	}
}
