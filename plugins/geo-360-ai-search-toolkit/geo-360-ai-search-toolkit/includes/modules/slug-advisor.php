<?php
/**
 * Module: slug & category advisor (runs locally, editor only).
 *
 * Scores the URL slug, finds exact and near-duplicate slugs (early keyword-cannibalization
 * warning) and suggests one of the site's existing categories. Thresholds via `gk360_slug_config`.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 *
 * @return array
 */
function gk360_slug_config() {
	return apply_filters(
		'gk360_slug_config',
		array(
			'max_len'       => 60,
			'max_words'     => 8,
			'min_words'     => 2,
			'near_ratio'    => 0.70,
			'scan_limit'    => 3000,
			'stopwords'     => array(
				'a', 'an', 'the', 'of', 'in', 'on', 'at', 'for', 'to', 'and', 'or', 'with', 'your', 'you', 'is', 'are', 'be', 'was', 'were',
				'what', 'how', 'why', 'when', 'which', 'that', 'this', 'it', 'its', 'as', 'by', 'from', 'about',
				'va', 'cua', 'cho', 'voi', 'trong', 'la', 'co', 'nhung', 'can', 'duoc', 'mot', 'cac', 'nen', 'khi', 'thi', 'ban', 've',
				'nhu', 'nao', 'gi', 'khong', 'se', 'da', 'bi', 'tai', 'den', 'ra', 'vao', 'sau', 'truoc', 'hay', 'cung', 'o',
			),
		)
	);
}

/**
 * Clean tokens (accents removed, a-z0-9 only).
 *
 * @param string $s Text.
 * @return array
 */
function gk360_slug_tokens( $s ) {
	$s = strtolower( remove_accents( (string) $s ) );
	$s = (string) preg_replace( '/[^a-z0-9\s-]/', ' ', $s );
	return preg_split( '/[\s-]+/', $s, -1, PREG_SPLIT_NO_EMPTY );
}

/**
 * Builds a clean slug. The focus keyword is kept whole (never cut in the middle of a phrase).
 *
 * @param string $text     Title.
 * @param string $focus_kw Focus keyword.
 * @return string
 */
function gk360_slug_make( $text, $focus_kw = '' ) {
	$cfg  = gk360_slug_config();
	$out  = array();
	$seen = array();
	$add  = function ( $tokens, $limit ) use ( &$out, &$seen, $cfg ) {
		foreach ( $tokens as $t ) {
			if ( in_array( $t, $cfg['stopwords'], true ) || isset( $seen[ $t ] ) ) {
				continue;
			}
			if ( null !== $limit && count( $out ) >= $limit ) {
				break;
			}
			$seen[ $t ] = 1;
			$out[]      = $t;
		}
	};
	if ( '' !== trim( (string) $focus_kw ) ) {
		$add( gk360_slug_tokens( $focus_kw ), null );
	}
	$add( gk360_slug_tokens( $text ), $cfg['max_words'] );
	if ( count( $out ) < $cfg['min_words'] ) {
		foreach ( gk360_slug_tokens( $text ) as $t ) {
			if ( ! isset( $seen[ $t ] ) ) {
				$seen[ $t ] = 1;
				$out[]      = $t;
			}
			if ( count( $out ) >= $cfg['min_words'] ) {
				break;
			}
		}
	}
	$slug = implode( '-', $out );
	if ( strlen( $slug ) > $cfg['max_len'] ) {
		$slug = (string) preg_replace( '/-[^-]*$/', '', substr( $slug, 0, $cfg['max_len'] ) );
	}
	return sanitize_title( $slug );
}

/**
 * Only published items, or unpublished ones the current user may edit, are compared and shown.
 *
 * @param object $row Row with ID and post_status.
 * @return bool
 */
function gk360_slug_visible( $row ) {
	return 'publish' === $row->post_status || current_user_can( 'edit_post', (int) $row->ID );
}

/**
 * Exact and near-duplicate slugs.
 *
 * @param string $slug       Slug.
 * @param int    $exclude_id Post to ignore.
 * @return array
 */
