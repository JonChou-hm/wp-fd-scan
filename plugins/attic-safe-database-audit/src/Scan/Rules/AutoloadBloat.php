<?php
namespace Attic\Scan\Rules;

use Attic\Scan\Cursor;
use Attic\Scan\Finding;
use Attic\Support\Log;
use Attic\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class AutoloadBloat implements Rule {

	private const CHUNK = 500;

	/** Options core itself always needs; never flagged. */
	private const PROTECTED_OPTIONS = [
		'siteurl', 'home', 'blogname', 'blogdescription', 'admin_email',
		'active_plugins', 'db_version', 'cron', 'rewrite_rules',
		'wp_user_roles', 'template', 'stylesheet', 'start_of_week',
	];

	public function id(): string {
		return 'autoload_bloat';
	}

	public function label(): string {
		return __( 'Autoloaded option bloat', 'attic-safe-database-audit' );
	}

	public function target_type(): string {
		return Finding::TYPE_OPTION;
	}

	public static function is_protected( string $option_name ): bool {
		if ( in_array( $option_name, self::PROTECTED_OPTIONS, true ) ) {
			return true;
		}
		if ( in_array( $option_name, Settings::load()->custom_protected_options(), true ) ) {
			return true;
		}
		return (bool) apply_filters( 'attic_protected_options', false, $option_name );
	}

	public function batch( Cursor $cursor ): array {
		global $wpdb;

		$settings = Settings::load();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keyset scan is the product; results are unique per scan and not cacheable.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_id, option_name, LENGTH(option_value) AS sz
				FROM {$wpdb->options}
				WHERE autoload IN ('yes','on','auto','auto-on')
					AND option_id > %d
				ORDER BY option_id ASC
				LIMIT %d",
				$cursor->last_id,
				self::CHUNK + 1
			)
		);

		if ( ! is_array( $rows ) ) {
			if ( $cursor->last_id === 0 ) {
				Log::add( 'info', __( 'No autoloaded options found.', 'attic-safe-database-audit' ) );
			}
			return [ [], $cursor->mark_done() ];
		}

		if ( $cursor->last_id === 0 ) {
			Log::add( 'info', __( 'Scanning autoloaded options…', 'attic-safe-database-audit' ) );
		}

		$has_more   = count( $rows ) > self::CHUNK;
		$rows       = array_slice( $rows, 0, self::CHUNK );

		$total_bytes   = $cursor->stat( 'total_bytes', 0 ) + 0;
		$total_count   = $cursor->stat( 'total_count', 0 ) + 0;
		$max_option_id = $cursor->stat( 'max_option_id', 0 );

		$findings    = [];
		$floor       = $settings->autoload_size_floor();

		foreach ( $rows as $row ) {
			$total_bytes += (int) $row->sz;
			$total_count += 1;
			$max_option_id = max( $max_option_id, (int) $row->option_id );

			if ( (int) $row->sz < $floor ) {
				continue;
			}

			if ( self::is_protected( $row->option_name ) ) {
				continue;
			}

			Log::add( 'warn', sprintf(
				/* translators: 1: option name, 2: human-readable size */
				__( 'Flagged: %1$s (%2$s)', 'attic-safe-database-audit' ),
				$row->option_name,
				size_format( (int) $row->sz )
			) );

			$findings[] = new Finding(
				[
					'rule'        => $this->id(),
					'target_type' => Finding::TYPE_OPTION,
					'target_key'  => $row->option_name,
					'size_bytes'  => (int) $row->sz,
					'confidence'  => Finding::CONF_REVIEW,
					'evidence'    => [
						'reason'           => 'size_above_floor',
						'floor_bytes'      => $floor,
						'reference_scan'   => 'pending',
						'reference_note'   => __( 'Code references have not been checked yet; confidence stays at review until reference scanning runs.', 'attic-safe-database-audit' ),
						'tracked_requests' => null,
					],
				]
			);
		}

		if ( ! $has_more ) {
			Log::add( 'info', sprintf(
				/* translators: 1: flagged count, 2: total scanned */
				__( 'Autoload scan complete: %1$d flagged out of %2$d options checked.', 'attic-safe-database-audit' ),
				count( $findings ),
				$total_count
			) );
		}

		$new_cursor = new Cursor(
			$max_option_id,
			! $has_more,
			array_merge( $cursor->stats(), [
				'total_bytes'   => $total_bytes,
				'total_count'   => $total_count,
				'max_option_id' => $max_option_id,
			] )
		);

		return [ $findings, $new_cursor ];
	}
}
