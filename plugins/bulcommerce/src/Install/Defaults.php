<?php
/**
 * Which generation of default settings a shop was installed with.
 *
 * A better default is only better for a shop that has not decided for itself. Changing one outright
 * would reach into every shop already running and change how its checkout behaves between two
 * updates, for a setting nobody touched because the old default suited them. So a shop records, at
 * its first install, which generation of defaults it was born into, and keeps it: a new shop gets
 * today's answers, an older one goes on with the ones it has always had, and a merchant's own choice
 * is stored and outranks both.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Install;

final class Defaults {

	private const OPTION = 'bulcom_defaults';

	/**
	 * The generation a shop installed today is given.
	 *
	 * 1: the couriers are asked for a real price as soon as the town is known, rather than showing the
	 *    price table until the buyer picks each courier's own office.
	 */
	public const CURRENT = 1;

	/** Record the generation of a shop being installed now. Does nothing on a shop that already has one. */
	public static function mark(): void {
		add_option( self::OPTION, (string) self::CURRENT, '', true );
	}

	/** The generation this shop was installed with; 0 for one installed before they were recorded. */
	public static function generation(): int {
		return (int) get_option( self::OPTION, 0 );
	}

	/**
	 * The default for a setting, as this shop should have it.
	 *
	 * @param int    $from the generation the new default was introduced in
	 * @param string $new  what a shop of that generation or later gets
	 * @param string $old  what every shop installed before it keeps
	 */
	public static function pick( int $from, string $new, string $old ): string {
		return self::generation() >= $from ? $new : $old;
	}
}
