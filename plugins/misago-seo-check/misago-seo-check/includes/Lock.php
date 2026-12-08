<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * MySQLの名前付きロック（GET_LOCK）。
 *
 * 取る順番は必ず job → req → quota → slot → gate → post。
 * 右側のロックを持ったまま左側を取ろうとすると LogicException（設計違反を開発中に見つけるため）。
 * 接続が切れればMySQLがロックを自動で外すので、PHPが強制終了してもロックは残らない。
 */
final class Lock {

	const WAIT = 5;

	const RANK = array(
		'job'   => 0,
		'req'   => 1,
		'quota' => 2,
		'slot'  => 3,
		'gate'  => 4,
		'post'  => 5,
	);

	/** @var array<string,array{rank:int,count:int}> */
	private static $held = array();

	/** サイト識別子：aiag_ ＋ md5(DB_NAME ＋ prefix ＋ home_url) の先頭16文字。 */
	public static function site_id() {
		global $wpdb;
		return 'aiag_' . substr( md5( DB_NAME . $wpdb->prefix . home_url() ), 0, 16 );
	}

	private static function name( $type, $key ) {
		$n = self::site_id() . '_' . $type;
		if ( null !== $key && '' !== $key ) {
			$n .= '_' . substr( md5( (string) $key ), 0, 24 );
		}
		return $n; // 最大 21 + 1 + 5 + 1 + 24 = 52文字（64文字以内）
	}

	/**
	 * @return bool 取れたら true。待ち時間内に取れなければ false。
	 */
	public static function acquire( $type, $key = null, $wait = self::WAIT ) {
		global $wpdb;
		if ( ! isset( self::RANK[ $type ] ) ) {
			throw new \LogicException( 'unknown lock type ' . esc_html( (string) $type ) );
		}
		$name = self::name( $type, $key );
		if ( isset( self::$held[ $name ] ) ) {
			self::$held[ $name ]['count']++;
			return true;
		}
		$rank = self::RANK[ $type ];
		foreach ( self::$held as $h => $info ) {
			if ( $info['rank'] >= $rank ) {
				throw new \LogicException( 'lock order violation: ' . esc_html( $type . ' after ' . $h ) );
			}
		}
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, (int) $wait ) );
		if ( '1' !== (string) $got ) {
			return false;
		}
		self::$held[ $name ] = array(
			'rank'  => $rank,
			'count' => 1,
		);
		return true;
	}

	public static function release( $type, $key = null ) {
		global $wpdb;
		$name = self::name( $type, $key );
		if ( ! isset( self::$held[ $name ] ) ) {
			return;
		}
		if ( --self::$held[ $name ]['count'] > 0 ) {
			return;
		}
		unset( self::$held[ $name ] );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}

	public static function holds( $type, $key = null ) {
		return isset( self::$held[ self::name( $type, $key ) ] );
	}

	/** 例外時の後始末用：持っているロックをすべて外す。 */
	public static function release_all() {
		global $wpdb;
		foreach ( array_reverse( array_keys( self::$held ) ) as $name ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
		self::$held = array();
	}

	/**
	 * ロックを順に取って $fn を実行し、逆順に外す。
	 *
	 * @param array<int,array{0:string,1:mixed}> $locks
	 * @return mixed $fn の戻り値。ロックが取れなければ Errors::busy()。
	 */
	public static function with( array $locks, callable $fn ) {
		$taken = array();
		foreach ( $locks as $l ) {
			if ( ! self::acquire( $l[0], $l[1] ?? null ) ) {
				foreach ( array_reverse( $taken ) as $t ) {
					self::release( $t[0], $t[1] ?? null );
				}
				return Errors::busy();
			}
			$taken[] = $l;
		}
		try {
			return $fn();
		} finally {
			foreach ( array_reverse( $taken ) as $t ) {
				self::release( $t[0], $t[1] ?? null );
			}
		}
	}
}
