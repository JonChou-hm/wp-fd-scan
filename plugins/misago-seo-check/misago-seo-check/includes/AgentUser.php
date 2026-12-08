<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * エージェント用ユーザーと接続用パスワード（アプリケーションパスワード）。
 * パスワードは1回だけ返し、プラグインには保存しない。
 */
final class AgentUser {

	public static function users() {
		return get_users( array( 'role' => 'aiag_agent_role', 'fields' => 'ID' ) );
	}

	/**
	 * エージェント用ユーザーを用意する（なければ作る）。接続用パスワードは発行しない。
	 * ブラウザ方式でも、記事の持ち主はこのユーザーになる。
	 *
	 * @return int|\WP_Error ユーザーID
	 */
	public static function ensure_user() {
		$ids = self::users();
		if ( $ids ) {
			return (int) $ids[0];
		}
		if ( ! Lock::acquire( 'job', 'agent_user' ) ) {
			return Errors::busy();
		}
		try {
			$ids = self::users(); // 同時に作られていないか、ロックの中で確かめ直す
			if ( $ids ) {
				return (int) $ids[0];
			}
			$login   = 'aiag-agent-' . strtolower( wp_generate_password( 4, false, false ) );
			$user_id = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_pass'    => wp_generate_password( 32, true, true ), // 誰にも知らせない（ログインには使わない）
					'user_email'   => $login . '@invalid.example',
					'role'         => 'aiag_agent_role',
					'display_name' => 'MISAGO SEO エージェント',
				)
			);
			if ( ! is_wp_error( $user_id ) ) {
				Logger::log( 'info', 'admin', 'agent_user_created', 'user', $user_id, 'エージェント用ユーザーを作りました' );
			}
			return $user_id;
		} finally {
			Lock::release( 'job', 'agent_user' );
		}
	}

	/** @return array|\WP_Error */
	public static function create_or_rotate() {
		$user_id = self::ensure_user();
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		if ( ! wp_is_application_passwords_available_for_user( get_userdata( $user_id ) ) ) {
			return Errors::make( 'aiag_app_password_unavailable', 'このサイトでは接続用パスワード（アプリケーションパスワード）が使えません。', 409, 'HTTPSで接続しているか、セキュリティ系プラグインで無効になっていないか確認してください。' );
		}
		$created = \WP_Application_Passwords::create_new_application_password( $user_id, array( 'name' => 'MISAGO SEO ' . wp_date( 'Y-m-d H:i' ) ) );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		Logger::log( 'info', 'admin', 'agent_password_issued', 'user', $user_id, '接続用パスワードを発行しました' );
		return array(
			'username' => get_userdata( $user_id )->user_login,
			'password' => \WP_Application_Passwords::chunk_password( $created[0] ),
			'note'     => 'このパスワードは今回だけ表示されます。',
		);
	}

	/** 接続世代を進めてから、接続用パスワードをすべて削除する（削除に失敗しても旧世代の要求は拒否される）。 */
	public static function revoke() {
		$c = Control::bump_epoch();
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$n = 0;
		foreach ( self::users() as $id ) {
			$r = \WP_Application_Passwords::delete_all_application_passwords( (int) $id );
			$n += is_wp_error( $r ) ? 0 : (int) $r;
			if ( class_exists( 'WP_Session_Tokens' ) ) {
				\WP_Session_Tokens::get_instance( (int) $id )->destroy_all();
			}
		}
		Logger::log( 'warn', 'admin', 'agent_password_revoked', 'user', null, '接続用パスワードを失効させました' );
		return array( 'auth_epoch' => $c['auth_epoch'], 'deleted' => $n, 'note' => '予約公開は止まりません。止める場合は［AIを止める］を押してください。' );
	}
}
