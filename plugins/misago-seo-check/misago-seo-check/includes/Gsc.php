<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * Search Console の数字（Site Kit 経由）を取り込み、「検索順位」の表を作る（設計書 15.5・15.6・15.13）。
 *
 * - 取り込みは、管理者が管理画面で押したときだけ（自動の定期処理はしない）。管理者本人の権限で Site Kit を呼ぶ
 *   （ほかの利用者に切り替えない。ブラウザ方式の中継とは分ける）。
 * - 1日分ずつ取り込む。同じ日を取り込み直したら、足さずに置き換える。直近10日は毎回取り込み直す（Google 側の遅れ・訂正）。
 * - 保存は「日 × 検索語 × ページ」。表は、そこから期間ごとに集計する。
 * - 表示が0回の言葉は Search Console に出てこない（順位が測れない）。登録キーワードでデータがないものは「検索結果に出ていない」と表示する。
 */
final class Gsc {

	const SC_ROUTE   = '/google-site-kit/v1/modules/search-console/data/searchanalytics';
	const ROW_LIMIT  = 5000;  // 1日で取り出す最大の行数（これに届いたら「一部だけ」と表示）
	const MAX_DAYS   = 480;   // さかのぼる日数（Search Console は約16か月）
	const LAG_DAYS   = 2;     // Search Console の数字の遅れ
	const REFRESH    = 10;    // 毎回取り込み直す直近の日数

	/** Site Kit の Search Console が使えるか。 */
	public static function available() {
		// Site Kit は入口を「/modules/(?P<slug>…)/data/(?P<datapoint>…)」の形で登録するので、形に当てはまるかで調べる
		foreach ( array_keys( rest_get_server()->get_routes() ) as $route ) {
			if ( 0 === strpos( $route, '/google-site-kit/v1/modules/' ) && @preg_match( '@^' . $route . '$@i', self::SC_ROUTE ) ) {
				return true;
			}
		}
		return false;
	}

	public static function last_day() {
		return gmdate( 'Y-m-d', time() - self::LAG_DAYS * DAY_IN_SECONDS );
	}

	/** これから取り込む日（古い順）。取り込み済みでない日と、直近の取り込み直す日。 */
	public static function plan() {
		global $wpdb;
		$t     = Db::t( 'gsc_days' );
		$done  = array_flip( (array) $wpdb->get_col( $wpdb->prepare( "SELECT d FROM %i WHERE status IN ('ok','partial','empty')", $t ) ) );
		$last  = strtotime( self::last_day() . ' 00:00:00 UTC' );
		$dates = array();
		for ( $i = self::MAX_DAYS - 1; $i >= 0; $i-- ) {
			$d = gmdate( 'Y-m-d', $last - $i * DAY_IN_SECONDS );
			if ( ! isset( $done[ $d ] ) || $i < self::REFRESH ) {
				$dates[] = $d;
			}
		}
		return $dates;
	}

	public static function status() {
		global $wpdb;
		$t = Db::t( 'gsc_days' );
		return array(
			'available'   => self::available(),
			'days_done'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('ok','partial','empty')", $t ) ),
			'first_day'   => (string) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(d) FROM %i WHERE status IN ('ok','partial')", $t ) ),
			'last_day'    => (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(d) FROM %i WHERE status IN ('ok','partial','empty')", $t ) ),
			'last_import' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(fetched_at) FROM %i", $t ) ),
			'partial'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'partial'", $t ) ),
			'to_import'   => count( self::plan() ),
			// 0.9.10：表示の言い方を直すための数。数字のある日・まだ一度も取り込んでいない日（直近の取り込み直しは数えない）
			'days_data'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('ok','partial')", $t ) ),
			'to_import_new' => self::missing_days(),
			'refresh'     => self::REFRESH,
			'important'   => self::imported() ? self::important_pages() : array(), // 0.9.10：大事なページの表示回数
		);
	}

	/** 0.9.10：まだ一度も取り込んでいない日の数（直近の取り込み直しは数えない）。 */
	public static function missing_days() {
		global $wpdb;
		$done = array_flip( (array) $wpdb->get_col( $wpdb->prepare( "SELECT d FROM %i WHERE status IN ('ok','partial','empty')", Db::t( 'gsc_days' ) ) ) ); // phpcs:ignore
		$last = strtotime( self::last_day() . ' 00:00:00 UTC' );
		$n    = 0;
		for ( $i = self::MAX_DAYS - 1; $i >= 0; $i-- ) {
			if ( ! isset( $done[ gmdate( 'Y-m-d', $last - $i * DAY_IN_SECONDS ) ] ) ) {
				++$n;
			}
		}
		return $n;
	}

	/** 0.9.10：取り込んだ数字があるか。 */
	public static function imported() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE status IN ('ok','partial') LIMIT 1", Db::t( 'gsc_days' ) ) ); // phpcs:ignore
	}

