<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * タイトル案と記事の設計表（無料版。0.9.6 で直販版から移した）。
 * 「何を書くか」を考えるのは無料版。AIが案を出し、管理者が選び、AIが選ばれた案に設計表（読む人・答え・H2ごとの疑問と言葉）を付ける。
 * 無料版だけなら、管理者は設計表を見て自分で書き、できた記事と結びつける（used）。
 * 直販版があれば、AIが選ばれた案と設計表から下書きを作る（writing → used）。
 *
 * 状態：proposed（案）→ selected（選ばれた）→ writing（作成中。used_key の要求が使っている）→ used（記事になった）
 *       proposed → rejected（見送り）。作成が失敗したら writing → selected に戻す。
 */
final class Proposals {

	const KINDS = array(
		'attract' => '集客',
		'problem' => '悩み解決',
		'compare' => '比較',
		'price'   => '料金',
		'local'   => '地域',
		'convert' => '成約',
	);

	const MAX_PER_REQUEST = 20;
	const MAX_SELECTED    = 15;

	private static function t() {
		return Db::t( 'proposals' );
	}

	/**
	 * 案を検証する（保存はしない）。
	 *
	 * @return array|\WP_Error 正規化した案の配列
	 */
	public static function validate( $items ) {
		if ( ! is_array( $items ) || ! $items ) {
			return Errors::make( 'aiag_invalid', 'titles に1件以上の案を入れてください。', 422 );
		}
		if ( count( $items ) > self::MAX_PER_REQUEST ) {
			return Errors::make( 'aiag_invalid', '1回に出せる案は' . self::MAX_PER_REQUEST . '件までです。', 422 );
		}
		$out = array();
		foreach ( $items as $i => $it ) {
			$title = trim( wp_strip_all_tags( (string) ( is_array( $it ) ? ( $it['title'] ?? '' ) : $it ) ) );
			if ( '' === $title || mb_strlen( $title ) > 200 ) {
				return Errors::make( 'aiag_invalid', ( $i + 1 ) . '件目のタイトルは1〜200文字にしてください。', 422 );
			}
			$kws = array();
			foreach ( (array) ( $it['keywords'] ?? array() ) as $k ) {
				$k = mb_substr( trim( wp_strip_all_tags( (string) $k ) ), 0, 100 );
				if ( '' !== $k ) {
					$kws[] = $k;
				}
			}
			// 0.9.9：1つ目のキーワード（main_kw になる言葉）は、タイトルに入れる（語の順は問わない）
			if ( $kws && null !== ( $me = Keywords::main_error( $kws[0] ) ) ) { // 0.9.13：メインキーワードは1つだけ
				return Errors::make( 'aiag_invalid', 'keywords の1つ目：' . $me, 422 );
			}
			if ( $kws && ! Text::kw_in_title( $title, $kws[0] ) ) {
				return Errors::make( 'aiag_invalid', ( $i + 1 ) . '件目：1つ目のキーワード「' . $kws[0] . '」がタイトルに入っていません。', 422, 'keywords の1つ目はタイトルのメインキーワード（キーワード表の言葉1件）です。タイトルにその言葉を入れるか、タイトルに入っている言葉を1つ目にしてください。SEO プラグインのフォーカスキーワードには、この1件だけが入ります。' );
			}
			$kind   = (string) ( $it['kind'] ?? 'attract' );
			$design = null;
			if ( is_array( $it ) && ! empty( $it['design'] ) ) {
				$design = self::clean_design( $it['design'] );
				if ( is_wp_error( $design ) ) {
					return Errors::make( 'aiag_invalid', ( $i + 1 ) . '件目：' . $design->get_error_message(), 422 );
				}
			}
			$out[] = array(
				'title'    => $title,
				'keywords' => array_slice( $kws, 0, 5 ),
				'kind'     => isset( self::KINDS[ $kind ] ) ? $kind : 'attract',
				'note'     => mb_substr( sanitize_textarea_field( (string) ( $it['note'] ?? '' ) ), 0, 500 ),
				'design'   => $design,
			);
		}
		return $out;
	}

