<?php
/**
 * Pobieranie wpisów na tydzień w oparciu o datę publikacji (post_date).
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query {

	/**
	 * Poniedziałek 00:00:00 w strefie witryny (ISO: dzień 1 = pon.).
	 *
	 * @param int|null $ts Dowolna data w tym tygodniu (Unix). Domyślnie „teraz” wg witryny.
	 * @return int Unix timestamp początku tygodnia (pon.).
	 */
	public static function week_start_monday( $ts = null ) {
		$zone = wp_timezone();
		$dt   = new DateTime( 'now', $zone );
		if ( null !== $ts ) {
			$dt->setTimestamp( (int) $ts );
		}
		$dt->setTime( 0, 0, 0 );
		$n = (int) $dt->format( 'N' );
		$dt->modify( '-' . ( $n - 1 ) . ' days' );
		return (int) $dt->getTimestamp();
	}

	/**
	 * Niedziela 23:59:59 tego samego tygodnia co $week_start_monday.
	 *
	 * @param int $week_start_monday Z DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_start_monday.
	 * @return int
	 */
	public static function week_end_sunday( $week_start_monday ) {
		return (int) $week_start_monday + ( 7 * DAY_IN_SECONDS ) - 1;
	}

	/**
	 * Pobierz wszystkie wpisy, których data publikacji wpada w przedział [start, end].
	 *
	 * Uwzględnia statusy typowe dla planu redakcyjnego; opublikowane tylko w tym przedziale
	 * (żeby widać było „co wyszło” w tym tygodniu).
	 *
	 * @param int    $start Unix start (włącznie).
	 * @param int    $end   Unix koniec (włącznie).
	 * @param string $post_type Typ wpisu.
	 * @param int    $category_id 0 = wszystkie; >0 = filtr kategorii (głównej taksonomii `category`).
	 * @param int|null $posts_per_page null = use filter `DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_max_posts_per_week_query` (default 2000; use `__return_zero` for unlimited) or -1; dodatnia liczba = twardy limit WP_Query.
	 * @return WP_Post[]
	 */
	public static function get_posts_for_range( $start, $end, $post_type = 'post', $category_id = 0, $posts_per_page = null ) {
		if ( null !== $posts_per_page ) {
			$ppp = max( 1, (int) $posts_per_page );
		} else {
			// Filter default 2000; return 0 for unlimited (e.g. add_filter( '...', '__return_zero' )).
			$max = (int) apply_filters( 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_max_posts_per_week_query', 2000 );
			$ppp = $max > 0 ? min( $max, 10000 ) : -1;
		}
		$args = array(
			'post_type'      => $post_type,
			'post_status'    => array( 'future', 'draft', 'pending', 'publish', 'private' ),
			'posts_per_page' => $ppp,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'date_query'     => array(
				array(
					'after'     => wp_date( 'Y-m-d H:i:s', (int) $start, wp_timezone() ),
					'before'    => wp_date( 'Y-m-d H:i:s', (int) $end, wp_timezone() ),
					'inclusive' => true,
				),
			),
			'no_found_rows'  => true,
		);
		$cat = (int) $category_id;
		if ( $cat > 0 && taxonomy_exists( 'category' ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy'         => 'category',
					'field'            => 'term_id',
					'terms'            => array( $cat ),
					'include_children' => true,
				),
			);
		}

		$q = new WP_Query( $args );
		/** @var WP_Post[] $posts */
		$posts = $q->posts;
		return $posts;
	}

	/**
	 * Grupuje wpisy po dniu (Y-m-d w strefie witryny) → lista WP_Post.
	 *
	 * @param WP_Post[] $posts Lista z get_posts_for_range.
	 * @return array<string,WP_Post[]>
	 */
	public static function group_by_day( array $posts ) {
		$out = array();
		foreach ( $posts as $post ) {
			$day = ! empty( $post->post_date ) ? substr( $post->post_date, 0, 10 ) : '';
			if ( '' === $day ) {
				continue;
			}
			if ( ! isset( $out[ $day ] ) ) {
				$out[ $day ] = array();
			}
			$out[ $day ][] = $post;
		}
		// Sortuj w obrębie dnia po godzinie.
		foreach ( $out as $day => &$list ) {
			usort(
				$list,
				static function ( $a, $b ) {
					return strcmp( $a->post_date, $b->post_date );
				}
			);
		}
		return $out;
	}

	/**
	 * 7 etykiet dni: pon.–niedz. dla podanego tygodnia.
	 *
	 * @param int $week_start_monday Unix.
	 * @return array<int,array{key:string,label_short:string,date_label:string,ts_start:int,ts_end:int}>
	 */
	public static function get_week_columns( $week_start_monday ) {
		$zone = wp_timezone();
		$base = new DateTime( 'now', $zone );
		$base->setTimestamp( (int) $week_start_monday );
		$base->setTime( 0, 0, 0 );
		$cols = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$d = clone $base;
			if ( $i > 0 ) {
				$d->modify( '+' . (int) $i . ' day' );
			}
			$key  = $d->format( 'Y-m-d' );
			$dow  = (int) $d->format( 'w' );
			$names = array(
				0 => __('Sunday', 'dziewa-publications-planner-and-organiser'),
				1 => __('Monday', 'dziewa-publications-planner-and-organiser'),
				2 => __('Tuesday', 'dziewa-publications-planner-and-organiser'),
				3 => __('Wednesday', 'dziewa-publications-planner-and-organiser'),
				4 => __('Thursday', 'dziewa-publications-planner-and-organiser'),
				5 => __('Friday', 'dziewa-publications-planner-and-organiser'),
				6 => __('Saturday', 'dziewa-publications-planner-and-organiser'),
			);
			$end = clone $d;
			$end->setTime( 23, 59, 59 );
			$cols[] = array(
				'key'         => $key,
				'label_short' => $names[ $dow ],
				'date_label'  => $d->format( 'd.m' ),
				'ts_start'    => (int) $d->getTimestamp(),
				'ts_end'      => (int) $end->getTimestamp(),
			);
		}
		return $cols;
	}
}
