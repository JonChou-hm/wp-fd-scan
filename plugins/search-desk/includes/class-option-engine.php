<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Option_Engine {

	const BUDGET_MS      = 250;
	const FUZZY_PER_WORD = 8;

	const EXACT   = 1.0;
	const PREFIX  = 0.9;
	const INFIX   = 0.75;
	const VARIANT = 0.95;
	const FUZZY   = 0.7;

	const KEYS = array(
		'title'  => 't',
		'sku'    => 'k',
		'attr'   => 'a',
		'custom' => 'u',
		'short'  => 'h',
		'desc'   => 'd',
	);

	private static $vocab_words = array();

	public static function search( array $data, Query $query, array $weights, $budget = self::BUDGET_MS ) {
		$started        = microtime( true );
		$result         = new Result();
		$result->engine = 'option';
		if ( $query->is_empty() ) {
			return $result;
		}

		$vocab  = isset( $data['vocab'] ) ? (string) $data['vocab'] : ' ';
		$terms  = isset( $data['terms'] ) && is_array( $data['terms'] ) ? $data['terms'] : array();
		$alts   = array();
		$hits   = array();
		$fields = self::text_fields( $weights );
		foreach ( $query->tokens as $i => $token ) {
			$alts[ $i ] = self::alternatives( $token, $query, $vocab );
			$hits[ $i ] = self::term_hits( $alts[ $i ], $terms );
			if ( ! self::found_anywhere( $alts[ $i ], $vocab ) && empty( $hits[ $i ]['c'] ) && empty( $hits[ $i ]['g'] ) ) {
				$result->missed[] = $token;
			}
		}

		$w_cat    = isset( $weights['cat'] ) ? $weights['cat'] : 0;
		$w_tag    = isset( $weights['tag'] ) ? $weights['tag'] : 0;
		$all_mode = 'all' === $query->mode;
		$deadline = $started + $budget / 1000;
		$rows     = array();
		$tagcount = array();
		$n        = 0;
		foreach ( $data['docs'] as $id => $doc ) {
			++$n;
			if ( 0 === $n % 200 && microtime( true ) > $deadline ) {
				$result->limited = true;
				break;
			}
			$total = 0.0;
			$tags  = 0;
			foreach ( $alts as $i => $token_alts ) {
				$best = 0.0;
				foreach ( $fields as $key => $field ) {
					$text = self::field_text( $doc, $key );
					if ( '' === $text ) {
						continue;
					}
					foreach ( $token_alts as $alt ) {
						if ( false === strpos( $text, $alt[0] ) ) {
							continue;
						}
						if ( false !== strpos( $text, $alt[1] ) ) {
							$m = self::EXACT;
						} elseif ( false !== strpos( $text, $alt[2] ) ) {
							$m = self::PREFIX;
						} elseif ( $field['code'] || $alt[4] ) {
							$m = self::INFIX;
						} else {
							continue;
						}
						$score = $field['weight'] * $m * $alt[3];
						if ( $score > $best ) {
							$best = $score;
						}
					}
				}
				if ( $w_cat && ! empty( $doc['c'] ) && ! empty( $hits[ $i ]['c'] ) ) {
					foreach ( $doc['c'] as $term_id ) {
						if ( isset( $hits[ $i ]['c'][ $term_id ] ) && $w_cat * $hits[ $i ]['c'][ $term_id ] > $best ) {
							$best = $w_cat * $hits[ $i ]['c'][ $term_id ];
						}
					}
				}
				if ( ! empty( $doc['g'] ) && ! empty( $hits[ $i ]['g'] ) ) {
					foreach ( $doc['g'] as $term_id ) {
						if ( isset( $hits[ $i ]['g'][ $term_id ] ) ) {
							++$tags;
							if ( $w_tag && $w_tag * $hits[ $i ]['g'][ $term_id ] > $best ) {
								$best = $w_tag * $hits[ $i ]['g'][ $term_id ];
							}
							break;
						}
					}
				}
				if ( $best <= 0 && $all_mode ) {
					$total = 0.0;
					break;
				}
				$total += $best;
			}
			if ( $total > 0 ) {
				$rows[ (int) $id ]     = array(
					'score' => $total,
					'title' => isset( $doc['t'] ) ? $doc['t'] : '',
					'codes' => isset( $doc['x'] ) ? (array) $doc['x'] : array(),
				);
				$tagcount[ (int) $id ] = $tags;
			}
		}

		if ( $query->tag_narrowing && ! empty( $tagcount ) ) {
			$max = max( $tagcount );
			if ( $max > 0 ) {
				foreach ( $tagcount as $id => $count ) {
					if ( $count < $max ) {
						unset( $rows[ $id ] );
					}
				}
			}
		}

		$scores          = Ranker::rerank( $rows, $query );
		$result->ids     = array_keys( $scores );
		$result->scores  = $scores;
		$result->total   = count( $result->ids );
		$result->terms   = self::best_terms( $hits, $terms );
		$result->time_ms = round( ( microtime( true ) - $started ) * 1000, 1 );
		return $result;
	}

	public static function alternatives( $token, Query $query, $vocab ) {
		$words = array( $token => self::EXACT );
		if ( $query->plural ) {
			foreach ( Text::variants( $token, $query->locale ) as $variant ) {
				$words += array( $variant => self::VARIANT );
			}
		}
		foreach ( Synonyms::expand( $token, $query->lang ) as $synonym ) {
			$words += array( $synonym => self::VARIANT );
		}
		if ( $query->fuzzy && ! preg_match( '/\p{N}/u', $token ) && Text::max_distance( $token ) > 0 && ! self::found_anywhere( self::pack( $words ), $vocab ) ) {
			foreach ( self::fuzzy_words( $token, $vocab ) as $word ) {
				$words += array( $word => self::FUZZY );
			}
		}
		return self::pack( $words );
	}

	public static function fuzzy_words( $token, $vocab ) {
		$max   = Text::max_distance( $token );
		$bytes = strlen( $token );
		$slack = preg_match( '/[^\x00-\x7F]/', $token ) ? 2 * $max + 2 : $max;
		$found = array();
		foreach ( self::vocab_words( $vocab ) as $word ) {
			if ( abs( strlen( $word ) - $bytes ) > $slack || preg_match( '/^\p{N}+$/u', $word ) ) {
				continue;
			}
			$d = Text::distance( $token, $word );
			if ( $d <= $max && $d > 0 ) {
				$found[ $word ] = $d;
			}
		}
		asort( $found );
		return array_slice( array_keys( $found ), 0, self::FUZZY_PER_WORD );
	}

	private static function term_hits( array $alts, array $terms ) {
		$hits = array(
			'c' => array(),
			'g' => array(),
		);
		foreach ( $terms as $id => $term ) {
			$name = isset( $term['n'] ) ? (string) $term['n'] : '';
			$tax  = isset( $term['t'] ) && 'g' === $term['t'] ? 'g' : 'c';
			foreach ( $alts as $alt ) {
				if ( false === strpos( $name, $alt[2] ) ) {
					continue;
				}
				$m = ( false !== strpos( $name, $alt[1] ) ? self::EXACT : self::PREFIX ) * $alt[3];
				if ( ! isset( $hits[ $tax ][ $id ] ) || $hits[ $tax ][ $id ] < $m ) {
					$hits[ $tax ][ (int) $id ] = $m;
				}
			}
		}
		return $hits;
	}

	private static function best_terms( array $hits, array $terms ) {
		$out = array(
			'product_cat' => array(),
			'product_tag' => array(),
		);
		foreach ( array(
			'c' => 'product_cat',
			'g' => 'product_tag',
		) as $key => $taxonomy ) {
			$rank = array();
			foreach ( $hits as $token_hits ) {
				foreach ( $token_hits[ $key ] as $id => $factor ) {
					$rank[ $id ] = ( isset( $rank[ $id ] ) ? $rank[ $id ] : 0 ) + 1000 * $factor;
				}
			}
			foreach ( $rank as $id => $value ) {
				$rank[ $id ] = $value + min( 999, isset( $terms[ $id ]['k'] ) ? (int) $terms[ $id ]['k'] : 0 );
			}
			Ranker::sort( $rank );
			$out[ $taxonomy ] = array_slice( array_keys( $rank ), 0, 10 );
		}
		return $out;
	}

	private static function text_fields( array $weights ) {
		$out    = array();
		$fields = Fields::all();
		foreach ( $weights as $key => $weight ) {
			if ( in_array( $key, array( 'cat', 'tag' ), true ) || ! isset( $fields[ $key ] ) || 'term' === $fields[ $key ]['kind'] ) {
				continue;
			}
			$out[ $key ] = array(
				'weight' => (int) $weight,
				'code'   => 'code' === $fields[ $key ]['kind'],
			);
		}
		return $out;
	}

	private static function field_text( array $doc, $key ) {
		if ( isset( self::KEYS[ $key ] ) ) {
			$short = self::KEYS[ $key ];
			return isset( $doc[ $short ] ) ? (string) $doc[ $short ] : '';
		}
		return isset( $doc['f'][ $key ] ) && is_string( $doc['f'][ $key ] ) ? $doc['f'][ $key ] : '';
	}

	private static function pack( array $words ) {
		$out = array();
		foreach ( $words as $word => $factor ) {
			$word  = (string) $word;
			$out[] = array( $word, ' ' . $word . ' ', ' ' . $word, (float) $factor, Text::length( $word ) >= 3 );
		}
		return $out;
	}

	private static function found_anywhere( array $alts, $vocab ) {
		foreach ( $alts as $alt ) {
			if ( false !== strpos( $vocab, $alt[4] ? $alt[0] : $alt[2] ) ) {
				return true;
			}
		}
		return false;
	}

	private static function vocab_words( $vocab ) {
		$key = md5( $vocab );
		if ( ! isset( self::$vocab_words[ $key ] ) ) {
			self::$vocab_words = array( $key => explode( ' ', trim( $vocab ) ) );
		}
		return self::$vocab_words[ $key ];
	}
}
