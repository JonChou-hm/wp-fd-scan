<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * エラーの形：{"code":"aiag_...","message":"日本語","data":{"status":4xx,"hint":"..."}}
 */
final class Errors {

	public static function make( $code, $message, $status, $hint = '' ) {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status' => $status,
				'hint'   => $hint,
			)
		);
	}

	public static function busy() {
		return self::make( 'aiag_busy', '処理が混み合っています。', 503, '少し待ってから、同じ Idempotency-Key で送り直してください。' );
	}

	public static function killed() {
		return self::make( 'aiag_killed', '管理者がAIを止めています。', 403, '管理者が［再開する］を押すまで、書き込みはできません。' );
	}

	public static function revoked() {
		return self::make( 'aiag_credential_revoked', '接続用パスワードが失効しました。', 403, '管理者に新しい接続用パスワードを発行してもらってください。' );
	}

	public static function license() {
		return self::make( 'aiag_license_inactive', 'ライセンスが有効ではありません。', 403, '管理画面のライセンス画面を確認してください。' );
	}

	public static function in_progress() {
		return self::make( 'aiag_request_in_progress', '同じ要求を処理中です。', 409, '少し待ってから、同じ Idempotency-Key で送り直してください。' );
	}

	public static function conflict() {
		return self::make( 'aiag_idempotency_conflict', 'この Idempotency-Key は別の内容で使われています。', 409, '新しい操作には新しいキーを使ってください。' );
	}

	public static function needs_review() {
		return self::make( 'aiag_needs_review', 'この要求は管理者の確認待ちです。', 409, '同じキーで送り直さず、管理者の確認を待ってください。' );
	}

	public static function version_conflict() {
		return self::make( 'aiag_version_conflict', '記事が別の操作で変更されています。', 409, '最新の内容を読み直してから操作してください。' );
	}

	/** WP_Error を REST の返答に変換する。 */
	public static function to_response( \WP_Error $e ) {
		$data = $e->get_error_data();
		$res  = new \WP_REST_Response(
			array(
				'code'    => $e->get_error_code(),
				'message' => $e->get_error_message(),
				'data'    => array(
					'status' => (int) ( $data['status'] ?? 500 ),
					'hint'   => (string) ( $data['hint'] ?? '' ),
				) + ( isset( $data['page_hash'] ) ? array( 'page_hash' => (string) $data['page_hash'] ) : array() ), // 0.9.32：［それでも反映する］で使う今の版
			),
			(int) ( $data['status'] ?? 500 )
		);
		return $res;
	}
}
