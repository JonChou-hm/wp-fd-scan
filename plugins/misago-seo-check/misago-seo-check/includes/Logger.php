<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 監査ログ。本文や秘密は記録しない。
 */
final class Logger {

	public static function log( $level, $actor, $action, $object_type = null, $object_id = null, $message = '', array $context = array() ) {
		global $wpdb;
		unset( $context['content'], $context['password'], $context['payload'] );
		$wpdb->insert(
			Db::t( 'logs' ),
			array(
				'level'       => substr( (string) $level, 0, 8 ),
				'actor'       => substr( (string) $actor, 0, 16 ),
				'actor_id'    => get_current_user_id() ?: null,
				'action'      => substr( (string) $action, 0, 64 ),
				'object_type' => $object_type ? substr( (string) $object_type, 0, 24 ) : null,
				'object_id'   => $object_id ? (int) $object_id : null,
				'message'     => Db::emoji_safe( Db::t( 'logs' ), 'message', (string) $message ),
				'context'     => $context ? Db::json_for( Db::t( 'logs' ), 'context', $context ) : null,
				'created_at'  => Db::now(),
			)
		);
	}
}
