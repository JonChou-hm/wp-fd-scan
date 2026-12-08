<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 緊急停止（AIを止める）と接続世代（auth_epoch）。
 * 変更は必ず公開ゲートのロックの中で行い、確定直前の確認はキャッシュを使わずDBから読み直す。
 */
final class Control {

	const OPTION = 'aiag_control';

	private static function defaults() {
		return array(
			'kill'       => false,
			'auth_epoch' => 1,
			'version'    => 1,
			'changed_at' => '',
			'killed_at'  => '',
		);
	}

	/** DBから直接読む（オブジェクトキャッシュを通さない）。 */
	public static function fresh() {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM %i WHERE option_name = %s", $wpdb->options, self::OPTION ) );
		$val = $raw ? maybe_unserialize( $raw ) : array();
		return array_merge( self::defaults(), is_array( $val ) ? $val : array() );
	}

	public static function is_killed() {
		return (bool) self::fresh()['kill'];
	}

	public static function epoch() {
		return (int) self::fresh()['auth_epoch'];
	}

	private static function save( array $c ) {
		$c['version']    = (int) $c['version'] + 1;
		$c['changed_at'] = Db::now();
		update_option( self::OPTION, $c, false );
		wp_cache_delete( self::OPTION, 'options' );
		return $c;
	}

	/**
	 * @return array|\WP_Error
	 */
	public static function set_kill( $kill, $expected_version = null ) {
		return Lock::with(
			array( array( 'gate', null ) ),
			function () use ( $kill, $expected_version ) {
				$c = self::fresh();
				if ( null !== $expected_version && (int) $expected_version !== (int) $c['version'] ) {
					return Errors::version_conflict();
				}
				if ( (bool) $c['kill'] === (bool) $kill ) {
					return $c; // 二重に押しても結果は同じ
				}
				$c['kill'] = (bool) $kill;
				if ( $kill ) {
					$c['killed_at'] = Db::now();
				}
				$c = self::save( $c );
				Logger::log( 'warn', 'admin', $kill ? 'kill' : 'unkill', 'control', null, $kill ? 'AIを止めました' : 'AIを再開しました' );
				// 知らせのメールは直販版が送る（無料版には送信待ちの表がない）
				do_action( 'aiag_kill_changed', (bool) $kill );
				return $c;
			}
		);
	}

	/** 接続世代を進める（失効）。gate の中で行う。 */
	public static function bump_epoch() {
		return Lock::with(
			array( array( 'gate', null ) ),
			function () {
				$c               = self::fresh();
				$c['auth_epoch'] = (int) $c['auth_epoch'] + 1;
				return self::save( $c );
			}
		);
	}
}
