<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 1.0.2（Pro 0.9.35.2）：option の「読んで → 直して → 書く」を、ほかの保存と重ならないようにする。
 *
 * - update(): データベースから直接読み、書くときに「読んだときと同じ中身なら書く」を1つの SQL で行う（比べると書くを一体に）。
 *   ほかの保存が先に入っていたら、新しい中身で直しをやり直す（独立した値は、新しい中身に足すので、古い値を書き戻さない）。
 * - lock() / unlock(): 1回だけ動かしたい処理の印。取るのも、期限切れの印を取り直すのも、1つの SQL で行う。
 *
 * add_option() は「INSERT … ON DUPLICATE KEY UPDATE」で後から来た方が上書きするので、ここでは使わない。
 */
final class Atomic {

	/**
	 * データベースから直接読む（キャッシュを通さない）。無ければ null。
	 * $for_update のときは、いちばん新しい中身を読み、トランザクションの中なら終わるまでその行を押さえる
	 * （トランザクションの中で、古い写しを読み続けないように）。
	 */
	public static function raw( $name, $for_update = false ) {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM %i WHERE option_name = %s LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), $wpdb->options, $name ) );
		return null === $v ? null : (string) $v;
	}

	/**
	 * option を一体で書き換える。
	 *
	 * @param string   $name    option の名前
	 * @param callable $fn      function( $value ) { return 新しい値 | WP_Error; }（$value は今の値。無ければ $default）
	 * @param mixed    $default 無いときの値
	 * @return mixed 新しい値、または WP_Error
	 */
	public static function update( $name, callable $fn, $default = array() ) {
		global $wpdb;
		for ( $i = 0; $i < 8; $i++ ) {
			$raw = self::raw( $name, true );
			$cur = null === $raw ? $default : maybe_unserialize( $raw );
			$new = $fn( $cur );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$new = self::emoji_safe( $new );
			$ser = maybe_serialize( $new );
			if ( null === $raw ) {
				$res = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, $name, $ser ) );
			} elseif ( $ser === $raw ) {
				$res = 1; // 変わらない
			} else {
				// 読んだときと同じ中身のときだけ書く（MD5 で比べるので、文字の大小・後ろの空白の違いも見分ける）
				$res = $wpdb->query( $wpdb->prepare( "UPDATE %i SET option_value = %s WHERE option_name = %s AND MD5(option_value) = %s", $wpdb->options, $ser, $name, md5( $raw ) ) );
			}
			if ( false === $res ) {
				self::forget( $name );
				return Errors::make( 'aiag_save_failed', '保存できませんでした（データベースが受け付けませんでした）。', 500, '同じことが続くときは、GET /diagnostics を AI に見てもらってください。' );
			}
			// 0.9.35.3：共有のキャッシュには、自分の値を入れない（消すだけ）。自分より後の保存の値を、古い値で上書きしないように。
			// MISAGO のお店の情報・案・文の案は、キャッシュを通さずデータベースから読む（Store::loc・Atomic::raw）。
			self::forget( $name );
			if ( 1 === (int) $res ) {
				return $new;
			}
			usleep( wp_rand( 5000, 40000 ) ); // ほかの保存が先に入った：新しい中身で、もう一度
		}
		return Errors::make( 'aiag_busy', 'ほかの保存と重なりました。保存はしていません。', 409, '少し待ってから、もう一度押してください。' );
	}

	/**
	 * 1回だけ動かす処理の印を取る。取れたら印（文字列）、取れなければ false。
	 * 期限（秒）を過ぎた印は、1つの処理だけが取り直せる。
	 */
	public static function lock( $name, $ttl = 60 ) {
		global $wpdb;
		$token = time() . ':' . wp_generate_password( 16, false, false );
		$got   = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, $name, $token ) );
		if ( ! $got ) {
			$cur = self::raw( $name, true );
			if ( null !== $cur && time() - (int) $cur >= $ttl ) {
				// 期限切れ：読んだ印のままのときだけ、自分の印に替える（同時に来ても、取れるのは1つだけ）
				$got = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET option_value = %s WHERE option_name = %s AND MD5(option_value) = %s", $wpdb->options, $token, $name, md5( $cur ) ) );
			}
		}
		self::forget( $name );
		return $got ? $token : false;
	}

	/** 自分の印のときだけ消す（期限切れでほかの処理が取り直した印は消さない）。 */
	public static function unlock( $name, $token ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE option_name = %s AND MD5(option_value) = %s", $wpdb->options, $name, md5( (string) $token ) ) );
		self::forget( $name );
	}

	/** トランザクションが終わったあと（確定・取り消しのどちらでも）に、キャッシュを消す（値は入れない）。 */
	public static function refresh( $name ) {
		self::forget( $name );
	}

	/** &#x…; にした4バイトの文字（絵文字・𠮷 など）を元に戻す（画面・JSON に出す前に）。 */
	public static function decode4( $v ) {
		return map_deep(
			$v,
			static function ( $x ) {
				if ( ! is_string( $x ) || false === strpos( $x, '&#' ) ) {
					return $x;
				}
				return (string) preg_replace_callback(
					'/&#(?:x([1-9a-f][0-9a-f]{4}|10[0-9a-f]{4})|(\d{5,7}));/i',
					static function ( $m ) {
						$cp = '' !== $m[1] ? hexdec( $m[1] ) : (int) $m[2];
						if ( $cp < 0x10000 || $cp > 0x10FFFF ) {
							return $m[0];
						}
						return chr( 0xF0 | ( $cp >> 18 ) ) . chr( 0x80 | ( ( $cp >> 12 ) & 0x3F ) ) . chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $cp & 0x3F ) );
					},
					$x
				);
			}
		);
	}

	/** 4バイトの文字を &#x…; にする（mbstring が無くても動く）。 */
	public static function encode4( $s ) {
		return (string) preg_replace_callback(
			'/[\x{10000}-\x{10FFFF}]/u',
			static function ( $m ) {
				$b  = array_values( unpack( 'C*', $m[0] ) );
				$cp = ( ( $b[0] & 0x07 ) << 18 ) | ( ( $b[1] & 0x3F ) << 12 ) | ( ( $b[2] & 0x3F ) << 6 ) | ( $b[3] & 0x3F );
				return '&#x' . dechex( $cp ) . ';';
			},
			(string) $s
		);
	}

	/** 表が utf8（utf8mb3）だと4バイトの文字（絵文字・𠮷 など）が入らないので、&#x…; にしてから入れる。出すときは decode4()。 */
	private static function emoji_safe( $v ) {
		global $wpdb;
		static $old = null;
		if ( null === $old ) {
			$cs  = $wpdb->get_col_charset( $wpdb->options, 'option_value' );
			$old = is_string( $cs ) && in_array( $cs, array( 'utf8', 'utf8mb3' ), true );
		}
		if ( ! $old ) {
			return $v;
		}
		return map_deep(
			$v,
			static function ( $x ) {
				return is_string( $x ) && preg_match( '/[\x{10000}-\x{10FFFF}]/u', $x ) ? self::encode4( $x ) : $x;
			}
		);
	}

	private static function forget( $name ) {
		wp_cache_delete( $name, 'options' );
		self::forget_lists( $name );
		do_action( 'aiag_atomic_changed', $name ); // 1回の表示の中で覚えている中身も捨ててもらう（Store::forget_memo）
	}

	private static function forget_lists( $name ) {
		$no = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $no ) && isset( $no[ $name ] ) ) {
			unset( $no[ $name ] );
			wp_cache_set( 'notoptions', $no, 'options' );
		}
		$all = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $all ) && isset( $all[ $name ] ) ) {
			unset( $all[ $name ] );
			wp_cache_set( 'alloptions', $all, 'options' );
		}
	}
}
