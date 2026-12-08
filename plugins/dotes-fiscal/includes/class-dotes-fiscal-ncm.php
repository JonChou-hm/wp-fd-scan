<?php
/**
 * Official NCM table (Siscomex), embedded in data/ncm.json at build time.
 *
 * The plugin never downloads the table: scripts/build-ncm.php generates the
 * file from the public JSON of the Siscomex portal before each release.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NCM lookup.
 */
class Dotes_Fiscal_Ncm {

	/**
	 * Loaded table.
	 *
	 * @var array{version:string,act:string,items:array<string,string>}|null
	 */
	private static $table = null;

	/**
	 * Loads the table once per request.
	 *
	 * @return array{version:string,act:string,items:array<string,string>}
	 */
	private static function table() {
		if ( null === self::$table ) {
			$file = DOTES_FISCAL_PLUGIN_PATH . 'data/ncm.json';
			$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.

			self::$table = array(
				'version' => is_array( $data ) ? (string) ( $data['version'] ?? '' ) : '',
				'act'     => is_array( $data ) ? (string) ( $data['act'] ?? '' ) : '',
				'items'   => is_array( $data ) && isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array(),
			);
		}
		return self::$table;
	}

	/**
	 * Whether the table is available (if not, only the format is checked).
	 *
	 * @return bool
	 */
	public static function available() {
		return ! empty( self::table()['items'] );
	}

	/**
	 * Version of the table, as published ("Vigente em dd/mm/aaaa") and the act.
	 *
	 * @return string
	 */
	public static function version() {
		$table = self::table();
		return trim( $table['version'] . ( '' !== $table['act'] ? ' · ' . $table['act'] : '' ) );
	}

	/**
	 * Number of codes in the table.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::table()['items'] );
	}

	/**
	 * Whether a value has the NCM format (8 digits).
	 *
	 * @param string $ncm NCM (digits).
	 * @return bool
	 */
	public static function is_well_formed( $ncm ) {
		return 1 === preg_match( '/^\d{8}$/', (string) $ncm );
	}

	/**
	 * Checks an NCM: "ok", "format" (not 8 digits) or "unknown" (not in the table).
	 *
	 * @param string $ncm NCM (digits).
	 * @return string
	 */
	public static function check( $ncm ) {
		$ncm = (string) $ncm;
		if ( ! self::is_well_formed( $ncm ) ) {
			return 'format';
		}
		if ( self::available() && ! isset( self::table()['items'][ $ncm ] ) ) {
			return 'unknown';
		}
		return 'ok';
	}

	/**
	 * Official description of a code ('' when unknown).
	 *
	 * @param string $ncm NCM (digits).
	 * @return string
	 */
	public static function describe( $ncm ) {
		$items = self::table()['items'];
		return isset( $items[ (string) $ncm ] ) ? (string) $items[ (string) $ncm ] : '';
	}

	/**
	 * Formats an NCM as 0000.00.00.
	 *
	 * @param string $ncm NCM (digits).
	 * @return string
	 */
	public static function format( $ncm ) {
		$ncm = (string) $ncm;
		return self::is_well_formed( $ncm ) ? substr( $ncm, 0, 4 ) . '.' . substr( $ncm, 4, 2 ) . '.' . substr( $ncm, 6, 2 ) : $ncm;
	}

	/**
	 * Codes whose number or description contains the search (at most $limit).
	 *
	 * @param string $search Digits or words.
	 * @param int    $limit  Maximum results.
	 * @return array<string,string>
	 */
	public static function search( $search, $limit = 20 ) {
		$search = trim( (string) $search );
		$found  = array();
		if ( mb_strlen( $search ) < 2 ) {
			return $found;
		}
		$digits = dotes_fiscal_digits( $search );
		$by_number = '' !== $digits && strlen( $digits ) === strlen( preg_replace( '/[\s.]/', '', $search ) );
		$needle    = remove_accents( mb_strtolower( $search ) );

		foreach ( self::table()['items'] as $code => $text ) {
			$code = str_pad( (string) $code, 8, '0', STR_PAD_LEFT );
			$hit  = $by_number ? 0 === strpos( $code, $digits ) : false !== strpos( remove_accents( mb_strtolower( $text ) ), $needle );
			if ( $hit ) {
				$found[ $code ] = (string) $text;
				if ( count( $found ) >= $limit ) {
					break;
				}
			}
		}
		return $found;
	}
}
