<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * Bing Webmaster Tools の検索の数字（任意。0.9.6）。
 *
 * 管理者が Bing Webmaster Tools で発行した API キーを設定画面に直接貼ると、
 * 1日1回、Bing の「検索された言葉ごとの表示・クリック・平均順位」を取ってきて、「調べる・なおす」→「検索順位」タブで Google と並べる。
 *
 * - キーは aiag_settings とは別の設定（aiag_bing_key）に置く。画面には最後の4文字だけ出す。AIへの情報・記録・エラーには入れない。
 * - Bing の数字は1週間ごとにまとめて更新される。サイトの登録単位（例：https://www.example.com/）の言葉がすべて入る。
 */
final class Bing {

	const API      = 'https://ssl.bing.com/webmaster/api.svc/json/';
	const OPT_KEY  = 'aiag_bing_key';
	const OPT_SITE = 'aiag_bing_site';
	const OPT_DATA = 'aiag_bing_data';
	const OPT_INFO = 'aiag_bing_info';
	const HOOK     = 'aiag_cron_bing';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'cron' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	public static function schedule() {
		if ( self::key() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! self::key() && wp_next_scheduled( self::HOOK ) ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	public static function key() {
		return (string) get_option( self::OPT_KEY, '' );
	}

	public static function site() {
		return (string) get_option( self::OPT_SITE, '' );
	}

	/** Bing の API を呼ぶ（キーはここでだけ使う。エラーにキーを入れない）。 */
	private static function call( $method, array $args = array() ) {
		$key = self::key();
		if ( '' === $key ) {
			return Errors::make( 'aiag_bing_no_key', 'Bing の APIキーが登録されていません。', 400 );
		}
		$url = self::API . $method . '?' . http_build_query( $args + array( 'apikey' => $key ), '', '&', PHP_QUERY_RFC3986 );
		$res = wp_remote_get( $url, array( 'timeout' => 20, 'headers' => array( 'Accept' => 'application/json' ) ) );
		if ( is_wp_error( $res ) ) {
			return Errors::make( 'aiag_bing_unreachable', 'Bing につながりませんでした。時間をおいてもう一度お試しください。', 503 );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code ) {
			$msg = is_array( $body ) ? (string) ( $body['Message'] ?? '' ) : '';
			if ( 401 === $code || 403 === $code || false !== stripos( $msg, 'apikey' ) || false !== stripos( $msg, 'NotAuthorized' ) ) {
				return Errors::make( 'aiag_bing_key_rejected', 'Bing が APIキーを受け付けませんでした。Bing Webmaster Tools の「設定」→「API アクセス」で、キーを確かめてください。', 400 );
			}
			if ( false !== stripos( $msg, 'site' ) || false !== stripos( $msg, 'InvalidUrl' ) ) {
				return Errors::make( 'aiag_bing_site', 'Bing に、このサイトの登録が見つかりませんでした。下の「Bing に登録しているサイト」から選び直してください。', 400 );
			}
			return Errors::make( 'aiag_bing_error', 'Bing から思わぬ答えがありました（' . $code . '）。', 502 );
		}
		return is_array( $body ) && isset( $body['d'] ) ? $body['d'] : array();
	}

	/** キーを保存し、Bing に登録しているサイトを読む。 */
	public static function save_key( $key ) {
		$key = trim( (string) $key );
		if ( ! preg_match( '/^[A-Za-z0-9]{16,64}$/', $key ) ) {
			return Errors::make( 'aiag_invalid', 'APIキーは英数字です。Bing Webmaster Tools の「API アクセス」に出たキーを、そのまま貼ってください。', 422 );
		}
		$old = self::key();
		update_option( self::OPT_KEY, $key, false );
		$sites = self::sites();
		if ( is_wp_error( $sites ) ) {
			if ( '' === $old ) {
				delete_option( self::OPT_KEY );
			} else {
				update_option( self::OPT_KEY, $old, false );
			}
			return $sites;
		}
		if ( '' === self::site() || ! in_array( self::site(), wp_list_pluck( $sites, 'url' ), true ) ) {
			update_option( self::OPT_SITE, self::guess_site( $sites ), false );
		}
		self::schedule();
		Logger::log( 'info', 'admin', 'bing_key_saved', 'user', get_current_user_id(), 'Bing の APIキーを登録しました（最後の4文字：' . substr( $key, -4 ) . '）' );
		return self::status();
	}

	public static function forget() {
		delete_option( self::OPT_KEY );
		delete_option( self::OPT_DATA );
		delete_option( self::OPT_INFO );
		wp_clear_scheduled_hook( self::HOOK );
		Logger::log( 'info', 'admin', 'bing_key_removed', 'user', get_current_user_id(), 'Bing の APIキーを消しました' );
		return self::status();
	}

	/** Bing に登録しているサイト（確認済みのもの）。 */
	public static function sites() {
		$d = self::call( 'GetUserSites' );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$out = array();
		foreach ( (array) $d as $s ) {
			if ( ! empty( $s['Url'] ) ) {
				$out[] = array( 'url' => (string) $s['Url'], 'verified' => ! empty( $s['IsVerified'] ) );
			}
		}
		update_option( self::OPT_INFO, array( 'sites' => $out ) + (array) get_option( self::OPT_INFO, array() ), false );
		return $out;
	}

	/**
	 * このサイトに合う登録を選ぶ：ホストが同じ（www の有無は問わない）で、パスがこのサイトの URL の先頭に合うもののうち一番長いもの。
	 * 例：このサイトが https://example.com/blog/ なら、https://example.com/shop/ ではなく https://www.example.com/ を選ぶ。
	 */
	public static function guess_site( array $sites ) {
		$home  = home_url( '/' );
		$bare  = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) ) );
		$hpath = trailingslashit( (string) wp_parse_url( $home, PHP_URL_PATH ) );
		$best  = '';
		$len   = -1;
		foreach ( $sites as $s ) {
			$h = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $s['url'], PHP_URL_HOST ) ) );
			$p = trailingslashit( (string) wp_parse_url( $s['url'], PHP_URL_PATH ) );
			if ( $h !== $bare || 0 !== strpos( $hpath, $p ) ) {
				continue;
			}
			$score = strlen( $p ) * 10 + ( 'https' === wp_parse_url( $s['url'], PHP_URL_SCHEME ) ? 2 : 0 ) + ( ! empty( $s['verified'] ) ? 1 : 0 );
			if ( $score > $len ) {
				$best = $s['url'];
				$len  = $score;
			}
		}
		return $best;
	}

	/** 言葉を比べるための形（空白の違い・全角半角の違いを無視する）。 */
	public static function qkey( $q ) {
		return (string) preg_replace( '/[\s\x{3000}]+/u', '', Normalizer::norm( (string) $q ) );
	}

	public static function set_site( $url ) {
		$info  = (array) get_option( self::OPT_INFO, array() );
		$sites = wp_list_pluck( (array) ( $info['sites'] ?? array() ), 'url' );
		if ( ! in_array( (string) $url, $sites, true ) ) {
			return Errors::make( 'aiag_invalid', 'Bing に登録しているサイトの中から選んでください。', 422 );
		}
		update_option( self::OPT_SITE, (string) $url, false );
		delete_option( self::OPT_DATA );
		return self::status();
	}

	/** Bing の日付（"/Date(1316156400000-0700)/"）を Y-m-d に。 */
	private static function day( $v ) {
		if ( preg_match( '#Date\((-?\d+)#', (string) $v, $m ) ) {
			return gmdate( 'Y-m-d', (int) floor( (int) $m[1] / 1000 ) );
		}
		$t = strtotime( (string) $v );
		return $t ? gmdate( 'Y-m-d', $t ) : '';
	}

	/** 言葉ごとに、期間の表示・クリック・平均順位（表示回数で重み付け）をまとめる。 */
	public static function aggregate( array $d, $from, $to ) {
		$acc = array();
		foreach ( $d as $r ) {
			$day = self::day( $r['Date'] ?? '' );
			if ( '' === $day || $day < $from || $day > $to ) {
				continue;
			}
			$q = trim( (string) ( $r['Query'] ?? '' ) );
			if ( '' === $q ) {
				continue;
			}
			$k = self::qkey( $q );
			if ( ! isset( $acc[ $k ] ) ) {
				$acc[ $k ] = array( 'query' => $q, 'i' => 0, 'c' => 0, 'pw' => 0.0 );
			}
			$i                 = (int) ( $r['Impressions'] ?? 0 );
			$acc[ $k ]['i']   += $i;
			$acc[ $k ]['c']   += (int) ( $r['Clicks'] ?? 0 );
			$acc[ $k ]['pw']  += $i * (float) ( $r['AvgImpressionPosition'] ?? 0 );
		}
		$out = array();
		foreach ( $acc as $k => $a ) {
			$out[ $k ] = array(
				'query'       => $a['query'],
				'impressions' => $a['i'],
				'clicks'      => $a['c'],
				'position'    => $a['i'] > 0 ? round( $a['pw'] / $a['i'], 1 ) : null,
			);
		}
		return $out;
	}

	/** 取り込む（手動・1日1回）。直近28日と、その前の28日。 */
	public static function fetch() {
		$site = self::site();
		if ( '' === $site ) {
			return Errors::make( 'aiag_bing_site', 'Bing に登録しているサイトを選んでください。', 400 );
		}
		$d = self::call( 'GetQueryStats', array( 'siteUrl' => $site ) );
		if ( is_wp_error( $d ) ) {
			update_option( self::OPT_INFO, array( 'error' => $d->get_error_message(), 'error_at' => current_time( 'mysql' ) ) + (array) get_option( self::OPT_INFO, array() ), false );
			return $d;
		}
		$last = '';
		foreach ( (array) $d as $r ) {
			$day  = self::day( $r['Date'] ?? '' );
			$last = $day > $last ? $day : $last;
		}
		if ( '' === $last ) {
			$last = gmdate( 'Y-m-d' );
		}
		$to   = $last;
		$from = gmdate( 'Y-m-d', strtotime( $to . ' 00:00:00 UTC' ) - 27 * DAY_IN_SECONDS );
		$pto  = gmdate( 'Y-m-d', strtotime( $from . ' 00:00:00 UTC' ) - DAY_IN_SECONDS );
		$pfr  = gmdate( 'Y-m-d', strtotime( $pto . ' 00:00:00 UTC' ) - 27 * DAY_IN_SECONDS );
		$data = array(
			'site'       => $site,
			'fetched_at' => current_time( 'mysql' ),
			'from'       => $from,
			'to'         => $to,
			'rows'       => self::aggregate( (array) $d, $from, $to ),
			'prev'       => self::aggregate( (array) $d, $pfr, $pto ),
		);
		update_option( self::OPT_DATA, $data, false );
		$info = (array) get_option( self::OPT_INFO, array() );
		unset( $info['error'], $info['error_at'] );
		update_option( self::OPT_INFO, $info, false );
		return array( 'fetched_at' => $data['fetched_at'], 'from' => $from, 'to' => $to, 'queries' => count( $data['rows'] ) );
	}

	public static function cron() {
		if ( self::key() ) {
			self::fetch();
		}
	}

	/** 画面用の様子（キーは最後の4文字だけ）。 */
	public static function status() {
		$key  = self::key();
		$info = (array) get_option( self::OPT_INFO, array() );
		$data = (array) get_option( self::OPT_DATA, array() );
		return array(
			'has_key'    => '' !== $key,
			'key_last4'  => '' !== $key ? substr( $key, -4 ) : '',
			'site'       => self::site(),
			'sites'      => (array) ( $info['sites'] ?? array() ),
			'fetched_at' => (string) ( $data['fetched_at'] ?? '' ),
			'from'       => (string) ( $data['from'] ?? '' ),
			'to'         => (string) ( $data['to'] ?? '' ),
			'queries'    => count( (array) ( $data['rows'] ?? array() ) ),
			'error'      => (string) ( $info['error'] ?? '' ),
			'next'       => wp_next_scheduled( self::HOOK ) ? wp_date( 'Y-m-d H:i', wp_next_scheduled( self::HOOK ) ) : '',
		);
	}

	/**
	 * Google（Search Console の直近28日）と Bing（直近28日）を、言葉ごとに並べる。
	 * どちらかに出ている言葉と、登録したキーワードを出す。
	 */
	public static function compare( $limit = 100 ) {
		$data = (array) get_option( self::OPT_DATA, array() );
		$bing = (array) ( $data['rows'] ?? array() );
		$bprv = (array) ( $data['prev'] ?? array() );
		$g    = array();
		if ( Gsc::available() ) {
			$t = Gsc::table( 28 );
			foreach ( (array) ( $t['rows'] ?? array() ) as $r ) {
				$k = self::qkey( (string) $r['query'] );
				if ( ! isset( $g[ $k ] ) || (int) $r['impressions'] > (int) $g[ $k ]['impressions'] ) {
					$g[ $k ] = $r;
				}
			}
		}
		global $wpdb;
		$reg = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT search_term FROM %i WHERE status = 'active' LIMIT 2000", Db::t( 'keywords' ) ) ) as $term ) {
			$reg[ self::qkey( (string) $term ) ] = (string) $term;
		}
		$keys = array_unique( array_merge( array_keys( $bing ), array_keys( $g ), array_keys( $reg ) ) );
		$rows = array();
		foreach ( $keys as $k ) {
			$b  = $bing[ $k ] ?? null;
			$gr = $g[ $k ] ?? null;
			$bp = $b ? $b['position'] : null;
			$gp = $gr && null !== $gr['position'] ? (float) $gr['position'] : null;
			$pp = isset( $bprv[ $k ] ) ? $bprv[ $k ]['position'] : null;
			$rows[] = array(
				'query'              => $b ? $b['query'] : ( $gr ? (string) $gr['query'] : $reg[ $k ] ),
				'registered'         => isset( $reg[ $k ] ),
				'google_position'    => $gp,
				'google_impressions' => $gr ? (int) $gr['impressions'] : 0,
				'google_clicks'      => $gr ? (int) $gr['clicks'] : 0,
				'bing_position'      => $bp,
				'bing_impressions'   => $b ? (int) $b['impressions'] : 0,
				'bing_clicks'        => $b ? (int) $b['clicks'] : 0,
				'bing_change'        => ( null !== $bp && null !== $pp ) ? round( $pp - $bp, 1 ) : null, // ＋なら上がった
				'better'             => ( null !== $gp && null !== $bp ) ? ( abs( $gp - $bp ) < 1 ? 'same' : ( $bp < $gp ? 'bing' : 'google' ) ) : ( null !== $bp ? 'bing_only' : ( null !== $gp ? 'google_only' : 'none' ) ),
			);
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				// 数字のある言葉を先に（両方に出ている → 片方だけ）、表示回数の多い順。どちらにも出ていない登録キーワードは最後
				$rank = static function ( $r ) {
					return 'none' === $r['better'] ? 0 : ( in_array( $r['better'], array( 'bing_only', 'google_only' ), true ) ? 1 : 2 );
				};
				$c = $rank( $b ) <=> $rank( $a );
				if ( 0 !== $c ) {
					return $c;
				}
				return ( $b['google_impressions'] + $b['bing_impressions'] ) <=> ( $a['google_impressions'] + $a['bing_impressions'] );
			}
		);
		return array(
			'status' => self::status(),
			'rows'   => array_slice( $rows, 0, max( 1, min( 500, (int) $limit ) ) ),
		);
	}
}
