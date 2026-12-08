<?php
/**
 * Official IBS/CBS tax classification table ("cClassTrib", tax reform of
 * LC 214/2025), embedded in data/cclasstrib.json at build time.
 *
 * The plugin never downloads the table: scripts/build-cclasstrib.php generates
 * the file from the tables the Receita Federal publishes (MIT license) before
 * each release.
 *
 * Some classifications only apply to a list of NCM codes (prefixes, each with
 * its exceptions). The check follows the official calculator of the Receita
 * (error REG-011): the NCM must be covered by a prefix of the list, and an
 * exception covering it only lets it through when another prefix without
 * exceptions also covers it.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * cClassTrib lookup.
 */
class Dotes_Fiscal_Cclasstrib {

	/**
	 * Loaded table.
	 *
	 * @var array{version:string,date:string,items:array<string,array>}|null
	 */
	private static $table = null;

	/**
	 * Loads the table once per request.
	 *
	 * @return array{version:string,date:string,items:array<string,array>}
	 */
	private static function table() {
		if ( null === self::$table ) {
			$file = DOTES_FISCAL_PLUGIN_PATH . 'data/cclasstrib.json';
			$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.

			self::$table = array(
				'version' => is_array( $data ) ? (string) ( $data['version'] ?? '' ) : '',
				'date'    => is_array( $data ) ? (string) ( $data['date'] ?? '' ) : '',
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
	 * Version of the table: last migration applied and its date.
	 *
	 * @return string
	 */
	public static function version() {
		$table = self::table();
		$date  = '' !== $table['date'] ? mysql2date( get_option( 'date_format' ), $table['date'] ) : '';
		return trim( $table['version'] . ( '' !== $date ? ' · ' . $date : '' ) );
	}

	/**
	 * Number of classifications in the table.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::table()['items'] );
	}

	/**
	 * Whether a value has the cClassTrib format (6 digits).
	 *
	 * @param string $code Code (digits).
	 * @return bool
	 */
	public static function is_well_formed( $code ) {
		return 1 === preg_match( '/^\d{6}$/', (string) $code );
	}

	/**
	 * Classification in force, or null when unknown.
	 *
	 * @param string $code Code (digits).
	 * @return array{code:string,description:string,cst:string,cst_description:string,rate:string,nomenclature:string,ncm_count:int}|null
	 */
	public static function find( $code ) {
		$code  = (string) $code;
		$items = self::table()['items'];
		if ( ! isset( $items[ $code ] ) || ! is_array( $items[ $code ] ) ) {
			return null;
		}
		$item = $items[ $code ];
		return array(
			'code'            => $code,
			'description'     => (string) ( $item['d'] ?? '' ),
			'cst'             => (string) ( $item['cst'] ?? '' ),
			'cst_description' => (string) ( $item['cst_d'] ?? '' ),
			'rate'            => (string) ( $item['rate'] ?? '' ),
			'nomenclature'    => (string) ( $item['nom'] ?? '' ),
			'ncm_count'       => isset( $item['ncm'] ) && is_array( $item['ncm'] ) ? count( $item['ncm'] ) : 0,
		);
	}

	/**
	 * Description with the CST, for the product screen ('' when unknown).
	 *
	 * @param string $code Code (digits).
	 * @return string
	 */
	public static function describe( $code ) {
		$item = self::find( $code );
		if ( ! $item ) {
			return '';
		}
		/* translators: 1: description of the classification, 2: CST code, 3: CST description. */
		return sprintf( __( '%1$s (CST %2$s – %3$s)', 'dotes-fiscal' ), $item['description'], $item['cst'], $item['cst_description'] );
	}

	/**
	 * Whether an NCM may use a classification. Classifications without an NCM
	 * list accept any NCM.
	 *
	 * @param string $code Classification (digits).
	 * @param string $ncm  NCM (8 digits).
	 * @return bool
	 */
	public static function allows_ncm( $code, $ncm ) {
		$items = self::table()['items'];
		$code  = (string) $code;
		$ncm   = (string) $ncm;
		$links = isset( $items[ $code ]['ncm'] ) && is_array( $items[ $code ]['ncm'] ) ? $items[ $code ]['ncm'] : array();
		if ( ! $links ) {
			return true;
		}
		if ( ! Dotes_Fiscal_Ncm::is_well_formed( $ncm ) ) {
			return false;
		}

		$covered        = false; // A prefix covers the NCM.
		$excepted       = false; // An exception of a covering prefix covers the NCM.
		$without_except = false; // A covering prefix has no exceptions at all.
		foreach ( $links as $link ) {
			$prefix = (string) ( $link[0] ?? '' );
			if ( '' === $prefix || 0 !== strpos( $ncm, $prefix ) ) {
				continue;
			}
			$covered    = true;
			$exceptions = isset( $link[1] ) && is_array( $link[1] ) ? $link[1] : array();
			if ( ! $exceptions ) {
				$without_except = true;
				continue;
			}
			foreach ( $exceptions as $exception ) {
				if ( 0 === strpos( $ncm, (string) $exception ) ) {
					$excepted = true;
				}
			}
		}
		return $covered && ( ! $excepted || $without_except );
	}

	/**
	 * Checks a classification of a product with its NCM. Returns '' when fine,
	 * or the problem to show.
	 *
	 * @param string $code Classification (digits, may be empty).
	 * @param string $ncm  NCM in effect for the product (may be empty).
	 * @return string
	 */
	public static function problem( $code, $ncm ) {
		$code = (string) $code;
		if ( '' === $code ) {
			return '';
		}
		if ( ! self::is_well_formed( $code ) ) {
			return __( 'The tax classification (cClassTrib) must have 6 digits.', 'dotes-fiscal' );
		}
		if ( ! self::available() ) {
			return '';
		}
		$item = self::find( $code );
		if ( ! $item ) {
			/* translators: %s: classification code. */
			return sprintf( __( 'The classification %s is not in the official IBS/CBS table in force. Check the code with your accountant.', 'dotes-fiscal' ), $code );
		}
		if ( 'NBS' === $item['nomenclature'] ) {
			/* translators: %s: classification code. */
			return sprintf( __( 'The classification %s is only for services (NBS), not for goods.', 'dotes-fiscal' ), $code );
		}
		if ( $item['ncm_count'] > 0 ) {
			if ( '' === (string) $ncm ) {
				/* translators: %s: classification code. */
				return sprintf( __( 'The classification %s only applies to some NCM codes: fill in the NCM of the product to check it.', 'dotes-fiscal' ), $code );
			}
			if ( ! self::allows_ncm( $code, $ncm ) ) {
				/* translators: 1: classification code, 2: its description, 3: NCM. */
				return sprintf( __( 'The classification %1$s (%2$s) only applies to the NCM codes of its list; the NCM %3$s is not in it.', 'dotes-fiscal' ), $code, $item['description'], Dotes_Fiscal_Ncm::format( $ncm ) );
			}
		}
		return '';
	}

	/**
	 * Classifications for goods whose code starts with the digits searched or
	 * whose description contains the words (at most $limit).
	 *
	 * @param string $search Digits or words.
	 * @param int    $limit  Maximum results.
	 * @return array<string,array> Code => find() result.
	 */
	public static function search( $search, $limit = 50 ) {
		$search = trim( (string) $search );
		$found  = array();
		if ( mb_strlen( $search ) < 2 ) {
			return $found;
		}
		$digits    = dotes_fiscal_digits( $search );
		$by_number = '' !== $digits && strlen( $digits ) === strlen( preg_replace( '/[\s.]/', '', $search ) );
		$needle    = remove_accents( mb_strtolower( $search ) );

		foreach ( array_keys( self::table()['items'] ) as $code ) {
			$item = self::find( (string) $code );
			if ( ! $item || 'NBS' === $item['nomenclature'] ) {
				continue;
			}
			$hit = $by_number
				? 0 === strpos( $item['code'], $digits )
				: false !== strpos( remove_accents( mb_strtolower( $item['description'] . ' ' . $item['cst_description'] ) ), $needle );
			if ( $hit ) {
				$found[ $item['code'] ] = $item;
				if ( count( $found ) >= $limit ) {
					break;
				}
			}
		}
		return $found;
	}
}
