<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 0.9.32：「守る」ページ（検索の1ページ目＝1〜9位に出ているページ）。
 *
 * - 守るかどうかは、ページごとの設定（管理者が決める）。順位で自動に切り替えない。
 * - 守るページは、見出し・本文・タイトルを変えない。外から（ほかの記事・トップ・固定ページから）リンクで支える。
 * - 10位以下に下がったら「検討」：理由の見立てと小さな直しを1つだけ出せる。管理者が［反映する］を押したものだけ反映する。
 * - 守るかどうかは、改善案を出すときと、書き込む直前の両方で確かめる。
 */
final class Protect {

	const META = '_aiag_protect';
	/** この順位より上（数字が小さい）は「1ページ目」。これより下がったら「検討」。 */
	const REVIEW_FROM = 10;

	/**
	 * AI のアプリの中のブラウザ（Claude・Codex のアプリ）で開いているか（画面の案内に使う）。
	 * 0.9.36（森さん）：ここで保存を断ることはやめた。保存・公開・反映は管理者が押し、AI は押さない（AI への指示で伝える）。
	 */
	public static function from_ai_browser() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return (bool) apply_filters( 'aiag_from_ai_browser', (bool) preg_match( '#\b(Claude|Codex|ChatGPT)/#', $ua ), $ua );
	}

	/** @return array|null {by, at} */
	public static function get( $post_id ) {
		wp_cache_delete( (int) $post_id, 'post_meta' ); // 同じリクエストの古いキャッシュではなく、今の値で決める
		$v = get_post_meta( (int) $post_id, self::META, true );
		return is_array( $v ) && ! empty( $v['on'] ) ? $v : null;
	}

	public static function is_on( $post_id ) {
		return null !== self::get( $post_id );
	}

	/** 管理者が守る／守らないを決める。 */
	public static function set( $post_id, $on, $by ) {
		$post_id = (int) $post_id;
		if ( ! Improve::target_ok( $post_id ) ) {
			return Errors::make( 'aiag_invalid', '公開中の投稿・固定ページを指定してください。', 422 );
		}
		// 反映と同じロックの中で変える（確かめてから書くまでの間に、守るかどうかが変わらないように）
		$done = Lock::with(
			array( array( 'gate', null ), array( 'post', $post_id ) ),
			static function () use ( $post_id, $on, $by ) {
				if ( $on ) {
					update_post_meta( $post_id, self::META, array( 'on' => 1, 'by' => (int) $by, 'at' => Db::now() ) );
				} else {
					delete_post_meta( $post_id, self::META );
				}
				// 同じロックの中で読み直して確かめる（この操作の結果として）
				if ( self::is_on( $post_id ) !== (bool) $on ) {
					return Errors::make( 'aiag_db', '守るページの設定を保存できませんでした。', 500, 'もう一度押してください。' );
				}
				return true;
			}
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		Logger::log( 'info', 'admin', $on ? 'protect_on' : 'protect_off', 'post', $post_id, $on ? '守るページにしました' : '守るページから外しました' );
		return array( 'post_id' => $post_id, 'protected' => (bool) $on );
	}

	/** 直近28日のページの平均順位（数字が無ければ null）。 */
	public static function position( $post_id ) {
		$to = Improve::latest_day();
		if ( '' === $to ) {
			return null;
		}
		$from = gmdate( 'Y-m-d', strtotime( $to . ' -27 days' ) );
		$st   = Improve::stats( (int) $post_id, $from, $to );
		return ( $st['impr'] ?? 0 ) ? $st['position'] : null;
	}

	/** 守るページが、10位以下に下がって「検討」になっているか。 */
	public static function in_review( $post_id ) {
		if ( ! self::is_on( $post_id ) ) {
			return false;
		}
		$pos = self::position( $post_id );
		return null !== $pos && $pos >= self::REVIEW_FROM;
	}

	/** 守るページの候補（1〜9位に出ていて、まだ守るにしていないページ）。 */
	public static function candidates( $limit = 20 ) {
		global $wpdb;
		$to = Improve::latest_day();
		if ( '' === $to ) {
			return array();
		}
		$from = gmdate( 'Y-m-d', strtotime( $to . ' -27 days' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, SUM(impressions) i, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM %i WHERE post_id > 0 AND d BETWEEN %s AND %s GROUP BY post_id HAVING i > 0 AND p < %d ORDER BY p ASC LIMIT %d', Db::t( 'gsc_pages' ), $from, $to, self::REVIEW_FROM, (int) $limit * 2 ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$pid = (int) $r->post_id;
			if ( self::is_on( $pid ) || ! Improve::target_ok( $pid ) ) {
				continue;
			}
			$out[] = array( 'post_id' => $pid, 'title' => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ), 'url' => get_permalink( $pid ), 'position' => round( (float) $r->p, 1 ), 'impressions' => (int) $r->i );
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/** 1つの案に入っている直しの数（H2・置き換え・説明文など）。 */
	public static function change_count( array $p ) {
		$n  = count( (array) ( $p['sections'] ?? array() ) );
		$n += count( (array) ( $p['replacements'] ?? array() ) );
		$n += count( (array) ( $p['meta'] ?? array() ) );
		$n += ( '' !== (string) ( $p['find'] ?? '' ) && ! in_array( (string) $p['find'], array_column( (array) ( $p['replacements'] ?? array() ), 'find' ), true ) ) ? 1 : 0;
		return $n;
	}

	/** 改善案を出すときの確かめ（AIへ返す）。守るページで「検討」でなければ断る。 */
	public static function check_proposal( $post_id, $has_sections ) {
		if ( ! self::is_on( $post_id ) ) {
			return null;
		}
		if ( ! self::in_review( $post_id ) ) {
			return Errors::make( 'aiag_protected', 'このページは「守る」ページ（検索の1ページ目に出ているページ）なので、中身（見出し・本文・タイトル）は変えません。', 409, 'このページは、外から支えます：関係のある新しい記事を書いて、その中からこのページへ、キーワードを入れたリンクの文で案内してください（トップや固定ページ、検索に出ている別の記事からのリンクも）。' );
		}
		return null; // 検討：小さな直しを1つだけ（validate で数を確かめる）
	}

	/**
	 * 書き込む直前の確かめ（ImproveWriter から呼ぶ）。
	 * 守るページは、「検討」のときに出た案を、人が［反映する］を押したときだけ書ける。
	 */
	public static function check_write( $row, $by, $p = null, $admin = false ) {
		$post_id = (int) $row->post_id;
		if ( ! self::is_on( $post_id ) ) {
			return null;
		}
		$p = is_array( $p ) ? $p : ( json_decode( (string) $row->payload, true ) ?: array() );
		// 「検討」で出た案を、人が押したときだけ。今も10位以下（検討）で、直しは1つだけ
		// $admin：管理者が、画面でこの版の案を見て［反映する］を押した操作の中（AI の直しや自動反映ではない）
		// 0.9.36（森さん）：内蔵ブラウザでも、管理者が［反映する］を押せば反映する（AI には押さないよう指示で伝える）
		if ( $admin && (int) $by > 0 && ! empty( $p['protect_review'] ) && self::in_review( $post_id ) && self::change_count( $p ) <= 1 ) {
			return null;
		}
		if ( ! empty( $p['protect_review'] ) && ! self::in_review( $post_id ) ) {
			return Errors::make( 'aiag_protected', 'このページは、順位が1ページ目（1〜9位）に戻ったので、この直しは反映しません。', 409, '［見送る］を押してください。守るページは、外からリンクで支えます。' );
		}
		if ( ! empty( $p['protect_review'] ) && self::change_count( $p ) > 1 ) {
			return Errors::make( 'aiag_protected', '守るページの「検討」の直しは1つだけです。この案には ' . self::change_count( $p ) . 'つの直しが入っています。', 409, '［見送る］を押して、AIに1つだけの案を出してもらってください。' );
		}
		return Errors::make( 'aiag_protected', 'このページは「守る」ページなので、書き換えを止めました。', 409, '守るページを直すには、10位以下に下がって「検討」になってから出た案を、管理者が［反映する］で決めてください。' );
	}
}
