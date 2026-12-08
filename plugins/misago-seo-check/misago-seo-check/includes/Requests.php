<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 再送対策（Idempotency-Key）の共通部分（5.2）。
 */
final class Requests {

	const KEY_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/';

	public static function table() {
		return Db::t( 'requests' );
	}

	public static function valid_key( $key ) {
		return is_string( $key ) && preg_match( self::KEY_PATTERN, $key );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) );
	}

	public static function by_key( $key ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE request_key = %s', self::table(), $key ) );
	}

	/** 要求の内容のハッシュ（操作・対象・検証済み入力）。 */
	public static function hash( $method, $route, $payload ) {
		return Db::sha(
			array(
				'm' => strtoupper( $method ),
				'r' => $route,
				'p' => $payload,
			)
		);
	}

	/**
	 * 要求を受け付ける。新規なら processing の行を追加する。
	 *
	 * @return array{row:object,new:bool}|\WP_Error|\WP_REST_Response 既存で完了済みなら保存済みの返答
	 */
	public static function open( $key, $endpoint, $hash, array $payload ) {
		global $wpdb;
		$now = Db::now();
		$ok  = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (request_key, actor_id, auth_epoch, endpoint, request_hash, payload, status, created_at, updated_at) VALUES (%s, %d, %d, %s, %s, %s, %s, %s, %s)', self::table(),
				$key,
				get_current_user_id(),
				Control::epoch(),
				$endpoint,
				$hash,
				Db::json_for( self::table(), 'payload', $payload ), // 1.0.2：古い表（utf8mb3）でも絵文字が消えず、読み戻すと元の文字に戻る
				'processing',
				$now,
				$now
			)
		);
		if ( false === $ok ) {
			return Errors::busy();
		}
		$row = self::by_key( $key );
		if ( ! $row ) {
			return Errors::busy();
		}
		$new = ( 1 === (int) $ok );
		if ( ! $new ) {
			// 同じキーが別のユーザーから届いた場合は、内容を明かさずに拒否する。
			if ( (int) $row->actor_id !== get_current_user_id() || $row->request_hash !== $hash || $row->endpoint !== $endpoint ) {
				return Errors::conflict();
			}
			$r = self::stored_response( $row );
			if ( $r ) {
				return $r;
			}
		}
		return array(
			'row' => $row,
			'new' => $new,
		);
	}

	/** done / failed / needs_review の行に対する返答。processing なら null。 */
	public static function stored_response( $row ) {
		if ( 'done' === $row->status || 'failed' === $row->status ) {
			$data = json_decode( (string) $row->response, true );
			if ( null === $row->response ) {
				return Errors::to_response( Errors::make( 'aiag_request_expired', 'この要求の結果は保存期間を過ぎました。', 410, '新しい操作として、新しいキーで送ってください。' ) );
			}
			$res = new \WP_REST_Response( $data, (int) $row->http_status );
			$res->header( 'X-AIAG-Replayed', '1' );
			return $res;
		}
		if ( 'needs_review' === $row->status ) {
			return Errors::to_response( Errors::needs_review() );
		}
		return null;
	}

	/** 枠を使わない操作の完了。 */
	public static function finish( $id, $status, $response, $http_status, $post_id = null ) {
		global $wpdb;
		Db::check(
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET status = %s, response = %s, http_status = %d, post_id = %s, updated_at = %s WHERE id = %d', self::table(),
					$status,
					Db::json_for( self::table(), 'response', $response ), // 1.0.2：古い表でも保存に失敗しない
					$http_status,
					$post_id ? (string) (int) $post_id : null,
					Db::now(),
					$id
				)
			)
		);
	}

	public static function mark_needs_review( $id, $reason ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'needs_review', response = %s, updated_at = %s WHERE id = %d AND status = 'processing'", self::table(),
				wp_json_encode( array( 'reason' => $reason ), JSON_UNESCAPED_UNICODE ),
				Db::now(),
				$id
			)
		);
		Logger::log( 'warn', 'system', 'needs_review', 'request', $id, '要確認：' . $reason );
	}

	public static function set_post_id( $id, $post_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET post_id = %d, updated_at = %s WHERE id = %d', self::table(), $post_id, Db::now(), $id ) );
	}
}
