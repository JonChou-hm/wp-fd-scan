<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 0.9.28：古い作業の記録を消す（1日1回）。
 *
 * - AI の作業の記録（requests）：90日より古い、済んだもの。処理中・確認待ちは残す。
 * - 記録（logs）：90日より古いもの。
 * 記事の本文・設計表・版は投稿の中に残るので、あとで改善するときに困らない。
 */
final class Cleanup {
	const HOOK  = 'aiag_cron_cleanup';
	const DAYS  = 90;
	const BATCH = 2000;

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/** @return array{requests:int,logs:int} */
	public static function run() {
		global $wpdb;
		$days   = max( 30, (int) apply_filters( 'aiag_cleanup_days', self::DAYS ) );
		$before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$out    = array( 'requests' => 0, 'logs' => 0 );
		$jobs   = array(
			'requests' => "DELETE FROM %i WHERE updated_at < %s AND status NOT IN ('processing','needs_review') LIMIT " . self::BATCH,
			'logs'     => 'DELETE FROM %i WHERE created_at < %s LIMIT ' . self::BATCH,
		);
		foreach ( $jobs as $k => $sql ) {
			$t = Db::t( $k );
			for ( $i = 0; $i < 50; $i++ ) { // 1回で最大10万行まで
				$sql_t = str_replace( '%i', $t, $sql );
				$n     = (int) $wpdb->query( $wpdb->prepare( $sql_t, $before ) ); // phpcs:ignore
				$out[ $k ] += max( 0, $n );
				if ( $n < self::BATCH ) {
					break;
				}
			}
		}
		update_option( 'aiag_cleanup_last', array( 'at' => gmdate( 'c' ), 'before' => $before ) + $out, false );
		return $out;
	}
}
