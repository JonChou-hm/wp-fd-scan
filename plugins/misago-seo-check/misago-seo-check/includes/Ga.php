<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * アクセス解析（Site Kit につないだ Google アナリティクス 4 の数字）。
 *
 * - サイトに来た人数・訪問数・見られたページ数、来た経路、参照元、よく見られたページ、検索から入ったページ、端末。
 * - 期間ごとに Site Kit からその場で読む（ユーザー数は日ごとに足せないため保存しない）。読んだ結果は6時間とっておく。
 * - 管理者本人の権限で Site Kit を呼ぶ（ほかの利用者に切り替えない）。
 */
final class Ga {

	const ROUTE = '/google-site-kit/v1/modules/analytics-4/data/report';
	const TTL   = 6 * HOUR_IN_SECONDS;

	const CHANNEL = array(
		'Direct'         => '直接（URL入力・ブックマークなど）',
		'Organic Search' => '自然検索（Google・Yahoo!など）',
		'Paid Search'    => '検索広告',
		'Referral'       => 'ほかのサイトのリンク',
		'Organic Social' => 'SNS',
		'Paid Social'    => 'SNS広告',
		'Email'          => 'メール',
		'Display'        => 'ディスプレイ広告',
		'Organic Video'  => '動画（YouTubeなど）',
		'Unassigned'     => '分類できない',
		'Cross-network'  => '複数の広告網',
		'Organic Shopping' => 'ショッピング検索',
		'Affiliates'     => 'アフィリエイト',
	);
	/** 参照元の分かりやすい名前（前方一致・ドメイン末尾一致）。 */
	const SOURCE = array(
		'(direct)'              => '直接（URL入力・ブックマーク・LINEやメールのリンクなど）',
		'google'                => 'Google 検索',
		'yahoo'                 => 'Yahoo! 検索',
		'bing'                  => 'Bing 検索',
		'duckduckgo'            => 'DuckDuckGo 検索',
		'search.google.com'     => 'Google（Search Console などの画面から）',
		't.co'                  => 'X（旧Twitter）',
		'x.com'                 => 'X（旧Twitter）',
		'twitter.com'           => 'X（旧Twitter）',
		'facebook.com'          => 'Facebook',
		'instagram.com'         => 'Instagram',
		'threads.net'           => 'Threads',
		'line.me'               => 'LINE',
		'youtube.com'           => 'YouTube',
		'note.com'              => 'note',
		'chatgpt.com'           => 'ChatGPT（AI）',
		'chat.openai.com'       => 'ChatGPT（AI）',
		'perplexity.ai'         => 'Perplexity（AI）',
		'gemini.google.com'     => 'Gemini（AI）',
		'copilot.microsoft.com' => 'Copilot（AI）',
		'claude.ai'             => 'Claude（AI）',
	);
	const DEVICE  = array( 'desktop' => 'パソコン', 'mobile' => 'スマートフォン', 'tablet' => 'タブレット' );

	public static function available() {
		return Gsc::available(); // Site Kit の入口があるか（モジュールがつながっているかは、読んだときに分かる）
	}

