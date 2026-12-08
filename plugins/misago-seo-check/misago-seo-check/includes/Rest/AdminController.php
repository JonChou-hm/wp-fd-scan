<?php
namespace CIH\AiBlogAgent\Rest;

use CIH\AiBlogAgent\AgentUser;
use CIH\AiBlogAgent\Control;
use CIH\AiBlogAgent\Errors;
use CIH\AiBlogAgent\Ga;
use CIH\AiBlogAgent\Gsc;
use CIH\AiBlogAgent\Improve;
use CIH\AiBlogAgent\Keywords;
use CIH\AiBlogAgent\Lock;
use CIH\AiBlogAgent\Logger;
use CIH\AiBlogAgent\NextStep;
use CIH\AiBlogAgent\Onboarding;
use CIH\AiBlogAgent\Prompts;
use CIH\AiBlogAgent\Requests;
use CIH\AiBlogAgent\Settings;
use CIH\AiBlogAgent\Targets;

defined( 'ABSPATH' ) || exit;

/**
 * 管理画面用API（Cookie＋X-WP-Nonce＋aiag_manage）。アプリケーションパスワードでは使えない。
 * 直販版の管理者用の入口（記事・ライセンス・画像など）は、直販版が route() で足す。
 */
final class AdminController {

	const NS = 'aiag/v1';

	/** 管理者用の入口を登録する（直販版も使う）。 */
	public static function route( $route, $method, $cb ) {
		register_rest_route(
			self::NS,
			$route,
			array(
				'methods'             => $method,
				'callback'            => function ( \WP_REST_Request $req ) use ( $cb ) {
					try {
						$res = call_user_func( $cb, $req );
					} catch ( \Throwable $e ) {
						Lock::release_all();
						Logger::log( 'error', 'system', 'exception', null, null, $e->getMessage() );
						$res = Errors::busy();
					}
					return is_wp_error( $res ) ? Errors::to_response( $res ) : rest_ensure_response( $res );
				},
				'permission_callback' => array( __CLASS__, 'permission' ),
			)
		);
	}

	public static function register() {
		$r = array( __CLASS__, 'route' );
		$r( '/admin/status', 'GET', array( __CLASS__, 'status' ) );
		$r( '/admin/kill', 'POST', array( __CLASS__, 'kill' ) );
		$r( '/admin/unkill', 'POST', array( __CLASS__, 'unkill' ) );
		$r( '/admin/agent-user', 'POST', array( __CLASS__, 'agent_user' ) );
		$r( '/admin/agent-user/revoke', 'POST', array( __CLASS__, 'revoke' ) );
		$r( '/admin/requests', 'GET', array( __CLASS__, 'requests' ) );
		$r( '/admin/keywords', 'GET', array( __CLASS__, 'list_keywords' ) );
		$r( '/admin/keywords', 'POST', array( __CLASS__, 'add_keywords' ) );
		$r( '/admin/keywords/(?P<id>\d+)/archive', 'POST', array( __CLASS__, 'archive_keyword' ) );
		$r( '/admin/keywords/archive', 'POST', array( __CLASS__, 'archive_keywords' ) );
		$r( '/admin/gsc/status', 'GET', array( __CLASS__, 'gsc_status' ) );
		$r( '/admin/setup', 'GET', array( __CLASS__, 'setup_get' ) );
		$r( '/admin/setup', 'POST', array( __CLASS__, 'setup_mark' ) );
		$r( '/admin/gsc/plan', 'GET', array( __CLASS__, 'gsc_plan' ) );
		$r( '/admin/gsc/import-day', 'POST', array( __CLASS__, 'gsc_import_day' ) );
		$r( '/admin/gsc/table', 'GET', array( __CLASS__, 'gsc_table' ) );
		$r( '/admin/gsc/history', 'GET', array( __CLASS__, 'gsc_history' ) );
		$r( '/admin/ga/overview', 'GET', array( __CLASS__, 'ga_overview' ) );
		$r( '/admin/ga/share', 'POST', array( __CLASS__, 'ga_share' ) ); // 0.9.34
		$r( '/admin/improve', 'GET', array( __CLASS__, 'improve_list' ) );
		$r( '/admin/improve/(?P<id>\d+)', 'POST', array( __CLASS__, 'improve_action' ) );
		$r( '/admin/settings', 'GET', array( __CLASS__, 'get_settings' ) );
		$r( '/admin/settings', 'POST', array( __CLASS__, 'save_settings' ) );
		$r( '/admin/prompts/(?P<key>[a-z-]+)', 'GET', array( __CLASS__, 'get_prompt' ) );
		$r( '/admin/prompts/(?P<key>[a-z-]+)', 'POST', array( __CLASS__, 'save_prompt' ) );
		$r( '/admin/php-notice-close', 'POST', array( __CLASS__, 'php_notice_close' ) );
		$r( '/admin/keywords/mark', 'POST', array( __CLASS__, 'keyword_mark' ) );
		$r( '/admin/keywords/issues', 'GET', array( __CLASS__, 'keyword_issues' ) ); // 0.9.34：表の確かめ
		$r( '/admin/keywords/fix', 'POST', array( __CLASS__, 'keyword_fix' ) );
		$r( '/admin/improve/results-seen', 'POST', array( __CLASS__, 'results_seen' ) );
		$r( '/admin/handoff', 'GET', array( __CLASS__, 'handoff_list' ) ); // 0.9.31
		$r( '/admin/handoff', 'POST', array( __CLASS__, 'handoff_add' ) );
		$r( '/admin/handoff/delete', 'POST', array( __CLASS__, 'handoff_delete' ) );
		$r( '/admin/onboarding', 'GET', array( Onboarding::class, 'state' ) );
		$r( '/admin/onboarding', 'POST', array( __CLASS__, 'onboarding_save' ) );
	}

