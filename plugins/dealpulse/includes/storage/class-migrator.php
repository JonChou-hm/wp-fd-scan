<?php
/**
 * One-time migration from wp_options blob to custom tables.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrates legacy option storage to DB tables.
 */
class WPEXT_Dealpulse_Migrator {

	const MIGRATED_OPTION = 'wpext_dealpulse_deals_migrated';

	const SCHEDULE_INDEX_REPAIRED_OPTION = 'wpext_dealpulse_schedule_index_repaired_v4';

	const LEGACY_RENAME_OPTION = 'wpext_dealpulse_legacy_renamed_v1';

	const SPELLING_FIX_OPTION = 'wpext_dealpulse_spelling_fixed_v1';

	const DEALS_RENAME_OPTION = 'wpext_dealpulse_campaigns_to_deals_v1';

	/**
	 * Rename old _campaign_ / _campaigns table names to _deal_ / _deals (rebrand).
	 *
	 * @return void
	 */
	public static function maybe_rename_deals_storage() {
		if ( get_option( self::DEALS_RENAME_OPTION ) ) {
			return;
		}

		global $wpdb;

		$table_map = array(
			'wpext_dealpulse_deals'          => 'wpext_dealpulse_deals',
			'wpext_dealpulse_deal_counters'      => 'wpext_dealpulse_deal_counters',
			'wpext_dealpulse_deal_evergreen'     => 'wpext_dealpulse_deal_evergreen',
			'wpext_dealpulse_deal_translations'  => 'wpext_dealpulse_deal_translations',
		);

		$old_to_new = array(
			'wpext_dealpulse_campaigns'             => 'wpext_dealpulse_deals',
			'wpext_dealpulse_campaign_counters'     => 'wpext_dealpulse_deal_counters',
			'wpext_dealpulse_campaign_evergreen'    => 'wpext_dealpulse_deal_evergreen',
			'wpext_dealpulse_campaign_translations' => 'wpext_dealpulse_deal_translations',
		);

		foreach ( $old_to_new as $old_suffix => $new_suffix ) {
			$old_table = $wpdb->prefix . $old_suffix;
			$new_table = $wpdb->prefix . $new_suffix;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$old_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) );
			if ( ! $old_exists ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) );
			if ( $new_exists ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old_table, $new_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-off table rename during upgrade.
		}

		$option_map = array(
			'wpext_dealpulse_campaigns'              => 'wpext_dealpulse_deals',
			'wpext_dealpulse_campaigns_migrated'     => self::MIGRATED_OPTION,
		);

		foreach ( $option_map as $old_key => $new_key ) {
			$value = get_option( $old_key, null );
			if ( null === $value ) {
				continue;
			}
			if ( false === get_option( $new_key, false ) ) {
				update_option( $new_key, $value, false );
			}
			delete_option( $old_key );
		}

		update_option( self::DEALS_RENAME_OPTION, '1', false );
	}

	/**
	 * Fix wpext_dealpuse (typo) tables/options → wpext_dealpulse.
	 *
	 * @return void
	 */
	public static function maybe_fix_spelling_storage() {
		if ( get_option( self::SPELLING_FIX_OPTION ) ) {
			return;
		}

		global $wpdb;

		$table_map = array(
			'wpext_dealpuse_campaigns'             => 'wpext_dealpulse_deals',
			'wpext_dealpuse_campaign_counters'     => 'wpext_dealpulse_deal_counters',
			'wpext_dealpuse_campaign_evergreen'    => 'wpext_dealpulse_deal_evergreen',
			'wpext_dealpuse_plugin_settings'       => 'wpext_dealpulse_plugin_settings',
			'wpext_dealpuse_campaign_translations' => 'wpext_dealpulse_deal_translations',
		);

		foreach ( $table_map as $old_suffix => $new_suffix ) {
			$old_table = $wpdb->prefix . $old_suffix;
			$new_table = $wpdb->prefix . $new_suffix;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$old_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) );
			if ( ! $old_exists ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) );
			if ( ! $new_exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old_table, $new_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-off table rename during upgrade.
			}
		}

		$option_map = array(
			'wpext_dealpuse_db_version'                 => 'wpext_dealpulse_db_version',
			'wpext_dealpuse_campaigns_migrated'         => self::MIGRATED_OPTION,
			'wpext_dealpuse_campaigns'                  => 'wpext_dealpulse_deals',
			'wpext_dealpuse_first_activated_at'         => 'wpext_dealpulse_first_activated_at',
			'wpext_dealpuse_schedule_index_repaired_v4' => self::SCHEDULE_INDEX_REPAIRED_OPTION,
			'wpext_dealpuse_api_cache_refreshed_at'     => 'wpext_dealpulse_api_cache_refreshed_at',
			'wpext_dealpuse_settings'                   => WPEXT_DEALPULSE_OPTION_NAME,
			'wpext_dealpuse_tabs_settings'              => 'wpext_dealpulse_tabs_settings',
			'wpext_dealpuse_legacy_renamed_v1'          => self::LEGACY_RENAME_OPTION,
		);

		foreach ( $option_map as $old_key => $new_key ) {
			$value = get_option( $old_key, null );
			if ( null === $value ) {
				continue;
			}
			if ( false === get_option( $new_key, false ) ) {
				update_option( $new_key, $value, false );
			}
			delete_option( $old_key );
		}

		update_option( self::SPELLING_FIX_OPTION, '1', false );
	}

	/**
	 * Rename legacy wpepl_* tables and wp_ext_rule_pricing options after rebrand.
	 *
	 * @return void
	 */
	public static function maybe_rename_legacy_storage() {
		if ( get_option( self::LEGACY_RENAME_OPTION ) ) {
			return;
		}

		global $wpdb;

		$table_map = array(
			'wpepl_campaigns'             => 'wpext_dealpulse_deals',
			'wpepl_campaign_counters'     => 'wpext_dealpulse_deal_counters',
			'wpepl_campaign_evergreen'    => 'wpext_dealpulse_deal_evergreen',
			'wpepl_plugin_settings'       => 'wpext_dealpulse_plugin_settings',
			'wpepl_campaign_translations' => 'wpext_dealpulse_deal_translations',
		);

		foreach ( $table_map as $old_suffix => $new_suffix ) {
			$old_table = $wpdb->prefix . $old_suffix;
			$new_table = $wpdb->prefix . $new_suffix;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$old_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) );
			if ( ! $old_exists ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) );
			if ( ! $new_exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old_table, $new_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-off table rename during upgrade.
			}
		}

		$option_map = array(
			'wp_ext_rule_pricing_db_version'         => 'wpext_dealpulse_db_version',
			'wp_ext_rule_pricing_campaigns_migrated' => self::MIGRATED_OPTION,
			'wp_ext_rule_pricing_campaigns'          => 'wpext_dealpulse_deals',
			'wpepl_first_activated_at'               => 'wpext_dealpulse_first_activated_at',
			'wpepl_schedule_index_repaired_v4'       => self::SCHEDULE_INDEX_REPAIRED_OPTION,
			'wpepl_api_cache_refreshed_at'           => 'wpext_dealpulse_api_cache_refreshed_at',
			'wp-ext-rule-pricing'                    => WPEXT_DEALPULSE_OPTION_NAME,
			'wp_ext_rule_pricing_tabs_settings'      => 'wpext_dealpulse_tabs_settings',
		);

		foreach ( $option_map as $old_key => $new_key ) {
			$value = get_option( $old_key, null );
			if ( null === $value ) {
				continue;
			}
			if ( false === get_option( $new_key, false ) ) {
				update_option( $new_key, $value, false );
			}
			delete_option( $old_key );
		}

		update_option( self::LEGACY_RENAME_OPTION, '1', false );
	}

	/**
	 * Re-index start_at / end_at from schedule settings (fixes UTC-shifted legacy rows).
	 *
	 * @return void
	 */
	public static function maybe_repair_schedule_index() {
		if ( get_option( self::SCHEDULE_INDEX_REPAIRED_OPTION ) ) {
			return;
		}

		$rows = WPEXT_Dealpulse_Deal_Table::all();

		foreach ( $rows as $row ) {
			if ( empty( $row['id'] ) ) {
				continue;
			}
			WPEXT_Dealpulse_Deal_Table::update( (int) $row['id'], $row );
		}

		if ( class_exists( 'WPEXT_Dealpulse_Deal_Engine' ) ) {
			WPEXT_Dealpulse_Deal_Engine::flush_cache();
		}

		update_option( self::SCHEDULE_INDEX_REPAIRED_OPTION, '1', false );
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function maybe_migrate() {
		if ( get_option( self::MIGRATED_OPTION ) ) {
			return;
		}

		$legacy_keys = array(
			'wp_ext_rule_pricing_campaigns',
			'wpext_dealpulse_deals',
		);
		$stored      = array();

		foreach ( $legacy_keys as $legacy_key ) {
			$candidate = get_option( $legacy_key, array() );
			if ( is_array( $candidate ) && ! empty( $candidate ) ) {
				$stored = $candidate;
				break;
			}
		}

		if ( ! is_array( $stored ) || empty( $stored ) ) {
			update_option( self::MIGRATED_OPTION, 1, false );
			return;
		}

		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.

		if ( $count > 0 ) {
			update_option( self::MIGRATED_OPTION, 1, false );
			return;
		}

		foreach ( $stored as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			WPEXT_Dealpulse_Deal_Table::insert( $row );
		}

		update_option( self::MIGRATED_OPTION, 1, false );
	}
}
