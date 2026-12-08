<?php
namespace Attic\Scan\Rules;

use Attic\Inventory\Installed;
use Attic\Inventory\PrefixMap;
use Attic\Scan\Cursor;
use Attic\Scan\Finding;
use Attic\Support\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Scheduled hooks with no registered callback.
 *
 * Timing trap: callbacks register on plugins_loaded/init and many register
 * conditionally (frontend/REST/admin only). A bare has_action() negative is
 * therefore never high confidence on its own — it is promoted to high only
 * when the hook's prefix attributes to a plugin absent from disk entirely.
 */
final class GhostCron implements Rule {

	private const CHUNK = 500;

	/** Core maintenance hooks; never flagged. */
	private const PROTECTED_HOOKS = [
		'wp_version_check', 'wp_update_plugins', 'wp_update_themes',
		'wp_scheduled_delete', 'wp_scheduled_auto_draft_delete',
		'recovery_mode_clean_expired_keys', 'wp_site_health_scheduled_check',
		'wp_privacy_delete_old_export_files', 'wp_update_user_counts',
		'wp_update_comment_type', 'delete_expired_transients',
	];

	public function id(): string {
		return 'ghost_cron';
	}

	public function label(): string {
		return __( 'Ghost cron events', 'attic-safe-database-audit' );
	}

	public function target_type(): string {
		return Finding::TYPE_CRON;
	}

	public static function is_protected( string $hook ): bool {
		if ( in_array( $hook, self::PROTECTED_HOOKS, true ) ) {
			return true;
		}
		return (bool) apply_filters( 'attic_protected_cron_hooks', false, $hook );
	}

	/**
	 * Flatten the cron array into stable [hook => schedule] entries.
	 *
	 * @return array<string,array{next_run:int,args:array}>
	 */
	public static function scheduled_hooks(): array {
		$flat = [];
		foreach ( _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks as $hook => $instances ) {
				foreach ( $instances as $instance ) {
					$flat[ $hook ] ??= [
						'next_run' => (int) $timestamp,
						'args'     => $instance['args'] ?? [],
					];
					$flat[ $hook ]['count'] = ( $flat[ $hook ]['count'] ?? 0 ) + 1;
				}
			}
		}
		ksort( $flat );
		return $flat;
	}

	public function batch( Cursor $cursor ): array {
		$hooks  = self::scheduled_hooks();
		$names  = array_keys( $hooks );
		$offset = $cursor->stat( 'offset', 0 );

		if ( 0 === $offset ) {
			Log::add( 'info', sprintf(
				/* translators: %d: number of cron hooks */
				__( 'Scanning %d scheduled cron hooks…', 'attic-safe-database-audit' ),
				count( $names )
			) );
		}

		$slice = array_slice( $names, $offset, self::CHUNK + 1, false );
		$has_more = count( $slice ) > self::CHUNK;
		$slice    = array_slice( $slice, 0, self::CHUNK );

		$installed = Installed::instance();

		$findings = [];

		foreach ( $slice as $hook ) {
			if ( self::is_protected( $hook ) || has_action( $hook ) ) {
				continue;
			}

			$attributed = null;
			foreach ( \Attic\Inventory\PrefixMap::load()->entries() as $entry ) {
				foreach ( (array) ( $entry['cron'] ?? [] ) as $prefix ) {
					if ( '' !== $prefix && 0 === strncmp( $hook, $prefix, strlen( $prefix ) ) ) {
						$attributed = $entry;
						break 2;
					}
				}
			}

			// High confidence requires attribution to a plugin ABSENT from disk.
			$absent_from_disk = $attributed && ! empty( $attributed['slug'] )
				&& ! $installed->has_plugin_dir( $attributed['slug'] );

			Log::add( 'warn', sprintf(
				/* translators: %s: cron hook name */
				__( 'Flagged: %s (no registered callback)', 'attic-safe-database-audit' ),
				$hook
			) );

			$findings[] = new Finding(
				[
					'rule'             => $this->id(),
					'target_type'      => Finding::TYPE_CRON,
					'target_key'       => $hook,
					'confidence'       => $absent_from_disk ? Finding::CONF_HIGH : Finding::CONF_REVIEW,
					'attributed_slug'  => $attributed['slug'] ?? null,
					'attributed_state' => $absent_from_disk ? 'absent' : ( $attributed ? 'installed' : 'unknown' ),
					'evidence'         => [
						'reason'         => 'no_registered_callback',
						'timing_note'    => __( 'Callback registration is contextual; a bare negative stays at review unless the owner is absent from disk.', 'attic-safe-database-audit' ),
						'next_run'       => $hooks[ $hook ]['next_run'],
						'event_count'    => $hooks[ $hook ]['count'] ?? 1,
						'args'           => $hooks[ $hook ]['args'],
						'reference_scan' => 'pending',
					],
				]
			);
		}

		$new_cursor = new Cursor(
			0,
			! $has_more,
			array_merge( $cursor->stats(), [
				'offset'   => $offset + count( $slice ),
				'checked'  => $cursor->stat( 'checked', 0 ) + count( $slice ),
				'total'    => count( $names ),
			] )
		);

		if ( ! $has_more ) {
			Log::add( 'info', sprintf(
				/* translators: %d: number of flagged hooks */
				__( 'Cron scan complete: %d ghost hooks found.', 'attic-safe-database-audit' ),
				count( $findings )
			) );
		}

		return [ $findings, $new_cursor ];
	}
}
