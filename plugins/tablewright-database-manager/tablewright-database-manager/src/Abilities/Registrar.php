<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Abilities;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Dataset;
use Tablewright\DatabaseManager\Growth\Snapshots;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Settings;
use Tablewright\DatabaseManager\Trash\Trash;

/**
 * Read-only abilities for AI assistants (WordPress 6.9+). Off until the owner turns them on.
 *
 * They return names, sizes, owners and dates. Never option values, never trashed payloads.
 * Nothing here can delete, move or change site data. The one write is the scan's own bookkeeping.
 */
final class Registrar {
	public const CATEGORY = 'tablewright-database-manager';

	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'registerCategory' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'registerAbilities' ) );
	}

	public static function available(): bool {
		return function_exists( 'wp_register_ability' );
	}

	/** Setting on and an administrator asking. */
	public static function allowed(): bool {
		return Settings::abilitiesOn() && current_user_can( 'manage_options' );
	}

	public static function registerCategory(): void {
		if ( self::available() && Settings::abilitiesOn() && function_exists( 'wp_register_ability_category' ) ) {
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => __( 'Tablewright Database Manager', 'tablewright-database-manager' ),
					'description' => __( 'Read-only facts about what is using space in this site\'s database.', 'tablewright-database-manager' ),
				)
			);
		}
	}

	public static function registerAbilities(): void {
		if ( ! self::available() || ! Settings::abilitiesOn() ) {
			return;
		}
		$labels  = array(
			'get-summary' => array( __( 'Get a database summary', 'tablewright-database-manager' ), __( 'Database size, autoloaded options size and when the last scan ran.', 'tablewright-database-manager' ) ),
			'list-groups' => array( __( 'List option or table groups', 'tablewright-database-manager' ), __( 'Option or table groups from the last scan, biggest first, with size, owner and a plain recommendation.', 'tablewright-database-manager' ) ),
			'get-group'   => array( __( 'Get one group with its evidence', 'tablewright-database-manager' ), __( 'One group from the last scan with the evidence behind its owner and a few sample names.', 'tablewright-database-manager' ) ),
			'get-growth'  => array( __( 'Get database growth', 'tablewright-database-manager' ), __( 'Daily database and autoload sizes, and what grew between the last two scans.', 'tablewright-database-manager' ) ),
			'list-trash'  => array( __( 'List the trash', 'tablewright-database-manager' ), __( 'What has been moved to the trash, how big it is and when it expires. No stored values.', 'tablewright-database-manager' ) ),
			'start-scan'  => array( __( 'Run or continue a scan', 'tablewright-database-manager' ), __( 'Starts a database scan, or continues one that ran out of time. It only reads. It runs for at most ten seconds per call.', 'tablewright-database-manager' ) ),
		);
		$schemas = Inputs::schemas();
		foreach ( Inputs::NAMES as $short ) {
			wp_register_ability(
				self::CATEGORY . '/' . $short,
				array(
					'label'               => $labels[ $short ][0],
					'description'         => $labels[ $short ][1],
					'category'            => self::CATEGORY,
					'input_schema'        => $schemas[ $short ],
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => static fn( $input = null ): array => self::execute( $short, $input ),
					'permission_callback' => static fn(): bool => self::allowed(),
					'meta'                => array(
						'public'       => true,
						'show_in_rest' => true,
						'annotations'  => array(
							'readonly'    => true,
							'destructive' => false,
							'idempotent'  => 'start-scan' !== $short,
						),
						'mcp'          => array(
							'public' => true,
							'type'   => 'tool',
						),
					),
				)
			);
		}
	}

	/** @return array<string,mixed> */
	public static function execute( string $ability, mixed $input ): array {
		if ( ! self::allowed() ) {
			return self::state( 'forbidden' );
		}
		$in = Inputs::normalize( $ability, $input );
		if ( null === $in ) {
			return self::state( 'invalid_input' );
		}
		return match ( $ability ) {
			'get-summary' => self::summary(),
			'list-groups' => self::listGroups( $in ),
			'get-group'   => self::getGroup( $in ),
			'get-growth'  => self::growth( (int) $in['days'] ),
			'list-trash'  => self::trash(),
			default       => self::scan( (bool) $in['resume'] ),
		};
	}

	/** @return array<string,mixed> */
	private static function state( string $state, array $more = array() ): array {
		return array(
			'schema_version' => 1,
			'state'          => $state,
		) + $more; // phpcs:ignore Universal.Arrays.MixedKeyedUnkeyedArray
	}

	/** @param array<string,mixed> $owner @return array<string,mixed> */
	private static function owner( array $owner ): array {
		return array(
			'kind'       => (string) $owner['kind'],
			'slug'       => $owner['slug'],
			'name'       => $owner['label'] ?? null,
			'confidence' => (string) $owner['confidence'],
		);
	}

	/** @param array<string,mixed> $g @return array<string,mixed> */
	private static function row( array $g ): array {
		return array(
			'prefix'         => (string) $g['prefix'],
			'grouped'        => (bool) $g['grouped'],
			'count'          => (int) $g['count'],
			'bytes'          => (int) $g['bytes'],
			'autoload_count' => (int) ( $g['autoload_count'] ?? 0 ),
			'autoload_bytes' => (int) ( $g['autoload_bytes'] ?? 0 ),
			'owner'          => self::owner( $g['owner'] ),
			'advice'         => (string) $g['statement'],
			'reason'         => (string) $g['reason'],
		);
	}

	/** @return array<string,mixed> */
	private static function summary(): array {
		$r = ScanRun::report();
		if ( null === $r ) {
			return self::state( 'no_scan', array( 'hint' => 'Call start-scan first.' ) );
		}
		return self::state(
			'ok',
			array(
				'tested_at'     => (string) $r['tested_at'],
				'coverage'      => (string) $r['coverage'],
				'db_bytes'      => (int) $r['db_bytes'],
				'autoload'      => array(
					'count' => (int) $r['autoload_count'],
					'bytes' => (int) $r['autoload_bytes'],
				),
				'options_count' => (int) $r['options_count'],
				'core_tables'   => $r['core_tables'],
				'trash_bytes'   => Trash::bytes(),
				'names_list'    => Dataset::info(),
				'groups_listed' => array(
					'options' => count( $r['options'] ),
					'tables'  => count( $r['tables'] ),
				),
			)
		);
	}

	/** @param array<string,mixed> $in @return array<string,mixed> */
	private static function listGroups( array $in ): array {
		$r = ScanRun::report();
		if ( null === $r ) {
			return self::state( 'no_scan', array( 'hint' => 'Call start-scan first.' ) );
		}
		$rows = $r[ $in['kind'] ];
		return self::state(
			'ok',
			array(
				'kind'     => $in['kind'],
				'total'    => count( $rows ),
				'offset'   => $in['offset'],
				'limit'    => $in['limit'],
				'coverage' => (string) $r['coverage'],
				'groups'   => array_map( array( self::class, 'row' ), array_slice( $rows, (int) $in['offset'], (int) $in['limit'] ) ),
			)
		);
	}

	/** @param array<string,mixed> $in @return array<string,mixed> */
	private static function getGroup( array $in ): array {
		$r = ScanRun::report();
		if ( null === $r ) {
			return self::state( 'no_scan', array( 'hint' => 'Call start-scan first.' ) );
		}
		foreach ( $r[ $in['kind'] ] as $g ) {
			if ( (string) $g['prefix'] === $in['prefix'] ) {
				return self::state(
					'found',
					array(
						'group'    => self::row( $g ) + array(
							'evidence' => array_map(
								static fn( array $e ): array => array(
								'type'   => (string) $e['type'],
								'detail' => (string) $e['detail'],
								),
								$g['owner']['evidence']
							), // phpcs:ignore Universal.Arrays.MixedKeyedUnkeyedArray
							'samples'  => array_map( 'strval', (array) $g['members'] ),
						),
						'coverage' => (string) $r['coverage'],
					)
				);
			}
		}
		return self::state( 'missing' );
	}

	/** @return array<string,mixed> */
	private static function growth( int $days ): array {
		$g = Snapshots::growth();
		return self::state(
			'ok',
			array(
				'days'         => $days,
				'series'       => Snapshots::series( $days ),
				'what_changed' => $g,
			)
		);
	}

	/** @return array<string,mixed> */
	private static function trash(): array {
		return self::state(
			'ok',
			array(
				'retention_days' => Settings::trashDays(),
				'bytes'          => Trash::bytes(),
				'items'          => array_map(
					static fn( array $g ): array => array(
						'kind'       => (string) $g['kind'],
						'label'      => (string) $g['label'],
						'rows'       => (int) $g['items'],
						'bytes'      => (int) $g['bytes'],
						'created_at' => (string) $g['created_at'],
						'expires_at' => (string) $g['expires_at'],
					),
					Trash::groups()
				),
			)
		);
	}

	/** @return array<string,mixed> */
	private static function scan( bool $resume ): array {
		$state = ScanRun::state();
		if ( ! ( $resume && $state && 'done' !== ( $state['phase'] ?? 'done' ) ) ) {
			ScanRun::start();
		}
		$s = ScanRun::step( 10.0 );
		return self::state(
			'ok',
			array(
				'phase'    => (string) $s['phase'],
				'finished' => 'done' === $s['phase'],
				'hint'     => 'done' === $s['phase'] ? 'Scan finished. Call get-summary.' : 'Not finished. Call start-scan again with resume true.',
			)
		);
	}
}
