<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * キーワード表・調査結果・順位・内部リンク候補・ネタ帳。
 */
final class Keywords {

	/** キーワードの種類（メイン・関連・地域・サービス・悩み・料金・比較・初心者・指名・その他）。 */
	const KINDS = array( 'big', 'sub', 'local', 'service', 'problem', 'price', 'compare', 'beginner', 'brand', 'other' );

	const KIND_LABELS = array(
		'big'      => 'メイン',
		'sub'      => '関連',
		'local'    => '地域',
		'service'  => 'サービス',
		'problem'  => '悩み',
		'price'    => '料金',
		'compare'  => '比較',
		'beginner' => '初心者向け',
		'brand'    => '会社名・商品名',
		'other'    => 'その他',
	);

	const LEVEL_LABELS = array( 1 => 'メイン', 2 => 'サブ', 3 => 'サブサブ' );

	public static function hash( $norm ) {
		return hash( 'sha256', $norm );
	}

	/**
	 * キーワードを追加する（同じ検索語・地域・端末はまとめる）。
	 *
	 * @return int|\WP_Error キーワードID
	 */
	public static function add( $term, $kind = 'other', $priority = null, $location = '', $device = 'all', $source = 'admin', $parent_id = 0, $mode = 'auto' ) {
		global $wpdb;
		$parent_id = (int) $parent_id;
		$level     = 1;
		$parent    = null;
		if ( $parent_id ) {
			$parent = $wpdb->get_row( $wpdb->prepare( "SELECT id, level, search_term FROM %i WHERE id = %d AND status = 'active'", Db::t( 'keywords' ), $parent_id ) );
			if ( ! $parent ) {
				return Errors::make( 'aiag_invalid', '親のキーワードが見つかりません。', 422 );
			}
			if ( (int) $parent->level >= 3 ) {
				return Errors::make( 'aiag_invalid', 'キーワードは3段（メイン・サブ・サブサブ）までです。', 422 );
			}
			$level = (int) $parent->level + 1;
		}
		$term = trim( (string) preg_replace( '/[\s　]+/u', ' ', wp_strip_all_tags( (string) $term ) ) );
		/*
		 * 0.9.34：下の段には、上の段の言葉を書かない（メイン「リフォーム」→ サブ「費用」→ サブサブ「相場」）。
		 * 検索する言葉は、上からつないだ「リフォーム 費用 相場」。表には、つないだ言葉（search_term）を入れておく（順位・Search Console の照らし合わせに使う）。
		 * $mode：word＝短い言葉だけ（上の段の言葉が入っていたら断る。管理者・AI の登録）／full＝つないだ言葉そのもの（検索された言葉から入れるとき）／auto＝どちらか見分ける（CSV など前からの形）。
		 */
		if ( $parent && '' !== $term && 'full' !== $mode ) {
			$pterm    = (string) $parent->search_term;
			$rest     = self::word_of( $term, $pterm, true );  // 「リフォーム 費用」→「費用」（空白で区切られているときだけ）
			$compound = self::word_of( $term, $pterm ) !== $term; // 「相続税」のように、上の段の言葉で始まる1つの言葉
			$hit      = $rest === $term && ! $compound ? self::ancestor_hit( $term, $parent_id ) : '';
			if ( 'word' === $mode && ( $rest !== $term || '' !== $hit ) ) {
				$fix = $rest !== $term ? $rest : self::strip_word( $term, $hit );
				return Errors::make( 'aiag_kw_parent_word', '上の段の言葉' . ( '' !== $hit ? '「' . $hit . '」' : '' ) . 'は書かないでください。' . ( '' !== $fix ? '「' . $fix . '」だけにしてください（検索する言葉は、上からつないだ「' . $pterm . ' ' . $fix . '」になります）。' : '' ), 422, '下の段には、上の段に無い言葉だけを書きます。' );
			}
			if ( $rest === $term && ! $compound && '' === $hit ) {
				$term = $pterm . ' ' . $term; // 短い言葉 → 上からつないだ言葉
			}
			// それ以外（「相続税」・前からの形の「リフォーム 費用」）は、その言葉のまま検索する言葉にする
		}
		$norm = Normalizer::norm( $term );
		if ( '' === $norm || mb_strlen( $term ) > 191 ) {
			return Errors::make( 'aiag_invalid', 'キーワードは1〜191文字にしてください。', 422 );
		}
		$kind     = in_array( $kind, self::KINDS, true ) ? $kind : 'other';
		$location = mb_substr( trim( (string) $location ), 0, 64 );
		$device   = in_array( $device, array( 'all', 'desktop', 'mobile' ), true ) ? $device : 'all';
		$t        = Db::t( 'keywords' );
		$h        = self::hash( $norm );
		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT id, term_norm, status FROM %i WHERE term_hash = %s AND location = %s AND device = %s", $t, $h, $location, $device ) );
		if ( $row ) {
			if ( $row->term_norm !== $norm ) {
				return Errors::make( 'aiag_hash_collision', 'キーワードの照合で衝突が起きました。', 409 ); // 勝手に統合しない
			}
			if ( 'ignored' === $row->status && 'admin' !== $source ) {
				// 0.9.34：管理者が「不要」にした言葉は、管理者のほかは戻せない
				return Errors::make( 'aiag_invalid', '管理者が「不要」にした言葉なので、入れませんでした。', 422 );
			}
			if ( 'active' !== $row->status ) {
				// 外したキーワードをもう一度登録したとき：使う状態に戻し、今回の種類・親・段を入れ直す（順位の記録は残る）
				$wpdb->update(
					$t,
					array(
						'status'     => 'active',
						'kind'       => $kind,
						'parent_id'  => $parent_id ? $parent_id : null,
						'level'      => $level,
						'updated_at' => Db::now(),
					),
					array( 'id' => (int) $row->id )
				);
			}
			return (int) $row->id;
		}
		$now = Db::now();
		$ok  = $wpdb->insert(
			$t,
			array(
				'search_term' => $term,
				'term_norm'   => $norm,
				'term_hash'   => $h,
				'group_key'   => Normalizer::group_key( $term ),
				'location'    => $location,
				'device'      => $device,
				'priority'    => null === $priority || '' === $priority ? null : max( 1, min( 3, (int) $priority ) ),
				'kind'        => $kind,
				'parent_id'   => $parent_id ? $parent_id : null,
				'level'       => $level,
				'source'      => $source,
				'status'      => 'active',
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		if ( ! $ok ) {
			$again = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE term_hash = %s AND location = %s AND device = %s", $t, $h, $location, $device ) );
			return $again ? (int) $again : Errors::busy();
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * 0.9.10：使っているキーワードの親（メイン・サブ・サブサブ）を付け直す。下にサブがあるキーワードは、段がずれるので変えない。
	 *
	 * @return true|\WP_Error
	 */
	public static function set_parent( $id, $parent_id ) {
		global $wpdb;
		$t         = Db::t( 'keywords' );
		$id        = (int) $id;
		$parent_id = (int) $parent_id;
		$row       = $wpdb->get_row( $wpdb->prepare( "SELECT id, parent_id, level FROM %i WHERE id = %d AND status = 'active'", $t, $id ) ); // phpcs:ignore
		if ( ! $row ) {
			return Errors::make( 'aiag_invalid', 'キーワードが見つかりません。', 404 );
		}
		if ( (int) $row->parent_id === $parent_id ) {
			return true;
		}
		if ( $parent_id === $id ) {
			return Errors::make( 'aiag_invalid', '自分自身を親にはできません。', 422 );
		}
		$level = 1;
		if ( $parent_id ) {
			$parent = $wpdb->get_row( $wpdb->prepare( "SELECT id, level FROM %i WHERE id = %d AND status = 'active'", $t, $parent_id ) ); // phpcs:ignore
			if ( ! $parent ) {
				return Errors::make( 'aiag_invalid', '親のキーワードが見つかりません。', 422 );
			}
			if ( (int) $parent->level >= 3 ) {
				return Errors::make( 'aiag_invalid', 'キーワードは3段（メイン・サブ・サブサブ）までです。', 422 );
			}
			$level = (int) $parent->level + 1;
		}
		$has_child = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE parent_id = %d AND status = 'active'", $t, $id ) ); // phpcs:ignore
		if ( $has_child && $level !== (int) $row->level ) {
			return Errors::make( 'aiag_invalid', 'このキーワードの下にサブがあるので、段を変えられません。管理者が「記事の提案」→「キーワード」タブで並べ直してください。', 422 );
		}
		$wpdb->update( $t, array( 'parent_id' => $parent_id ? $parent_id : null, 'level' => $level, 'updated_at' => Db::now() ), array( 'id' => $id ) );
		return true;
	}

	/** 0.9.13：メイン（ビッグキーワード・1段目）の言葉の一覧。 */
	/**
	 * 0.9.33：もうあるキーワードを、ほかの親の下（0 ならメイン）へ移す。下のサブも一緒に段を入れ直す。
	 * 管理者が「キーワード」タブで、同じ言葉を別の段に登録し直したときに使う。
	 *
	 * @return array|\WP_Error 移す前の親の言葉（from）
	 */
	public static function move( $id, $parent_id ) {
		global $wpdb;
		$t         = Db::t( 'keywords' );
		$id        = (int) $id;
		$parent_id = (int) $parent_id;
		$row       = $wpdb->get_row( $wpdb->prepare( "SELECT id, parent_id, level FROM %i WHERE id = %d AND status = 'active'", $t, $id ) );
		if ( ! $row ) {
			return Errors::make( 'aiag_invalid', 'キーワードが見つかりません。', 422 );
		}
		// 下のキーワード（2段まで）
		$kids  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE parent_id = %d AND status = 'active'", $t, $id ) ) );
		$gkids = array();
		foreach ( $kids as $k ) {
			$gkids = array_merge( $gkids, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE parent_id = %d AND status = 'active'", $t, $k ) ) ) );
		}
		$level = 1;
		if ( $parent_id ) {
			if ( $parent_id === $id || in_array( $parent_id, $kids, true ) || in_array( $parent_id, $gkids, true ) ) {
				return Errors::make( 'aiag_invalid', '自分の下の言葉の下には移せません。', 422 );
			}
			$parent = $wpdb->get_row( $wpdb->prepare( "SELECT id, level FROM %i WHERE id = %d AND status = 'active'", $t, $parent_id ) );
			if ( ! $parent ) {
				return Errors::make( 'aiag_invalid', '親のキーワードが見つかりません。', 422 );
			}
			$level = (int) $parent->level + 1;
		}
		$depth = $gkids ? 2 : ( $kids ? 1 : 0 );
		if ( $level + $depth > 3 ) {
			return Errors::make( 'aiag_invalid', 'キーワードは3段（メイン・サブ・サブサブ）までです。下の言葉が多いので、そこへは移せません。', 422 );
		}
		$from = $row->parent_id ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT search_term FROM %i WHERE id = %d', $t, (int) $row->parent_id ) ) : '';
		$now  = Db::now();
		$wpdb->update( $t, array( 'parent_id' => $parent_id ? $parent_id : null, 'level' => $level, 'updated_at' => $now ), array( 'id' => $id ) );
		foreach ( $kids as $k ) {
			$wpdb->update( $t, array( 'level' => $level + 1, 'updated_at' => $now ), array( 'id' => $k ) );
		}
		foreach ( $gkids as $k ) {
			$wpdb->update( $t, array( 'level' => $level + 2, 'updated_at' => $now ), array( 'id' => $k ) );
		}
		return array( 'from' => $from );
	}

	/* ---------- 0.9.34：段の決め方（下の段に上の段の言葉を書かない） ---------- */

	/** 空白を取って、くらべやすくした形。 */
	public static function ns( $s ) {
		return str_replace( ' ', '', Normalizer::norm( (string) $s ) );
	}

	/**
	 * つないだ言葉から、その段の短い言葉を取り出す（「リフォーム 費用」の下の「リフォーム 費用 相場」→「相場」）。
	 * 上の段の言葉で始まっていなければ、そのまま返す。
	 *
	 * @param bool $spaced true なら、上の段の言葉のあとに空白があるときだけ（「相続税」は「相続」＋「税」とみなさない）
	 */
	public static function word_of( $term, $parent_term, $spaced = false ) {
		$term = (string) $term;
		$p    = self::ns( $parent_term );
		if ( '' === $p ) {
			return $term;
		}
		$chars = preg_split( '//u', $term, -1, PREG_SPLIT_NO_EMPTY );
		$acc   = '';
		foreach ( $chars as $i => $ch ) {
			$acc .= self::ns( $ch );
			if ( $acc === $p ) {
				$next = $chars[ $i + 1 ] ?? '';
				if ( $spaced && '' !== $next && ! preg_match( '/^[\s　]$/u', $next ) ) {
					return $term; // 言葉の続き（「相続税」）
				}
				$rest = trim( implode( '', array_slice( $chars, $i + 1 ) ) );
				return '' === $rest ? $term : $rest;
			}
			if ( 0 !== strpos( $p, $acc ) ) {
				break;
			}
		}
		return $term;
	}

	/** 上の段（親・その親）の短い言葉（上から）。 */
	public static function ancestor_words( $parent_id ) {
		global $wpdb;
		$t     = Db::t( 'keywords' );
		$chain = array();
		$id    = (int) $parent_id;
		for ( $i = 0; $i < 3 && $id; $i++ ) {
			$r = $wpdb->get_row( $wpdb->prepare( 'SELECT id, parent_id, search_term FROM %i WHERE id = %d', $t, $id ) );
			if ( ! $r ) {
				break;
			}
			array_unshift( $chain, $r );
			$id = (int) $r->parent_id;
		}
		$words = array();
		$prev  = '';
		foreach ( $chain as $r ) {
			$words[] = '' === $prev ? (string) $r->search_term : self::word_of( (string) $r->search_term, $prev );
			$prev    = (string) $r->search_term;
		}
		return $words;
	}

	/**
	 * 短い言葉の中に、上の段の言葉が入っていれば、その言葉（なければ空）。
	 * 空白で区切った語ごとに見て、上の段の言葉と同じ語・上の段の言葉で始まる語（「リフォーム相場」）を見つける。
	 * 語の途中に入っているだけ（「外壁塗装」の「塗装」）は、別の言葉とみなす。
	 */
	public static function ancestor_hit( $word, $parent_id ) {
		$tokens = array_map( array( __CLASS__, 'ns' ), preg_split( '/[\s　]+/u', (string) $word, -1, PREG_SPLIT_NO_EMPTY ) );
		foreach ( self::ancestor_words( $parent_id ) as $a ) {
			foreach ( preg_split( '/[\s　]+/u', (string) $a, -1, PREG_SPLIT_NO_EMPTY ) as $piece ) {
				$pn = self::ns( $piece );
				if ( '' === $pn || mb_strlen( $pn ) < 2 ) {
					continue;
				}
				foreach ( $tokens as $tk ) {
					if ( $tk === $pn || 0 === strpos( $tk, $pn ) ) {
						return $piece;
					}
				}
			}
		}
		return '';
	}

	/** 言葉から、上の段の言葉を抜いた形（大文字・小文字・全角半角を問わない）。 */
	public static function strip_word( $word, $hit ) {
		if ( '' === (string) $hit ) {
			return (string) $word;
		}
		$chars = preg_split( '//u', (string) $word, -1, PREG_SPLIT_NO_EMPTY );
		$h     = self::ns( $hit );
		$n     = count( $chars );
		for ( $i = 0; $i < $n; $i++ ) {
			$acc = '';
			for ( $j = $i; $j < $n; $j++ ) {
				$acc .= self::ns( $chars[ $j ] );
				if ( $acc === $h ) {
					$out = implode( '', array_slice( $chars, 0, $i ) ) . ' ' . implode( '', array_slice( $chars, $j + 1 ) );
					return trim( (string) preg_replace( '/\s+/u', ' ', $out ) );
				}
				if ( 0 !== strpos( $h, $acc ) ) {
					break;
				}
			}
		}
		return (string) $word;
	}

	/** 同じ言葉かを見るときの鍵（地域・端末ごとに分ける）。 */
	private static function dup_key( $term, $r, $nospace = false ) {
		return ( $nospace ? self::ns( $term ) : Normalizer::norm( $term ) ) . '|' . (string) $r->location . '|' . (string) $r->device;
	}

	/**
	 * キーワード表を全部確かめて、まちがっている行に印と理由と直し方を付ける（毎回同じ結果になるよう、決まりだけで見つける）。
	 * 検索された言葉そのもの（上げたいキーワード・Search Console に出ている言葉）は、言葉を変えない（印と理由だけ）。
	 *
	 * @return array id => [ {code, message, fix:{action, ...}|null, fix_label} ]
	 */
	public static function issues() {
		global $wpdb;
		$t    = Db::t( 'keywords' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, search_term, parent_id, level, location, device, status, tracked FROM %i ORDER BY id ASC LIMIT 5000', $t ) ); // phpcs:ignore
		$by   = array();
		$all  = array(); // 使っていない行も含めた、言葉 → [id, status]
		foreach ( (array) $rows as $r ) {
			$all[ self::dup_key( $r->search_term, $r ) ] = array( (int) $r->id, (string) $r->status );
			if ( 'active' === $r->status ) {
				$by[ (int) $r->id ] = $r;
			}
		}
		$kids = array();
		foreach ( $by as $id => $r ) {
			if ( $r->parent_id ) {
				$kids[ (int) $r->parent_id ] = true;
			}
		}
		// Search Console に出ている言葉（言葉を変えると、追う検索語が変わってしまう）
		$seen_q = array();
		if ( $by ) {
			$hashes = array();
			foreach ( $by as $r ) {
				$hashes[] = sha1( Normalizer::norm( $r->search_term ) );
			}
			foreach ( array_chunk( $hashes, 500 ) as $chunk ) {
				$in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT query_hash FROM %i WHERE query_hash IN ({$in})", array_merge( array( Db::t( 'gsc_daily' ) ), $chunk ) ) ) as $h ) { // phpcs:ignore
					$seen_q[ $h ] = true;
				}
			}
		}
		$real  = static function ( $r ) use ( $seen_q ) {
			return ! empty( $r->tracked ) || isset( $seen_q[ sha1( Normalizer::norm( $r->search_term ) ) ] );
		};
		$out   = array();
		$add   = static function ( $id, $code, $msg, $fix = null, $label = '' ) use ( &$out ) {
			$out[ $id ][] = array( 'code' => $code, 'message' => $msg, 'fix' => $fix, 'fix_label' => $label );
		};
		// 直し案：言葉を入れ直す（同じ言葉が、使っていない行にあれば、それをまとめる）
		$retext = static function ( $r, $want ) use ( $all, $kids ) {
			$hit = $all[ self::dup_key( $want, $r ) ] ?? null;
			if ( ! $hit || $hit[0] === (int) $r->id ) {
				return array( array( 'action' => 'retext', 'search_term' => $want ), '「' . $want . '」で追う' );
			}
			if ( empty( $kids[ (int) $r->id ] ) && ( 'active' === $hit[1] || 'ignored' === $hit[1] ) ) {
				return array( array( 'action' => 'archive' ), 'active' === $hit[1] ? '同じ言葉がもうあるので、こちらを消す' : '「' . $want . '」は「不要」にした言葉なので、こちらを消す' );
			}
			if ( 'archived' === $hit[1] ) {
				return array( array( 'action' => 'retext', 'search_term' => $want, 'merge' => $hit[0] ), '「' . $want . '」で追う（前に消した同じ言葉の記録とまとめる）' );
			}
			return array( null, '' );
		};
		// 1 上の段の言葉をくり返している・上の段とつながっていない
		foreach ( $by as $id => $r ) {
			$pid = (int) $r->parent_id;
			if ( ! $pid || ! isset( $by[ $pid ] ) ) {
				continue;
			}
			$pterm = (string) $by[ $pid ]->search_term;
			$word  = self::word_of( (string) $r->search_term, $pterm );
			$hit   = self::ancestor_hit( $word, $pid );
			$keep  = $real( $r );
			if ( '' !== $hit ) {
				$clean = self::strip_word( $word, $hit );
				if ( $keep ) {
					$add( $id, 'repeat', '⚠ 上の段の言葉「' . $hit . '」が入っています。検索された言葉（「' . $r->search_term . '」）なので、言葉はそのままにしています。要らなければ消してください。' );
					continue;
				}
				if ( '' === $clean ) {
					$add( $id, 'repeat', '⚠ 上の段の言葉「' . $hit . '」と同じ言葉です。要らなければ消してください。', empty( $kids[ $id ] ) ? array( 'action' => 'archive' ) : null, empty( $kids[ $id ] ) ? '消す' : '' );
					continue;
				}
				list( $fix, $label ) = $retext( $r, $pterm . ' ' . $clean );
				$add( $id, 'repeat', '⚠ 上の段の言葉「' . $hit . '」が入っています。「' . $hit . '」を抜いて「' . $clean . '」にしてください。', $fix, $label );
			} elseif ( $word === (string) $r->search_term ) {
				if ( $keep ) {
					$add( $id, 'unlinked', '⚠ 上の段とつながっていません。検索された言葉（「' . $r->search_term . '」）なので、言葉はそのままにしています。メインにするか、要らなければ消してください。' );
					continue;
				}
				list( $fix, $label ) = $retext( $r, $pterm . ' ' . $word );
				$add( $id, 'unlinked', '⚠ 上の段とつながっていません。今は「' . $r->search_term . '」だけで順位を追っています。上からつないだ「' . $pterm . ' ' . $word . '」にしますか。', $fix, $label );
			}
		}
		// 2 空白だけ違う同じ言葉（同じ地域・端末で、あとから入れた方に印）
		$first = array();
		foreach ( $by as $id => $r ) {
			$k = self::dup_key( $r->search_term, $r, true );
			if ( isset( $first[ $k ] ) ) {
				$f  = $by[ $first[ $k ] ];
				$ok = empty( $kids[ $id ] ) && empty( $r->tracked );
				$add( $id, 'space', '⚠ 「' . $f->search_term . '」と同じ言葉です（空白だけ違います）。どちらか1つにしてください。', $ok ? array( 'action' => 'archive' ) : null, $ok ? 'こちらを消す（「' . $f->search_term . '」を残す）' : '' );
			} else {
				$first[ $k ] = $id;
			}
		}
		// 3 メインにしては長い言葉
		$mains = array_filter(
			$by,
			static function ( $r ) {
				return 1 === (int) $r->level;
			}
		);
		foreach ( $mains as $id => $r ) {
			$best = 0;
			$len  = 0;
			foreach ( $mains as $mid => $m ) {
				$mn = self::ns( $m->search_term );
				if ( $mid !== $id && '' !== $mn && self::word_of( (string) $r->search_term, (string) $m->search_term ) !== (string) $r->search_term && mb_strlen( $mn ) > $len ) {
					$best = $mid;
					$len  = mb_strlen( $mn );
				}
			}
			if ( $best ) {
				$w = self::word_of( (string) $r->search_term, (string) $by[ $best ]->search_term );
				$add( $id, 'long_main', '⚠ メインにしては長い言葉です。「' . $by[ $best ]->search_term . '」の下に「' . $w . '」として入れてください。', array( 'action' => 'move', 'parent_id' => $best ), '「' . $by[ $best ]->search_term . '」の下へ移す（検索する言葉は「' . $r->search_term . '」のまま）' );
			} elseif ( substr_count( Normalizer::norm( $r->search_term ), ' ' ) >= 2 ) { // 3語以上（2語の「AI ブログ」などは、メインのこともあるので印を付けない）
				$add( $id, 'long_main', '⚠ メインにしては長い言葉です。どこかのメインの下に入れるか、要らなければ消してください（どこに入れるかは AI に相談できます）。' );
			}
		}
		return $out;
	}

	/**
	 * まちがっている行を、直し案のとおりに直す（管理者が選んだ行だけ）。直し案は、押したときに確かめ直してから使う。
	 *
	 * @param int[] $ids
	 * @return array{fixed:int,skipped:array}
	 */
	public static function fix( array $ids ) {
		$fixed   = 0;
		$skipped = array();
		$iss     = self::issues(); // 1回だけ確かめる（直すたびに表全体を確かめ直すと、行が多いサイトで時間がかかる）
		foreach ( array_values( array_unique( array_map( 'intval', $ids ) ) ) as $id ) {
			$one = null;
			foreach ( $iss[ $id ] ?? array() as $x ) {
				if ( $x['fix'] ) {
					$one = $x['fix'];
					break;
				}
			}
			if ( ! $one ) {
				$skipped[] = $id;
				continue;
			}
			$r = true;
			if ( 'archive' === $one['action'] ) {
				self::archive( $id );
			} elseif ( 'move' === $one['action'] ) {
				$r = self::move( $id, (int) $one['parent_id'] );
			} elseif ( 'retext' === $one['action'] ) {
				$r = self::retext( $id, (string) $one['search_term'], (int) ( $one['merge'] ?? 0 ) );
			}
			if ( is_wp_error( $r ) ) {
				$skipped[] = $id;
				continue;
			}
			++$fixed;
		}
		Logger::log( 'info', 'admin', 'keywords_fixed', 'user', get_current_user_id(), 'キーワード表のまちがいを ' . $fixed . ' 行直しました' );
		return array( 'fixed' => $fixed, 'skipped' => $skipped );
	}

	/**
	 * 行の「検索する言葉」を入れ直す（下の段も、上からつなぎ直す）。
	 *
	 * @param int $merge 同じ言葉の、使っていない（消した）行。あれば、その行に名前を空けてもらう（記録はそのまま残る）
	 */
	public static function retext( $id, $new_term, $merge = 0 ) {
		global $wpdb;
		$t   = Db::t( 'keywords' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, search_term, location, device FROM %i WHERE id = %d AND status = 'active'", $t, (int) $id ) );
		if ( ! $row ) {
			return Errors::make( 'aiag_invalid', 'キーワードが見つかりません。', 404 );
		}
		$new_term = trim( (string) preg_replace( '/\s+/u', ' ', $new_term ) );
		$norm     = Normalizer::norm( $new_term );
		if ( '' === $norm || mb_strlen( $new_term ) > 191 ) {
			return Errors::make( 'aiag_invalid', 'キーワードは1〜191文字にしてください。', 422 );
		}
		$h     = self::hash( $norm );
		$other = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status FROM %i WHERE term_hash = %s AND location = %s AND device = %s AND id <> %d', $t, $h, $row->location, $row->device, (int) $id ) );
		if ( $other ) {
			if ( ! $merge || (int) $other->id !== (int) $merge || 'archived' !== $other->status ) {
				return Errors::make( 'aiag_invalid', '同じ言葉がもうあります。', 409 );
			}
			// 消した同じ言葉の行は、名前に印を付けて空けてもらう（順位の記録は、その行に残る）
			$tag = '#' . (int) $other->id . ' ';
			$wpdb->update( $t, array( 'search_term' => mb_substr( $tag . $new_term, 0, 191 ), 'term_norm' => mb_substr( Normalizer::norm( $tag . $new_term ), 0, 191 ), 'term_hash' => self::hash( Normalizer::norm( $tag . $new_term ) ) ), array( 'id' => (int) $other->id ) );
		}
		$old = (string) $row->search_term;
		$wpdb->update( $t, array( 'search_term' => $new_term, 'term_norm' => $norm, 'term_hash' => $h, 'group_key' => Normalizer::group_key( $new_term ), 'updated_at' => Db::now() ), array( 'id' => (int) $id ) );
		$fail = null;
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, search_term FROM %i WHERE parent_id = %d AND status = 'active'", $t, (int) $id ) ) as $k ) {
			$r = self::retext( (int) $k->id, $new_term . ' ' . self::word_of( (string) $k->search_term, $old ) );
			if ( is_wp_error( $r ) && ! $fail ) {
				$fail = $r;
			}
		}
		return $fail ? Errors::make( 'aiag_partial', 'この行は直しましたが、下の段の「' . $old . '」の続きの行に、直せなかったものがあります。表を開き直して確かめてください。', 409 ) : true;
	}

	public static function mains() {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT search_term FROM %i WHERE status = 'active' AND level = 1 ORDER BY id ASC", Db::t( 'keywords' ) ) ) ); // phpcs:ignore
	}

	/**
	 * 0.9.13：記事のメインキーワードは「1つだけ」。キーワード表のメインの言葉と同じでなければエラーの文を返す（メインが未登録なら null）。
	 * サブの言葉をつなげた複合（例：相続 手続き 期限）は認めない。
	 */
	public static function main_error( $kw ) {
		$t = trim( (string) preg_replace( '/[\s　]+/u', ' ', (string) $kw ) );
		if ( '' === $t ) {
			return 'メインキーワードが空です。キーワード表の「メイン」の言葉を1つだけ入れてください。';
		}
		$mains = self::mains();
		$n     = Normalizer::norm( (string) $kw );
		// 0.9.32：キーワード表のメインに登録した言葉なら、空白があってもそのまま使える（「AI ブログ」など）
		foreach ( $mains as $m ) {
			if ( Normalizer::norm( $m ) === $n ) {
				return null;
			}
		}
		// 登録されていない、日本語の言葉に空白があるもの＝言葉をつなげた複合キーワード
		if ( false !== strpos( $t, ' ' ) && preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $t ) ) {
			return 'メインキーワードは1つだけです。「' . $t . '」は、キーワード表のメインの言葉ではなく、言葉をつなげた複合キーワードです。' . ( $mains ? '次の中から1つだけ選んでください：' . implode( '、', $mains ) : 'キーワード表のメインの言葉を1つだけ使ってください。' );
		}
		if ( ! $mains ) {
			return null;
		}
		return 'メインキーワードは1つだけです。「' . $kw . '」はキーワード表のメインの言葉ではありません（言葉をつなげた複合キーワードにしないでください）。次の中から1つだけ選び、タイトルにもその言葉を入れてください：' . implode( '、', $mains );
	}

	/**
	 * 0.9.32：空白のあるなしだけが違う、似た言葉（「AI ブログ」と「AIブログ」）。登録のときに注意を出す。
	 * 言葉は入力したまま残す（Search Console の検索語と見比べやすいように）。
	 *
	 * @return string[] すでにある似た言葉
	 */
	public static function similar( $term ) {
		global $wpdb;
		$key = str_replace( ' ', '', Normalizer::norm( (string) $term ) );
		if ( '' === $key ) {
			return array();
		}
		$out = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT search_term FROM %i WHERE status = 'active'", Db::t( 'keywords' ) ) ) as $t ) { // phpcs:ignore
			$n = Normalizer::norm( $t );
			if ( $n !== Normalizer::norm( (string) $term ) && str_replace( ' ', '', $n ) === $key ) {
				$out[] = (string) $t;
			}
		}
		return $out;
	}

	/**
	 * 0.9.32：親（メインの言葉）の見当。メインの言葉を含む言葉なら、そのメインを親にする（いちばん長く当たるもの）。
	 * 例：「リフォーム 費用 相場」→ メイン「リフォーム」。
	 */
	public static function guess_parent( $term ) {
		global $wpdb;
		$n    = str_replace( ' ', '', Normalizer::norm( (string) $term ) );
		$best = 0;
		$len  = 0;
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, search_term FROM %i WHERE status = 'active' AND level = 1", Db::t( 'keywords' ) ) ) as $r ) { // phpcs:ignore
			$m = str_replace( ' ', '', Normalizer::norm( $r->search_term ) );
			// 0.9.34：検索する言葉は上からつなぐので、メインの言葉で「始まる」ときだけ、その下に入れる
			if ( '' !== $m && $m !== $n && 0 === mb_strpos( $n, $m ) && mb_strlen( $m ) > $len ) {
				$best = (int) $r->id;
				$len  = mb_strlen( $m );
			}
		}
		return $best;
	}

	/** 管理者が「不要」にした言葉か。 */
	public static function is_ignored( $term ) {
		global $wpdb;
		$norm = Normalizer::norm( (string) $term );
		return '' !== $norm && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE term_hash = %s AND status = 'ignored' LIMIT 1", Db::t( 'keywords' ), self::hash( $norm ) ) ); // phpcs:ignore
	}

	/** 検索語からキーワードIDを探す（地域・端末は問わず、最初に登録されたもの）。 */
	public static function find_id( $term ) {
		global $wpdb;
		$norm = Normalizer::norm( (string) $term );
		if ( '' === $norm ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE term_hash = %s AND status = 'active' ORDER BY id ASC LIMIT 1", Db::t( 'keywords' ), self::hash( $norm ) ) );
	}

	/** CSV（1行に「検索語,種類,優先度,地域,端末,親の検索語」）の取り込み。親は先に登録されている必要がある（同じCSVの上の行でもよい）。 */
	public static function import_csv( $text ) {
		$added = 0;
		$bad   = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $i => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$c      = str_getcsv( $line );
			$parent = 0;
			if ( isset( $c[5] ) && '' !== trim( $c[5] ) ) {
				$parent = self::find_id( $c[5] );
				if ( ! $parent ) {
					$bad[] = $i + 1;
					continue;
				}
			}
			$r = self::add( $c[0] ?? '', $c[1] ?? 'other', $c[2] ?? null, $c[3] ?? '', $c[4] ?? 'all', 'csv', $parent );
			if ( is_wp_error( $r ) ) {
				$bad[] = $i + 1;
			} else {
				$added++;
			}
		}
		return array( 'added' => $added, 'rejected_lines' => $bad );
	}

	public static function list_items( $cursor, $limit ) {
		global $wpdb;
		$t     = Db::t( 'keywords' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, search_term, kind, parent_id, level, priority, location, device, target_post_id, tracked, last_used_at FROM %i WHERE status = 'active' AND id > %d ORDER BY id ASC LIMIT %d", $t, (int) $cursor, $limit ) );
		$rh    = Db::t( 'rank_history' );
		$items = array();
		$parents = array();
		$pids    = array_filter( array_map( static function ( $r ) { return (int) $r->parent_id; }, (array) $rows ) );
		if ( $pids ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, search_term FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( array_unique( $pids ) ), '%d' ) ) . ')', array_merge( array( $t ), array_map( 'intval', array_values( array_unique( $pids ) ) ) ) ) ) as $p ) { // phpcs:ignore
				$parents[ (int) $p->id ] = (string) $p->search_term;
			}
		}
		foreach ( (array) $rows as $r ) {
			$rank    = $wpdb->get_row( $wpdb->prepare( "SELECT observed_date, position, source FROM %i WHERE keyword_id = %d ORDER BY observed_date DESC LIMIT 1", $rh, $r->id ) );
			$items[] = array(
				'id'             => (int) $r->id,
				'term'           => $r->search_term, // 検索する言葉（上からつないだ言葉）
				'word'           => $r->parent_id ? self::word_of( (string) $r->search_term, (string) ( $parents[ (int) $r->parent_id ] ?? '' ), true ) : (string) $r->search_term, // 0.9.34：その段の短い言葉（「相続税」は「相続税」のまま見せる）
				'kind'           => $r->kind,
				'kind_label'     => self::KIND_LABELS[ $r->kind ] ?? $r->kind,
				'parent_id'      => $r->parent_id ? (int) $r->parent_id : null,
				'level'          => (int) $r->level,
				'priority'       => null === $r->priority ? null : (int) $r->priority,
				'location'       => $r->location,
				'device'         => $r->device,
				'target_post_id' => $r->target_post_id ? (int) $r->target_post_id : null,
				'last_used_at'   => $r->last_used_at,
				'latest_rank'    => $rank ? array( 'date' => $rank->observed_date, 'position' => null === $rank->position ? null : (float) $rank->position, 'source' => $rank->source ) : null,
			);
		}
		$next = count( $items ) === $limit ? end( $items )['id'] : null;
		return array( 'items' => $items, 'next_cursor' => $next );
	}

	/** キーワードを使わない状態にする（子も一緒に）。記録は残す。 */
	public static function archive( $id ) {
		global $wpdb;
		$t   = Db::t( 'keywords' );
		$ids = array( (int) $id );
		for ( $i = 0; $i < 2; $i++ ) { // 子と孫
			$child = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'active' AND parent_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $t ), array_map( 'intval', $ids ) ) ) ); // phpcs:ignore
			$ids   = array_values( array_unique( array_merge( $ids, array_map( 'intval', (array) $child ) ) ) );
		}
		$n = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'archived', updated_at = %s WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $t, Db::now() ), array_map( 'intval', $ids ) ) ) ); // phpcs:ignore
		return array( 'archived' => (int) $n );
	}

	/** フォーカスキーワードが直近 $days 日以内に使われているか。 */
	public static function focus_used_recently( $focus_kw, $days = 180 ) {
		global $wpdb;
		$norm  = Normalizer::norm( $focus_kw );
		$since = wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ); // 下書きは post_date_gmt が空なので、サイト時刻の post_date で比べる
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, pm.meta_value FROM %i p JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_aiag_focus_kw'
				 WHERE p.post_type = 'post' AND p.post_status IN ('publish','future','draft','pending','private') AND p.post_date >= %s", $wpdb->posts, $wpdb->postmeta,
				$since
			)
		);
		foreach ( (array) $rows as $r ) {
			if ( Normalizer::norm( $r->meta_value ) === $norm ) {
				return (int) $r->ID;
			}
		}
		return 0;
	}

	public static function touch_used( $focus_kw ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET last_used_at = %s WHERE term_hash = %s', Db::t( 'keywords' ), Db::now(), self::hash( Normalizer::norm( $focus_kw ) ) ) );
	}

	public static function save_research( $keyword_id, array $candidates ) {
		global $wpdb;
		$t   = Db::t( 'keyword_research' );
		$ids = array();
		foreach ( $candidates as $c ) {
			$term = mb_substr( trim( wp_strip_all_tags( (string) ( $c['term'] ?? '' ) ) ), 0, 191 );
			if ( '' === $term ) {
				continue;
			}
			$kind = in_array( $c['kind'] ?? '', array( 'suggest', 'related', 'question' ), true ) ? $c['kind'] : 'related';
			// 失敗したら例外にして、呼び出し側のトランザクションごと取り消す（一部だけ保存して「成功」と返さない）
			Db::check( $wpdb->insert( $t, array( 'keyword_id' => (int) $keyword_id, 'candidate' => $term, 'kind' => $kind, 'source' => mb_substr( (string) ( $c['source'] ?? '' ), 0, 64 ), 'found_at' => Db::now() ) ) );
			$ids[] = (int) $wpdb->insert_id;
		}
		return $ids;
	}

	/**
	 * 内部リンク候補：サービスページ（設定）を先頭に、キーワードに近い公開済みの記事・ページを最大10件。
	 */
	public static function link_candidates( $keyword_id ) {
		global $wpdb;
		$term   = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT search_term FROM %i WHERE id = %d', Db::t( 'keywords' ), $keyword_id ) );
		$out    = array();
		$seen   = array();
		foreach ( (array) Settings::get( 'service_page_ids' ) as $pid ) {
			$p = get_post( (int) $pid );
			if ( $p && 'publish' === $p->post_status ) {
				$out[]          = array( 'id' => (int) $p->ID, 'title' => $p->post_title, 'url' => get_permalink( $p ), 'kind' => 'service' );
				$seen[ $p->ID ] = true;
			}
		}
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM %i WHERE post_status = 'publish' AND post_type IN ('post','page') ORDER BY post_date DESC LIMIT 500", $wpdb->posts ) );
		$scored = array();
		foreach ( (array) $rows as $r ) {
			if ( isset( $seen[ $r->ID ] ) ) {
				continue;
			}
			$fk  = (string) get_post_meta( $r->ID, '_aiag_focus_kw', true );
			$s   = max( Similarity::jaccard( $term, $r->post_title ), $fk ? Similarity::jaccard( $term, $fk ) : 0 );
			if ( '' !== $term && false !== mb_strpos( Normalizer::norm( $r->post_title ), Normalizer::norm( $term ) ) ) {
				$s += 0.5;
			}
			if ( $s > 0.1 ) {
				$scored[] = array( $s, $r );
			}
		}
		usort( $scored, static function ( $a, $b ) {
			return $b[0] <=> $a[0];
		} );
		foreach ( $scored as $sr ) {
			if ( count( $out ) >= 10 ) {
				break;
			}
			$out[] = array( 'id' => (int) $sr[1]->ID, 'title' => $sr[1]->post_title, 'url' => get_permalink( $sr[1]->ID ), 'kind' => 'related', 'score' => round( $sr[0], 3 ) );
		}
		return array_slice( $out, 0, 10 );
	}

	/** Search Console の数値の取り込み（手動取込版）。国・端末で分けない合計として保存する。 */
	public static function import_rankings( array $rows ) {
		global $wpdb;
		$kt       = Db::t( 'keywords' );
		$rt       = Db::t( 'rank_history' );
		$accepted = 0;
		$rejected = array();
		foreach ( $rows as $i => $r ) {
			$q    = Normalizer::norm( (string) ( $r['query'] ?? '' ) );
			$date = (string) ( $r['date'] ?? '' );
			if ( '' === $q || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$rejected[] = $i;
				continue;
			}
			$wpdb->last_error = '';
			$kid              = Db::check_read( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE term_hash = %s AND location = '' AND device = 'all'", $kt, self::hash( $q ) ) ) );
			if ( ! $kid ) {
				$rejected[] = $i;
				continue;
			}
			$pos = isset( $r['position'] ) && '' !== $r['position'] ? round( (float) $r['position'], 3 ) : null;
			$url    = esc_url_raw( (string) ( $r['page'] ?? '' ) );
			$impr   = (int) ( $r['impressions'] ?? 0 );
			$clicks = (int) ( $r['clicks'] ?? 0 );
			if ( null === $pos ) {
				$sql = $wpdb->prepare(
					"INSERT INTO %i (keyword_id, observed_date, engine, source, location, device, position, url, impressions, clicks, fetch_status)
					 VALUES (%d, %s, 'google', 'gsc_exact', '', 'all', NULL, %s, %d, %d, 'missing')
					 ON DUPLICATE KEY UPDATE position = VALUES(position), url = VALUES(url), impressions = VALUES(impressions), clicks = VALUES(clicks), fetch_status = VALUES(fetch_status)",
					$rt,
					$kid,
					$date,
					$url,
					$impr,
					$clicks
				);
			} else {
				$sql = $wpdb->prepare(
					"INSERT INTO %i (keyword_id, observed_date, engine, source, location, device, position, url, impressions, clicks, fetch_status)
					 VALUES (%d, %s, 'google', 'gsc_exact', '', 'all', %f, %s, %d, %d, 'ok')
					 ON DUPLICATE KEY UPDATE position = VALUES(position), url = VALUES(url), impressions = VALUES(impressions), clicks = VALUES(clicks), fetch_status = VALUES(fetch_status)",
					$rt,
					$kid,
					$date,
					$pos,
					$url,
					$impr,
					$clicks
				);
			}
			Db::check( $wpdb->query( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is built with $wpdb->prepare() just above.
			$accepted++;
		}
		return array( 'accepted' => $accepted, 'rejected' => $rejected );
	}

	public static function rankings( $keyword_id, $from, $to, $source ) {
		global $wpdb;
		$from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $from ) ? $from : gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $to ) ? $to : gmdate( 'Y-m-d' );
		if ( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS > 90 ) {
			return Errors::make( 'aiag_invalid', '期間は90日までです。', 422 );
		}
		$sql  = 'SELECT observed_date, engine, source, location, device, position, url, impressions, clicks, fetch_status, fetched_depth FROM %i WHERE keyword_id = %d AND observed_date BETWEEN %s AND %s';
		$args = array( Db::t( 'rank_history' ), (int) $keyword_id, $from, $to );
		if ( $source ) {
			$sql   .= ' AND source = %s';
			$args[] = (string) $source;
		}
		return array( 'rows' => $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY observed_date ASC', $args ) ), 'dimensions' => array( 'location' => '', 'device' => 'all', 'note' => 'Search Consoleの数値は、国・端末で分けない合計です。' ) ); // phpcs:ignore
	}
}
