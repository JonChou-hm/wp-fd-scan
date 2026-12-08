<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * テーブル名と共通の小道具。
 */
final class Db {

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'aiag_' . $name;
	}

	/** UTCの現在時刻（DATETIME形式）。 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * 1.0.2：古いサイトの表（文字コードが utf8 ＝4バイトの絵文字を入れられない）でも、絵文字が消えないようにする。
	 * WordPress が投稿の題名・本文でしているのと同じく、その列が utf8 のときだけ絵文字を &#x…; の形にする。
	 */
	public static function emoji_safe( $table, $column, $value ) {
		global $wpdb;
		if ( ! is_string( $value ) || '' === $value || ! function_exists( 'wp_encode_emoji' ) || ! preg_match( '/[\x{10000}-\x{10FFFF}]/u', $value ) ) {
			return $value;
		}
		$cs = $wpdb->get_col_charset( $table, $column );
		return is_string( $cs ) && in_array( $cs, array( 'utf8', 'utf8mb3' ), true ) ? wp_encode_emoji( $value ) : $value; // MariaDB は utf8mb3 と答える
	}

	/**
	 * 1.0.2：JSON を表に入れるときの形。utf8（utf8mb3）の表では、文字を \uXXXX の形にして入れる
	 * （&#x…; にすると、読み戻したときに元の文字に戻らないため）。
	 */
	public static function json_for( $table, $column, $data ) {
		global $wpdb;
		$cs = $wpdb->get_col_charset( $table, $column );
		$old = is_string( $cs ) && in_array( $cs, array( 'utf8', 'utf8mb3' ), true );
		return (string) wp_json_encode( $data, $old ? 0 : JSON_UNESCAPED_UNICODE );
	}

	/** 1.0.2：表の文字コード（診断で、絵文字が入るかを確かめる）。 */
	public static function charsets() {
		global $wpdb;
		$out = array();
		foreach ( array( array( $wpdb->posts, 'post_content' ), array( $wpdb->postmeta, 'meta_value' ), array( self::t( 'requests' ), 'payload' ) ) as $tc ) {
			$cs                          = $wpdb->get_col_charset( $tc[0], $tc[1] );
			$out[ $tc[0] . '.' . $tc[1] ] = is_string( $cs ) ? $cs : 'unknown';
		}
		return $out;
	}

	/** キーの順番をそろえたJSON（ハッシュ計算用）。 */
	public static function canonical_json( $data ) {
		return wp_json_encode( self::ksort_deep( $data ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	private static function ksort_deep( $data ) {
		if ( is_array( $data ) ) {
			$is_list = array_keys( $data ) === range( 0, count( $data ) - 1 );
			foreach ( $data as $k => $v ) {
				$data[ $k ] = self::ksort_deep( $v );
			}
			if ( ! $is_list ) {
				ksort( $data, SORT_STRING );
			}
		}
		return $data;
	}

	public static function sha( $data ) {
		return hash( 'sha256', is_string( $data ) ? $data : self::canonical_json( $data ) );
	}

	/** InnoDBのトランザクションを開始。 */
	public static function begin() {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
	}

	public static function commit() {
		global $wpdb;
		$ok = $wpdb->query( 'COMMIT' );
		if ( false === $ok ) {
			throw new \RuntimeException( 'commit_failed' );
		}
	}

	public static function rollback() {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
	}

	/** 読み取りのSQLが失敗していたら例外にする（失敗が「0件」に見えないように）。 */
	public static function check_read( $result ) {
		global $wpdb;
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'db_error: ' . esc_html( $wpdb->last_error ) );
		}
		return $result;
	}

	/** 直前のSQLが失敗していたら例外にする。 */
	public static function check( $result ) {
		global $wpdb;
		if ( false === $result ) {
			throw new \RuntimeException( 'db_error: ' . esc_html( $wpdb->last_error ) );
		}
		return $result;
	}
}
