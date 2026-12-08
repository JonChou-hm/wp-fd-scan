<?php
/**
 * Schema migrations (docs/redevelopment/PLAN.md §7.5).
 *
 * Runs once per schema version, before 1.x's DBUpdates and before any settings are read.
 * Rules:
 * - The 1.x option, attribute options, term meta and product meta are never rewritten. Pro 1.1.x
 *   (rollback) and the free plugin keep reading them byte for byte.
 * - New settings live in their own option and are derived from the 1.x values until saved
 *   (Settings\Schema), so nothing has to be copied here.
 * - Every run is recorded in `smart_swatches_migration_log`.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Migration;

use ShapedPlugin\SmartSwatches\Settings\InstallProfile;
use ShapedPlugin\SmartSwatches\Settings\Repository;
use ShapedPlugin\SmartSwatches\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migration runner.
 */
final class Migrator {

	/**
	 * Lock option (added atomically, so only one request migrates).
	 */
	const LOCK = 'smart_swatches_pro_migration_lock';

	/**
	 * Snapshot of the 1.x data taken before the first 2.0 run.
	 */
	const BACKUP = 'smart_swatches_pro_backup_1x';

	/**
	 * Run log.
	 */
	const LOG = 'smart_swatches_migration_log';

	/**
	 * Locks older than this are considered stale (a request that died mid-migration).
	 */
	const LOCK_TTL = 300;

	/**
	 * Migrate when the stored schema is older than the code.
	 *
	 * @return bool Whether a migration ran.
	 */
	public static function maybe_run() {
		$meta = get_option( Schema::META_OPTION );
		if ( is_array( $meta ) && isset( $meta['version'] ) && version_compare( $meta['version'], Schema::VERSION, '>=' ) ) {
			return false;
		}
		if ( ! self::lock() ) {
			return false;
		}

		try {
			( new self() )->run( is_array( $meta ) ? $meta : array() );
		} finally {
			delete_option( self::LOCK );
		}
		return true;
	}

