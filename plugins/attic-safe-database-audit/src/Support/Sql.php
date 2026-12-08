<?php
namespace Attic\Support;

defined( 'ABSPATH' ) || exit;

final class Sql {

	/**
	 * Quote a table or column name for direct use in SQL.
	 *
	 * The same escaping wpdb applies to the %i placeholder (WordPress 6.2+):
	 * wrap in backticks, double any backtick inside. Attic supports older
	 * WordPress, where prepare() does not understand %i.
	 */
	public static function id( string $name ): string {
		return '`' . str_replace( '`', '``', $name ) . '`';
	}
}