	/**
	 * 案を保存する（エージェント用。simple_write のトランザクションの中で呼ぶ）。
	 * 既存記事と似すぎる案と、まだ使っていない案と同じタイトルは保存しない。
	 */
	public static function save( array $items, $request_key, $actor_id ) {
		global $wpdb;
		$saved   = array();
		$skipped = array();
		$open    = $wpdb->get_col( $wpdb->prepare( "SELECT title FROM %i WHERE status IN ('proposed','selected','writing')", self::t() ) );
		$seen    = array_map( array( Normalizer::class, 'norm' ), (array) $open );
		foreach ( $items as $it ) {
			$norm = Normalizer::norm( $it['title'] );
			if ( in_array( $norm, $seen, true ) ) {
				$skipped[] = array( 'title' => $it['title'], 'reason' => 'same_as_open_proposal' );
				continue;
			}
			$check = Similarity::check_title( $it['title'] );
			if ( 'reject' === $check['decision'] ) {
				$skipped[] = array( 'title' => $it['title'], 'reason' => 'too_similar_to_existing_post', 'matches' => $check['matches'] );
				continue;
			}
			$now = Db::now();
			Db::check(
				$wpdb->insert(
					self::t(),
					array(
						'request_key' => $request_key,
						'title'       => $it['title'],
						'keywords'    => wp_json_encode( $it['keywords'], JSON_UNESCAPED_UNICODE ),
						'kind'        => $it['kind'],
						'note'        => $it['note'],
						'design'      => $it['design'] ? wp_json_encode( $it['design'], JSON_UNESCAPED_UNICODE ) : null,
						'status'      => 'proposed',
						'actor_id'    => (int) $actor_id,
						'created_at'  => $now,
						'updated_at'  => $now,
					)
				)
			);
			$seen[]  = $norm;
			$saved[] = array( 'id' => (int) $wpdb->insert_id, 'title' => $it['title'], 'decision' => $check['decision'] );
		}
		return array( 'saved' => $saved, 'skipped' => $skipped );
	}

	public static function items( $status, $limit = 100 ) {
		global $wpdb;
		$st   = in_array( $status, array( 'proposed', 'selected', 'writing', 'used', 'rejected' ), true ) ? $status : 'proposed';
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, keywords, kind, note, design, status, post_id, created_at, selected_at FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d', self::t(), $st, min( 200, max( 1, (int) $limit ) ) ) );
		return array_map(
			static function ( $r ) {
				return array(
					'id'          => (int) $r->id,
					'title'       => $r->title,
					'keywords'    => json_decode( (string) $r->keywords, true ) ?: array(),
					'kind'        => $r->kind,
					'kind_label'  => self::KINDS[ $r->kind ] ?? $r->kind,
					'note'        => (string) $r->note,
					'design'      => $r->design ? json_decode( (string) $r->design, true ) : null,
					'status'      => $r->status,
					'post_id'     => $r->post_id ? (int) $r->post_id : null,
					'created_at'  => $r->created_at,
					'selected_at' => $r->selected_at,
				);
			},
			(array) $rows
		);
	}

	public static function count( $status ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', self::t(), $status ) );
	}

