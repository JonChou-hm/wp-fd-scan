<?php
/**
 * „Anulează importul”: șterge DOAR produsele și variațiile create de acel import, identificate prin meta `_smie_job`
 * (port din v1.1: SMIE_Admin::ajax_undo). Imaginile, categoriile și termenii rămân.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Jobs;

use SavuMarius\ImportExport\Engine\Importer;

defined( 'ABSPATH' ) || exit;

/**
 * Anularea unui import.
 */
class Undo {

	/**
	 * ID-urile produselor / variațiilor create de import.
	 *
	 * @param string $job_uuid Identificatorul importului.
	 * @return int[]
	 */
	public static function ids( $job_uuid ) {
		$job_uuid = (string) $job_uuid;
		if ( '' === $job_uuid ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_key'       => Importer::META_JOB, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- doar produsele acestui import, o singură dată.
					'meta_value'     => $job_uuid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			)
		);
	}

	/**
	 * Câte produse și variații ar fi șterse (pentru dialogul de confirmare).
	 *
	 * @param string $job_uuid Identificatorul importului.
	 * @return array{products: int, variations: int}
	 */
	public static function count( $job_uuid ) {
		$out = array(
			'products'   => 0,
			'variations' => 0,
		);
		foreach ( self::ids( $job_uuid ) as $id ) {
			if ( 'product' === get_post_type( $id ) ) {
				++$out['products'];
			} else {
				++$out['variations'];
			}
		}
		return $out;
	}

	/**
	 * Șterge definitiv produsele și variațiile create de import.
	 *
	 * @param string $job_uuid Identificatorul importului.
	 * @param int    $limit    Câte elemente (produse / variații rămase) se șterg acum; 0 = toate. Pentru importuri mari,
	 *                         interfața cere ștergerea pe bucăți, ca un request să nu depășească limita de timp.
	 * @return int Numărul de produse + variații șterse (inclusiv variațiile șterse odată cu produsul lor).
	 */
	public static function run( $job_uuid, $limit = 0 ) {
		$job_uuid = (string) $job_uuid;
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
		$ids = self::ids( $job_uuid );
		// Lecția 21: întâi produsele (șterg și variațiile lor), apoi variațiile rămase.
		usort(
			$ids,
			static function ( $a, $b ) {
				return ( 'product' === get_post_type( $a ) ? 0 : 1 ) <=> ( 'product' === get_post_type( $b ) ? 0 : 1 );
			}
		);
		if ( $limit > 0 ) {
			$ids = array_slice( $ids, 0, (int) $limit );
		}
		foreach ( $ids as $id ) {
			// Verificare dublă (regula 4): doar elementele marcate cu acest import.
			if ( ! get_post( $id ) || get_post_meta( $id, Importer::META_JOB, true ) !== $job_uuid ) {
				continue;
			}
			$p = wc_get_product( $id );
			if ( $p ) {
				$p->delete( true );
			}
		}
		$deleted = 0;
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
			if ( ! get_post( $id ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}
}