function gk360_slug_duplicates( $slug, $exclude_id = 0 ) {
	global $wpdb;
	$cfg = gk360_slug_config();
	$res = array(
		'exact' => 0,
		'near'  => array(),
	);
	$res['exact'] = gk360_slug_taken( $slug, $exclude_id );
	$mine = array_filter( explode( '-', $slug ) );
	if ( ! $mine ) {
		return $res;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- editor-only lookup; must be fresh.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_title, post_status FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status IN ('publish','draft','pending','future') AND ID <> %d AND post_name <> '' ORDER BY ID DESC LIMIT %d", (int) $exclude_id, (int) $cfg['scan_limit'] ) );
	foreach ( (array) $rows as $r ) {
		$other = array_filter( explode( '-', $r->post_name ) );
		if ( ! $other || ! gk360_slug_visible( $r ) ) {
			continue;
		}
		$ratio = count( array_intersect( $mine, $other ) ) / max( count( $mine ), 1 );
		if ( $ratio >= $cfg['near_ratio'] ) {
			$res['near'][] = array(
				'ID'    => (int) $r->ID,
				'slug'  => $r->post_name,
				'title' => $r->post_title,
				'ratio' => round( $ratio, 2 ),
			);
		}
	}
	usort(
		$res['near'],
		function ( $a, $b ) {
			return $b['ratio'] <=> $a['ratio'];
		}
	);
	return $res;
}

/**
 * ID of a visible post (any post type) that already uses this exact slug, or 0.
 *
 * @param string $slug       Slug.
 * @param int    $exclude_id Post to ignore.
 * @return int
 */
function gk360_slug_taken( $slug, $exclude_id = 0 ) {
	global $wpdb;
	if ( '' === (string) $slug ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- editor-only lookup across all post types; must be fresh.
	$same = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_name = %s AND post_status IN ('publish','draft','pending','future') AND ID <> %d LIMIT 20", $slug, (int) $exclude_id ) );
	foreach ( (array) $same as $r ) {
		if ( gk360_slug_visible( $r ) ) {
			return (int) $r->ID;
		}
	}
	return 0;
}

/**
 * Whether a trailing "-N" looks like the suffix WordPress adds to avoid a duplicate slug.
 *
 * WordPress appends -2, -3, ... only when the slug without that number is already taken, so a
 * number is flagged only when N >= 2 and the base slug is used by another post or page.
 * Years and other meaningful numbers (e.g. "seo-trends-2027") are not flagged on their own.
 *
 * @param string $slug       Slug.
 * @param int    $exclude_id Post to ignore.
 * @return bool
 */
function gk360_slug_auto_suffix( $slug, $exclude_id = 0 ) {
	if ( ! preg_match( '/^(.+)-(\d+)$/', (string) $slug, $m ) ) {
		return false;
	}
	$n = (int) $m[2];
	if ( $n < 2 ) {
		return false;
	}
	return gk360_slug_taken( $m[1], $exclude_id ) > 0;
}

/**
 * Scores a slug 0-100 and lists the issues.
 *
 * @param string $slug       Slug.
 * @param string $focus_kw   Focus keyword.
 * @param int    $exclude_id Post to ignore.
 * @return array
 */
function gk360_slug_score( $slug, $focus_kw = '', $exclude_id = 0 ) {
	$cfg    = gk360_slug_config();
	$score  = 100;
	$issues = array();
	$words  = array_filter( explode( '-', $slug ) );
	if ( strlen( $slug ) > $cfg['max_len'] ) {
		$score -= 15;
		/* translators: %d: maximum number of characters. */
		$issues[] = sprintf( __( 'Longer than %d characters.', 'geo-360-ai-search-toolkit' ), $cfg['max_len'] );
	}
	if ( count( $words ) > $cfg['max_words'] ) {
		$score -= 15;
		/* translators: %d: maximum number of words. */
		$issues[] = sprintf( __( 'More than %d words.', 'geo-360-ai-search-toolkit' ), $cfg['max_words'] );
	}
	if ( count( $words ) < $cfg['min_words'] ) {
		$score   -= 20;
		$issues[] = __( 'Too short or vague.', 'geo-360-ai-search-toolkit' );
	}
	foreach ( $words as $w ) {
		if ( in_array( $w, $cfg['stopwords'], true ) ) {
			$score -= 5;
			/* translators: %s: stop word. */
			$issues[] = sprintf( __( 'Contains the stop word "%s".', 'geo-360-ai-search-toolkit' ), $w );
		}
	}
	if ( gk360_slug_auto_suffix( $slug, $exclude_id ) ) {
		$score   -= 25;
		$issues[] = __( 'Ends with a number (WordPress added it to avoid a duplicate). Make it different by meaning instead.', 'geo-360-ai-search-toolkit' );
	}
	if ( '' !== $focus_kw ) {
		$kw = array_filter( explode( '-', gk360_slug_make( $focus_kw ) ) );
		if ( $kw && count( array_intersect( $kw, $words ) ) / count( $kw ) < 0.5 ) {
			$score   -= 20;
			$issues[] = __( 'Does not contain enough of the focus keyword.', 'geo-360-ai-search-toolkit' );
		}
	}
	$dup = gk360_slug_duplicates( $slug, $exclude_id );
	if ( $dup['exact'] ) {
		$score -= 40;
		/* translators: %d: post ID. */
		$issues[] = sprintf( __( 'Same slug as post #%d.', 'geo-360-ai-search-toolkit' ), $dup['exact'] );
	}
	if ( $dup['near'] ) {
		$score -= 15;
		$g      = $dup['near'][0];
		/* translators: 1: similarity percentage, 2: post ID, 3: slug. */
		$issues[] = sprintf( __( '%1$d%% similar to post #%2$d (%3$s): risk of keyword cannibalization.', 'geo-360-ai-search-toolkit' ), (int) ( $g['ratio'] * 100 ), $g['ID'], $g['slug'] );
	}
	return array(
		'score'  => max( 0, $score ),
		'issues' => $issues,
		'dup'    => $dup,
	);
}

/**
 * Suggests one of the site's existing categories (never creates one).
 *
 * @param string $title   Title.
 * @param string $content Content.
 * @return WP_Term|null
 */
function gk360_category_suggest( $title, $content = '' ) {
	$cats = get_categories( array( 'hide_empty' => false ) );
	if ( ! $cats ) {
		return null;
	}
	$hay  = strtolower( remove_accents( $title . ' ' . wp_strip_all_tags( $content ) ) );
	$best = null;
	$top  = 0;
	foreach ( $cats as $c ) {
		if ( in_array( $c->slug, array( 'uncategorized', 'uncategorised' ), true ) ) {
			continue;
		}
		$tokens = array_filter( explode( '-', $c->slug ) );
		if ( ! $tokens ) {
			continue;
		}
		$hit = 0;
		foreach ( $tokens as $t ) {
			if ( false !== strpos( $hay, $t ) ) {
				++$hit;
			}
		}
		$ratio = $hit / count( $tokens );
		if ( $ratio > $top ) {
			$top  = $ratio;
			$best = $c;
		}
	}
	return ( $best && $top >= 0.5 ) ? $best : null;
}

/**
 * Focus keyword from Rank Math or Yoast SEO, if one of them is used.
 *
 * @param int $id Post ID.
 * @return string
 */
function gk360_slug_focus_kw( $id ) {
	$kw = (string) get_post_meta( $id, 'rank_math_focus_keyword', true );
	if ( '' === $kw ) {
		$kw = (string) get_post_meta( $id, '_yoast_wpseo_focuskw', true );
	}
	$kw = explode( ',', $kw );
	return trim( $kw[0] );
}

/**
 * Editor box.
 *
 * @param WP_Post $post Post.
 */
function gk360_slug_box( $post ) {
	$kw   = gk360_slug_focus_kw( $post->ID );
	$slug = $post->post_name;
	echo '<div class="gk360-box">';
	if ( '' === $slug ) {
		if ( '' === trim( $post->post_title ) ) {
			echo '<p class="gk360-muted">' . esc_html__( 'Add a title and save to get a slug suggestion.', 'geo-360-ai-search-toolkit' ) . '</p></div>';
			return;
		}
		$slug = gk360_slug_make( $post->post_title, $kw );
		/* translators: %s: suggested slug. */
		echo '<p>' . esc_html( sprintf( __( 'Suggested slug: %s', 'geo-360-ai-search-toolkit' ), $slug ) ) . '</p>';
	}
	$r = gk360_slug_score( $slug, $kw, $post->ID );
	list( $label, $color ) = GK360_Analyzer::grade( $r['score'] );
	printf( '<div class="gk360-score gk360-score-sm" style="color:%1$s">%2$d<span>/100</span></div><div class="gk360-grade" style="color:%1$s">%3$s</div>', esc_attr( $color ), (int) $r['score'], esc_html( $label ) );
	if ( $r['issues'] ) {
		echo '<ul class="gk360-list">';
		foreach ( $r['issues'] as $i ) {
			echo '<li>' . esc_html( $i ) . '</li>';
		}
		echo '</ul>';
	}
	$better = gk360_slug_make( $post->post_title, $kw );
	if ( $better && $better !== $slug ) {
		/* translators: %s: alternative slug. */
		echo '<p class="gk360-muted">' . esc_html( sprintf( __( 'Alternative from the title: %s', 'geo-360-ai-search-toolkit' ), $better ) ) . '</p>';
	}
	if ( 'post' === $post->post_type ) {
		$cat = gk360_category_suggest( $post->post_title, $post->post_content );
		if ( $cat ) {
			/* translators: %s: category name. */
			echo '<p class="gk360-muted">' . esc_html( sprintf( __( 'Suggested category: %s', 'geo-360-ai-search-toolkit' ), $cat->name ) ) . '</p>';
		}
	}
	echo '</div>';
}

add_action(
	'add_meta_boxes',
	function () {
		add_meta_box( 'gk360-slug', __( 'Slug advisor', 'geo-360-ai-search-toolkit' ), 'gk360_slug_box', array( 'post', 'page' ), 'side', 'low' );
	}
);