	/** 検索順位の表から、検索語に印を付ける（目標・重要・不要・外す）。 */
	public static function keyword_mark( \WP_REST_Request $req ) {
		$term = (string) $req->get_param( 'term' );
		if ( '' === trim( $term ) || mb_strlen( $term ) > 191 ) {
			return Errors::make( 'aiag_invalid', 'キーワードを指定してください。', 422 );
		}
		return Targets::set_mark( $term, (string) $req->get_param( 'mark' ) );
	}

	/** 0.9.31：作業メモ（管理者が見る・足す・消す）。 */
	/** 0.9.34：キーワード表のまちがい（行ごとの印・理由・直し案）。 */
	public static function keyword_issues() {
		return array( 'issues' => (object) Keywords::issues() );
	}

	/** 0.9.34：チェックした行を、直し案のとおりに直す。 */
	public static function keyword_fix( \WP_REST_Request $req ) {
		$ids = array_values( array_filter( array_map( 'absint', (array) $req->get_param( 'ids' ) ) ) );
		if ( ! $ids ) {
			return Errors::make( 'aiag_invalid', '直す行を選んでください。', 422 );
		}
		return Keywords::fix( array_slice( $ids, 0, 500 ) ) + array( 'issues' => (object) Keywords::issues() );
	}

	/** 0.9.34：AI にアクセス解析の数字を渡すか。 */
	public static function ga_share( \WP_REST_Request $req ) {
		// 0.9.36（森さん）：内蔵ブラウザでも、管理者が押せば保存する（AI には押さないよう指示で伝える）
		return Ga::set_share( (bool) $req->get_param( 'on' ) );
	}

	/** 0.9.34：改善の結果を見た。 */
	public static function results_seen() {
		NextStep::mark_results_seen();
		return array( 'ok' => true );
	}

	public static function handoff_list() {
		return array( 'items' => \CIH\AiBlogAgent\Handoff::all() );
	}

	public static function handoff_add( \WP_REST_Request $req ) {
		return \CIH\AiBlogAgent\Handoff::add( array( 'done' => '', 'decided' => (string) $req->get_param( 'note' ), 'next' => '' ), 'admin' );
	}