	/** 最後の日（アナリティクスは前日まで）。 */
	public static function last_day() {
		return gmdate( 'Y-m-d', time() + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) - DAY_IN_SECONDS );
	}

	private static function shift( $date, $n ) {
		return gmdate( 'Y-m-d', strtotime( $date . ' 00:00:00 UTC' ) + $n * DAY_IN_SECONDS );
	}

	/**
	 * Site Kit からレポートを1つ読む。
	 *
	 * @return array|\WP_Error { rows: [ { d: [..], m: [..] } ], totals: [..] }
	 */
	private static function report( $from, $to, $dims, $metrics, $limit = 250 ) {
		$key    = 'aiag_ga_' . md5( (int) get_option( 'aiag_ga_gen', 0 ) . '|' . get_current_user_id() . "|{$from}|{$to}|{$dims}|{$metrics}|{$limit}" );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$p = array( 'startDate' => $from, 'endDate' => $to, 'metrics' => $metrics, 'limit' => $limit );
		if ( '' !== $dims ) {
			$p['dimensions'] = $dims;
		}
		$req = new \WP_REST_Request( 'GET', self::ROUTE );
		$req->set_query_params( $p );
		$res = rest_do_request( $req );
		if ( $res->is_error() ) {
			$e = $res->as_error();
			return Errors::make( 'aiag_ga_error', 'アナリティクスから読めませんでした：' . $e->get_error_message(), 502, 'Site Kit の画面で、アナリティクスがつながっているか確かめてください。' );
		}
		$data = (array) $res->get_data();
		$rows = array();
		foreach ( (array) ( $data['rows'] ?? array() ) as $r ) {
			$rows[] = array(
				'd' => array_map( static function ( $v ) {
					return (string) ( $v['value'] ?? '' );
				}, (array) ( $r['dimensionValues'] ?? array() ) ),
				'm' => array_map( static function ( $v ) {
					return (float) ( $v['value'] ?? 0 );
				}, (array) ( $r['metricValues'] ?? array() ) ),
			);
		}
		$totals = array();
		if ( ! empty( $data['totals'][0]['metricValues'] ) ) {
			$totals = array_map( static function ( $v ) {
				return (float) ( $v['value'] ?? 0 );
			}, (array) $data['totals'][0]['metricValues'] );
		} elseif ( '' === $dims && $rows ) {
			$totals = $rows[0]['m'];
		}
		$out = array( 'rows' => $rows, 'totals' => $totals );
		set_transient( $key, $out, self::TTL );
		return $out;
	}

	/** 参照元の名前（例：t.co → X（旧Twitter））。分からなければそのまま。 */
	public static function source_label( $src ) {
		$src = strtolower( trim( (string) $src ) );
		if ( isset( self::SOURCE[ $src ] ) ) {
			return self::SOURCE[ $src ];
		}
		$host = preg_replace( '/^(www\.|m\.|l\.|lm\.|mobile\.)/', '', $src );
		foreach ( self::SOURCE as $k => $label ) {
			if ( false !== strpos( $k, '.' ) && ( $host === $k || substr( $host, -strlen( '.' . $k ) ) === '.' . $k ) ) {
				return $label;
			}
		}
		if ( preg_match( '/^(google|yahoo|bing)\./', $host, $m ) ) {
			return self::SOURCE[ $m[1] ];
		}
		return (string) $src;
	}

	/** AI（ChatGPT など）から来たか。 */
	public static function is_ai( $src ) {
		return false !== strpos( self::source_label( $src ), '（AI）' );
	}

	/** 次に見るときは Site Kit から読み直す。 */
	public static function refresh() {
		update_option( 'aiag_ga_gen', (int) get_option( 'aiag_ga_gen', 0 ) + 1, false );
	}

	private static function pct( $a, $b ) {
		return $b > 0 ? round( 100 * $a / $b, 1 ) : null;
	}

	/**
	 * アクセス解析の画面のデータ。
	 *
	 * @param int $days 7・28・90
	 */
	public static function overview( $days = 28 ) {
		if ( ! self::available() ) {
			return Errors::make( 'aiag_sitekit_missing', 'Site Kit がつながっていません。', 409, 'Site Kit を入れて、アナリティクスをつないでください。' );
		}
		$days = in_array( (int) $days, array( 7, 28, 90 ), true ) ? (int) $days : 28;
		$to   = self::last_day();
		$from = self::shift( $to, -( $days - 1 ) );
		$pto  = self::shift( $from, -1 );
		$pfr  = self::shift( $pto, -( $days - 1 ) );
		$tm   = 'totalUsers,newUsers,sessions,screenPageViews,engagementRate,averageSessionDuration';

		$cur = self::report( $from, $to, '', $tm, 1 );
		if ( is_wp_error( $cur ) ) {
			return $cur; // 最初の1つが読めなければ、つながっていない
		}
		$prev = self::report( $pfr, $pto, '', $tm, 1 );
		$tot  = static function ( $r ) {
			$t = is_wp_error( $r ) ? array() : $r['totals'];
			return array(
				'users'        => (int) ( $t[0] ?? 0 ),
				'new_users'    => (int) ( $t[1] ?? 0 ),
				'sessions'     => (int) ( $t[2] ?? 0 ),
				'views'        => (int) ( $t[3] ?? 0 ),
				'engaged'      => isset( $t[4] ) ? round( 100 * $t[4], 1 ) : null, // しっかり見られた訪問の割合（%）
				'avg_duration' => isset( $t[5] ) ? (int) round( $t[5] ) : null,     // 1回の訪問の平均（秒）
			);
		};
		$errors = array();
		$sec    = static function ( $r, $name ) use ( &$errors ) {
			if ( is_wp_error( $r ) ) {
				$errors[] = $name . '：' . $r->get_error_message();
				return array( 'rows' => array(), 'totals' => array() );
			}
			return $r;
		};

		// 日ごと
		$dr    = $sec( self::report( $from, $to, 'date', 'totalUsers,sessions,screenPageViews', 500 ), '日ごと' );
		$dmap  = array();
		foreach ( $dr['rows'] as $r ) {
			$d = preg_replace( '/^(\d{4})(\d{2})(\d{2})$/', '$1-$2-$3', $r['d'][0] ?? '' );
			$dmap[ $d ] = $r['m'];
		}
		$daily = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d       = self::shift( $to, -$i );
			$m       = $dmap[ $d ] ?? array( 0, 0, 0 );
			$daily[] = array( 'd' => $d, 'users' => (int) $m[0], 'sessions' => (int) $m[1], 'views' => (int) $m[2] );
		}

		// 来た経路
		$cc    = $sec( self::report( $from, $to, 'sessionDefaultChannelGroup', 'sessions,totalUsers', 50 ), '来た経路' );
		$cpr   = self::report( $pfr, $pto, 'sessionDefaultChannelGroup', 'sessions,totalUsers', 50 );
		$cp    = $sec( $cpr, '来た経路（前の期間）' );
		$pmap  = array();
		foreach ( $cp['rows'] as $r ) {
			$pmap[ $r['d'][0] ] = (int) $r['m'][0];
		}
		$csum     = array_sum( array_map( static function ( $r ) {
			return (int) $r['m'][0];
		}, $cc['rows'] ) );
		$channels = array();
		foreach ( $cc['rows'] as $r ) {
			$k          = $r['d'][0];
			$channels[] = array(
				'key'           => $k,
				'label'         => self::CHANNEL[ $k ] ?? $k,
				'sessions'      => (int) $r['m'][0],
				'users'         => (int) $r['m'][1],
				'share'         => self::pct( (int) $r['m'][0], $csum ),
				'sessions_prev' => is_wp_error( $cpr ) ? null : ( $pmap[ $k ] ?? 0 ),
			);
		}
		usort( $channels, static function ( $a, $b ) {
			return $b['sessions'] <=> $a['sessions'];
		} );

		// 参照元
		$sr      = $sec( self::report( $from, $to, 'sessionSource,sessionMedium', 'sessions,totalUsers', 100 ), '参照元' );
		$sources = array();
		foreach ( $sr['rows'] as $r ) {
			$sources[] = array( 'source' => $r['d'][0], 'label' => self::source_label( $r['d'][0] ), 'ai' => self::is_ai( $r['d'][0] ), 'medium' => $r['d'][1] ?? '', 'sessions' => (int) $r['m'][0], 'users' => (int) $r['m'][1] );
		}
		usort( $sources, static function ( $a, $b ) {
			return $b['sessions'] <=> $a['sessions'];
		} );
		$ai_sessions = 0;
		$ai_sources  = array(); // 1.0.3：AI から来た人（上位20に入らない小さな数も、ここに全部まとめる）
		foreach ( $sources as $x ) {
			if ( ! $x['ai'] ) {
				continue;
			}
			$ai_sessions += $x['sessions'];
			$l            = $x['label'];
			if ( ! isset( $ai_sources[ $l ] ) ) {
				$ai_sources[ $l ] = array( 'label' => $l, 'sessions' => 0, 'users' => 0 );
			}
			$ai_sources[ $l ]['sessions'] += $x['sessions'];
			$ai_sources[ $l ]['users']    += $x['users'];
		}
		$ai_sources = array_values( $ai_sources );
		$sources    = array_slice( $sources, 0, 20 );

		// よく見られたページ
		// 0.9.32：人数はページのパスごとに取る（タイトルごとの行を足すと、同じ人が重なって多く出るため）。
		// タイトルは表示用に、いちばん見られたものを別に付ける。
		$pc    = $sec( self::report( $from, $to, 'pagePath', 'screenPageViews,totalUsers', 500 ), 'ページ' );
		$pt    = $sec( self::report( $from, $to, 'pagePath,pageTitle', 'screenPageViews', 500 ), 'ページの題名' );
		$ppr   = self::report( $pfr, $pto, 'pagePath', 'screenPageViews', 500 );
		$pp    = $sec( $ppr, 'ページ（前の期間）' );
		$ppmap = array();
		foreach ( $pp['rows'] as $r ) {
			$ppmap[ $r['d'][0] ] = (int) $r['m'][0];
		}
		$titles = array(); // パス => [題名, 回数]
		foreach ( $pt['rows'] as $r ) {
			$path = $r['d'][0];
			if ( ! isset( $titles[ $path ] ) || (int) $r['m'][0] > $titles[ $path ][1] ) {
				$titles[ $path ] = array( html_entity_decode( (string) ( $r['d'][1] ?? '' ), ENT_QUOTES, 'UTF-8' ), (int) $r['m'][0] );
			}
		}
		$pages = array();
		foreach ( $pc['rows'] as $r ) {
			$path = $r['d'][0];
			$pages[ $path ] = array( 'path' => $path, 'title' => $titles[ $path ][0] ?? '', 'url' => home_url( $path ), 'views' => (int) $r['m'][0], 'users' => (int) $r['m'][1], 'views_prev' => is_wp_error( $ppr ) ? null : ( $ppmap[ $path ] ?? 0 ) );
		}
		$pages = array_values( $pages );
		usort( $pages, static function ( $a, $b ) {
			return $b['views'] <=> $a['views'];
		} );
		$pages = array_slice( $pages, 0, 50 );

		// 入口のページ（どの経路から入ったか。検索から入った数を別に数える）
		$lr      = $sec( self::report( $from, $to, 'landingPage,sessionDefaultChannelGroup', 'sessions,totalUsers', 1000 ), '入口のページ' );
		$landing = array();
		foreach ( $lr['rows'] as $r ) {
			$path = $r['d'][0];
			if ( '' === $path || '(not set)' === $path ) {
				$path = '(不明)';
			}
			if ( ! isset( $landing[ $path ] ) ) {
				$landing[ $path ] = array( 'path' => $path, 'url' => '(不明)' === $path ? '' : home_url( $path ), 'sessions' => 0, 'search' => 0, 'direct' => 0, 'referral' => 0, 'social' => 0, 'other' => 0 );
			}
			$n = (int) $r['m'][0];
			$landing[ $path ]['sessions'] += $n;
			$ch = $r['d'][1] ?? '';
			$slot = 'Organic Search' === $ch ? 'search' : ( 'Direct' === $ch ? 'direct' : ( 'Referral' === $ch ? 'referral' : ( 'Organic Social' === $ch ? 'social' : 'other' ) ) );
			$landing[ $path ][ $slot ] += $n;
		}
		$landing = array_values( $landing );
		usort( $landing, static function ( $a, $b ) {
			return array( $b['search'], $b['sessions'] ) <=> array( $a['search'], $a['sessions'] );
		} );
		$landing = array_slice( $landing, 0, 50 );

		// 端末
		$dv      = $sec( self::report( $from, $to, 'deviceCategory', 'totalUsers', 10 ), '端末' );
		$dsum    = array_sum( array_map( static function ( $r ) {
			return (int) $r['m'][0];
		}, $dv['rows'] ) );
		$devices = array();
		foreach ( $dv['rows'] as $r ) {
			$devices[] = array( 'key' => $r['d'][0], 'label' => self::DEVICE[ $r['d'][0] ] ?? $r['d'][0], 'users' => (int) $r['m'][0], 'share' => self::pct( (int) $r['m'][0], $dsum ) );
		}
		usort( $devices, static function ( $a, $b ) {
			return $b['users'] <=> $a['users'];
		} );

		return array(
			'period'   => array( 'from' => $from, 'to' => $to, 'days' => $days, 'prev_from' => $pfr, 'prev_to' => $pto ),
			'totals'   => $tot( $cur ),
			'previous' => is_wp_error( $prev ) ? null : $tot( $prev ), // 0.9.32：取れなかったときは 0 ではなく null（画面は比べない）
			'daily'    => $daily,
			'channels' => $channels,
			'sources'  => $sources,
			'pages'    => $pages,
			'landing'  => $landing,
			'devices'  => $devices,
			'ai_sessions' => $ai_sessions,
			'ai_sources'  => $ai_sources,
			'errors'   => $errors,
			'note'     => 'Google アナリティクス（Site Kit 経由）の数字です。前日までの数字で、読んだ結果は6時間とっておきます（［読み直す］で最新にします）。ユーザー数は、同じ人が何度来ても1人と数えます。ご自分の訪問も入ります（Site Kit の設定で、ログイン中の管理者を数えないようにできます）。',
		);
	}

	/* ---------- 0.9.34：AI にアクセス解析の数字を渡す（管理者の許可つき） ---------- */

	const SHARE_OPTION    = 'aiag_ga_share';
	const SNAPSHOT_OPTION = 'aiag_ga_snapshot';
	const SNAPSHOT_DAYS   = 7; // これより古い数字は「古い」として、管理者に更新を頼む

	public static function share_on() {
		return 'on' === get_option( self::SHARE_OPTION, 'off' );
	}

	/** 許可を切り替える。切ったら、とっておいた数字も消す（AI から見えなくなる）。 */
	public static function set_share( $on ) {
		update_option( self::SHARE_OPTION, $on ? 'on' : 'off', false );
		if ( ! $on ) {
			delete_option( self::SNAPSHOT_OPTION );
		}
		return array( 'share' => $on ? 'on' : 'off' );
	}

	/** 管理者がアクセス解析を開いたときの数字（28日）から、ページごとの集計だけをとっておく。個人の情報は入らない。 */
	public static function save_snapshot( $ov ) {
		if ( ! self::share_on() || is_wp_error( $ov ) || ! is_array( $ov ) || 28 !== (int) ( $ov['period']['days'] ?? 0 ) ) {
			return;
		}
		$old = get_option( self::SNAPSHOT_OPTION );
		if ( ! empty( $ov['errors'] ) && is_array( $old ) && ! empty( $old['complete'] ) && strtotime( (string) $old['fetched_at'] . ' UTC' ) > time() - self::SNAPSHOT_DAYS * DAY_IN_SECONDS ) {
			return; // 一部しか取れなかったときは、まだ新しい、全部そろった数字を残す
		}
		$pages = array();
		foreach ( array_slice( (array) $ov['pages'], 0, 100 ) as $p ) {
			$pages[] = array( 'path' => $p['path'], 'post_id' => (int) url_to_postid( (string) $p['url'] ), 'title' => $p['title'], 'views' => $p['views'], 'users' => $p['users'], 'views_prev' => $p['views_prev'] );
		}
		$landing = array();
		foreach ( array_slice( (array) $ov['landing'], 0, 100 ) as $l ) {
			$landing[] = array( 'path' => $l['path'], 'post_id' => $l['url'] ? (int) url_to_postid( (string) $l['url'] ) : 0, 'sessions' => $l['sessions'], 'organic_search' => $l['search'] );
		}
		update_option(
			self::SNAPSHOT_OPTION,
			array(
				'source'     => 'Google アナリティクス（Site Kit 経由・管理者の権限で取得）',
				'period'     => $ov['period'],
				'timezone'   => wp_timezone_string(),
				'fetched_at' => Db::now(),
				'complete'   => empty( $ov['errors'] ),
				'errors'     => (array) $ov['errors'],
				'totals'     => $ov['totals'],
				'pages'      => $pages,
				'landing'    => $landing,
				'ai_sources' => array_values( (array) ( $ov['ai_sources'] ?? array() ) ), // 1.0.3：AI から来た人（参照元ごとの数だけ）
			),
			false
		);
	}

	/** AI に渡す分（GET /analytics/pages）。 */
	public static function for_agent() {
		if ( ! self::share_on() ) {
			return Errors::make( 'aiag_ga_off', '管理者が、アクセス解析の数字を AI に渡すことを許可していません。', 403, '必要なら、管理者に「MISAGO SEO」→「調べる・なおす」→「アクセス解析」タブの「AI にアクセス解析の数字を渡す」に ✓ を付けてもらってください。' );
		}
		$snap = get_option( self::SNAPSHOT_OPTION );
		if ( ! is_array( $snap ) ) {
			return Errors::make( 'aiag_ga_empty', 'まだアクセス解析の数字がありません。', 404, '管理者に「MISAGO SEO」→「調べる・なおす」→「アクセス解析」タブを開いてもらうと、28日分の数字がとっておかれます。' );
		}
		$age             = (int) floor( ( time() - strtotime( (string) $snap['fetched_at'] . ' UTC' ) ) / DAY_IN_SECONDS );
		$snap['age_days'] = $age;
		$snap['stale']    = $age >= self::SNAPSHOT_DAYS;
		$snap['hint']     = ( $snap['stale'] ? '数字が' . $age . '日前のものです。管理者に「アクセス解析」タブを開いて（28日を選んで）更新してもらってから使う。' : '' ) . 'ページごとの集計だけ（個人の情報は無い）。pages＝よく見られたページ、landing＝最初に開かれたページ（organic_search＝検索から入った訪問）。views_prev は前の28日。';
		return $snap;
	}

	/** GET /context に入れる短い形。 */
	public static function context_summary() {
		$snap = get_option( self::SNAPSHOT_OPTION );
		return array(
			'shared'     => self::share_on(),
			'fetched_at' => is_array( $snap ) ? (string) $snap['fetched_at'] : '',
			'hint'       => self::share_on() ? 'GET /analytics/pages で、ページごとの訪問の数（28日）を読める。' : '管理者が許可していないので、アクセス解析の数字は読めない（読まずに進める）。',
		);
	}
}
