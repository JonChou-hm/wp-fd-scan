<?php
namespace Attic\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Persists per-scan rule cursors as a non-autoloaded option.
 */
final class ScannerState {

	private const PREFIX = 'attic_cursor_';

	public static function load_cursors( int $scan_id ): array {
		$cursors = get_option( self::PREFIX . $scan_id, [] );
		return is_array( $cursors ) ? $cursors : [];
	}

	public static function save_cursors( int $scan_id, array $cursors ): void {
		update_option( self::PREFIX . $scan_id, $cursors, false );
	}

	public static function delete_cursors( int $scan_id ): void {
		delete_option( self::PREFIX . $scan_id );
	}
}