	public static function handoff_delete( \WP_REST_Request $req ) {
		return \CIH\AiBlogAgent\Handoff::delete( (string) $req->get_param( 'id' ) );
	}

	public static function onboarding_save( \WP_REST_Request $req ) {
		return Onboarding::save( (array) $req->get_json_params() );
	}

	/** PHP の案内を閉じる（同じ PHP の版の間は出さない）。 */
	public static function php_notice_close() {
		update_user_meta( get_current_user_id(), 'aiag_php_notice_closed', PHP_VERSION );
		return array( 'closed' => true );
	}

	public static function permission() {
		if ( function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password() ) {
			return Errors::make( 'aiag_forbidden', '管理者用の操作は、接続用パスワードでは使えません。', 403, '管理画面から操作してください。' );
		}
		if ( ! current_user_can( 'aiag_manage' ) ) {
			return Errors::make( 'aiag_forbidden', '権限がありません。', 403 );
		}
		return true;
	}

	public static function status() {
		return (array) apply_filters(
			'aiag_admin_status',
			array(
				'control' => Control::fresh(),
				'site_id' => Lock::site_id(),
				'agent'   => (bool) Improve::writer(),
				'onboarding' => array( 'seen' => Onboarding::state()['seen'] ),
			)
		);
	}

	public static function kill( \WP_REST_Request $req ) {
		$v = $req->get_param( 'expected_control_version' );
		return Control::set_kill( true, null === $v ? null : (int) $v );
	}

	public static function unkill( \WP_REST_Request $req ) {
		$v = $req->get_param( 'expected_control_version' );
		$r = Control::set_kill( false, null === $v ? null : (int) $v );
		if ( ! is_wp_error( $r ) ) {
			// 直販版：止めている間に予定を過ぎた記事を保留にする（held に件数を入れる）
			$r = apply_filters( 'aiag_after_unkill', $r );
		}
		return $r;
	}

	public static function agent_user( \WP_REST_Request $req ) {
		$res = AgentUser::create_or_rotate();
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$out = rest_ensure_response( $res );
		$out->header( 'Cache-Control', 'no-store' );
		return $out;
	}

	public static function revoke() {
		return AgentUser::revoke();
	}

	public static function requests( \WP_REST_Request $req ) {
		global $wpdb;
		$status = sanitize_key( (string) ( $req['status'] ?? 'needs_review' ) );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT request_key, endpoint, status, post_id, reserved, quota_month, quota_counted, created_at, updated_at FROM %i WHERE status = %s ORDER BY id DESC LIMIT 100', Requests::table(), $status ) ); // phpcs:ignore
	}

	public static function setup_get() {
		return \CIH\AiBlogAgent\Setup::status();
	}

	public static function setup_mark( \WP_REST_Request $req ) {
		return \CIH\AiBlogAgent\Setup::mark( sanitize_key( (string) $req->get_param( 'key' ) ), (bool) $req->get_param( 'done' ), 'admin' );
	}

	public static function gsc_status() {
		return Gsc::status();
	}

	public static function gsc_plan() {
		return array( 'dates' => Gsc::plan() );
	}

	/** 1日分の取り込み。管理者本人の権限で Site Kit を呼ぶ（ほかの利用者に切り替えない）。 */
	public static function gsc_import_day( \WP_REST_Request $req ) {
		return Gsc::import_day( (string) $req->get_param( 'date' ) );
	}

	public static function gsc_table( \WP_REST_Request $req ) {
		return Gsc::table( (int) ( $req->get_param( 'days' ) ?: 28 ) );
	}

	public static function ga_overview( \WP_REST_Request $req ) {
		if ( $req->get_param( 'refresh' ) ) {
			Ga::refresh();
		}
		$ov = Ga::overview( (int) ( $req->get_param( 'days' ) ?: 28 ) );
		Ga::save_snapshot( $ov ); // 0.9.34：許可があれば、AI に渡すページごとの集計をとっておく
		if ( is_array( $ov ) ) {
			$ov['share'] = Ga::share_on() ? 'on' : 'off';
		}
		return $ov;
	}