	/**
	 * Acquire the lock.
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		$since = (int) get_option( self::LOCK );
		if ( $since && ( time() - $since ) > self::LOCK_TTL ) {
			// Take over a stale lock by deleting and re-adding it: updating it with a different
			// autoload value leaves a stale cached copy on WordPress 6.2.
			delete_option( self::LOCK );
			return add_option( self::LOCK, time(), '', false );
		}
		return false;
	}

	/**
	 * The 2.0.0 step.
	 *
	 * @param array $meta Previous schema meta (empty on the first run).
	 */
	private function run( array $meta ) {
		$entry = array(
			'schema' => Schema::VERSION,
			'from'   => isset( $meta['version'] ) ? $meta['version'] : $this->installed_version(),
			'time'   => time(),
			'notes'  => array(),
		);

		// 1. Profile: decided once, before 1.x DBUpdates stamps a version option on every install.
		$profile          = isset( $meta['profile'] ) ? $meta['profile'] : InstallProfile::detect();
		$entry['profile'] = $profile;
		// The 1.x steps run once, on a store's first 2.0 run when it holds 1.x data: never on a fresh
		// install, nor on later schema updates of a store that is already on 2.0.
		$from_1x = InstallProfile::UPGRADED === $profile && ! isset( $meta['version'] );

		// 2. Backup of everything 1.x stores at option level (term/product meta are never written).
		if ( $from_1x && false === get_option( self::BACKUP ) ) {
			add_option( self::BACKUP, $this->snapshot(), '', false );
			$entry['notes'][] = 'Backed up 1.x settings to ' . self::BACKUP . '.';
		}

		// 3. Junk 1.x wrote when attributes were created or updated outside the Attributes screen.
		$removed = $this->remove_stray_attribute_options();
		if ( $removed ) {
			$entry['notes'][] = sprintf( 'Removed %d stray attribute option(s) left by 1.x.', $removed );
		}

		// 4. New settings option exists from now on (empty: values are derived until saved).
		if ( false === get_option( Schema::OPTION ) ) {
			add_option( Schema::OPTION, array() );
		}

		// 5. Record what an upgraded store keeps from 1.x without a visible setting (PLAN §6.4).
		if ( $from_1x ) {
			$entry['notes'] = array_merge( $entry['notes'], $this->legacy_notes() );
		}

		update_option(
			Schema::META_OPTION,
			array_merge(
				$meta,
				array(
					'version'     => Schema::VERSION,
					'profile'     => $profile,
					'migrated_at' => time(),
					'from'        => $entry['from'],
				)
			)
		);

		$log   = get_option( self::LOG, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = $entry;
		update_option( self::LOG, array_slice( $log, -20 ), false );
		Repository::flush();
	}

	/**
	 * Pro version that wrote the data, if known.
	 *
	 * @return string
	 */
	private function installed_version() {
		$version = get_option( 'smart_swatches_pro_version' );
		if ( $version ) {
			return (string) $version;
		}
		$free = get_option( 'smart_swatches_version' );
		return $free ? 'free-' . $free : '';
	}

	/**
	 * Delete options 1.x wrote by mistake when attributes were saved through REST/CLI/imports:
	 * `smart_swatches_smart_swatches_attr` (no id) and `…_attr_{id}_{id}…` (one instance appended
	 * every new id to its option name). Real per-attribute options (`…_attr_{id}`) are kept.
	 *
	 * @return int Number of options removed.
	 */
	private function remove_stray_attribute_options() {
		global $wpdb;

		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'smart\\_swatches\\_smart\\_swatches\\_attr%'"
		);
		$count = 0;
		foreach ( $names as $name ) {
			if ( 'smart_swatches_smart_swatches_attr' === $name || preg_match( '/^smart_swatches_smart_swatches_attr_\d+(_\d+)+$/', $name ) ) {
				delete_option( $name );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Raw copies of the 1.x options (settings, legacy pre-1.1.0 option, attribute options).
	 *
	 * @return array
	 */
	private function snapshot() {
		global $wpdb;

		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT option_name FROM {$wpdb->options}
			WHERE option_name IN ('smart_swatches_ssp_settings', 'ssp_settings')
			OR option_name LIKE 'smart\\_swatches\\_smart\\_swatches\\_attr\\_%'
			OR option_name LIKE 'smart\\_swatches\\_attr\\_%'"
		);

		$options = array();
		foreach ( $names as $name ) {
			$options[ $name ] = get_option( $name );
		}

		return array(
			'taken_at' => time(),
			'version'  => $this->installed_version(),
			'options'  => $options,
		);
	}

	/**
	 * Plain-language notes about 1.x behaviour this store keeps.
	 *
	 * @return string[]
	 */
	private function legacy_notes() {
		$settings = ( new Repository() )->legacy_view();
		$notes    = array();
		$on       = static function ( $value ) {
			return ! empty( $value ) && '0' !== $value;
		};

		if ( $on( $settings['catalog_mode'] ) ) {
			$notes[] = 'Catalog mode is on: shop cards keep using the 1.x catalog rules.';
			if ( $on( $settings['catalog_mode_hide_price'] ) ) {
				$notes[] = 'Prices stay hidden on shop cards (1.x catalog option).';
			}
			if ( $on( $settings['catalog_mode_hide_add_to_cart'] ) ) {
				$notes[] = 'Add to cart stays hidden on shop cards (1.x catalog option).';
			}
		}
		if ( $on( $settings['check_global_size'] ) ) {
			$notes[] = 'Swatch Global Size keeps overriding attribute sizes, as in 1.x.';
		}
		$advanced = is_array( $settings['advanced_tabbed'] ) ? $settings['advanced_tabbed'] : array();
		if ( ! empty( $advanced['disable_style'] ) && '0' !== $advanced['disable_style'] ) {
			$notes[] = '"Disable Plugin Default Stylesheet" was ticked but never worked in 1.x; it stays off.';
		}
		if ( ! empty( $advanced['clean_data'] ) && '0' !== $advanced['clean_data'] ) {
			$notes[] = '"Clean-up Data on Deletion" was ticked but never worked in 1.x; it stays off until confirmed again.';
		}

		return $notes;
	}
}
