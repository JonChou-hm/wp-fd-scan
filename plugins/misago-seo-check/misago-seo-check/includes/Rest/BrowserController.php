<?php
namespace CIH\AiBlogAgent\Rest;

use CIH\AiBlogAgent\AgentUser;
use CIH\AiBlogAgent\Errors;
use CIH\AiBlogAgent\Lock;
use CIH\AiBlogAgent\Logger;
use CIH\AiBlogAgent\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * ブラウザ方式（管理画面にログインした管理者のブラウザから、AIが作業する方式）。
 *
 * 管理者が「AIに頼む」画面から送った操作を、サーバーの中でエージェント用ユーザーとして
 * エージェント用APIに渡す。エージェント用APIの確認（権限・緊急停止・入力検証・再送対策。直販版ならライセンス・
 * 月の上限・重複チェック・下書きでしか保存しない）はすべてそのまま効く。
 *
 * - 使えるのは Cookie＋X-WP-Nonce でログインした aiag_manage の利用者だけ。接続用パスワードでは使えない。
 * - 渡せるのはエージェント用APIの決まった入口だけ（管理者用APIや他のAPIには渡さない）。
 * - 記事の持ち主・最終更新者はエージェント用ユーザーになる（人の変更の見分け方は今までと同じ）。
 * - 誰がブラウザ方式で操作したかは、ログに管理者のIDで残す。
 * - 接続用パスワードの失効（接続世代）は、外部のAIの合鍵を止めるもの。ブラウザ方式は止めない。
 *   ブラウザ方式を止めるには、設定の「ブラウザ方式」を切るか、［AIを止める］を使う。
 */
final class BrowserController {

	const NS = 'aiag/v1';

	/** 渡してよい入口（メソッド, 正規表現）。無料版のエージェント用APIと同じ一覧。直販版は aiag_browser_allowed で足す。 */
	const ALLOWED = array(
		array( 'GET', '#^/context$#' ),
		array( 'GET', '#^/requests/[A-Za-z0-9_-]{16,64}$#' ),
		array( 'GET', '#^/keywords$#' ),
		array( 'POST', '#^/keywords$#' ),
		array( 'POST', '#^/keywords/research$#' ),
		array( 'GET', '#^/link-candidates$#' ),
		array( 'GET', '#^/rankings$#' ),
		array( 'POST', '#^/rankings/import$#' ),
		array( 'POST', '#^/logs$#' ),
		array( 'POST', '#^/handoff$#' ),
		array( 'POST', '#^/site-profile$#' ),
		array( 'GET', '#^/diagnostics$#' ),
		array( 'GET', '#^/analytics/pages$#' ), // 0.9.34：管理者が許可したときだけ中身を返す
		array( 'GET', '#^/improve/candidates$#' ),
		array( 'GET', '#^/improve/targets$#' ),
		array( 'GET', '#^/improve/posts/\d+$#' ),
		array( 'GET', '#^/improve$#' ),
		array( 'POST', '#^/improve$#' ),
		array( 'GET', '#^/setup$#' ),
		array( 'POST', '#^/setup$#' ),
		array( 'GET', '#^/store$#' ), // 1.0.2：Google マップ（読むだけ）
	);

	/** @return array<int,array{0:string,1:string}> */
	public static function allowed_list() {
		return (array) apply_filters( 'aiag_browser_allowed', self::ALLOWED );
	}

