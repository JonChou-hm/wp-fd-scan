<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Ranker {

	const PHRASE_BONUS = 250;
	const START_BONUS  = 60;
	const CODE_BONUS   = 300;
	const RERANK_TOP   = 300;

	public static function bonus( $title, array $codes, Query $query ) {
		$bonus = 0;
		if ( '' !== $query->canonical ) {
			$pos = strpos( (string) $title, ' ' . $query->canonical );
			if ( false !== $pos ) {
				$bonus += self::PHRASE_BONUS;
				if ( 0 === $pos ) {
					$bonus += self::START_BONUS;
				}
			}
		}
		if ( ! empty( $codes ) && array_intersect( $query->tokens, $codes ) ) {
			$bonus += self::CODE_BONUS;
		}
		return $bonus;
	}

	public static function rerank( array $rows, Query $query, $all = true ) {
		$scores = array();
		foreach ( $rows as $id => $row ) {
			$scores[ (int) $id ] = (float) $row['score'];
		}
		self::sort( $scores );
		$top = $all ? $scores : array_slice( $scores, 0, self::RERANK_TOP, true );
		foreach ( $top as $id => $score ) {
			$top[ $id ] = $score + self::bonus( $rows[ $id ]['title'], $rows[ $id ]['codes'], $query );
		}
		self::sort( $top );
		return $all ? $top : $top + array_slice( $scores, self::RERANK_TOP, null, true );
	}

	public static function sort( array &$scores ) {
		$ids  = array_keys( $scores );
		$vals = array_values( $scores );
		array_multisort( $vals, SORT_DESC, SORT_NUMERIC, $ids, SORT_DESC, SORT_NUMERIC );
		$sorted = array();
		foreach ( $ids as $i => $id ) {
			$sorted[ $id ] = $vals[ $i ];
		}
		$scores = $sorted;
	}
}
