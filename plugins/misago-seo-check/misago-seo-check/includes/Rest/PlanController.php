<?php
namespace CIH\AiBlogAgent\Rest;

use CIH\AiBlogAgent\Bing;
use CIH\AiBlogAgent\Errors;
use CIH\AiBlogAgent\IndexNow;
use CIH\AiBlogAgent\Logger;
use CIH\AiBlogAgent\Proposals;
use CIH\AiBlogAgent\Similarity;

defined( 'ABSPATH' ) || exit;

/**
 * 「何を書くか」を考える入口（無料版。0.9.6 で直販版から移した）。
 * 過去の記事・タイトルの重なり確認・タイトル案・記事の設計表。書く入口（下書き）は直販版。
 */
final class PlanController {

	/** ブラウザ方式で渡してよい入口（この分）。 */
	const BROWSER_ALLOWED = array(
		array( 'GET', '#^/posts/history$#' ),
		array( 'POST', '#^/titles/check$#' ),
		array( 'GET', '#^/proposals$#' ),
		array( 'POST', '#^/proposals$#' ),
		array( 'POST', '#^/proposals/select$#' ),
		array( 'POST', '#^/proposals/\d+/design$#' ),
	);

	public static function register() {
		$read    = AgentController::CAP_READ;
		$propose = AgentController::CAP_PROPOSE;
		$a       = array( AgentController::class, 'route' );
		$a( '/posts/history', 'GET', array( __CLASS__, 'history' ), $read );
		$a( '/titles/check', 'POST', array( __CLASS__, 'titles_check' ), $read );
		$a( '/proposals', 'GET', array( __CLASS__, 'proposals' ), $read );
		$a( '/proposals', 'POST', array( __CLASS__, 'add_proposals' ), $propose, true );
		$a( '/proposals/select', 'POST', array( __CLASS__, 'select_proposals' ), $propose, true );
		$a( '/proposals/(?P<id>\d+)/design', 'POST', array( __CLASS__, 'design' ), $propose, true );

		$r = array( AdminController::class, 'route' );
		$r( '/admin/proposals', 'GET', array( __CLASS__, 'admin_list' ) );
		$r( '/admin/proposals/select', 'POST', array( __CLASS__, 'admin_select' ) );
		$r( '/admin/proposals/status', 'POST', array( __CLASS__, 'admin_status' ) );
		$r( '/admin/proposals/(?P<id>\d+)/link', 'POST', array( __CLASS__, 'admin_link' ) );
		$r( '/admin/proposals/(?P<id>\d+)/title', 'POST', array( __CLASS__, 'admin_title' ) );
		$r( '/admin/indexnow', 'GET', array( __CLASS__, 'indexnow' ) );
		$r( '/admin/bing', 'GET', array( __CLASS__, 'bing_status' ) );
		$r( '/admin/bing/key', 'POST', array( __CLASS__, 'bing_key' ) );
		$r( '/admin/bing/site', 'POST', array( __CLASS__, 'bing_site' ) );
		$r( '/admin/bing/fetch', 'POST', array( __CLASS__, 'bing_fetch' ) );
		$r( '/admin/bing/forget', 'POST', array( __CLASS__, 'bing_forget' ) );
		$r( '/admin/bing/compare', 'GET', array( __CLASS__, 'bing_compare' ) );
	}

	public static function browser_allowed( $list ) {
		return array_merge( (array) $list, self::BROWSER_ALLOWED );
	}

	/** 本文の H2 の文（「よくある質問」も含む）。 */
	public static function h2_from( $html ) {
		preg_match_all( '#<h2[^>]*>(.*?)</h2>#is', (string) $html, $m );
		return array_values(
			array_filter(
				array_map(
					static function ( $h ) {
						return trim( html_entity_decode( wp_strip_all_tags( $h ), ENT_QUOTES, 'UTF-8' ) );
					},
					$m[1]
				)
			)
		);
	}

	/** 過去の記事（タイトル・状態・狙った言葉・H2・カテゴリー）。人が書いた記事も含む。 */
	public static function history( \WP_REST_Request $req ) {
		global $wpdb;
		$limit  = min( 100, max( 1, (int) ( $req['limit'] ?? 20 ) ) );
		$cursor = (int) ( $req['cursor'] ?? 0 );
		$below  = $cursor > 0 ? $cursor : PHP_INT_MAX;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_status, post_date, post_content FROM %i WHERE post_type = 'post' AND post_status IN ('publish','future','draft','pending','private') AND ID < %d ORDER BY ID DESC LIMIT %d", $wpdb->posts, $below, $limit ) );
		$items  = array();
		foreach ( (array) $rows as $r ) {
			$h2   = json_decode( (string) get_post_meta( $r->ID, '_aiag_h2_list', true ), true );
			$cats = wp_get_post_categories( $r->ID, array( 'fields' => 'names' ) );
			$item = array(
				'id'       => (int) $r->ID,
				'title'    => html_entity_decode( (string) $r->post_title, ENT_QUOTES, 'UTF-8' ),
				'url'      => 'publish' === $r->post_status ? get_permalink( $r->ID ) : '',
				'status'   => $r->post_status,
				'focus_kw' => (string) get_post_meta( $r->ID, '_aiag_focus_kw', true ),
				'h2'       => is_array( $h2 ) ? $h2 : self::h2_from( $r->post_content ),
				'category' => $cats,
				'date'     => $r->post_date,
			);
			// 直販版は、AIの記事の状態（確認待ち・予約済みなど）を足す
			$items[] = (array) apply_filters( 'aiag_history_item', $item, (int) $r->ID );
		}
		$next = count( $items ) === $limit ? end( $items )['id'] : null;
		return array( 'items' => $items, 'next_cursor' => $next );
	}

