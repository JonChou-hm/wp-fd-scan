<?php
/**
 * Filing engine: sort imported posts into categories using the post's
 * subtitle/title text, via smart-match + ordered custom rules.
 *
 * The matcher core is pure and unit-tested (see tests/test-filing.php). The
 * orchestration subscribes to `toposub_post_imported` and powers the "re-file
 * uncategorized" bulk action.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Settings access ---------- */

if ( ! function_exists( 'toposub_filing' ) ) {
	/**
	 * Filing settings with defaults.
	 *
	 * @return array{
	 *   read_from:string, smart_match:int, smart_match_op:string,
	 *   create_if_missing:int, rules:array, fallback_cat:int, only_uncategorized:int
	 * }
	 */
	function toposub_filing() {
		$defaults = array(
			'read_from'          => 'subtitle', // 'subtitle' | 'title' | 'both'.
			'smart_match'        => 1,          // File into a category whose name matches the place.
			'smart_match_op'     => 'contains', // 'contains' | 'exact'.
			'create_if_missing'  => 0,          // Smart-match may create a category named after the place.
			'rules'              => array(),     // Ordered; each: {op, pattern, target_cat}.
			'fallback_cat'       => 0,          // 0 = leave in the import default category.
			'only_uncategorized' => 1,          // Bulk re-file: skip posts a human has already filed.
		);
		return wp_parse_args( (array) get_option( 'toposub_filing', array() ), $defaults );
	}
}

/* ---------- Pure matcher core (unit-tested) ---------- */

if ( ! function_exists( 'toposub_ci' ) ) {
	/**
	 * Lowercase for case-insensitive comparison (multibyte-aware).
	 *
	 * @param string $s Input.
	 * @return string
	 */
	function toposub_ci( $s ) {
		$s = trim( (string) $s );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}
}

if ( ! function_exists( 'toposub_match_rule_pattern' ) ) {
	/**
	 * Does $place satisfy a single rule's operator + pattern? Case-insensitive.
	 *
	 * @param string $place   The place text read from the post.
	 * @param string $op      'contains' | 'starts_with' | 'exact' | 'regex'.
	 * @param string $pattern The rule pattern.
	 * @return bool
	 */
	function toposub_match_rule_pattern( $place, $op, $pattern ) {
		$pattern = (string) $pattern;
		if ( '' === trim( $pattern ) ) {
			return false;
		}

		if ( 'regex' === $op ) {
			// Delimit with ~ and escape any ~ in the user pattern. i = case-insensitive, u = unicode.
			$re = '~' . str_replace( '~', '\~', $pattern ) . '~iu';
			// Suppress warnings from an invalid user pattern; treat as "no match".
			$ok = @preg_match( $re, (string) $place ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return 1 === $ok;
		}

		$p = toposub_ci( $place );
		$q = toposub_ci( $pattern );
		switch ( $op ) {
			case 'exact':
				return $p === $q;
			case 'starts_with':
				return '' !== $q && 0 === strpos( $p, $q );
			case 'contains':
			default:
				return '' !== $q && false !== strpos( $p, $q );
		}
	}
}

if ( ! function_exists( 'toposub_match_rules' ) ) {
	/**
	 * First matching rule wins. Rules are tried in order; for each rule, every
	 * place candidate is tested (so rule order dominates over candidate order).
	 *
	 * @param string[] $candidates Place strings (e.g. [subtitle, title]).
	 * @param array[]  $rules      Ordered rules, each {op, pattern, target_cat}.
	 * @return int Target category ID, or 0 if no rule matched.
	 */
	function toposub_match_rules( $candidates, $rules ) {
		foreach ( (array) $rules as $rule ) {
			$target = isset( $rule['target_cat'] ) ? (int) $rule['target_cat'] : 0;
			if ( ! $target ) {
				continue;
			}
			$op      = isset( $rule['op'] ) ? $rule['op'] : 'contains';
			$pattern = isset( $rule['pattern'] ) ? $rule['pattern'] : '';
			foreach ( (array) $candidates as $place ) {
				if ( toposub_match_rule_pattern( $place, $op, $pattern ) ) {
					return $target;
				}
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'toposub_smart_match_category' ) ) {
	/**
	 * Smart-match: find an existing category whose NAME matches the place.
	 * For 'contains', the place must contain the category name (e.g. place
	 * "Rome, Italy" matches category "Rome"); the longest matching name wins so
	 * "Rome, Italy" beats "Rome" when both exist.
	 *
	 * Read-only: never creates terms.
	 *
	 * @param string $place The place text.
	 * @param string $op    'contains' | 'exact'.
	 * @return int Category term ID, or 0.
	 */
	function toposub_smart_match_category( $place, $op = 'contains' ) {
		$pl = toposub_ci( $place );
		if ( '' === $pl ) {
			return 0;
		}
		$cats = get_categories(
			array(
				'hide_empty' => 0,
				'number'     => 0,
			)
		);
		$best     = 0;
		$best_len = -1;
		foreach ( $cats as $c ) {
			$name = toposub_ci( $c->name );
			if ( '' === $name ) {
				continue;
			}
			$hit = ( 'exact' === $op ) ? ( $pl === $name ) : ( false !== strpos( $pl, $name ) );
			if ( $hit && strlen( $name ) > $best_len ) {
				$best     = (int) $c->term_id;
				$best_len = strlen( $name );
			}
		}
		return $best;
	}
}

/* ---------- Place extraction ---------- */

if ( ! function_exists( 'toposub_place_candidates' ) ) {
	/**
	 * Build the ordered list of place strings to match against, per the
	 * "read place from" setting. The reliable signal is the subtitle/excerpt.
	 *
	 * @param int    $post_id   Post.
	 * @param string $read_from 'subtitle' | 'title' | 'both'.
	 * @return string[] Non-empty, trimmed candidates.
	 */
	function toposub_place_candidates( $post_id, $read_from = 'subtitle' ) {
		$subtitle = trim( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $post_id ) ) );
		$title    = trim( wp_strip_all_tags( (string) get_post_field( 'post_title', $post_id ) ) );

		switch ( $read_from ) {
			case 'title':
				$list = array( $title );
				break;
			case 'both':
				$list = array( $subtitle, $title );
				break;
			case 'subtitle':
			default:
				$list = array( $subtitle );
				break;
		}
		return array_values( array_filter( $list, 'strlen' ) );
	}
}

/* ---------- Decision + application ---------- */

if ( ! function_exists( 'toposub_create_category_from_place' ) ) {
	/**
	 * Get (or create) a category named after the place. Used only when the
	 * "create category if missing" guard is on.
	 *
	 * @param string $place The place text.
	 * @return int Category term ID, or 0 on failure.
	 */
	function toposub_create_category_from_place( $place ) {
		$name = trim( wp_strip_all_tags( (string) $place ) );
		if ( '' === $name ) {
			return 0;
		}
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 200, 'UTF-8' );
		} else {
			$name = substr( $name, 0, 200 );
		}
		$existing = get_term_by( 'name', $name, 'category' );
		if ( $existing ) {
			return (int) $existing->term_id;
		}
		$res = wp_insert_term( $name, 'category' );
		if ( is_wp_error( $res ) ) {
			return 0;
		}
		return (int) $res['term_id'];
	}
}

