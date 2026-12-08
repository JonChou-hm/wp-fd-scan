<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 上げたいキーワード（改善の的）。
 *
 * - 管理者が「検索順位」の表で、検索語ごとに印を付ける：目標（上げたい）・重要（いちばん上げたい）・不要（表とAIから外す）。
 *   印はキーワード表に残す（目標＝tracked 1、重要＝tracked 1 かつ priority 1、不要＝status 'ignored'）。
 * - 起点は Search Console の直近7日・28日の平均順位。目標の順位は、今の順位の一つ上の段（圏外→50位以内→20位以内→10位以内→3位以内→1位）。
 * - AIの改善案は、この的のどれかに結び付けて出す（keyword_id）。案には、出したときの順位を残す。
 */
final class Targets {

	const MARKS = array( 'none', 'target', 'important', 'ignore' );

	/** 今の順位から、次に目指す順位。 */
	public static function goal( $pos ) {
		if ( null === $pos || $pos > 50 ) {
			return array( 50, '50位以内（まず検索結果に入る）' );
		}
		if ( $pos > 20 ) {
			return array( 20, '20位以内' );
		}
		if ( $pos > 10 ) {
			return array( 10, '10位以内（1ページ目）' );
		}
		if ( $pos > 3 ) {
			return array( 3, '3位以内' );
		}
		return array( 1, '1位（今の順位を守る）' );
	}

	/**
	 * 0.9.30：今の順位の段（改善を進める順）。圏外 → 51位以下 → 21〜50位 → 11〜20位 → 4〜10位 → 3位以内。
	 *
	 * @return array [順番, 記号, 言葉]
	 */
	public static function stage( $pos ) {
		if ( null === $pos ) {
			return array( 0, 'out', '圏外（まず検索結果に入れる）' );
		}
		if ( $pos > 50 ) {
			return array( 1, '51+', '51位以下' );
		}
		if ( $pos > 20 ) {
			return array( 2, '21-50', '21〜50位' );
		}
		if ( $pos > 10 ) {
			return array( 3, '11-20', '11〜20位' );
		}
		if ( $pos > 3 ) {
			return array( 4, '4-10', '4〜10位' );
		}
		return array( 5, 'top3', '3位以内' );
	}

	public static function hash( $term ) {
		return sha1( Normalizer::norm( (string) $term ) );
	}

	/** キーワード表の行から印を読む。 */
	public static function mark_of( $row ) {
		if ( ! $row ) {
			return 'none';
		}
		if ( 'ignored' === $row->status ) {
			return 'ignore';
		}
		if ( 'active' !== $row->status || ! (int) $row->tracked ) {
			return 'none';
		}
		return 1 === (int) $row->priority ? 'important' : 'target';
	}