	public static function titles_check( \WP_REST_Request $req ) {
		$titles = (array) $req->get_param( 'titles' );
		if ( count( $titles ) > 20 ) {
			return Errors::make( 'aiag_invalid', 'titles は20件までです。', 422 );
		}
		$out = array();
		foreach ( $titles as $t ) {
			$out[] = array( 'title' => (string) $t ) + Similarity::check_title( (string) $t );
		}
		return array( 'results' => $out );
	}

	public static function proposals( \WP_REST_Request $req ) {
		return array( 'items' => Proposals::items( (string) ( $req['status'] ?? 'selected' ), (int) ( $req['limit'] ?? 100 ) ) );
	}

	public static function add_proposals( \WP_REST_Request $req ) {
		$items = Proposals::validate( $req->get_param( 'titles' ) );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		return AgentController::simple_write(
			$req,
			'POST /aiag/v1/proposals',
			array( 'titles' => $items ),
			function ( $row ) use ( $items ) {
				return Proposals::save( $items, $row->request_key, (int) $row->actor_id );
			},
			201
		);
	}

	/** 利用者がチャットで選んだタイトル案を「選ばれた」にする（記録は利用者の選択として残す）。 */
	public static function select_proposals( \WP_REST_Request $req ) {
		$r = Proposals::select( (array) $req->get_param( 'ids' ), get_current_user_id() );
		if ( ! is_wp_error( $r ) ) {
			Logger::log( 'info', 'agent', 'proposals_selected_by_chat', 'user', get_current_user_id(), '利用者がチャットで選んだタイトル案を、AIが「選ばれた」にしました（' . (int) $r['selected'] . ' 件）' );
		}
		return $r;
	}

	/** タイトル案に、記事の設計表を付ける。 */
	public static function design( \WP_REST_Request $req ) {
		$id     = (int) $req['id'];
		$design = $req->get_param( 'design' );
		$check  = Proposals::clean_design( $design );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		return AgentController::simple_write(
			$req,
			'POST /aiag/v1/proposals/' . $id . '/design',
			array( 'design' => $check ),
			function () use ( $id, $check ) {
				return Proposals::set_design( $id, $check );
			}
		);
	}

	public static function admin_list( \WP_REST_Request $req ) {
		return array(
			'items'   => Proposals::items( (string) ( $req['status'] ?? 'proposed' ), 200 ),
			'waiting' => Proposals::count( 'selected' ) + Proposals::count( 'writing' ),
			'max'     => Proposals::MAX_SELECTED,
		);
	}

	public static function admin_select( \WP_REST_Request $req ) {
		return Proposals::select( (array) $req->get_param( 'ids' ), get_current_user_id() );
	}

	public static function admin_status( \WP_REST_Request $req ) {
		return Proposals::set_status( (array) $req->get_param( 'ids' ), (string) $req->get_param( 'to' ) );
	}

	public static function admin_title( \WP_REST_Request $req ) {
		return Proposals::retitle( (int) $req['id'], (string) $req->get_param( 'title' ), get_current_user_id() );
	}

	public static function admin_link( \WP_REST_Request $req ) {
		return Proposals::link( (int) $req['id'], (int) $req->get_param( 'post_id' ) );
	}

	public static function indexnow() {
		return IndexNow::status();
	}

	public static function bing_status() {
		return Bing::status();
	}

	/** キーを登録する（管理者だけ。キーは返さない）。 */
	public static function bing_key( \WP_REST_Request $req ) {
		$r = Bing::save_key( (string) $req->get_param( 'key' ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$f = Bing::fetch();
		return Bing::status() + array( 'fetch_error' => is_wp_error( $f ) ? $f->get_error_message() : '' );
	}

	public static function bing_site( \WP_REST_Request $req ) {
		$r = Bing::set_site( (string) $req->get_param( 'site' ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$f = Bing::fetch();
		return is_wp_error( $f ) ? $f : Bing::status();
	}

	public static function bing_fetch() {
		$f = Bing::fetch();
		return is_wp_error( $f ) ? $f : Bing::status();
	}

	public static function bing_forget() {
		return Bing::forget();
	}

	public static function bing_compare( \WP_REST_Request $req ) {
		return Bing::compare( (int) ( $req->get_param( 'limit' ) ?: 100 ) );
	}
}