	/**
	 * 管理者が選ぶ。選ばれて未作成のもの（selected・writing）と合わせて15本まで。
	 */
	public static function select( array $ids, $user_id ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return Errors::make( 'aiag_invalid', '作る記事を選んでください。', 422 );
		}
		return Lock::with(
			array( array( 'job', 'proposals' ) ),
			function () use ( $ids, $user_id, $wpdb ) {
				$waiting = self::count( 'selected' ) + self::count( 'writing' );
				if ( $waiting + count( $ids ) > self::MAX_SELECTED ) {
					return Errors::make( 'aiag_too_many', '一度に作れるのは' . self::MAX_SELECTED . '本までです（作成待ち ' . $waiting . '本）。', 422, '選ぶ数を減らすか、作成待ちの記事ができてから選んでください。' );
				}
				$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				$n  = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- replacements are passed as one array.
						"UPDATE %i SET status = 'selected', selected_by = %d, selected_at = %s, updated_at = %s WHERE status = 'proposed' AND id IN ({$in})", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is only %d placeholders, one per id.
						array_merge( array( self::t(), (int) $user_id, Db::now(), Db::now() ), $ids )
					)
				);
				Logger::log( 'info', 'admin', 'proposals_selected', 'user', $user_id, 'タイトル案を ' . (int) $n . ' 件選びました' );
				return array( 'selected' => (int) $n, 'waiting' => $waiting + (int) $n );
			}
		);
	}

	/**
	 * 0.9.33：管理者が題名を直す（まだ書いていない案だけ：proposed・selected）。
	 * メインキーワード（keywords の1つ目）は題名に残す（フォーカスキーワードと合わせるため）。
	 */
	public static function retitle( $id, $title, $user_id ) {
		global $wpdb;
		$title = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $title ) ) );
		if ( '' === $title || mb_strlen( $title ) > 200 ) {
			return Errors::make( 'aiag_invalid', '題名は1〜200文字にしてください。', 422 );
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, title, keywords, status FROM %i WHERE id = %d', self::t(), (int) $id ) ); // phpcs:ignore
		if ( ! $row || ! in_array( $row->status, array( 'proposed', 'selected' ), true ) ) {
			return Errors::make( 'aiag_invalid_state', 'まだ書いていない案だけ、題名を直せます。', 409 );
		}
		$kws = json_decode( (string) $row->keywords, true ) ?: array();
		if ( ! empty( $kws[0] ) && ! Text::kw_in_title( $title, (string) $kws[0] ) ) {
			return Errors::make( 'aiag_invalid', '題名に、メインのキーワード「' . $kws[0] . '」を残してください。', 422, '検索で見つけてもらう言葉なので、題名から外せません。' );
		}
		$wpdb->update( self::t(), array( 'title' => $title, 'updated_at' => Db::now() ), array( 'id' => (int) $id ) ); // phpcs:ignore
		Logger::log( 'info', 'admin', 'proposal_retitled', 'user', (int) $user_id, '題名を直しました：' . $row->title . ' → ' . $title );
		return array( 'id' => (int) $id, 'title' => $title );
	}

	/** 見送り（proposed）／選び直し（selected を proposed に戻す）。 */
	public static function set_status( array $ids, $to ) {
		global $wpdb;
		$ids  = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$from = 'rejected' === $to ? array( 'proposed', 'selected' ) : array( 'selected', 'rejected' );
		if ( ! $ids || ! in_array( $to, array( 'rejected', 'proposed' ), true ) ) {
			return Errors::make( 'aiag_invalid', '対象を選んでください。', 422 );
		}
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_at = %s WHERE status IN (%s, %s) AND id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::t(), $to, Db::now() ), $from, $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %d placeholders are added.
		return array( 'changed' => (int) $n );
	}

	/**
	 * 記事の設計表をそろえる：読む人（reader）・中心の答え（answer）・H2ごとの設計（sections：h2・question・kws）。
	 *
	 * @return array|\WP_Error
	 */
	public static function clean_design( $in ) {
		$err = static function ( $m ) {
			return Errors::make( 'aiag_invalid', $m, 422, '項目 design を直して送り直してください。' );
		};
		if ( ! is_array( $in ) ) {
			return $err( 'design は {"reader","answer","sections"} の形にしてください。' );
		}
		$t   = static function ( $v, $n ) {
			return mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $v ) ) ), 0, $n );
		};
		$out = array(
			'reader'   => $t( $in['reader'] ?? '', 300 ),
			'answer'   => $t( $in['answer'] ?? '', 500 ),
			'sections' => array(),
		);
		if ( mb_strlen( $out['reader'] ) < 5 ) {
			return $err( 'design.reader に、誰の・どんな場面の記事かを書いてください（例：○○市で、食事のあとに一人で入れるバーを探す人）。' );
		}
		if ( mb_strlen( $out['answer'] ) < 5 ) {
			return $err( 'design.answer に、記事で伝える中心の答えを書いてください。' );
		}
		if ( empty( $in['sections'] ) || ! is_array( $in['sections'] ) || count( $in['sections'] ) > 20 ) {
			return $err( 'design.sections に、H2ごとの設計（h2・question・kws）を入れてください（20件まで）。' );
		}
		foreach ( array_values( $in['sections'] ) as $i => $sec ) {
			$h2 = $t( $sec['h2'] ?? '', 200 );
			$q  = $t( $sec['question'] ?? '', 300 );
			if ( '' === $h2 || '' === $q ) {
				return $err( 'design.sections[' . $i . '] に h2（見出しの文）と question（その見出しで答える読者の質問）を入れてください。' );
			}
			$kws               = array_values(
				array_filter(
					array_map(
						static function ( $k ) use ( $t ) {
							return $t( $k, 100 );
						},
						(array) ( $sec['kws'] ?? array() )
					)
				)
			);
			$out['sections'][] = array( 'h2' => $h2, 'question' => $q, 'kws' => array_slice( $kws, 0, 10 ) );
		}
		return $out;
	}

	/** 1件の案（なければ null）。 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::t(), $id ) );
		if ( ! $row ) {
			return null;
		}
		return array(
			'id'       => (int) $row->id,
			'title'    => $row->title,
			'keywords' => json_decode( (string) $row->keywords, true ) ?: array(),
			'kind'     => $row->kind,
			'design'   => $row->design ? json_decode( (string) $row->design, true ) : null,
			'status'   => $row->status,
			'post_id'  => $row->post_id ? (int) $row->post_id : null,
		);
	}

	/** 設計表を付ける（作り直し）。記事になった案・作成中の案は変えない。 */
	public static function set_design( $id, $design ) {
		global $wpdb;
		$d = self::clean_design( $design );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$row = self::get( $id );
		if ( ! $row ) {
			return Errors::make( 'aiag_not_found', 'タイトル案が見つかりません。', 404 );
		}
		if ( in_array( $row['status'], array( 'writing', 'used' ), true ) ) {
			return Errors::make( 'aiag_conflict', 'この案は作成中か、すでに記事になっているので、設計表は変えられません。', 409 );
		}
		Db::check( $wpdb->update( self::t(), array( 'design' => wp_json_encode( $d, JSON_UNESCAPED_UNICODE ), 'updated_at' => Db::now() ), array( 'id' => (int) $id ) ) );
		return array( 'id' => (int) $id, 'design' => $d );
	}

	/** 無料版：管理者が自分で書いた記事と結びつける（selected → used）。 */
	public static function link( $id, $post_id ) {
		global $wpdb;
		$post = get_post( (int) $post_id );
		if ( ! $post || 'post' !== $post->post_type ) {
			return Errors::make( 'aiag_invalid', '結びつける記事を選んでください。', 422 );
		}
		$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'used', post_id = %d, updated_at = %s WHERE id = %d AND status IN ('proposed','selected')", self::t(), (int) $post_id, Db::now(), (int) $id ) );
		if ( ! $n ) {
			return Errors::make( 'aiag_conflict', 'この案は、作成中か、すでに記事になっています。', 409 );
		}
		return array( 'id' => (int) $id, 'post_id' => (int) $post_id );
	}

	/**
	 * 使えるか（読むだけ。押さえるのは Drafts::process の中）。同じキーの再送は通す。
	 *
	 * @return true|\WP_Error
	 */
	public static function available( $id, $key ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT status, used_key FROM %i WHERE id = %d', self::t(), $id ) );
		if ( ! $row ) {
			return Errors::make( 'aiag_invalid', 'proposal_id のタイトル案が見つかりません。', 422 );
		}
		if ( 'selected' === $row->status || ( in_array( $row->status, array( 'writing', 'used' ), true ) && $row->used_key === $key ) ) {
			return true;
		}
		return self::unavailable();
	}

	private static function unavailable() {
		return Errors::make( 'aiag_proposal_unavailable', 'このタイトル案は、管理者に選ばれていないか、すでに使われています。', 409, 'GET /proposals?status=selected で、選ばれた案を確かめてください。' );
	}

	/**
	 * 記事の作成に使う（要求ロックの中、要求の行がある状態で呼ぶ）。作成の要求キーで押さえる。同じキーは通す。
	 *
	 * @return true|\WP_Error
	 */
	public static function claim( $id, $key ) {
		global $wpdb;
		$n = Db::check( $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'writing', used_key = %s, updated_at = %s WHERE id = %d AND status = 'selected'", self::t(), $key, Db::now(), $id ) ) );
		if ( 1 === (int) $n ) {
			return true;
		}
		return self::available( $id, $key );
	}

	/** 作成の確定と同じトランザクションで呼ぶ：記事になった。 */
	public static function mark_used( $id, $key, $post_id ) {
		global $wpdb;
		Db::check( $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'used', post_id = %d, updated_at = %s WHERE id = %d AND used_key = %s", self::t(), $post_id, Db::now(), $id, $key ) ) );
	}

	/**
	 * 要求の結果に合わせて、その要求が押さえた案の状態をそろえる。何度呼んでも同じ結果。
	 * 完了（201・記事あり）＝used、完了（記事が削除された等）＝proposed、失敗＝selected、処理中・要確認＝writing のまま。
	 */
	public static function sync( $key ) {
		global $wpdb;
		$t   = self::t();
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE used_key = %s AND status IN ('writing','used')", $t, $key ) );
		if ( ! $ids ) {
			return;
		}
		$req = Requests::by_key( $key );
		$now = Db::now();
		foreach ( $ids as $id ) {
			if ( ! $req ) {
				continue; // 要求が見つからない（保存期間切れ等）：repair で扱う
			}
			if ( 'done' === $req->status && 201 === (int) $req->http_status && $req->post_id ) {
				Db::check( $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'used', post_id = %d, updated_at = %s WHERE id = %d AND used_key = %s", $t, $req->post_id, $now, $id, $key ) ) );
			} elseif ( 'done' === $req->status ) {
				Db::check( $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'proposed', used_key = NULL, post_id = NULL, selected_at = NULL, updated_at = %s WHERE id = %d AND used_key = %s", $t, $now, $id, $key ) ) );
			} elseif ( 'failed' === $req->status ) {
				Db::check( $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'selected', used_key = NULL, updated_at = %s WHERE id = %d AND used_key = %s AND status = 'writing'", $t, $now, $id, $key ) ) );
			}
		}
	}

	/**
	 * 定期処理：作成中のまま残った案を、要求の結果に合わせて直す。
	 * 要求が見つからず10分たったものは、選ばれた状態に戻す。
	 */
	public static function repair() {
		global $wpdb;
		$t    = self::t();
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT used_key FROM %i WHERE status = 'writing' AND used_key IS NOT NULL LIMIT 50", $t ) );
		foreach ( (array) $keys as $key ) {
			self::sync( $key );
			if ( ! Requests::by_key( $key ) ) {
				Db::check( $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'selected', used_key = NULL, updated_at = %s WHERE used_key = %s AND status = 'writing' AND updated_at < %s", $t, Db::now(), $key, gmdate( 'Y-m-d H:i:s', time() - 600 ) ) ) );
			}
		}
		return count( (array) $keys );
	}
}
