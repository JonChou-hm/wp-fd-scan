<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * タイトルの重複判定（5.4）：文字2-gramのJaccard係数。0.5以上 warn、0.7以上 reject。
 */
final class Similarity {

	public static function grams( $s ) {
		$s = preg_replace( '/[\s\p{P}\p{S}]+/u', '', Normalizer::norm( $s ) );
		$c = preg_split( '//u', $s, -1, PREG_SPLIT_NO_EMPTY );
		$g = array();
		for ( $i = 0, $n = count( $c ) - 1; $i < $n; $i++ ) {
			$g[ $c[ $i ] . $c[ $i + 1 ] ] = true;
		}
		if ( ! $g && $c ) {
			$g[ $c[0] ] = true;
		}
		return $g;
	}

	public static function jaccard( $a, $b ) {
		$ga = self::grams( $a );
		$gb = self::grams( $b );
		if ( ! $ga || ! $gb ) {
			return 0.0;
		}
		$inter = count( array_intersect_key( $ga, $gb ) );
		$union = count( $ga + $gb );
		return $union ? $inter / $union : 0.0;
	}

	/** @return array{decision:string,matches:array} */
	public static function check_title( $title ) {
		global $wpdb;
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM %i WHERE post_type = 'post' AND post_status IN ('publish','future','draft','pending','private')", $wpdb->posts ) );
		$matches = array();
		$max     = 0.0;
		foreach ( (array) $rows as $r ) {
			$j = self::jaccard( $title, $r->post_title );
			if ( $j >= 0.5 ) {
				$matches[] = array( 'post_id' => (int) $r->ID, 'title' => $r->post_title, 'score' => round( $j, 3 ) );
			}
			$max = max( $max, $j );
		}
		usort( $matches, static function ( $x, $y ) {
			return $y['score'] <=> $x['score'];
		} );
		$decision = $max >= 0.7 ? 'reject' : ( $max >= 0.5 ? 'warn' : 'ok' );
		return array( 'decision' => $decision, 'matches' => array_slice( $matches, 0, 5 ) );
	}
}
