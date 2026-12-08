<?php
/**
 * Database migration manager.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class Migration
 */
final class Migration {

	/**
	 * Whitelisted table suffixes owned by the plugin.
	 */
	public const TABLE_SUFFIXES = array(
		'messages',
		'abandoned_carts',
		'automations',
		'automation_logs',
		'templates',
		'revenue',
		'cod_verifications',
		'campaigns',
	);

	/**
	 * Install or upgrade database tables and migrate legacy data.
	 *
	 * @return bool True if all tables, legacy migrations, and required indexes were successfully verified, false otherwise.
	 */
	public static function install(): bool {
		global $wpdb;

		// 1. Migrate legacy tables, options, metadata, and scheduled actions before schema updates.
		if ( ! self::migrate_legacy_data() ) {
			\Revenuza\RevenueAutomation\Support\Logger::log(
				'error',
				'Legacy data migration failed during installation. Halting installation to preserve legacy data.',
				array( 'target_version' => defined( 'REVENUZA_RA_DB_VERSION' ) ? \REVENUZA_RA_DB_VERSION : '1.0.2' )
			);
			return false;
		}

		if ( file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$tables = Schema::get_tables();

		foreach ( $tables as $sql ) {
			dbDelta( $sql );
		}

		if ( ! self::verify_installation() ) {
			\Revenuza\RevenueAutomation\Support\Logger::log(
				'error',
				'Database schema migration verification failed. Version will not be recorded.',
				array( 'target_version' => defined( 'REVENUZA_RA_DB_VERSION' ) ? \REVENUZA_RA_DB_VERSION : '1.0.2' )
			);
			return false;
		}

		// Ensure consent requirement is active when installing or upgrading from pre-1.0.2.
		$current_db_ver = (string) get_option( 'revenuza_db_version', '' );
		if ( '' === $current_db_ver || version_compare( $current_db_ver, '1.0.2', '<' ) ) {
			if ( 'yes' !== get_option( 'revenuza_consent_required' ) ) {
				update_option( 'revenuza_consent_required', 'yes' );
			}
		}

		$db_version = defined( 'REVENUZA_RA_DB_VERSION' ) ? \REVENUZA_RA_DB_VERSION : '1.0.2';
		update_option( 'revenuza_db_version', $db_version, false );
		return true;
	}

	/**
	 * Migrate existing legacy WWA options, database tables, metadata, and scheduled actions.
	 * Idempotent: safe to run multiple times without data loss or overwriting newer values.
	 *
	 * @return bool True if all migration steps succeeded, false if any step encountered an error.
	 */
	public static function migrate_legacy_data(): bool {
		$tables_ok  = self::migrate_legacy_tables();
		$options_ok = self::migrate_legacy_options();
		$meta_ok    = self::migrate_legacy_metadata();
		$actions_ok = self::migrate_legacy_scheduled_actions();

		if ( ! $tables_ok || ! $options_ok || ! $meta_ok || ! $actions_ok ) {
			\Revenuza\RevenueAutomation\Support\Logger::log(
				'error',
				'One or more legacy data migration steps failed.',
				array(
					'tables'            => $tables_ok,
					'options'           => $options_ok,
					'metadata'          => $meta_ok,
					'scheduled_actions' => $actions_ok,
				)
			);
			return false;
		}

		return true;
	}

	/**
	 * Rename or migrate legacy wwa_* database tables to revenuza_* tables.
	 * Never drops a legacy table if copying or verification fails.
	 *
	 * Conflict-handling policy:
	 * 1. Existing destination records take precedence; existing rows in revenuza_* are preserved.
	 * 2. If matching IDs have identical data across all shared columns, records are genuinely migrated.
	 * 3. If matching IDs have differing data, an unresolved data conflict is detected: destination data
	 *    is preserved, and the legacy table is preserved (never dropped) to prevent silent data loss.
	 * 4. All verification queries are strictly validated for database errors before interpreting counts.
	 *
	 * @return bool True if all found legacy tables were migrated and verified successfully, false otherwise.
	 */
	public static function migrate_legacy_tables(): bool {
		global $wpdb;

		$all_successful = true;

		foreach ( self::TABLE_SUFFIXES as $suffix ) {
			// Enforce strict whitelist to ensure table names are safe.
			if ( ! in_array( $suffix, self::TABLE_SUFFIXES, true ) ) {
				continue;
			}

			$legacy_table = $wpdb->prefix . 'wwa_' . $suffix;
			$new_table    = $wpdb->prefix . 'revenuza_' . $suffix;

			$legacy_found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy_table ) );
			if ( ! empty( $wpdb->last_error ) ) {
				\Revenuza\RevenueAutomation\Support\Logger::log(
					'error',
					"Database query failed while inspecting legacy table '{$legacy_table}'. Legacy table preserved.",
					array(
						'legacy_table' => $legacy_table,
						'db_error'     => $wpdb->last_error,
					)
				);
				$all_successful = false;
				continue;
			}
			if ( $legacy_found !== $legacy_table ) {
				// Legacy table does not exist; nothing to migrate for this suffix.
				continue;
			}

			$new_found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) );
			if ( ! empty( $wpdb->last_error ) ) {
				\Revenuza\RevenueAutomation\Support\Logger::log(
					'error',
					"Database query failed while inspecting destination table '{$new_table}'. Legacy table preserved.",
					array(
						'legacy_table' => $legacy_table,
						'new_table'    => $new_table,
						'db_error'     => $wpdb->last_error,
					)
				);
				$all_successful = false;
				continue;
			}

			if ( $new_found !== $new_table ) {
				// CASE A: Destination table does not exist. Perform atomic RENAME TABLE.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names cannot be prepared via placeholders; suffix is strictly whitelisted.
				$rename_res = $wpdb->query( "RENAME TABLE `{$legacy_table}` TO `{$new_table}`" );

				// Verification: Query must not return false, last_error must be empty, new table must exist, legacy table must not exist.
				$new_verified    = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) );
				$legacy_verified = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy_table ) );

				if ( false === $rename_res || ! empty( $wpdb->last_error ) || $new_verified !== $new_table || null !== $legacy_verified ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'error',
						"Failed to rename legacy table '{$legacy_table}' to '{$new_table}'. Legacy table preserved.",
						array(
							'legacy_table' => $legacy_table,
							'new_table'    => $new_table,
							'db_error'     => $wpdb->last_error,
						)
					);
					$all_successful = false;
				}
			} else {
				// CASE B: Both legacy and new tables exist. Inspect columns, copy data safely, verify, and only drop if verified.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$legacy_cols       = $wpdb->get_col( "SHOW COLUMNS FROM `{$legacy_table}`" );
				$legacy_cols_error = ! empty( $wpdb->last_error );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$new_cols          = $wpdb->get_col( "SHOW COLUMNS FROM `{$new_table}`" );
				$new_cols_error    = ! empty( $wpdb->last_error );

				if ( false === $legacy_cols || $legacy_cols_error || empty( $legacy_cols ) ||
				     false === $new_cols || $new_cols_error || empty( $new_cols ) ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'error',
						"Could not inspect columns for legacy migration between '{$legacy_table}' and '{$new_table}'. Legacy table preserved.",
						array(
							'legacy_table' => $legacy_table,
							'new_table'    => $new_table,
							'db_error'     => $wpdb->last_error,
						)
					);
					$all_successful = false;
					continue;
				}

				$common_cols = array_values( array_intersect( $legacy_cols, $new_cols ) );
				if ( empty( $common_cols ) ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'error',
						"No matching columns found between '{$legacy_table}' and '{$new_table}'. Legacy table preserved.",
						array(
							'legacy_table' => $legacy_table,
							'new_table'    => $new_table,
						)
					);
					$all_successful = false;
					continue;
				}

				// Query legacy row count and validate query outcome.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$raw_legacy_count = $wpdb->get_var( "SELECT COUNT(*) FROM `{$legacy_table}`" );

				if ( null === $raw_legacy_count || false === $raw_legacy_count || ! empty( $wpdb->last_error ) || ! is_numeric( $raw_legacy_count ) ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'error',
						"Failed to determine row count for legacy table '{$legacy_table}'. Database query failed. Legacy table preserved.",
						array(
							'legacy_table' => $legacy_table,
							'db_error'     => $wpdb->last_error,
						)
					);
					$all_successful = false;
					continue;
				}

				$legacy_count = (int) $raw_legacy_count;

				if ( $legacy_count > 0 ) {
					$raw_cols = implode( '`, `', array_map( 'sanitize_key', $common_cols ) );
					$cols_sql = function_exists( 'esc_sql' ) ? \esc_sql( $raw_cols ) : $raw_cols;

					// Copy rows from legacy table ignoring existing duplicate keys in destination.
					// Existing destination records take precedence and are preserved intact.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Column names sanitized via sanitize_key and backticked.
					$copy_res = $wpdb->query( "INSERT IGNORE INTO `{$new_table}` (`{$cols_sql}`) SELECT `{$cols_sql}` FROM `{$legacy_table}`" );

					if ( false === $copy_res || ! empty( $wpdb->last_error ) ) {
						\Revenuza\RevenueAutomation\Support\Logger::log(
							'error',
							"Failed to copy data from legacy table '{$legacy_table}' to '{$new_table}'. Legacy table preserved.",
							array(
								'legacy_table' => $legacy_table,
								'new_table'    => $new_table,
								'db_error'     => $wpdb->last_error,
							)
						);
						$all_successful = false;
						continue;
					}

					// Verify copy outcome before allowing destructive cleanup.
					$copy_verified = true;

					if ( in_array( 'id', $common_cols, true ) ) {
						// 1. Missing rows check: Ensure every legacy record ID exists in destination.
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$raw_missing = $wpdb->get_var( "SELECT COUNT(*) FROM `{$legacy_table}` l LEFT JOIN `{$new_table}` n ON l.id = n.id WHERE n.id IS NULL" );

						if ( null === $raw_missing || false === $raw_missing || ! empty( $wpdb->last_error ) || ! is_numeric( $raw_missing ) ) {
							\Revenuza\RevenueAutomation\Support\Logger::log(
								'error',
								"Missing-row verification query failed for '{$legacy_table}'. Legacy table preserved.",
								array(
									'legacy_table' => $legacy_table,
									'new_table'    => $new_table,
									'db_error'     => $wpdb->last_error,
								)
							);
							$copy_verified = false;
						} else {
							$missing_rows = (int) $raw_missing;
							if ( $missing_rows > 0 ) {
								\Revenuza\RevenueAutomation\Support\Logger::log(
									'error',
									"Verification failed: {$missing_rows} legacy row(s) missing from destination table '{$new_table}'. Destructive cleanup aborted; legacy table preserved.",
									array(
										'legacy_table' => $legacy_table,
										'new_table'    => $new_table,
										'missing_rows' => $missing_rows,
									)
								);
								$copy_verified = false;
							}
						}

						// 2. Conflict check: Distinguish genuinely migrated records from conflicting records.
						// If legacy and destination share an ID, verify that all shared column values match.
						// If any column values differ, destination data is preserved per policy, but the legacy table
						// MUST NOT be dropped to prevent silent data loss of conflicting legacy records.
						if ( $copy_verified ) {
							$diff_conditions = array();
							foreach ( $common_cols as $col ) {
								if ( 'id' === $col ) {
									continue;
								}
								$escaped_col       = sanitize_key( $col );
								$diff_conditions[] = "NOT (l.`{$escaped_col}` <=> n.`{$escaped_col}`)";
							}

							if ( ! empty( $diff_conditions ) ) {
								$diff_sql = implode( ' OR ', $diff_conditions );
								// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Column names sanitized via sanitize_key and backticked.
								$raw_conflicts = $wpdb->get_var( "SELECT COUNT(*) FROM `{$legacy_table}` l INNER JOIN `{$new_table}` n ON l.id = n.id WHERE ({$diff_sql})" );

								if ( null === $raw_conflicts || false === $raw_conflicts || ! empty( $wpdb->last_error ) || ! is_numeric( $raw_conflicts ) ) {
									\Revenuza\RevenueAutomation\Support\Logger::log(
										'error',
										"Conflict verification query failed between '{$legacy_table}' and '{$new_table}'. Legacy table preserved.",
										array(
											'legacy_table' => $legacy_table,
											'new_table'    => $new_table,
											'db_error'     => $wpdb->last_error,
										)
									);
									$copy_verified = false;
								} else {
									$conflict_count = (int) $raw_conflicts;
									if ( $conflict_count > 0 ) {
										\Revenuza\RevenueAutomation\Support\Logger::log(
											'error',
											"Unresolved data conflict detected between legacy table '{$legacy_table}' and destination table '{$new_table}': {$conflict_count} record(s) share IDs but contain conflicting data. Destination records preserved; legacy table preserved to prevent data loss.",
											array(
												'legacy_table'   => $legacy_table,
												'new_table'      => $new_table,
												'conflict_count' => $conflict_count,
											)
										);
										$copy_verified = false;
									}
								}
							}
						}
					}

					// 3. Destination row count check: Valid destination count must be at least legacy count.
					if ( $copy_verified ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$raw_new_count = $wpdb->get_var( "SELECT COUNT(*) FROM `{$new_table}`" );

						if ( null === $raw_new_count || false === $raw_new_count || ! empty( $wpdb->last_error ) || ! is_numeric( $raw_new_count ) ) {
							\Revenuza\RevenueAutomation\Support\Logger::log(
								'error',
								"Failed to determine destination row count for '{$new_table}'. Database query failed. Legacy table preserved.",
								array(
									'new_table' => $new_table,
									'db_error'  => $wpdb->last_error,
								)
							);
							$copy_verified = false;
						} else {
							$new_count = (int) $raw_new_count;
							if ( $new_count < $legacy_count ) {
								\Revenuza\RevenueAutomation\Support\Logger::log(
									'error',
									"Verification failed: destination table '{$new_table}' count ({$new_count}) is less than legacy table '{$legacy_table}' count ({$legacy_count}). Destructive cleanup aborted; legacy table preserved.",
									array(
										'legacy_table' => $legacy_table,
										'new_table'    => $new_table,
										'legacy_count' => $legacy_count,
										'new_count'    => $new_count,
									)
								);
								$copy_verified = false;
							}
						}
					}

					if ( ! $copy_verified ) {
						$all_successful = false;
						continue;
					}
				}

				// Only drop legacy table when copy is verified or legacy table was verified empty.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$drop_res = $wpdb->query( "DROP TABLE IF EXISTS `{$legacy_table}`" );
				if ( false === $drop_res || ! empty( $wpdb->last_error ) ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'warning',
						"Could not drop legacy table '{$legacy_table}' after successful migration.",
						array(
							'legacy_table' => $legacy_table,
							'db_error'     => $wpdb->last_error,
						)
					);
				}
			}
		}

		return $all_successful;
	}

	/**
	 * Migrate legacy wwa_* options to revenuza_* options without overwriting newer settings.
	 *
	 * @return bool True if all options were migrated successfully, false otherwise.
	 */
	public static function migrate_legacy_options(): bool {
		$all_successful = true;

		$option_map = array(
			'wwa_store_name'                   => 'revenuza_store_name',
			'wwa_default_country'              => 'revenuza_default_country',
			'wwa_default_language'             => 'revenuza_default_language',
			'wwa_logging_level'                => 'revenuza_logging_level',
			'wwa_delete_data_on_uninstall'     => 'revenuza_delete_data_on_uninstall',
			'wwa_onboarding_completed'         => 'revenuza_onboarding_completed',
			'wwa_data_retention_days'          => 'revenuza_data_retention_days',
			'wwa_consent_required'             => 'revenuza_consent_required',
			'wwa_plugin_version'               => 'revenuza_plugin_version',
			'wwa_db_version'                   => 'revenuza_db_version',
			'wwa_whatsapp_api_mode'            => 'revenuza_whatsapp_api_mode',
			'wwa_whatsapp_access_token_enc'    => 'revenuza_whatsapp_access_token_enc',
			'wwa_whatsapp_waba_id'             => 'revenuza_whatsapp_waba_id',
			'wwa_whatsapp_phone_number_id'     => 'revenuza_whatsapp_phone_number_id',
			'wwa_whatsapp_connection_status'   => 'revenuza_whatsapp_connection_status',
			'wwa_whatsapp_waba_name'           => 'revenuza_whatsapp_waba_name',
			'wwa_whatsapp_phone_display'       => 'revenuza_whatsapp_phone_display',
			'wwa_whatsapp_phone_verified_name' => 'revenuza_whatsapp_phone_verified_name',
			'wwa_whatsapp_last_verified_at'    => 'revenuza_whatsapp_last_verified_at',
			'wwa_whatsapp_last_error_code'     => 'revenuza_whatsapp_last_error_code',
			'wwa_whatsapp_last_error'          => 'revenuza_whatsapp_last_error',
			'wwa_order_notifications_enabled'  => 'revenuza_order_notifications_enabled',
			'wwa_order_notification_events'    => 'revenuza_order_notification_events',
			'wwa_abandoned_cart_enabled'       => 'revenuza_abandoned_cart_enabled',
			'wwa_abandonment_timeout'          => 'revenuza_abandonment_timeout',
			'wwa_cart_expiration_hours'        => 'revenuza_cart_expiration_hours',
			'wwa_payment_recovery_enabled'     => 'revenuza_payment_recovery_enabled',
			'wwa_payment_recovery_max_attempts' => 'revenuza_payment_recovery_max_attempts',
			'wwa_cod_verification_enabled'     => 'revenuza_cod_verification_enabled',
			'wwa_cod_verification_template_id' => 'revenuza_cod_verification_template_id',
			'wwa_cod_reminder_enabled'         => 'revenuza_cod_reminder_enabled',
			'wwa_cod_reminder_delay'           => 'revenuza_cod_reminder_delay',
			'wwa_cod_expiration_hours'         => 'revenuza_cod_expiration_hours',
			'wwa_cod_on_confirm_action'        => 'revenuza_cod_on_confirm_action',
			'wwa_cod_on_decline_action'        => 'revenuza_cod_on_decline_action',
			'wwa_campaign_batch_size'          => 'revenuza_campaign_batch_size',
			'wwa_campaign_batch_delay'         => 'revenuza_campaign_batch_delay',
		);

		for ( $step = 1; $step <= 10; $step++ ) {
			$option_map[ "wwa_cart_recovery_step_{$step}_enabled" ]             = "revenuza_cart_recovery_step_{$step}_enabled";
			$option_map[ "wwa_cart_recovery_step_{$step}_delay" ]               = "revenuza_cart_recovery_step_{$step}_delay";
			$option_map[ "wwa_cart_recovery_step_{$step}_template_id" ]         = "revenuza_cart_recovery_step_{$step}_template_id";
			$option_map[ "wwa_cart_recovery_step_{$step}_coupon_enabled" ]      = "revenuza_cart_recovery_step_{$step}_coupon_enabled";
			$option_map[ "wwa_cart_recovery_step_{$step}_coupon_type" ]         = "revenuza_cart_recovery_step_{$step}_coupon_type";
			$option_map[ "wwa_cart_recovery_step_{$step}_coupon_amount" ]       = "revenuza_cart_recovery_step_{$step}_coupon_amount";
			$option_map[ "wwa_cart_recovery_step_{$step}_coupon_expiry_hours" ] = "revenuza_cart_recovery_step_{$step}_coupon_expiry_hours";

			$option_map[ "wwa_payment_recovery_step_{$step}_enabled" ]          = "revenuza_payment_recovery_step_{$step}_enabled";
			$option_map[ "wwa_payment_recovery_step_{$step}_delay" ]            = "revenuza_payment_recovery_step_{$step}_delay";
			$option_map[ "wwa_payment_recovery_step_{$step}_template_id" ]      = "revenuza_payment_recovery_step_{$step}_template_id";
		}

		foreach ( $option_map as $legacy_key => $new_key ) {
			$legacy_val = get_option( $legacy_key, null );
			if ( null !== $legacy_val ) {
				$new_val = get_option( $new_key, null );
				if ( null === $new_val ) {
					$updated = update_option( $new_key, $legacy_val );
					if ( false === $updated && get_option( $new_key, null ) === null ) {
						\Revenuza\RevenueAutomation\Support\Logger::log(
							'error',
							"Failed to update option '{$new_key}' from legacy '{$legacy_key}'. Legacy option preserved.",
							array( 'legacy_key' => $legacy_key, 'new_key' => $new_key )
						);
						$all_successful = false;
						continue;
					}
				}
				delete_option( $legacy_key );
			}
		}

		return $all_successful;
	}

	/**
	 * Migrate legacy metadata keys in postmeta and usermeta.
	 *
	 * @return bool True if all metadata queries executed without failure, false otherwise.
	 */
	public static function migrate_legacy_metadata(): bool {
		global $wpdb;

		$all_successful = true;

		$meta_map = array(
			'_wwa_whatsapp_consent'           => '_revenuza_whatsapp_consent',
			'_wwa_whatsapp_consent_timestamp' => '_revenuza_whatsapp_consent_timestamp',
			'_wwa_whatsapp_consent_source'    => '_revenuza_whatsapp_consent_source',
			'_wwa_marketing_opt_out'          => '_revenuza_marketing_opt_out',
			'_wwa_cart_id'                    => '_revenuza_cart_id',
			'_wwa_generated_coupon'           => '_revenuza_generated_coupon',
			'_wwa_refund_amount'              => '_revenuza_refund_amount',
			'_wwa_refund_reason'              => '_revenuza_refund_reason',
		);

		foreach ( $meta_map as $old_key => $new_key ) {
			if ( ! empty( $wpdb->postmeta ) ) {
				// Delete stale old key if new key is already set on the order/post.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$del_post = $wpdb->query(
					$wpdb->prepare(
						"DELETE old FROM {$wpdb->postmeta} old
						 INNER JOIN {$wpdb->postmeta} new ON old.post_id = new.post_id AND new.meta_key = %s
						 WHERE old.meta_key = %s",
						$new_key,
						$old_key
					)
				);
				if ( false === $del_post || ! empty( $wpdb->last_error ) ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'error',
						"Failed to clean up legacy postmeta key '{$old_key}'.",
						array( 'old_key' => $old_key, 'new_key' => $new_key, 'db_error' => $wpdb->last_error )
					);
					$all_successful = false;
				}

				// Update remaining old keys to the new distinctive prefix.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$upd_post = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
						$new_key,
						$old_key
					)
				);
				if ( false === $upd_post || ! empty( $wpdb->last_error ) ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'error',
						"Failed to migrate legacy postmeta key '{$old_key}' to '{$new_key}'.",
						array( 'old_key' => $old_key, 'new_key' => $new_key, 'db_error' => $wpdb->last_error )
					);
					$all_successful = false;
				}
			}

			if ( ! empty( $wpdb->usermeta ) ) {
				// Delete stale old key if new key is already set on the user account.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$del_user = $wpdb->query(
					$wpdb->prepare(
						"DELETE old FROM {$wpdb->usermeta} old
						 INNER JOIN {$wpdb->usermeta} new ON old.user_id = new.user_id AND new.meta_key = %s
						 WHERE old.meta_key = %s",
						$new_key,
						$old_key
					)
				);
				if ( false === $del_user || ! empty( $wpdb->last_error ) ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'error',
						"Failed to clean up legacy usermeta key '{$old_key}'.",
						array( 'old_key' => $old_key, 'new_key' => $new_key, 'db_error' => $wpdb->last_error )
					);
					$all_successful = false;
				}

				// Update remaining old keys to the new distinctive prefix.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$upd_user = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->usermeta} SET meta_key = %s WHERE meta_key = %s",
						$new_key,
						$old_key
					)
				);
				if ( false === $upd_user || ! empty( $wpdb->last_error ) ) {
					\Revenuza\RevenueAutomation\Support\Logger::log(
						'error',
						"Failed to migrate legacy usermeta key '{$old_key}' to '{$new_key}'.",
						array( 'old_key' => $old_key, 'new_key' => $new_key, 'db_error' => $wpdb->last_error )
					);
					$all_successful = false;
				}
			}
		}

		return $all_successful;
	}

	/**
	 * Migrate pending Action Scheduler actions from legacy wwa hooks to revenuza hooks.
	 *
	 * @return bool True if scheduled action migration succeeded, false otherwise.
	 */
	public static function migrate_legacy_scheduled_actions(): bool {
		global $wpdb;

		$all_successful = true;

		$as_actions_table = $wpdb->prefix . 'actionscheduler_actions';
		$found            = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $as_actions_table ) );

		if ( ! empty( $wpdb->last_error ) ) {
			\Revenuza\RevenueAutomation\Support\Logger::log(
				'error',
				"Database error checking Action Scheduler table '{$as_actions_table}'.",
				array( 'db_error' => $wpdb->last_error )
			);
			return false;
		}

		if ( $found !== $as_actions_table ) {
			return true;
		}

		$hooks_map = array(
			'wwa_check_abandoned_cart'  => 'revenuza_check_abandoned_cart',
			'wwa_send_cart_recovery'    => 'revenuza_send_cart_recovery',
			'wwa_send_payment_recovery' => 'revenuza_send_payment_recovery',
			'wwa_send_cod_verification' => 'revenuza_send_cod_verification',
			'wwa_send_cod_reminder'     => 'revenuza_send_cod_reminder',
			'wwa_check_cod_expiration'  => 'revenuza_check_cod_expiration',
			'wwa_send_message'          => 'revenuza_send_message',
		);

		foreach ( $hooks_map as $old_hook => $new_hook ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$res = $wpdb->query(
				$wpdb->prepare(
					"UPDATE `{$wpdb->prefix}actionscheduler_actions` SET hook = %s WHERE hook = %s AND status IN ('pending', 'in-progress')",
					$new_hook,
					$old_hook
				)
			);
			if ( false === $res || ! empty( $wpdb->last_error ) ) {
				\Revenuza\RevenueAutomation\Support\Logger::log(
					'error',
					"Failed to migrate scheduled action hook from '{$old_hook}' to '{$new_hook}'.",
					array( 'error' => $wpdb->last_error )
				);
				$all_successful = false;
			}
		}

		$as_groups_table = $wpdb->prefix . 'actionscheduler_groups';
		$group_found     = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $as_groups_table ) );
		if ( ! empty( $wpdb->last_error ) ) {
			\Revenuza\RevenueAutomation\Support\Logger::log(
				'error',
				"Database error checking Action Scheduler groups table '{$as_groups_table}'.",
				array( 'db_error' => $wpdb->last_error )
			);
			return false;
		}
		if ( $group_found === $as_groups_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$res = $wpdb->query(
				$wpdb->prepare(
					"UPDATE `{$wpdb->prefix}actionscheduler_groups` SET slug = %s WHERE slug = %s",
					'revenuza',
					'wwa'
				)
			);
			if ( false === $res || ! empty( $wpdb->last_error ) ) {
				\Revenuza\RevenueAutomation\Support\Logger::log(
					'error',
					"Failed to migrate scheduled action group slug from 'wwa' to 'revenuza'.",
					array( 'error' => $wpdb->last_error )
				);
				$all_successful = false;
			}
		}

		return $all_successful;
	}

	/**
	 * Verify that all required tables and indexes exist.
	 *
	 * @return bool
	 */
	public static function verify_installation(): bool {
		global $wpdb;

		if ( ! self::tables_exist() ) {
			return false;
		}

		// Verify composite unique index on revenuza_templates table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$indexes = $wpdb->get_results( "SHOW INDEX FROM `{$wpdb->prefix}revenuza_templates`", ARRAY_A );

		if ( false === $indexes || ! empty( $wpdb->last_error ) || ! is_array( $indexes ) ) {
			return false;
		}

		$index_exists = false;
		foreach ( $indexes as $idx ) {
			if ( ( $idx['Key_name'] ?? '' ) === 'template_name_language_waba' ) {
				$index_exists = true;
				break;
			}
		}

		return $index_exists;
	}

	/**
	 * Drop all plugin tables.
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}revenuza_messages, {$wpdb->prefix}revenuza_abandoned_carts, {$wpdb->prefix}revenuza_automations, {$wpdb->prefix}revenuza_automation_logs, {$wpdb->prefix}revenuza_templates, {$wpdb->prefix}revenuza_revenue, {$wpdb->prefix}revenuza_cod_verifications, {$wpdb->prefix}revenuza_campaigns, {$wpdb->prefix}wwa_messages, {$wpdb->prefix}wwa_abandoned_carts, {$wpdb->prefix}wwa_automations, {$wpdb->prefix}wwa_automation_logs, {$wpdb->prefix}wwa_templates, {$wpdb->prefix}wwa_revenue, {$wpdb->prefix}wwa_cod_verifications, {$wpdb->prefix}wwa_campaigns" );

		delete_option( 'revenuza_db_version' );
		delete_option( 'wwa_db_version' );
	}

	/**
	 * Check whether all plugin tables exist.
	 *
	 * @return bool
	 */
	public static function tables_exist(): bool {
		global $wpdb;

		foreach ( self::TABLE_SUFFIXES as $suffix ) {
			$table_name = $wpdb->prefix . 'revenuza_' . $suffix;
			$found      = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );

			if ( ! empty( $wpdb->last_error ) || $found !== $table_name ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get the installed database version.
	 *
	 * @return string
	 */
	public static function get_installed_version(): string {
		return (string) get_option( 'revenuza_db_version', '' );
	}
}
