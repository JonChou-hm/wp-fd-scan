<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Modules;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Charset\Charset;
use Tablewright\DatabaseManager\Comments\Comments;
use Tablewright\DatabaseManager\Cron\Cron;
use Tablewright\DatabaseManager\Embeds\Embeds;
use Tablewright\DatabaseManager\MetaKeys\Meta;
use Tablewright\DatabaseManager\Postmeta\Postmeta;
use Tablewright\DatabaseManager\Posts\Posts;
use Tablewright\DatabaseManager\Woo\WooOrders;
use Throwable;

/**
 * Holds the modules, built in and added by other plugins, and keeps one broken module from breaking the page.
 *
 * Public hooks (all prefixed `tablewright_dm_`, API version in TABLEWRIGHT_DM_API):
 *   modules          filter  list<Module>   add or remove modules
 *   summary_stats    filter  list<{label,value}>   add rows to the summary
 *   admin_sections   filter  array<string,callable>   add sections to the page (id => draw callback)
 *   owner_prefixes   filter  array<string,{slug,name,kind}>   declare the prefixes a plugin owns
 */
final class Registry {
	/** @var list<Module>|null */
	private static ?array $modules = null;
	/** @var list<string> Ids of modules that threw and were skipped. */
	private static array $failed = array();

	/** Boots the available modules. Runs once, on `init`, after every plugin has loaded. */
	public static function boot(): void {
		foreach ( self::all() as $module ) {
			self::guard( $module->id(), static fn() => $module->boot() );
		}
	}

	/** @return list<Module> Only modules that are available, each with a unique id. */
	public static function all(): array {
		if ( null !== self::$modules ) {
			return self::$modules;
		}
		$found = apply_filters( 'tablewright_dm_modules', self::builtIn() );
		$out   = array();
		$seen  = array();
		foreach ( is_array( $found ) ? $found : array() as $module ) {
			if ( ! $module instanceof Module ) {
				continue;
			}
			$id = self::guard( 'unknown', static fn() => $module->id() );
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,39}$/', $id ) || isset( $seen[ $id ] ) ) {
				continue;
			}
			if ( true === self::guard( $id, static fn() => $module->available() ) ) {
				$seen[ $id ] = true;
				$out[]       = $module;
			}
		}
		self::$modules = $out;
		return $out;
	}

	/** @return list<Module> The modules that ship with the plugin. */
	private static function builtIn(): array {
		return array( new WooOrders(), new Comments(), new Embeds(), new Posts(), new Charset(), new Meta(), new Postmeta(), new Cron() );
	}

	/** @return list<array{label:string,value:string}> */
	public static function stats(): array {
		$rows = array();
		foreach ( self::all() as $module ) {
			$mine = self::guard( $module->id(), static fn() => $module->stats() );
			$rows = array_merge( $rows, is_array( $mine ) ? $mine : array() );
		}
		$extra = apply_filters( 'tablewright_dm_summary_stats', array() );
		$rows  = array_merge( $rows, is_array( $extra ) ? $extra : array() );
		return array_values(
			array_filter(
				array_map(
					static fn( $r ): ?array => is_array( $r ) && isset( $r['label'], $r['value'] ) && is_scalar( $r['label'] ) && is_scalar( $r['value'] )
						? array(
							'label' => mb_strimwidth( (string) $r['label'], 0, 80, '…' ),
							'value' => mb_strimwidth( (string) $r['value'], 0, 200, '…' ),
						)
						: null,
					$rows
				)
			)
		);
	}

	/** @return array<string,callable> id => draw callback */
	public static function sections(): array {
		$out = array();
		foreach ( self::all() as $module ) {
			$draw = self::guard( $module->id(), static fn() => $module->section() );
			if ( is_callable( $draw ) ) {
				$out[ $module->id() ] = $draw;
			}
		}
		$extra = apply_filters( 'tablewright_dm_admin_sections', array() );
		foreach ( is_array( $extra ) ? $extra : array() as $id => $draw ) {
			if ( is_string( $id ) && preg_match( '/^[a-z0-9][a-z0-9-]{0,39}$/', $id ) && ! isset( $out[ $id ] ) && is_callable( $draw ) ) {
				$out[ $id ] = $draw;
			}
		}
		return $out;
	}

	/**
	 * Draws the sections $pick accepts (all when null), each in a card. A section that throws is skipped, and the page goes on.
	 *
	 * @param (callable(string):bool)|null $pick
	 */
	public static function drawSections( ?callable $pick = null ): void {
		foreach ( self::sections() as $id => $draw ) {
			if ( null !== $pick && ! $pick( (string) $id ) ) {
				continue;
			}
			ob_start();
			$ok   = self::guard( (string) $id, static fn() => $draw() ?? true );
			$html = (string) ob_get_clean();
			if ( null !== $ok && '' !== trim( $html ) ) {
				echo '<section class="tablewright-card">' . $html . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The section escapes its own output, as the module contract says.
			}
		}
	}

	/** @return list<string> */
	public static function failed(): array {
		return array_values( array_unique( self::$failed ) );
	}

	/** Runs a module's code. A throw returns null and records the module, instead of breaking the page. */
	private static function guard( string $id, callable $run ): mixed {
		try {
			return $run();
		} catch ( Throwable $e ) {
			self::$failed[] = $id;
			return null;
		}
	}

	/** For tests. */
	public static function reset(): void {
		self::$modules = null;
		self::$failed  = array();
	}
}