	public static function register() {
		register_rest_route(
			self::NS,
			'/browser/call',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'call' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
			)
		);
	}

	public static function permission() {
		if ( function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password() ) {
			return Errors::make( 'aiag_forbidden', 'ブラウザ方式は、接続用パスワードでは使えません。', 403, '接続用パスワードで使う場合は、エージェント用APIを直接呼んでください。' );
		}
		if ( ! current_user_can( 'aiag_manage' ) ) {
			return Errors::make( 'aiag_forbidden', '権限がありません。', 403, '管理者としてログインした画面から操作してください。' );
		}
		if ( 'on' !== Settings::get( 'browser_mode' ) ) {
			return Errors::make( 'aiag_browser_disabled', 'ブラウザ方式は使わない設定になっています。', 403, '「MISAGO SEO」→「設定」→「設定」タブで「ブラウザ方式」を使うにしてください。' );
		}
		return true;
	}

	/** 入口が一覧にあるか。 */
	public static function allowed( $method, $path ) {
		foreach ( self::allowed_list() as $a ) {
			if ( $a[0] === $method && preg_match( $a[1], $path ) ) {
				return true;
			}
		}
		return false;
	}

	public static function call( \WP_REST_Request $req ) {
		$in     = (array) $req->get_json_params();
		$method = strtoupper( (string) ( $in['method'] ?? '' ) );
		$raw    = trim( (string) ( $in['path'] ?? '' ) );
		// 手順に書かれた長い形（https://…/wp-json/aiag/v1/context や ?rest_route=/aiag/v1/context）も受け付ける。
		// 切り出した後も、下の一覧との照合は必ず行う。
		$pos = strrpos( $raw, 'aiag/v1' );
		if ( false !== $pos ) {
			$raw = substr( $raw, $pos + strlen( 'aiag/v1' ) );
			if ( false === strpos( $raw, '?' ) && false !== strpos( $raw, '&' ) ) {
				$raw = preg_replace( '/&/', '?', $raw, 1 );
			}
		}
		$parts  = explode( '?', $raw, 2 );
		$path   = '/' . ltrim( $parts[0], '/' );
		$query  = array();
		if ( isset( $parts[1] ) ) {
			parse_str( $parts[1], $query );
		}
		if ( isset( $in['query'] ) && is_array( $in['query'] ) ) {
			$query = array_merge( $query, $in['query'] );
		}
		if ( ! self::allowed( $method, $path ) ) {
			return Errors::to_response( Errors::make( 'aiag_browser_path', 'この操作はブラウザ方式では使えません。', 400, '使えるのは、手順に書かれた入口（例：GET /context）だけです。' ) );
		}
		$body = $in['body'] ?? null;
		if ( null !== $body && ! is_array( $body ) ) {
			return Errors::to_response( Errors::make( 'aiag_invalid', 'body はJSONのオブジェクトにしてください。', 422 ) );
		}
		$key = (string) ( $in['idempotency_key'] ?? '' );

		$agent_id = AgentUser::ensure_user();
		if ( is_wp_error( $agent_id ) ) {
			return Errors::to_response( $agent_id );
		}

		$operator = get_current_user_id();
		$inner    = new \WP_REST_Request( $method, '/' . self::NS . $path );
		if ( $query ) {
			$inner->set_query_params( $query );
		}
		if ( null !== $body ) {
			$inner->set_header( 'Content-Type', 'application/json' );
			$inner->set_body( wp_json_encode( $body, JSON_UNESCAPED_UNICODE ) );
		}
		if ( '' !== $key ) {
			$inner->set_header( 'Idempotency-Key', $key );
		}

		\CIH\AiBlogAgent\Onboarding::$via = 'browser';
		wp_set_current_user( (int) $agent_id );
		try {
			$res = rest_do_request( $inner );
		} catch ( \Throwable $e ) {
			Lock::release_all();
			Logger::log( 'error', 'system', 'exception', null, null, $e->getMessage() );
			$res = Errors::to_response( Errors::busy() );
		} finally {
			wp_set_current_user( $operator );
		}

		$status = $res instanceof \WP_REST_Response ? $res->get_status() : 500;
		$data   = $res instanceof \WP_REST_Response ? rest_get_server()->response_to_data( $res, false ) : null;
		$headers = $res instanceof \WP_REST_Response ? $res->get_headers() : array();
		if ( 'GET' !== $method ) {
			Logger::log( 'info', 'admin', 'browser_call', 'user', $operator, 'ブラウザ方式：' . $method . ' ' . $path . ' → ' . $status );
		}
		return new \WP_REST_Response(
			array(
				'http_status' => $status,
				'replayed'    => ! empty( $headers['X-AIAG-Replayed'] ),
				'data'        => $data,
			),
			200
		);
	}
}