	/**
	 * 検索語に印を付ける（キーワード表に無ければ登録する）。
	 *
	 * @return array|\WP_Error ['keyword_id','mark']
	 */
	public static function set_mark( $term, $mark ) {
		global $wpdb;
		$term = trim( wp_strip_all_tags( (string) $term ) );
		if ( ! in_array( $mark, self::MARKS, true ) ) {
			return Errors::make( 'aiag_invalid', '印は none・target・important・ignore のどれかにしてください。', 422 );
		}
		$t   = Db::t( 'keywords' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, tracked, priority FROM %i WHERE term_hash = %s AND location = '' AND device = 'all'", $t, Keywords::hash( Normalizer::norm( $term ) ) ) ); // phpcs:ignore
		if ( ! $row ) {
			if ( 'none' === $mark ) {
				return array( 'keyword_id' => null, 'mark' => 'none' );
			}
			$id = Keywords::add( $term, 'other', null, '', 'all', 'admin', Keywords::guess_parent( $term ) ); // 0.9.32：メインの言葉を含むなら、そのメインの下に入れる
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, tracked, priority FROM %i WHERE id = %d", $t, $id ) ); // phpcs:ignore
		}
		$set = array( 'updated_at' => Db::now() );
		switch ( $mark ) {
			case 'ignore':
				$set['status']  = 'ignored';
				$set['tracked'] = 0;
				break;
			case 'important':
				$set['status']   = 'active';
				$set['tracked']  = 1;
				$set['priority'] = 1;
				break;
			case 'target':
				$set['status']  = 'active';
				$set['tracked'] = 1;
				if ( 1 === (int) $row->priority ) {
					$set['priority'] = 2;
				}
				break;
			default:
				$set['status']  = 'active';
				$set['tracked'] = 0;
				if ( 1 === (int) $row->priority ) {
					$set['priority'] = null;
				}
		}
		$wpdb->update( $t, $set, array( 'id' => (int) $row->id ) );
		return array( 'keyword_id' => (int) $row->id, 'mark' => $mark );
	}

	/** 印の付いた検索語（hash => mark）。表の表示用。 */
	public static function marks() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT search_term, status, tracked, priority FROM %i WHERE status IN ('active','ignored') AND (tracked = 1 OR status = 'ignored') LIMIT 3000", Db::t( 'keywords' ) ) ) as $r ) { // phpcs:ignore
			$out[ self::hash( $r->search_term ) ] = self::mark_of( $r );
		}
		return $out;
	}

	/** 「不要」にした言葉。 */
	public static function ignored_terms() {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT search_term FROM %i WHERE status = 'ignored' ORDER BY updated_at DESC LIMIT 500", Db::t( 'keywords' ) ) ) ); // phpcs:ignore
	}

	/** 期間の、検索語ごとの平均順位・表示・クリック（hash => row）。 */
	private static function stats( $days ) {
		global $wpdb;
		$to = Gsc::last_day();
		if ( '' === (string) $to ) {
			return array();
		}
		$from = gmdate( 'Y-m-d', strtotime( $to . ' 00:00:00 UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS );
		$out  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT query_hash h, SUM(impressions) i, SUM(clicks) c, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM %i WHERE d BETWEEN %s AND %s GROUP BY query_hash', Db::t( 'gsc_daily' ), $from, $to ) ) as $r ) { // phpcs:ignore
			$out[ $r->h ] = $r;
		}
		return $out;
	}

	/** 期間の、検索語ごとに一番多く出ているページ（hash => [post_id, url]）。 */
	private static function top_pages( $days ) {
		global $wpdb;
		$to = Gsc::last_day();
		if ( '' === (string) $to ) {
			return array();
		}
		$from = gmdate( 'Y-m-d', strtotime( $to . ' 00:00:00 UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS );
		$out  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT query_hash h, page, post_id, SUM(impressions) i FROM %i WHERE d BETWEEN %s AND %s GROUP BY query_hash, page_hash ORDER BY query_hash, i DESC', Db::t( 'gsc_daily' ), $from, $to ) ) as $r ) { // phpcs:ignore
			if ( ! isset( $out[ $r->h ] ) ) {
				$out[ $r->h ] = $r;
			}
		}
		return $out;
	}

	/** 7日・28日の順位（hash => [pos7, pos28]）。表で使う。 */
	public static function positions() {
		$s7  = self::stats( 7 );
		$s28 = self::stats( 28 );
		$out = array();
		foreach ( array_unique( array_merge( array_keys( $s7 ), array_keys( $s28 ) ) ) as $h ) {
			$out[ $h ] = array(
				isset( $s7[ $h ] ) && null !== $s7[ $h ]->p ? round( (float) $s7[ $h ]->p, 1 ) : null,
				isset( $s28[ $h ] ) && null !== $s28[ $h ]->p ? round( (float) $s28[ $h ]->p, 1 ) : null,
			);
		}
		return $out;
	}

	/**
	 * 上げたいキーワードの一覧（重要 → 目標。同じ印の中は、順位の良い順 → 圏外）。
	 *
	 * @param int $limit 件数
	 */
	public static function all( $limit = 100 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, search_term, kind, priority, tracked, status, target_post_id FROM %i WHERE status = 'active' AND tracked = 1 ORDER BY id ASC LIMIT %d", Db::t( 'keywords' ), 500 ) ); // phpcs:ignore
		if ( ! $rows ) {
			return array();
		}
		$s7   = self::stats( 7 );
		$s28  = self::stats( 28 );
		$top  = self::top_pages( 28 );
		$open = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT payload, status FROM %i WHERE status IN ('proposed','fix_requested','applied') ORDER BY id DESC LIMIT 500", Improve::table() ) ) as $p ) { // phpcs:ignore
			$pl = json_decode( (string) $p->payload, true );
			$k  = (int) ( $pl['target']['keyword_id'] ?? 0 );
			if ( $k ) {
				$open[ $k ][ $p->status ] = ( $open[ $k ][ $p->status ] ?? 0 ) + 1;
			}
		}
		$out = array();
		foreach ( $rows as $r ) {
			$h     = self::hash( $r->search_term );
			$p7    = isset( $s7[ $h ] ) && null !== $s7[ $h ]->p ? round( (float) $s7[ $h ]->p, 1 ) : null;
			$p28   = isset( $s28[ $h ] ) && null !== $s28[ $h ]->p ? round( (float) $s28[ $h ]->p, 1 ) : null;
			$base  = null !== $p7 ? $p7 : $p28;
			$g     = self::goal( $base );
			$sg    = self::stage( $base );
			$tp    = $top[ $h ] ?? null;
			$pid   = $r->target_post_id ? (int) $r->target_post_id : ( $tp ? (int) $tp->post_id : 0 );
			$age   = $pid ? Improve::age_days( $pid ) : null;
			$out[] = array(
				'keyword_id'   => (int) $r->id,
				'term'         => (string) $r->search_term,
				'mark'         => self::mark_of( $r ),
				'position_7d'  => $p7,
				'position_28d' => $p28,
				'impr_28d'     => isset( $s28[ $h ] ) ? (int) $s28[ $h ]->i : 0,
				'clicks_28d'   => isset( $s28[ $h ] ) ? (int) $s28[ $h ]->c : 0,
				'in_results'   => null !== $base,
				'goal'         => $g[0],
				'goal_label'   => $g[1],
				'page_post_id' => $pid,
				'page_url'     => $pid ? (string) get_permalink( $pid ) : ( $tp ? (string) $tp->page : '' ),
				'page_title'   => $pid ? html_entity_decode( (string) get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ) : '',
				'page_fixed'   => (bool) $r->target_post_id,
				'page_age_days' => $age,
				'page_ready'   => null !== $age && $age >= Improve::min_age_days(),
				'stage'        => $sg[1],
				'stage_label'  => $sg[2],
				'stage_order'  => $sg[0],
				'proposals'    => $open[ (int) $r->id ] ?? array(),
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$ma = 'important' === $a['mark'] ? 0 : 1;
				$mb = 'important' === $b['mark'] ? 0 : 1;
				if ( $ma !== $mb ) {
					return $ma - $mb;
				}
				if ( $a['stage_order'] !== $b['stage_order'] ) {
					return $a['stage_order'] - $b['stage_order']; // 0.9.30：圏外 → 51位以下 → 21〜50位 → 11〜20位 → 4〜10位 → 3位以内
				}
				$pa = null === $a['position_7d'] ? ( null === $a['position_28d'] ? 999 : $a['position_28d'] ) : $a['position_7d'];
				$pb = null === $b['position_7d'] ? ( null === $b['position_28d'] ? 999 : $b['position_28d'] ) : $b['position_7d'];
				return $pa <=> $pb;
			}
		);
		$out = array_slice( $out, 0, $limit );
		foreach ( $out as $i => $t ) {
			$out[ $i ]['order'] = $i + 1;
		}
		return $out;
	}

	/** 1つのキーワードの今の様子（改善案に残す）。上げたいキーワードでなければ null。 */
	public static function snapshot( $keyword_id ) {
		foreach ( self::all( 500 ) as $t ) {
			if ( (int) $t['keyword_id'] === (int) $keyword_id ) {
				return array(
					'keyword_id'   => $t['keyword_id'],
					'term'         => $t['term'],
					'mark'         => $t['mark'],
					'position_7d'  => $t['position_7d'],
					'position_28d' => $t['position_28d'],
					'goal'         => $t['goal'],
					'goal_label'   => $t['goal_label'],
					'page_post_id' => $t['page_post_id'],
					'page_title'   => $t['page_title'],
					'at'           => Gsc::last_day(),
				);
			}
		}
		return null;
	}

	/** AIへの説明。 */
	public static function hint( $count ) {
		if ( ! $count ) {
			return '管理者がまだ「上げたいキーワード」を選んでいません。改善案を出す前に、管理者に「MISAGO SEO」→「調べる・なおす」→「検索順位」の表で、上げたいキーワードの［目標］（いちばん上げたいものは［重要］、要らないものは［不要］）を押してもらってください。';
		}
		return '改善は、管理者が選んだ「上げたいキーワード」（GET /improve/targets）を上から順に進める（並びは［重要］が先。その中は 圏外 → 51位以下 → 21〜50位 → 11〜20位 → 4〜10位 の順）。直せるのは公開から' . Improve::min_age_days() . '日たったページだけ（page_ready が true）。page_ready が false か page_post_id が 0 のときは、合う古いページを探すか、新しい記事のテーマに回す。1回の案は1つのキーワードに絞り、POST /improve に keyword_id を必ず付ける。起点は position_7d（なければ position_28d）、目指すのは goal（圏外→50位以内→20位以内→10位以内→3位以内）。直すページは、そのキーワードで今出ているページ（page_post_id）が基本。そのページがキーワードに合わないときは、合うページを選び、reason に理由を書く。reason には「キーワード・今の順位・目標・なぜこの直しで上がるか」を書く。';
	}
}