	public static function gsc_history( \WP_REST_Request $req ) {
		return Gsc::history( (string) $req->get_param( 'type' ), (string) $req->get_param( 'key' ), (int) ( $req->get_param( 'days' ) ?: 90 ) );
	}

	public static function list_keywords( \WP_REST_Request $req ) {
		return Keywords::list_items( (int) ( $req['cursor'] ?? 0 ), 500 );
	}

	/** 1件（term, kind, priority, location, device）または CSV（csv）。 */
	public static function add_keywords( \WP_REST_Request $req ) {
		if ( null !== $req->get_param( 'csv' ) ) {
			return Keywords::import_csv( (string) $req->get_param( 'csv' ) );
		}
		$id      = Keywords::add( $req->get_param( 'term' ), (string) $req->get_param( 'kind' ), $req->get_param( 'priority' ), (string) $req->get_param( 'location' ), (string) ( $req->get_param( 'device' ) ?: 'all' ), 'admin', (int) $req->get_param( 'parent_id' ), 'word' ); // 0.9.34：短い言葉だけ
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		global $wpdb;
		$full    = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT search_term FROM %i WHERE id = %d', \CIH\AiBlogAgent\Db::t( 'keywords' ), (int) $id ) );
		$similar = array_values( array_diff( Keywords::similar( $full ), array( $full ) ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		// 0.9.33：同じ言葉がもうほかの段にあれば、何も言わずにそのままにせず、選んだ段へ移す（例：サブの「zoom」をメインに）
		$want = (int) $req->get_param( 'parent_id' );
		$now  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT parent_id FROM %i WHERE id = %d', \CIH\AiBlogAgent\Db::t( 'keywords' ), (int) $id ) );
		$moved = null;
		if ( $now !== $want ) {
			$m = Keywords::move( (int) $id, $want );
			if ( is_wp_error( $m ) ) {
				return $m;
			}
			$moved = $m['from'];
		}
		// 0.9.32：言葉は入力したまま残す。空白のあるなしだけが違う言葉があれば知らせる
		return array( 'id' => $id, 'term' => $full, 'similar' => $similar, 'moved' => null !== $moved, 'moved_from' => (string) $moved, 'issues' => Keywords::issues()[ (int) $id ] ?? array() );
	}

	public static function archive_keyword( \WP_REST_Request $req ) {
		return Keywords::archive( (int) $req['id'] );
	}

	/** まとめて削除（使わない状態にする。下のサブも含む）。 */
	public static function archive_keywords( \WP_REST_Request $req ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $req->get_param( 'ids' ) ) ) ) );
		if ( ! $ids ) {
			return Errors::make( 'aiag_invalid', '削除するキーワードを選んでください。', 422 );
		}
		if ( count( $ids ) > 500 ) {
			return Errors::make( 'aiag_invalid', '一度に削除できるのは500個までです。', 422 );
		}
		$n = 0;
		foreach ( $ids as $id ) {
			$n += (int) Keywords::archive( $id )['archived'];
		}
		Logger::log( 'info', 'admin', 'keywords_archived', 'user', get_current_user_id(), 'キーワードを ' . $n . ' 個削除しました（使わない状態）' );
		return array( 'archived' => $n );
	}

	public static function improve_list() {
		$targets = Targets::all( 100 );
		return array(
			'items'   => Improve::list_items(),
			'targets' => $targets,
			'candidates' => Improve::number_candidates( array_slice( $targets, 0, 30 ) ), // 0.9.34：数字から見た直す候補
			'auto'    => Settings::get( 'improve_auto' ),
			'agent' => (bool) Improve::writer(),
		);
	}

	/**
	 * 改善の操作。［見送る］［元に戻す］は無料版。
	 * ［反映する］［直して］［AIに直してもらう］は直販版（期限内）が入っているときだけ。
	 */
	public static function improve_action( \WP_REST_Request $req ) {
		$id  = (int) $req['id'];
		$by  = get_current_user_id();
		$act = (string) $req->get_param( 'action' );
		$w   = Improve::writer();
		if ( in_array( $act, array( 'apply', 'fix', 'request_fix' ), true ) && ! $w ) {
			return Errors::make( 'aiag_write_unavailable', 'この操作には、直販版（MISAGO Pro）が必要です。', 403, '［見送る］と［元に戻す］は、このままで使えます。' );
		}
		// 0.9.32：MISAGO を任された人でも、その記事を直す権限がなければ操作させない
		$prow = Improve::get( $id );
		if ( $prow && ! current_user_can( 'edit_post', (int) $prow->post_id ) ) {
			return Errors::make( 'aiag_forbidden', 'この記事を直す権限がありません。', 403 );
		}
		$run = function () use ( $id, $by, $act, $req, $w ) {
			// 0.9.32：画面で見た案と、今の案が同じか（別のタブで案が変わっていたら、読み直してもらう）
			if ( in_array( $act, array( 'apply', 'fix', 'skip', 'request_fix' ), true ) ) {
				$cur = Improve::get( $id );
				if ( ! $cur || (string) $req->get_param( 'ver' ) !== Improve::ver( $cur ) ) {
					return Errors::make( 'aiag_stale', 'この案は、画面を開いたあとで変わりました。', 409, '画面を読み直して、今の中身を確かめてから押してください。' );
				}
			}
			$opts = array(
				'heading_ok' => (bool) $req->get_param( 'heading_ok' ),
				'seen'       => (string) $req->get_param( 'seen' ), // ［それでも反映する］：警告で見せたページの版
			);
			switch ( $act ) {
				case 'apply':
					return $w::as_admin( static function () use ( $w, $id, $by, $opts ) {
						return $w::apply( $id, $by, $opts['heading_ok'], $opts['seen'] );
					} );
				case 'fix':
					return $w::as_admin( static function () use ( $w, $id, $by, $opts ) {
						return $w::fix( $id, $by, null, null, $opts );
					} );
				case 'revert':
					return Improve::revert( $id, $by, (bool) $req->get_param( 'force' ) );
				case 'skip':
				case 'request_fix':
					return Improve::decide( $id, $act, $by );
			}
			return Errors::make( 'aiag_invalid', 'action が正しくありません。', 422 );
		};
		return Lock::with( array( array( 'gate', null ) ), $run );
	}

	public static function get_settings() {
		$cats = get_categories( array( 'hide_empty' => false ) );
		$auth = get_users( array( 'capability' => 'edit_posts', 'fields' => array( 'ID', 'display_name' ) ) );
		return array(
			'settings'   => Settings::all(),
			'categories' => array_map(
				static function ( $c ) {
					return array( 'id' => (int) $c->term_id, 'name' => $c->name );
				},
				$cats
			),
			'authors'    => array_map(
				static function ( $u ) {
					return array( 'id' => (int) $u->ID, 'name' => $u->display_name );
				},
				$auth
			),
		);
	}

	public static function save_settings( \WP_REST_Request $req ) {
		return Settings::save( (array) $req->get_json_params() );
	}

	public static function get_prompt( \WP_REST_Request $req ) {
		$k = (string) $req['key'];
		if ( ! in_array( $k, Prompts::keys(), true ) ) {
			return Errors::make( 'aiag_not_found', 'プロンプトが見つかりません。', 404 );
		}
		$edited = get_option( Prompts::OPTION, array() );
		return array(
			'key'     => $k,
			'text'    => Prompts::get( $k ),
			'edited'  => ! empty( $edited[ $k ]['edited'] ),
			'raw'     => $edited[ $k ]['content'] ?? '',
			'bundled' => Prompts::bundled( $k ),
		);
	}

	public static function save_prompt( \WP_REST_Request $req ) {
		return Prompts::save( (string) $req['key'], (string) $req->get_param( 'content' ) );
	}
}
