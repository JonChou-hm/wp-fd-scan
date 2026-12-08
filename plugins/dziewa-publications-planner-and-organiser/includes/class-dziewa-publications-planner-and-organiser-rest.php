<?php
/**
 * REST: przesuwanie, szybka edycja, duplikat, kosz.
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Rest {

	/**
	 * Pobierz wpis typu `post` lub błąd REST (spójne 403/404 z permission_callback).
	 *
	 * @param int    $post_id ID wpisu.
	 * @param string $cap     `edit_post` lub `delete_post`.
	 * @return WP_Post|WP_Error
	 */
	private static function get_post_or_error( $post_id, $cap ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type ) {
			return new WP_Error(
				'dpc_not_post',
				__( 'This content cannot be edited.', 'dziewa-publications-planner-and-organiser' ),
				array( 'status' => 404 )
			);
		}
		if ( ! current_user_can( $cap, $post_id ) ) {
			return new WP_Error(
				'dpc_forbidden',
				__( 'You are not allowed to change this post.', 'dziewa-publications-planner-and-organiser' ),
				array( 'status' => 403 )
			);
		}
		return $post;
	}

	/**
	 * Tylko istniejące terminy `category` (unikalne ID).
	 *
	 * @param int[] $ids ID z żądania.
	 * @return int[]|WP_Error
	 */
	private static function sanitize_category_term_ids( array $ids ) {
		$out  = array();
		$seen = array();
		foreach ( $ids as $raw ) {
			$tid = absint( $raw );
			if ( $tid < 1 || isset( $seen[ $tid ] ) ) {
				continue;
			}
			$term = get_term( $tid, 'category' );
			if ( ! $term || is_wp_error( $term ) ) {
				return new WP_Error(
					'dpc_invalid_category',
					__( 'One or more categories are invalid.', 'dziewa-publications-planner-and-organiser' ),
					array( 'status' => 400 )
				);
			}
			$seen[ $tid ] = true;
			$out[]        = $tid;
		}
		return $out;
	}

	/**
	 * @return void
	 */
	public static function register() {
		register_rest_route(
			'dziewa-publications-planner-and-organiser/v1',
			'/post/(?P<id>\\d+)/reschedule',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'reschedule' ),
				'permission_callback' => function ( $req ) {
					$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
					return $id > 0 && current_user_can( 'edit_post', $id );
				},
				'args'                => self::id_date_args(),
			)
		);
		register_rest_route(
			'dziewa-publications-planner-and-organiser/v1',
			'/post/(?P<id>\\d+)/quick-edit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'quick_edit' ),
				'permission_callback' => function ( $req ) {
					$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
					return $id > 0 && current_user_can( 'edit_post', $id );
				},
			)
		);
		register_rest_route(
			'dziewa-publications-planner-and-organiser/v1',
			'/post/(?P<id>\\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'duplicate' ),
				'permission_callback' => function ( $req ) {
					$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
					if ( $id < 1 || ! current_user_can( 'edit_post', $id ) ) {
						return false;
					}
					$pto = get_post_type_object( 'post' );
					return $pto && current_user_can( $pto->cap->create_posts );
				},
			)
		);
		register_rest_route(
			'dziewa-publications-planner-and-organiser/v1',
			'/post/(?P<id>\\d+)/trash',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'trash_post' ),
				'permission_callback' => function ( $req ) {
					$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
					return $id > 0 && current_user_can( 'delete_post', $id );
				},
			)
		);
		register_rest_route(
			'dziewa-publications-planner-and-organiser/v1',
			'/tags',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'tag_suggest' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'search' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			'dziewa-publications-planner-and-organiser/v1',
			'/week-preview',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'week_preview' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'week' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'cat'  => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'side' => array(
						'type'    => 'string',
						'default' => 'prev',
						'enum'    => array( 'prev', 'next' ),
					),
				),
			)
		);
	}

	/**
	 * Nazwy tagów pasujące do wpisywanego fragmentu (szybka edycja — podpowiedzi).
	 *
	 * @param WP_REST_Request $req Żądanie.
	 * @return WP_REST_Response
	 */
	public static function tag_suggest( $req ) {
		$search = $req instanceof WP_REST_Request ? (string) $req->get_param( 'search' ) : '';
		$search = trim( wp_unslash( $search ) );
		if ( strlen( $search ) < 1 ) {
			return new WP_REST_Response( array( 'tags' => array() ) );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'post_tag',
				'hide_empty' => false,
				'number'     => 25,
				'orderby'    => 'name',
				'order'      => 'ASC',
				'search'     => $search,
			)
		);
		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return new WP_REST_Response( array( 'tags' => array() ) );
		}
		$names = array();
		foreach ( $terms as $t ) {
			if ( is_object( $t ) && isset( $t->name ) ) {
				$names[] = (string) $t->name;
			}
		}
		return new WP_REST_Response(
			array(
				'tags' => array_values( array_unique( $names ) ),
			)
		);
	}

	/**
	 * HTML podglądu sąsiedniego tygodnia (ładowany na żądanie z kokpitu).
	 *
	 * @param WP_REST_Request $req Żądanie.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function week_preview( WP_REST_Request $req ) {
		$week_raw = (string) $req->get_param( 'week' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $week_raw ) ) {
			return new WP_Error(
				'dpc_invalid_week',
				__('Invalid week parameter.', 'dziewa-publications-planner-and-organiser'),
				array( 'status' => 400 )
			);
		}
		$side = (string) $req->get_param( 'side' );
		if ( 'next' !== $side ) {
			$side = 'prev';
		}
		$cat_id = absint( $req->get_param( 'cat' ) );
		if ( $cat_id > 0 ) {
			$t = get_term( $cat_id, 'category' );
			if ( ! $t || is_wp_error( $t ) ) {
				$cat_id = 0;
			}
		}
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $week_raw, wp_timezone() );
		if ( ! ( $dt instanceof DateTimeImmutable ) ) {
			return new WP_Error(
				'dpc_invalid_week',
				__('Invalid week parameter.', 'dziewa-publications-planner-and-organiser'),
				array( 'status' => 400 )
			);
		}
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-week-query.php';
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-item-render.php';
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-admin.php';

		$week_start = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_start_monday( (int) $dt->getTimestamp() );
		$week_end   = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_end_sunday( $week_start );
		$posts      = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::get_posts_for_range( $week_start, $week_end, 'post', $cat_id );
		$all_ids    = array_map( 'intval', wp_list_pluck( $posts, 'ID' ) );
		if ( ! empty( $all_ids ) ) {
			update_object_term_cache( $all_ids, 'post' );
		}
		$by_day    = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::group_by_day( $posts );
		$columns  = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::get_week_columns( $week_start );
		$week_ymd = wp_date( 'Y-m-d', (int) $week_start, wp_timezone() );

		$label_week_ui = wp_date( 'j F Y', (int) $week_start, wp_timezone() )
			. ' – '
			. wp_date( 'j F Y', (int) $week_end, wp_timezone() );
		$url_jump = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Admin::build_calendar_url(
			$week_ymd,
			$cat_id > 0 ? $cat_id : null
		);
		$frame_title = __('Drag the bottom-right corner to resize the week preview height.', 'dziewa-publications-planner-and-organiser');
		$aria_table  = ( 'next' === $side )
			? __('Preview: next week', 'dziewa-publications-planner-and-organiser')
			: __('Preview: previous week', 'dziewa-publications-planner-and-organiser');

		ob_start();
		require DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/partials/week-adjacent-inner.php';
		$html = (string) ob_get_clean();

		return new WP_REST_Response(
			array(
				'html' => $html,
			)
		);
	}

	/**
	 * @return array
	 */
	private static function id_date_args() {
		return array(
			'id'   => array( 'required' => true, 'type' => 'integer' ),
			'date' => array( 'required' => true, 'type' => 'string' ),
		);
	}

	/**
	 * Czy $date_ymd to jeden z 7 dni tygodnia od $monday_ymd.
	 *
	 * @param string $date_ymd   Dzień.
	 * @param string $monday_ymd Poniedziałek widoczny.
	 * @return bool
	 */
	public static function is_date_in_view_week( $date_ymd, $monday_ymd ) {
		$date_ymd  = (string) $date_ymd;
		$monday_ymd = (string) $monday_ymd;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_ymd ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $monday_ymd ) ) {
			return true;
		}
		$start = DateTime::createFromFormat( 'Y-m-d', $monday_ymd, wp_timezone() );
		$day   = DateTime::createFromFormat( 'Y-m-d', $date_ymd, wp_timezone() );
		if ( ! ( $start instanceof DateTime && $day instanceof DateTime ) ) {
			return true;
		}
		$start->setTime( 0, 0, 0 );
		$day->setTime( 0, 0, 0 );
		$last = ( clone $start );
		$last->modify( '+6 days' );
		return ( $day >= $start && $day <= $last );
	}

	/**
	 * @param string $raw Czas: H:i albo H:i:s.
	 * @return string H:i:s
	 */
	public static function normalize_time( $raw ) {
		$raw = (string) $raw;
		$raw = trim( $raw );
		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $raw, $m ) ) {
			return sprintf( '%02d:%02d:00', (int) $m[1], (int) $m[2] );
		}
		if ( preg_match( '/^(\d{1,2}):(\d{2}):(\d{2})$/', $raw, $m ) ) {
			return sprintf( '%02d:%02d:%02d', (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		return '12:00:00';
	}

	/**
	 * Status po dowolnej edycji daty.
	 *
	 * @param int $post_id ID.
	 * @return void
	 */
	private static function maybe_fix_status( $post_id ) {
		$after = get_post( (int) $post_id );
		if ( ! $after || ! isset( $after->post_status ) || ! $after->post_date ) {
			return;
		}
		$u = get_post_time( 'U', false, $after, true );
		if ( false === $u ) {
			return;
		}
		$now  = (int) current_time( 'timestamp' );
		$st   = (string) $after->post_status;
		$in_f = in_array( $st, array( 'draft', 'pending' ), true );
		if ( $u > $now && $in_f && current_user_can( 'edit_post', $post_id ) ) {
			wp_update_post(
				array(
					'ID'          => (int) $post_id,
					'post_status' => 'future',
				)
			);
		} elseif ( $u <= $now && 'future' === $st ) {
			$n = current_user_can( 'publish_post', (int) $post_id ) ? 'publish' : 'draft';
			wp_update_post(
				array(
					'ID'          => (int) $post_id,
					'post_status' => $n,
				)
			);
		}
	}

	/**
	 * @param WP_REST_Request $req Żądanie.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reschedule( $req ) {
		$id   = (int) $req->get_param( 'id' );
		$date = (string) $req->get_param( 'date' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return new WP_Error( 'dpc_bad_date', __('Invalid date. Use YYYY-MM-DD.', 'dziewa-publications-planner-and-organiser'), array( 'status' => 400 ) );
		}
		$post = self::get_post_or_error( $id, 'edit_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$time = get_post_time( 'H:i:s', false, $post, true );
		$json = $req->get_json_params();
		if ( is_array( $json ) && isset( $json['time'] ) && (string) $json['time'] !== '' ) {
			$time = self::normalize_time( (string) $json['time'] );
		}
		$local = $date . ' ' . ( $time ? $time : '12:00:00' );
		$gms   = get_gmt_from_date( $local );
		if ( ! is_string( $gms ) || '' === $gms ) {
			return new WP_Error( 'dpc_gmt', __('Could not convert the timezone.', 'dziewa-publications-planner-and-organiser'), array( 'status' => 500 ) );
		}
		$result = wp_update_post(
			array(
				'ID'            => $id,
				'post_date'     => $local,
				'post_date_gmt' => $gms,
				'edit_date'     => true,
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::maybe_fix_status( $id );
		$fresh = get_post( (int) $id );
		$old_day = ! empty( $post->post_date ) ? substr( (string) $post->post_date, 0, 10 ) : '';
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-item-render.php';
		$item_html = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Item_Render::get_article_html( $fresh, $date, false );
		return new WP_REST_Response(
			array(
				'reload'    => false,
				'day'       => $date,
				'old_day'   => $old_day,
				'item_id'   => (int) $id,
				'item_html' => $item_html,
				'id'        => (int) $id,
				'post_date' => $fresh && isset( $fresh->post_date ) ? (string) $fresh->post_date : '',
			)
		);
	}

	/**
	 * @param WP_REST_Request $req Żądanie.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function quick_edit( $req ) {
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-item-render.php';
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-category-colors.php';

		$id = (int) $req->get_param( 'id' );
		$body = $req->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$date  = isset( $body['date'] ) ? (string) $body['date'] : '';
		$time  = isset( $body['time'] ) ? self::normalize_time( (string) $body['time'] ) : '12:00:00';
		$cats  = isset( $body['categories'] ) && is_array( $body['categories'] ) ? array_map( 'absint', $body['categories'] ) : array();
		$tags  = isset( $body['tags'] ) ? sanitize_text_field( (string) $body['tags'] ) : '';
		$vieww = isset( $body['view_week'] ) ? (string) $body['view_week'] : '';
		$old_d = isset( $body['old_day'] ) ? (string) $body['old_day'] : '';
		$cats  = array_values( array_filter( $cats, static function ( $v ) { return (int) $v > 0; } ) );
		$cats  = self::sanitize_category_term_ids( $cats );
		if ( is_wp_error( $cats ) ) {
			return $cats;
		}

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return new WP_Error( 'dpc_bad_date', __('Invalid date.', 'dziewa-publications-planner-and-organiser'), array( 'status' => 400 ) );
		}
		$local = $date . ' ' . $time;
		$gms   = get_gmt_from_date( $local );
		if ( ! is_string( $gms ) || '' === $gms ) {
			return new WP_Error( 'dpc_gmt', __('Could not convert the timezone.', 'dziewa-publications-planner-and-organiser'), array( 'status' => 500 ) );
		}
		$post = self::get_post_or_error( $id, 'edit_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$title = isset( $body['title'] ) ? sanitize_text_field( (string) $body['title'] ) : '';
		if ( '' === $title ) {
			$title = (string) $post->post_title;
		}
		$upd = array(
			'ID'            => $id,
			'post_title'   => $title,
			'post_date'    => $local,
			'post_date_gmt' => $gms,
			'edit_date'     => true,
		);
		$res  = wp_update_post( $upd, true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		self::maybe_fix_status( (int) $id );
		wp_set_object_terms( (int) $id, $cats, 'category', false );
		wp_set_post_tags( (int) $id, $tags, false );
		$up = get_post( (int) $id );
		if ( ! is_object( $up ) || ! ( $up instanceof WP_Post ) ) {
			return new WP_Error( 'dpc_fail', __('Saved, but the post could not be read back.', 'dziewa-publications-planner-and-organiser'), array( 'status' => 500 ) );
		}
		$in_week = ( '' === $vieww ) || self::is_date_in_view_week( $date, $vieww );
		if ( ! $in_week ) {
			return new WP_REST_Response( array( 'reload' => true, 'message' => '' ) );
		}
		$html  = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Item_Render::get_article_html( $up, (string) $date, false );
		$old   = ( '' !== $old_d && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $old_d ) ) ? $old_d : (string) substr( (string) $post->post_date, 0, 10 );
		return new WP_REST_Response(
			array(
				'reload'    => false,
				'day'       => $date,
				'old_day'   => $old,
				'item_id'   => (int) $id,
				'item_html' => $html,
			)
		);
	}

	/**
	 * @param WP_REST_Request $req Żądanie.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function duplicate( $req ) {
		$id   = (int) $req->get_param( 'id' );
		$body = $req->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$date = isset( $body['date'] ) ? (string) $body['date'] : '';
		$time = isset( $body['time'] ) ? self::normalize_time( (string) $body['time'] ) : '12:00:00';
		$as   = isset( $body['as'] ) && 'future' === (string) $body['as'] ? 'future' : 'draft';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return new WP_Error( 'dpc_bad_date', __('Invalid target date.', 'dziewa-publications-planner-and-organiser'), array( 'status' => 400 ) );
		}
		$src = self::get_post_or_error( $id, 'edit_post' );
		if ( is_wp_error( $src ) ) {
			return $src;
		}
		$local = $date . ' ' . $time;
		$gms   = get_gmt_from_date( $local );
		if ( ! is_string( $gms ) || '' === $gms ) {
			return new WP_Error( 'dpc_gmt', __('Timezone error.', 'dziewa-publications-planner-and-organiser'), array( 'status' => 500 ) );
		}
		$dt  = DateTime::createFromFormat( 'Y-m-d H:i:s', $date . ' ' . $time, wp_timezone() );
		$u_t = ( $dt instanceof DateTime ) ? (int) $dt->getTimestamp() : 0;
		$now = (int) current_time( 'timestamp' );
		$as_future      = ( 'future' === $as && $u_t > $now + 1 );
		$post_status_in = ( $as_future && current_user_can( 'publish_posts' ) ) ? 'future' : 'draft';
		$new_t          = trim( (string) $src->post_title );
		$suffix         = _x( '(copy)', 'Suffix for duplicated post title', 'dziewa-publications-planner-and-organiser' );
		$new_t          = ( '' !== $new_t ? $new_t . ' ' : '' ) . $suffix;
		$new = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => 'post',
					'post_title'     => $new_t,
					'post_content'   => $src->post_content,
					'post_excerpt'   => (string) $src->post_excerpt,
					'post_status'    => $post_status_in,
					'post_date'      => $local,
					'post_date_gmt'  => $gms,
					'post_author'    => (int) $src->post_author,
					'comment_status' => (string) $src->comment_status,
					'ping_status'    => (string) $src->ping_status,
				)
			),
			true
		);
		if ( is_wp_error( $new ) || (int) $new < 1 ) {
			return is_wp_error( $new ) ? $new : new WP_Error( 'dpc_dup', __('Could not create a copy.', 'dziewa-publications-planner-and-organiser') );
		}
		$new = (int) $new;
		$cats = wp_get_post_categories( (int) $id );
		if ( is_array( $cats ) && ! empty( $cats ) ) {
			wp_set_object_terms( $new, $cats, 'category', false );
		}
		$tag_names = wp_get_post_tags( (int) $id, array( 'fields' => 'names' ) );
		if ( is_array( $tag_names ) && ! empty( $tag_names ) ) {
			wp_set_post_tags( $new, $tag_names, false );
		}
		$ed = get_edit_post_link( $new, 'raw' );
		return new WP_REST_Response(
			array(
				'id'      => $new,
				'edit_url' => is_string( $ed ) ? $ed : '',
			)
		);
	}

	/**
	 * Przeniesienie wpisu do kosza.
	 *
	 * @param WP_REST_Request $req Żądanie.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function trash_post( $req ) {
		$id = (int) $req->get_param( 'id' );
		$post = self::get_post_or_error( $id, 'delete_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$day = ! empty( $post->post_date ) ? substr( (string) $post->post_date, 0, 10 ) : '';
		$result = wp_trash_post( $id, false );
		if ( false === $result ) {
			return new WP_Error( 'dpc_trash_fail', __('Could not move the post to trash.', 'dziewa-publications-planner-and-organiser'), array( 'status' => 500 ) );
		}
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'item_id' => $id,
				'day'     => $day,
			)
		);
	}
}