	/**
	 * 0.9.10：大事なページ（トップ・サービス・会社概要・お問い合わせ・上げたいページ）の、直近28日の Google の表示回数とクリック。
	 * URL は https/http・www・末尾の / の違いをそろえて数える。
	 *
	 * @return array [{label, url, impressions, clicks, position}]
	 */
	public static function important_pages( $days = 28 ) {
		global $wpdb;
		$s     = Settings::all();
		$prof  = (array) $s['site_profile'];
		$pages = array( array( 'トップページ', home_url( '/' ) ) );
		foreach ( preg_split( '/\R/', (string) ( $prof['service_urls'] ?? '' ) ) as $u ) {
			if ( '' !== trim( $u ) ) {
				$pages[] = array( 'サービスのページ', trim( $u ) );
			}
		}
		foreach ( array( 'about_url' => '会社概要', 'contact_url' => 'お問い合わせ' ) as $k => $label ) {
			if ( ! empty( $prof[ $k ] ) ) {
				$pages[] = array( $label, (string) $prof[ $k ] );
			}
		}
		foreach ( (array) apply_filters( 'aiag_important_pages', array() ) as $p ) {
			$pages[] = array( (string) $p[0], (string) $p[1] );
		}
		$norm = static function ( $u ) {
			$u = strtolower( trim( (string) $u ) );
			$u = preg_replace( '#^https?://(www\.)?#', '', $u );
			$u = preg_replace( '/#.*$/', '', $u );
			$q = '';
			if ( false !== strpos( $u, '?' ) ) {
				list( $u, $q ) = explode( '?', $u, 2 );
				$q             = '?' . $q;
			}
			return rtrim( rawurldecode( $u ), '/' ) . $q;
		};
		$from = gmdate( 'Y-m-d', strtotime( self::last_day() . ' 00:00:00 UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS );
		$sum  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT page, SUM(impressions) i, SUM(clicks) c, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM %i WHERE d >= %s GROUP BY page_hash, page', Db::t( 'gsc_pages' ), $from ) ) as $r ) { // phpcs:ignore
			$k = $norm( $r->page );
			if ( ! isset( $sum[ $k ] ) ) {
				$sum[ $k ] = array( 0, 0, 0.0 );
			}
			$sum[ $k ][0] += (int) $r->i;
			$sum[ $k ][1] += (int) $r->c;
			$sum[ $k ][2] += (float) $r->p * (int) $r->i;
		}
		$out  = array();
		$seen = array();
		foreach ( $pages as $p ) {
			$k = $norm( $p[1] );
			if ( '' === $k || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$v          = $sum[ $k ] ?? array( 0, 0, 0.0 );
			$out[]      = array(
				'label'       => $p[0],
				'url'         => $p[1],
				'impressions' => $v[0],
				'clicks'      => $v[1],
				'position'    => $v[0] ? round( $v[2] / $v[0], 1 ) : null,
			);
		}
		return $out;
	}

	/** Site Kit から1日分を読む（dimensions：'query,page'・'page'・'date'）。管理者本人の権限のまま呼ぶ。 */
	private static function fetch( $date, $dimensions, $limit ) {
		if ( ! self::available() ) {
			return Errors::make( 'aiag_sitekit_missing', 'Site Kit の Search Console がつながっていません。', 409, 'Site Kit を入れて、Search Console をつないでください。' );
		}
		$req = new \WP_REST_Request( 'GET', self::SC_ROUTE );
		$req->set_query_params(
			array(
				'dimensions' => $dimensions,
				'startDate'  => $date,
				'endDate'    => $date,
				'limit'      => $limit,
			)
		);
		$res = rest_do_request( $req );
		if ( $res->is_error() ) {
			$e = $res->as_error();
			return Errors::make( 'aiag_sitekit_error', 'Site Kit から読めませんでした：' . $e->get_error_message(), 502, 'Site Kit の画面で、Search Console がつながっているか確かめてください。' );
		}
		$data = $res->get_data();
		if ( ! is_array( $data ) ) {
			return Errors::make( 'aiag_sitekit_error', 'Site Kit から読んだ数字の形がちがいます。', 502 );
		}
		return array_values( $data );
	}

	/**
	 * 1日分を取り込む（その日の行を置き換える）。3つ読む：
	 * - 検索語 × ページ（Google は、検索の少ない言葉を個人保護のため出さない。なので合計より少ない）
	 * - ページごと（言葉が隠れた分も入る）
	 * - その日のサイト全体の合計（Site Kit の画面の数字と同じ）
	 */
	/**
	 * 0.9.33：Search Console の URL から記事の番号を出す。
	 * url_to_postid で分からない URL（プラグインが作る独自の形の URL など）は、最後の部分（スラッグ）で記事を探し、
	 * その記事の URL がまったく同じときだけ結び付ける（別の記事と取りちがえない）。
	 */
	public static function post_id_for_url( $url ) {
		static $cache = array();
		$url = (string) $url;
		if ( isset( $cache[ $url ] ) ) {
			return $cache[ $url ];
		}
		$id = (int) url_to_postid( $url );
		if ( ! $id ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$seg  = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
			$slug = $seg ? (string) end( $seg ) : '';
			if ( '' !== $slug ) {
				global $wpdb;
				$cands = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_name IN (%s, %s) AND post_status = 'publish' AND post_type IN ('post','page') LIMIT 5", $wpdb->posts, strtolower( $slug ), sanitize_title( rawurldecode( $slug ) ) ) ); // phpcs:ignore
				$want  = untrailingslashit( rawurldecode( $path ) );
				foreach ( $cands as $c ) {
					$have = untrailingslashit( rawurldecode( (string) wp_parse_url( (string) get_permalink( (int) $c ), PHP_URL_PATH ) ) );
					if ( $have === $want ) {
						$id = (int) $c;
						break;
					}
				}
			}
		}
		$cache[ $url ] = $id;
		return $id;
	}

	/**
	 * 0.9.33：前に取り込んだ数字のうち、記事の番号が分からなかった URL を、もう一度結び付ける（1日に1回まで）。
	 *
	 * @return int 結び付けた URL の数
	 */
	public static function relink( $force = false, $limit = 3000 ) {
		if ( ! $force && get_transient( 'aiag_gsc_relinked' ) ) {
			return 0;
		}
		set_transient( 'aiag_gsc_relinked', 1, DAY_IN_SECONDS );
		global $wpdb;
		$tg   = Db::t( 'gsc_pages' );
		$t    = Db::t( 'gsc_daily' );
		$home = home_url( '/' );
		$n    = 0;
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT page_hash, MAX(page) page FROM %i WHERE post_id = 0 GROUP BY page_hash LIMIT %d', $tg, (int) $limit ) ) as $r ) { // phpcs:ignore
			if ( 0 !== strpos( (string) $r->page, $home ) ) {
				continue;
			}
			$id = self::post_id_for_url( (string) $r->page );
			if ( $id ) {
				$wpdb->update( $tg, array( 'post_id' => $id ), array( 'page_hash' => $r->page_hash, 'post_id' => 0 ) ); // phpcs:ignore
				$wpdb->update( $t, array( 'post_id' => $id ), array( 'page_hash' => $r->page_hash, 'post_id' => 0 ) ); // phpcs:ignore
				++$n;
			}
		}
		return $n;
	}

	public static function import_day( $date ) {
		delete_transient( 'aiag_setup_results' ); // 設定の一覧の数字を作り直す
		global $wpdb;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) || $date > self::last_day() ) {
			return Errors::make( 'aiag_invalid', '日付が正しくありません。', 422 );
		}
		$rows  = self::fetch( $date, 'query,page', self::ROW_LIMIT );
		$prows = is_wp_error( $rows ) ? $rows : self::fetch( $date, 'page', self::ROW_LIMIT );
		$day   = is_wp_error( $prows ) ? $prows : self::fetch( $date, 'date', 10 );
		if ( is_wp_error( $day ) ) {
			$wpdb->replace( Db::t( 'gsc_days' ), array( 'd' => $date, 'status' => 'failed', 'row_count' => 0, 'fetched_at' => Db::now(), 'note' => mb_substr( $day->get_error_message(), 0, 190 ) ) );
			return $day;
		}
		$home = home_url( '/' );
		$ids  = array(); // 同じページを何度も調べない
		$pid  = static function ( $page ) use ( &$ids, $home ) {
			if ( ! isset( $ids[ $page ] ) ) {
				$ids[ $page ] = 0 === strpos( $page, $home ) ? self::post_id_for_url( $page ) : 0;
			}
			return $ids[ $page ];
		};
		$values = array();
		foreach ( $rows as $r ) {
			$keys = (array) ( $r['keys'] ?? array() );
			$q    = trim( (string) ( $keys[0] ?? '' ) );
			$page = trim( (string) ( $keys[1] ?? '' ) );
			if ( '' === $q || '' === $page ) {
				continue;
			}
			$values[] = array( $date, mb_substr( $q, 0, 400 ), sha1( Normalizer::norm( $q ) ), mb_substr( $page, 0, 1000 ), sha1( $page ), $pid( $page ), (int) ( $r['clicks'] ?? 0 ), (int) ( $r['impressions'] ?? 0 ), (float) ( $r['position'] ?? 0 ), Db::now() );
		}
		$pvalues = array();
		foreach ( $prows as $r ) {
			$page = trim( (string) ( ( (array) ( $r['keys'] ?? array() ) )[0] ?? '' ) );
			if ( '' === $page ) {
				continue;
			}
			$pvalues[] = array( $date, mb_substr( $page, 0, 1000 ), sha1( $page ), $pid( $page ), (int) ( $r['clicks'] ?? 0 ), (int) ( $r['impressions'] ?? 0 ), (float) ( $r['position'] ?? 0 ) );
		}
		$tc = 0;
		$ti = 0;
		$tp = null;
		foreach ( $day as $r ) {
			$tc += (int) ( $r['clicks'] ?? 0 );
			$ti += (int) ( $r['impressions'] ?? 0 );
			$tp  = isset( $r['position'] ) ? (float) $r['position'] : $tp;
		}
		$t  = Db::t( 'gsc_daily' );
		$tg = Db::t( 'gsc_pages' );
		// 0.9.32：1つずつ確かめる。途中で失敗したら ROLLBACK して、前の数字を残す（その日はもう一度取り込める）
		$fail = static function () use ( $wpdb ) {
			$wpdb->query( 'ROLLBACK' );
			return Errors::make( 'aiag_db', '保存できませんでした。前の数字はそのまま残しています。', 500, 'もう一度［取り込む］を押してください。' );
		};
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return Errors::make( 'aiag_db', '保存できませんでした。', 500 );
		}
		if ( false === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE d = %s', $t, $date ) ) ) {
			return $fail();
		}
		if ( false === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE d = %s', $tg, $date ) ) ) {
			return $fail();
		}
		foreach ( array_chunk( $values, 300 ) as $chunk ) {
			$sql = 'INSERT INTO %i (d, query, query_hash, page, page_hash, post_id, clicks, impressions, position, fetched_at) VALUES ' . implode( ',', array_fill( 0, count( $chunk ), '(%s,%s,%s,%s,%s,%d,%d,%d,%f,%s)' ) ) . ' ON DUPLICATE KEY UPDATE clicks = VALUES(clicks), impressions = VALUES(impressions), position = VALUES(position), fetched_at = VALUES(fetched_at)';
			if ( false === $wpdb->query( $wpdb->prepare( $sql, array_merge( array( $t ), ...$chunk ) ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders only.
				return $fail();
			}
		}
		foreach ( array_chunk( $pvalues, 300 ) as $chunk ) {
			$sql = 'INSERT INTO %i (d, page, page_hash, post_id, clicks, impressions, position) VALUES ' . implode( ',', array_fill( 0, count( $chunk ), '(%s,%s,%s,%d,%d,%d,%f)' ) ) . ' ON DUPLICATE KEY UPDATE clicks = VALUES(clicks), impressions = VALUES(impressions), position = VALUES(position)';
			if ( false === $wpdb->query( $wpdb->prepare( $sql, array_merge( array( $tg ), ...$chunk ) ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders only.
				return $fail();
			}
		}
		$status = ( ! $rows && ! $prows && ! $ti ) ? 'empty' : ( ( count( $rows ) >= self::ROW_LIMIT || count( $prows ) >= self::ROW_LIMIT ) ? 'partial' : 'ok' );
		if ( false === $wpdb->replace( Db::t( 'gsc_days' ), array( 'd' => $date, 'status' => $status, 'row_count' => count( $values ), 'fetched_at' => Db::now(), 'note' => '', 'clicks' => $tc, 'impressions' => $ti, 'position' => $tp ) ) ) {
			return $fail();
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			return $fail();
		}
		return array( 'date' => $date, 'status' => $status, 'rows' => count( $values ), 'pages' => count( $pvalues ), 'impressions' => $ti );
	}

	/** 期間の合計。表示回数・クリック・平均順位はサイト全体の数字（Site Kit の画面と同じ）。言葉が分かる分も別に数える。 */
	private static function totals( $from, $to ) {
		global $wpdb;
		$td = Db::t( 'gsc_days' );
		$t  = Db::t( 'gsc_daily' );
		$r  = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(impressions) i, SUM(clicks) c, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM %i WHERE d BETWEEN %s AND %s AND status IN ('ok','partial','empty')", $td, $from, $to ) );
		$q  = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(impressions) i, SUM(clicks) c, COUNT(DISTINCT query_hash) q FROM %i WHERE d BETWEEN %s AND %s", $t, $from, $to ) );
		$pg = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT page_hash) FROM %i WHERE d BETWEEN %s AND %s AND impressions > 0', Db::t( 'gsc_pages' ), $from, $to ) );
		$i  = (int) $r->i;
		return array(
			'impressions'       => $i,
			'clicks'            => (int) $r->c,
			'ctr'               => $i ? round( 100 * (int) $r->c / $i, 1 ) : null,
			'position'          => null === $r->p ? null : round( (float) $r->p, 1 ),
			'queries'           => (int) $q->q,
			'pages'             => $pg,
			'known_impressions' => (int) $q->i, // 言葉が分かる分
			'known_share'       => $i ? (int) round( 100 * min( (int) $q->i, $i ) / $i ) : null,
		);
	}

	/** ページごとの集計（言葉が隠れた分も入る）。 */
	private static function by_page( $from, $to ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT page_hash, MAX(page) page, MAX(post_id) post_id, SUM(impressions) i, SUM(clicks) c, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM %i WHERE d BETWEEN %s AND %s GROUP BY page_hash ORDER BY i DESC LIMIT 500', Db::t( 'gsc_pages' ), $from, $to ) ) as $r ) {
			$out[ $r->page_hash ] = $r;
		}
		return $out;
	}

	/** ページごとに、表示回数の多い検索語（上位3つ）と、分かっている言葉の数。 */
	private static function page_queries( $from, $to ) {
		global $wpdb;
		$out = array();
		$t   = Db::t( 'gsc_daily' );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT page_hash, query_hash, MAX(query) query, SUM(impressions) i, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM %i WHERE d BETWEEN %s AND %s GROUP BY page_hash, query_hash ORDER BY page_hash, i DESC", $t, $from, $to ) ) as $r ) {
			if ( ! isset( $out[ $r->page_hash ] ) ) {
				$out[ $r->page_hash ] = array( 'count' => 0, 'top' => array() );
			}
			++$out[ $r->page_hash ]['count'];
			if ( count( $out[ $r->page_hash ]['top'] ) < 3 ) {
				$out[ $r->page_hash ]['top'][] = array( 'query' => (string) $r->query, 'impressions' => (int) $r->i, 'position' => null === $r->p ? null : round( (float) $r->p, 1 ) );
			}
		}
		return $out;
	}

	/** ページの表。 */
	private static function page_rows( $from, $to, $pfr, $pto ) {
		$cur  = self::by_page( $from, $to );
		$prev = self::by_page( $pfr, $pto );
		$pq   = self::page_queries( $from, $to );
		$wk   = self::weekly( 'page', self::last_day() );
		$rows = array();
		foreach ( $cur as $h => $r ) {
			$pos   = null === $r->p ? null : round( (float) $r->p, 1 );
			$ppos  = isset( $prev[ $h ] ) && null !== $prev[ $h ]->p ? round( (float) $prev[ $h ]->p, 1 ) : null;
			$pid   = (int) $r->post_id;
			$title = self::page_title( $pid, (string) $r->page );
			$rows[] = self::with_trend( array(
				'hash'             => (string) $h,
				'page'             => (string) $r->page,
				'post_id'          => $pid,
				'title'            => $title,
				'type'             => $pid ? (string) get_post_type( $pid ) : '',
				'impressions'      => (int) $r->i,
				'impressions_prev' => isset( $prev[ $h ] ) ? (int) $prev[ $h ]->i : 0,
				'clicks'           => (int) $r->c,
				'position'         => $pos,
				'change'           => ( null !== $pos && null !== $ppos ) ? round( $ppos - $pos, 1 ) : null,
				'queries'          => isset( $pq[ $h ] ) ? $pq[ $h ]['count'] : 0,
				'top_queries'      => isset( $pq[ $h ] ) ? $pq[ $h ]['top'] : array(),
			), $wk[ $h ] ?? null );
		}
		return $rows;
	}

	/** ページの見出し：記事・固定ページならタイトル、なければアドレスを読める形にしたもの。 */
	private static function page_title( $post_id, $url ) {
		$t = $post_id ? (string) get_the_title( $post_id ) : '';
		if ( '' === $t ) {
			$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			$t     = rawurldecode( ( '' === $path ? '/' : $path ) . ( '' !== $query ? '?' . $query : '' ) );
		}
		return html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
	}


	/** 日付を n 日ずらす。 */
	private static function shift( $date, $n ) {
		return gmdate( 'Y-m-d', strtotime( $date . ' 00:00:00 UTC' ) + $n * DAY_IN_SECONDS );
	}

	/** 調べる表と列（kind：query＝検索語、page＝ページ）。 */
	private static function src( $kind ) {
		return 'page' === $kind ? array( Db::t( 'gsc_pages' ), 'page_hash' ) : array( Db::t( 'gsc_daily' ), 'query_hash' );
	}

	/**
	 * 7日ごとの平均順位（直近 $weeks 週、古い順）。1週＝最後の日から数えて7日ずつ。
	 *
	 * @return array hash => [ [position|null, impressions], … ]
	 */
	private static function weekly( $kind, $to, $weeks = 13 ) {
		global $wpdb;
		list( $t, $col ) = self::src( $kind );
		$from = self::shift( $to, -( $weeks * 7 - 1 ) );
		$out  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT %i h, FLOOR(DATEDIFF(%s, d) / 7) w, SUM(position*impressions)/NULLIF(SUM(impressions),0) p, SUM(impressions) i FROM %i WHERE d BETWEEN %s AND %s GROUP BY %i, w', $col, $to, $t, $from, $to, $col ) ) as $r ) { // phpcs:ignore
			if ( ! isset( $out[ $r->h ] ) ) {
				$out[ $r->h ] = array_fill( 0, $weeks, array( null, 0 ) );
			}
			$idx = $weeks - 1 - (int) $r->w; // 古い順
			if ( $idx >= 0 && $idx < $weeks ) {
				$out[ $r->h ][ $idx ] = array( null === $r->p ? null : round( (float) $r->p, 1 ), (int) $r->i );
			}
		}
		return $out;
	}

	/** 何週か分をまとめた平均順位（表示回数で重み付け）。 */
	private static function avg_weeks( array $w ) {
		$s = 0;
		$n = 0;
		foreach ( $w as $x ) {
			if ( null !== $x[0] && $x[1] > 0 ) {
				$s += $x[0] * $x[1];
				$n += $x[1];
			}
		}
		return $n ? round( $s / $n, 1 ) : null;
	}

	const MOVE_LABEL = array(
		'up'    => '上昇',
		'down'  => '下落',
		'drop'  => '急落',
		'flat'  => '横ばい',
		'new'   => '新しく出た',
		'gone'  => '最近出ていない',
		'none'  => '',
	);

	/**
	 * 動きの判定（週の並び、古い順）。
	 * 最近＝直近2週、その前＝3〜6週前。順位の数字が小さいほど上。
	 * - 急落：最近の順位が、その前の一番良い週より8位以上悪い
	 * - 上昇／下落：3位以上の差。それ未満は横ばい
	 */
	private static function move( array $w ) {
		$n      = count( $w );
		$recent = self::avg_weeks( array_slice( $w, $n - 2 ) );
		$before = array_slice( $w, max( 0, $n - 6 ), 4 );
		$bavg   = self::avg_weeks( $before );
		if ( null === $recent && null === $bavg ) {
			return 'none';
		}
		if ( null === $bavg ) {
			return 'new';
		}
		if ( null === $recent ) {
			return 'gone';
		}
		$best = null;
		foreach ( $before as $x ) {
			if ( null !== $x[0] && ( null === $best || $x[0] < $best ) ) {
				$best = $x[0];
			}
		}
		if ( null !== $best && $recent - $best >= 8 && $recent > $bavg ) {
			return 'drop';
		}
		$d = $bavg - $recent;
		return $d >= 3 ? 'up' : ( $d <= -3 ? 'down' : 'flat' );
	}

	/** 行に「推移・1〜3か月前・動き」を足す。 */
	private static function with_trend( array $row, $w ) {
		$w   = $w ?: array_fill( 0, 13, array( null, 0 ) );
		$mv  = self::move( $w );
		$row['trend']      = array_map( static function ( $x ) {
			return $x[0];
		}, $w );
		$row['ago']        = array(
			'w0' => $w[12][0],     // 今週（直近7日）
			'w1' => $w[12 - 1][0], // 1週前
			'w2' => $w[12 - 2][0], // 2週前
			'w3' => $w[12 - 3][0], // 3週前
			'30' => $w[12 - 4][0],
			'60' => $w[12 - 8][0],
			'90' => $w[0][0],
		);
		$row['move']       = $mv;
		$row['move_label'] = self::MOVE_LABEL[ $mv ];
		return $row;
	}

	/**
	 * 1つの言葉・ページの推移（詳しいグラフ用）。
	 *
	 * @param string $kind query / page
	 * @param string $hash 言葉またはページの印
	 * @param int    $days 30・90・180・480
	 */
	public static function history( $kind, $hash, $days ) {
		global $wpdb;
		$kind = 'page' === $kind ? 'page' : 'query';
		if ( ! preg_match( '/^[a-f0-9]{40}$/', (string) $hash ) ) {
			return Errors::make( 'aiag_invalid', '指定が正しくありません。', 422 );
		}
		$days  = in_array( (int) $days, array( 30, 90, 180, 480 ), true ) ? (int) $days : 90;
		$range = $days;
		list( $t, $col ) = self::src( $kind );
		$to    = self::last_day();
		if ( 480 === $days ) {
			// 全期間：数字がある最初の日から
			$first = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(d) FROM %i WHERE status IN ('ok','partial') AND impressions > 0", Db::t( 'gsc_days' ) ) ); // phpcs:ignore
			if ( '' !== $first && $first < $to ) {
				$days = min( 480, max( 30, (int) round( ( strtotime( $to ) - strtotime( $first ) ) / DAY_IN_SECONDS ) + 1 ) );
			}
		}
		$from  = self::shift( $to, -( $days - 1 ) );
		$dmap  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT d, SUM(position*impressions)/NULLIF(SUM(impressions),0) p, SUM(impressions) i, SUM(clicks) c FROM %i WHERE %i = %s AND d BETWEEN %s AND %s GROUP BY d", $t, $col, $hash, self::shift( $to, -( 480 - 1 ) ), $to ) ) as $r ) { // phpcs:ignore
			$dmap[ (string) $r->d ] = array( null === $r->p ? null : round( (float) $r->p, 1 ), (int) $r->i, (int) $r->c );
		}
		// 期間の毎日（数字がない日は null）
		$daily = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d       = self::shift( $to, -$i );
			$x       = $dmap[ $d ] ?? array( null, 0, 0 );
			$daily[] = array( 'd' => $d, 'position' => $x[0], 'impressions' => $x[1], 'clicks' => $x[2] );
		}
		// 7日平均（その日までの7日）
		$avg7 = static function ( $end ) use ( $dmap ) {
			$s = 0;
			$n = 0;
			$c = 0;
			for ( $k = 0; $k < 7; $k++ ) {
				$d = gmdate( 'Y-m-d', strtotime( $end . ' 00:00:00 UTC' ) - $k * DAY_IN_SECONDS );
				if ( isset( $dmap[ $d ] ) && null !== $dmap[ $d ][0] ) {
					$s += $dmap[ $d ][0] * $dmap[ $d ][1];
					$n += $dmap[ $d ][1];
					$c += $dmap[ $d ][2];
				}
			}
			return array( $n ? round( $s / $n, 1 ) : null, $n, $c );
		};
		$line = array();
		$step = $days > 120 ? 7 : 1;
		for ( $i = $days - 1; $i >= 0; $i -= $step ) {
			$d      = self::shift( $to, -$i );
			$a      = $avg7( $d );
			$line[] = array( 'd' => $d, 'position' => $a[0], 'impressions' => $a[1] );
		}
		$snap = array();
		foreach ( array( 0 => '今週', 7 => '1週前', 14 => '2週前', 21 => '3週前', 30 => '1か月前', 60 => '2か月前', 90 => '3か月前', 180 => '半年前' ) as $off => $label ) {
			$end    = self::shift( $to, -$off );
			$a      = $avg7( $end );
			$snap[] = array( 'label' => $label, 'd' => $end, 'position' => $a[0], 'impressions' => $a[1], 'clicks' => $a[2] );
		}
		if ( 'page' === $kind ) {
			$r     = $wpdb->get_row( $wpdb->prepare( "SELECT page, post_id FROM %i WHERE page_hash = %s ORDER BY d DESC LIMIT 1", $t, $hash ) ); // phpcs:ignore
			$label = $r ? self::page_title( (int) $r->post_id, (string) $r->page ) : '';
			$url   = $r ? (string) $r->page : '';
		} else {
			$label = (string) $wpdb->get_var( $wpdb->prepare( "SELECT query FROM %i WHERE query_hash = %s ORDER BY d DESC LIMIT 1", $t, $hash ) ); // phpcs:ignore
			$url   = '';
			if ( '' === $label ) {
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT search_term FROM %i WHERE status = 'active' LIMIT 2000", Db::t( 'keywords' ) ) ) as $term ) {
					if ( sha1( Normalizer::norm( $term ) ) === $hash ) {
						$label = (string) $term;
						break;
					}
				}
			}
		}
		return array(
			'kind'   => $kind,
			'hash'   => $hash,
			'label'  => $label,
			'url'    => $url,
			'google' => 'query' === $kind && '' !== $label ? 'https://www.google.com/search?hl=ja&gl=jp&pws=0&q=' . rawurlencode( $label ) : '',
			'from'   => $from,
			'to'     => $to,
			'days'   => $days,
			'range'  => $range,
			'daily'  => $daily,
			'line'   => $line,
			'line_step' => $step,
			'snapshots' => $snap,
			'note'   => '線は7日間の平均順位、点はその日の順位です。検索の少ない言葉は、数字のない日があり点がとびとびになります。',
		);
	}

	/** 日ごとの合計（グラフ用）。 */
	private static function daily( $from, $to ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT d, impressions i, clicks c, position p FROM %i WHERE d BETWEEN %s AND %s AND status IN ('ok','partial','empty') ORDER BY d", Db::t( 'gsc_days' ), $from, $to ) ) as $r ) {
			$out[] = array( 'd' => (string) $r->d, 'impressions' => (int) $r->i, 'clicks' => (int) $r->c, 'position' => null === $r->p ? null : round( (float) $r->p, 1 ) );
		}
		return $out;
	}

	/** 検索語ごとの集計。 */
	private static function by_query( $from, $to ) {
		global $wpdb;
		$t   = Db::t( 'gsc_daily' );
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT query_hash, MAX(query) query, SUM(impressions) i, SUM(clicks) c, SUM(position*impressions)/NULLIF(SUM(impressions),0) p, COUNT(DISTINCT page_hash) pages FROM %i WHERE d BETWEEN %s AND %s GROUP BY query_hash ORDER BY i DESC LIMIT 1000", $t, $from, $to ) ) as $r ) {
			$out[ $r->query_hash ] = $r;
		}
		return $out;
	}

	/** 検索語ごとに、表示回数の一番多いページ。 */
	private static function top_pages( $from, $to ) {
		global $wpdb;
		$t   = Db::t( 'gsc_daily' );
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT query_hash, page, post_id, SUM(impressions) i FROM %i WHERE d BETWEEN %s AND %s GROUP BY query_hash, page_hash ORDER BY query_hash, i DESC", $t, $from, $to ) ) as $r ) {
			if ( ! isset( $out[ $r->query_hash ] ) ) {
				$out[ $r->query_hash ] = $r;
			}
		}
		return $out;
	}

	/** タイトルに、検索語の言葉がすべて入っている公開ページの数（専用ページの候補）。 */
	private static function receiving_pages( $query, array $titles ) {
		$tokens = array_filter( preg_split( '/\s+/u', Normalizer::norm( $query ) ) );
		if ( ! $tokens ) {
			return array();
		}
		$hit = array();
		foreach ( $titles as $id => $title ) {
			$ok = true;
			foreach ( $tokens as $tk ) {
				if ( false === mb_strpos( $title, $tk ) ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				$hit[] = $id;
			}
		}
		return $hit;
	}

	const NEXT = array(
		'none'    => 'この言葉の専用ページを作る',
		'compete' => '上げたいページを1つに決め、ほかのページからリンクを集める',
		'ok'      => '上げたいページに、足りない話題やよくある質問を足す',
		'nodata'  => 'この言葉で記事を書く（上位にない、または検索が少ない）',
	);
	const JUDGE_LABEL = array( 'none' => '専用ページなし', 'compete' => '複数で競合', 'ok' => '専用ページあり', 'nodata' => '検索結果に出ていない' );

	/**
	 * 「検索順位」の表。
	 *
	 * @param int $days 期間（7・28・90）
	 */
	public static function table( $days = 28 ) {
		global $wpdb;
		$days = in_array( (int) $days, array( 7, 28, 90 ), true ) ? (int) $days : 28;
		$to   = self::last_day();
		$from = gmdate( 'Y-m-d', strtotime( $to . ' 00:00:00 UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS );
		$pto  = gmdate( 'Y-m-d', strtotime( $from . ' 00:00:00 UTC' ) - DAY_IN_SECONDS );
		$pfr  = gmdate( 'Y-m-d', strtotime( $pto . ' 00:00:00 UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS );

		$cur  = self::by_query( $from, $to );
		$prev = self::by_query( $pfr, $pto );
		$top  = self::top_pages( $from, $to );

		// 公開している記事・固定ページのタイトル（専用ページの判定用）
		$titles = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM %i WHERE post_status = 'publish' AND post_type IN ('post','page') ORDER BY ID DESC LIMIT 3000", $wpdb->posts ) ) as $p ) {
			$titles[ (int) $p->ID ] = Normalizer::norm( (string) $p->post_title );
		}
		// 登録キーワード
		$kw  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, search_term, level, parent_id, target_post_id FROM %i WHERE status = 'active' ORDER BY id ASC LIMIT 2000", Db::t( 'keywords' ) ) ) as $k ) {
			$kw[ sha1( Normalizer::norm( $k->search_term ) ) ] = $k;
		}

		$rows    = array();
		$seen    = array();
		$weekly  = self::weekly( 'query', $to );
		$marks   = Targets::marks();
		$pos7_28 = Targets::positions();
		$ignored = array();
		$add     = function ( $hash, $query, $r ) use ( &$rows, &$seen, &$ignored, $prev, $top, $titles, $kw, $weekly, $marks, $pos7_28 ) {
			$seen[ $hash ] = true;
			if ( 'ignore' === ( $marks[ $hash ] ?? '' ) ) {
				$ignored[] = $query;
				return;
			}
			$k     = $kw[ $hash ] ?? null;
			$recv  = self::receiving_pages( $query, $titles );
			$pages = $r ? (int) $r->pages : 0;
			if ( ! $r ) {
				$judge = 'nodata';
			} elseif ( ! $recv ) {
				$judge = 'none';
			} elseif ( count( $recv ) >= 2 || $pages >= 2 ) {
				$judge = 'compete';
			} else {
				$judge = 'ok';
			}
			$pos  = $r && null !== $r->p ? round( (float) $r->p, 1 ) : null;
			$ppos = isset( $prev[ $hash ] ) && null !== $prev[ $hash ]->p ? round( (float) $prev[ $hash ]->p, 1 ) : null;
			$tp   = $top[ $hash ] ?? null;
			$rows[] = self::with_trend( array(
				'hash'           => $hash,
				'query'          => $query,
				'mark'           => $marks[ $hash ] ?? 'none',
				'position_7d'    => $pos7_28[ $hash ][0] ?? null,
				'position_28d'   => $pos7_28[ $hash ][1] ?? null,
				'registered'     => (bool) $k,
				'keyword_id'     => $k ? (int) $k->id : null,
				'level'          => $k ? (int) $k->level : null,
				'impressions'    => $r ? (int) $r->i : 0,
				'clicks'         => $r ? (int) $r->c : 0,
				'position'       => $pos,
				'position_prev'  => $ppos,
				'change'         => ( null !== $pos && null !== $ppos ) ? round( $ppos - $pos, 1 ) : null, // ＋なら上がった
				'pages'          => $pages,
				'top_page'       => $tp ? (string) $tp->page : '',
				'top_post_id'    => $tp ? (int) $tp->post_id : 0,
				'top_title'      => $tp ? self::page_title( (int) $tp->post_id, (string) $tp->page ) : '',
				'receiving'      => count( $recv ),
				'target_post_id' => $k && $k->target_post_id ? (int) $k->target_post_id : null,
				'judge'          => $judge,
				'judge_label'    => self::JUDGE_LABEL[ $judge ],
				'next'           => self::NEXT[ $judge ],
				'google'         => 'https://www.google.com/search?hl=ja&gl=jp&pws=0&q=' . rawurlencode( $query ),
			), $weekly[ $hash ] ?? null );
		};
		foreach ( $cur as $hash => $r ) {
			$add( $hash, (string) $r->query, $r );
		}
		foreach ( $kw as $hash => $k ) {
			if ( ! isset( $seen[ $hash ] ) ) {
				$add( $hash, (string) $k->search_term, null );
			}
		}
		return array(
			'period'   => array( 'from' => $from, 'to' => $to, 'days' => $days, 'prev_from' => $pfr, 'prev_to' => $pto ),
			'totals'   => self::totals( $from, $to ),
			'previous' => self::totals( $pfr, $pto ),
			'rows'     => $rows,
			'ignored'  => array_values( array_unique( array_merge( $ignored, Targets::ignored_terms() ) ) ),
			'pages'    => self::page_rows( $from, $to, $pfr, $pto ),
			'daily'    => self::daily( $from, $to ),
			'status'   => self::status(),
			'note'     => '順位は Search Console の平均掲載順位（表示回数で重み付けした平均）です。検索した人によって順位は変わります。表示が0回の言葉は Search Console に出てこないため、順位は測れません。上のまとめの数字はサイト全体（Site Kit の画面と同じ）です。Google は検索の少ない言葉を個人保護のため出さないので、言葉ごとの表の合計はそれより少なくなります。ページごとの表には、言葉が隠れた分も入ります。',
		);
	}
}