if ( ! function_exists( 'toposub_decide_category' ) ) {
	/**
	 * Decide which category a post should be filed into: custom rules first
	 * (ordered, first match wins), then smart-match, then optional create.
	 * Does NOT apply the fallback and does NOT set the category — see
	 * toposub_apply_filing().
	 *
	 * @param int        $post_id  Post.
	 * @param array|null $settings Filing settings (defaults to toposub_filing()).
	 * @return int Category term ID, or 0 when nothing matched.
	 */
	function toposub_decide_category( $post_id, $settings = null ) {
		$s          = is_array( $settings ) ? wp_parse_args( $settings, toposub_filing() ) : toposub_filing();
		$candidates = toposub_place_candidates( $post_id, $s['read_from'] );

		$cat = toposub_match_rules( $candidates, $s['rules'] );

		if ( ! $cat && ! empty( $s['smart_match'] ) ) {
			foreach ( $candidates as $place ) {
				$cat = toposub_smart_match_category( $place, $s['smart_match_op'] );
				if ( $cat ) {
					break;
				}
			}
			if ( ! $cat && ! empty( $s['create_if_missing'] ) && $candidates ) {
				$cat = toposub_create_category_from_place( $candidates[0] );
			}
		}

		/**
		 * Filter the decided category (before fallback). Return a category ID to
		 * override, or 0 to defer to the fallback.
		 *
		 * @param int   $cat     Decided category ID (0 = none).
		 * @param int   $post_id Post being filed.
		 * @param array $s       Filing settings in effect.
		 */
		return (int) apply_filters( 'toposub_decided_category', (int) $cat, (int) $post_id, $s );
	}
}

if ( ! function_exists( 'toposub_apply_filing' ) ) {
	/**
	 * Decide + apply: file the post into its category (replacing the post's
	 * current categories), using the fallback when nothing matched.
	 *
	 * @param int $post_id Post.
	 * @return bool True when a category was set.
	 */
	function toposub_apply_filing( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! $post_id ) {
			return false;
		}
		$s   = toposub_filing();
		$cat = toposub_decide_category( $post_id, $s );
		if ( ! $cat && ! empty( $s['fallback_cat'] ) ) {
			$cat = (int) $s['fallback_cat'];
		}
		if ( ! $cat || ! term_exists( $cat, 'category' ) ) {
			return false;
		}
		wp_set_post_categories( $post_id, array( $cat ), false );
		return true;
	}
}

// File every newly imported post.
add_action( 'toposub_post_imported', 'toposub_apply_filing', 10, 1 );

/* ---------- Bulk re-file ---------- */

if ( ! function_exists( 'toposub_post_is_uncategorized' ) ) {
	/**
	 * Is the post still "unfiled" — no categories, or only the site default?
	 * Used to protect posts a human has deliberately filed.
	 *
	 * @param int $post_id Post.
	 * @return bool
	 */
	function toposub_post_is_uncategorized( $post_id ) {
		$cats = wp_get_post_categories( (int) $post_id );
		if ( empty( $cats ) ) {
			return true;
		}
		$default = (int) get_option( 'default_category' );
		return ( 1 === count( $cats ) && (int) $cats[0] === $default );
	}
}

if ( ! function_exists( 'toposub_refile_posts' ) ) {
	/**
	 * Re-run the filing rules over previously imported posts.
	 *
	 * Only touches posts this plugin imported (those with `_substack_slug`).
	 * When the "only unfiled" guard is on, posts already filed by a human are
	 * skipped.
	 *
	 * @return int Number of posts re-filed.
	 */
	function toposub_refile_posts() {
		$s   = toposub_filing();
		$ids = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => '_substack_slug', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$count = 0;
		foreach ( $ids as $id ) {
			if ( ! empty( $s['only_uncategorized'] ) && ! toposub_post_is_uncategorized( $id ) ) {
				continue;
			}
			if ( toposub_apply_filing( $id ) ) {
				$count++;
			}
		}
		return $count;
	}
}
