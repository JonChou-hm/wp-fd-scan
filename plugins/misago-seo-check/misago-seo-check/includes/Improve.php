<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 改善（公開済みの記事・固定ページの手直し）。
 *
 * 決まり：
 * - 直し方は「H2を足す」方式（1回に1〜3個。ふだんは2〜3個）。今ある文章は消さない。
 * - AIが作った記事（_aiag_generated）は、設定が on なら AI が足した時点で自動で反映する。
 * - 人が作った記事・固定ページは、必ず管理者の［反映する］を待つ。
 * - 誤字・言い回し・リンクなどは「アドバイス」（どのページの、どこを、どう直すか）として出し、
 *   管理者が［直して］と押したものだけ直す（AIの記事でも確認する）。
 * - 反映する前の本文を残すので［元に戻す］ができる。反映した日を記録し、14日後に順位を比べる。
 *
 * 無料版（このクラス）が受け持つのは、案の受け付け・一覧・見送り・元に戻す・14日後の比べ。
 * ［反映する］［直して］［AIに直してもらう］（本文を書き換えること）は直販版の ImproveWriter が受け持つ
 * （フィルター aiag_improve_writer）。直販版が無いサイトでは、本文や置き換える文の入った案は受け付けない。
 *
 * 1行 = H2の追加案1件（kind=h2）または アドバイス1件（kind=advice）。
 * 状態：proposed（確認待ち）→ applied（反映済み）/ skipped（見送り）
 *       advice は proposed → fix_requested（AIに直してもらう待ち）→ applied もある。
 *       applied → reverted（元に戻した）
 */
final class Improve {

	/** 無料版が本文を書き戻している最中（［元に戻す］）は true。直販版の編集の見張りが、人の編集と数えない。 */
	public static $internal = false;

	const CHECK_DAYS   = 14;
	const MAX_SECTIONS = 3;
	const MAX_ADVICE   = 20;
	const ADVICE_KINDS = array(
		'typo'  => '誤字・脱字',
		'text'  => '言い回し・分かりにくい文',
		'link'  => 'リンク',
		'meta'  => 'タイトル・説明文',
		'fact'  => '古いかもしれない情報',
		'other' => 'その他',
	);
	public static function table() {
		return Db::t( 'improvements' );
	}

	public static function is_ai_post( $post_id ) {
		return 'post' === get_post_type( $post_id ) && '1' === (string) get_post_meta( $post_id, '_aiag_generated', true );
	}

	/** 改善の対象にできるか（公開済みの投稿・固定ページ）。 */
	/** 改善案を出せるのは、公開からこの日数がたったページだけ（検索の数字がそろうまで待つ）。 */
	public static function min_age_days() {
		return max( 0, (int) apply_filters( 'aiag_improve_min_age_days', 28 ) );
	}

	/** 公開から何日たったか（公開日がなければ 0）。 */
	public static function age_days( $post_id ) {
		$d = (string) get_post_field( 'post_date_gmt', (int) $post_id );
		if ( '' === $d || '0000-00-00 00:00:00' === $d ) {
			return 0;
		}
		return max( 0, (int) floor( ( time() - strtotime( $d . ' UTC' ) ) / DAY_IN_SECONDS ) );
	}

	public static function target_ok( $post_id ) {
		$p = get_post( $post_id );
		return $p && in_array( $p->post_type, array( 'post', 'page' ), true ) && 'publish' === $p->post_status && '' === (string) $p->post_password;
	}

	/* ---------- 本文の見出し ---------- */

	public static function norm( $s ) {
		return Normalizer::norm( trim( html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** 本文のH2・H3の一覧（AIが「どの見出しの後に足すか」を決めるため）。 */
	public static function headings( $content ) {
		$out = array();
		// 0.9.32.6：コメント・script・style・template・textarea の中や、タグの属性（alt="… <h2> …" など）の中の見出しは数えない
		$content = self::mask_html( $content );
		if ( preg_match_all( '#<h([23])\b[^>]*>(.*?)</h\1>#is', (string) $content, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				$out[] = array( 'level' => (int) $x[1], 'text' => trim( html_entity_decode( wp_strip_all_tags( $x[2] ), ENT_QUOTES, 'UTF-8' ) ) );
			}
		}
		return $out;
	}

	/**
	 * 0.9.32.7：HTML のうち「文書の中身としての文字とタグ」以外を、同じバイト数の空白にする（位置はそのまま）。
	 * - コメント（ブロックの印も）・script・style の中
	 * - タグの中の属性（引用符あり・なし。alt="例 <h2>…" や alt=例<h2> も）。タグの名前と最後の「>」「/>」は残す
	 * - textarea・title・template など、中身を文字として扱う要素の中
	 * 見出しを探す・足す位置を決める・置き換える場所を確かめる、のすべてで、これを通した文字列を使う。
	 */
	public static function mask_html( $html ) {
		$html = (string) $html;
		$html = preg_replace_callback(
			'#<!--.*?(?:-->|\z)#s',
			static function ( $x ) {
				return str_repeat( ' ', strlen( $x[0] ) );
			},
			$html
		);
		$raw = array( 'script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'template', 'plaintext' );
		$n   = strlen( $html );
		$out = $html;
		$i   = 0;
		while ( $i < $n ) {
			$lt = strpos( $html, '<', $i );
			if ( false === $lt || $lt + 1 >= $n ) {
				break;
			}
			$c = $html[ $lt + 1 ];
			if ( ! ctype_alpha( $c ) && '/' !== $c && '!' !== $c && '?' !== $c ) {
				$i = $lt + 1;
				continue;
			}
			// タグの終わり（引用符の中の > では終わらない）
			$j     = $lt + 1;
			$quote = '';
			while ( $j < $n ) {
				$ch = $html[ $j ];
				if ( '' !== $quote ) {
					if ( $ch === $quote ) {
						$quote = '';
					}
				} elseif ( '"' === $ch || "'" === $ch ) {
					$quote = $ch;
				} elseif ( '>' === $ch ) {
					break;
				}
				++$j;
			}
			$name_len = strspn( $html, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-', $lt + ( '/' === $c ? 2 : 1 ) );
			$keep     = $lt + ( '/' === $c ? 2 : 1 ) + $name_len; // 「<名前」「</名前」までは残す
			$last     = min( $j, $n ) - 1;                          // 「>」の手前
			$self     = ( $last >= $keep && '/' === $html[ $last ] ) ? 1 : 0;
			for ( $k = $keep; $k <= $last - $self; $k++ ) {
				$out[ $k ] = ' ';
			}
			$i    = $j + 1;
			$name = strtolower( substr( $html, $lt + 1, $name_len ) );
			if ( '/' !== $c && in_array( $name, $raw, true ) && ! $self ) {
				// 中身を文字として扱う要素：閉じるタグまでを隠す
				if ( preg_match( '#</' . preg_quote( $name, '#' ) . '\b[^>]*>#i', $html, $mm, PREG_OFFSET_CAPTURE, $i ) ) {
					$end = $mm[0][1];
				} else {
					$end = $n;
				}
				for ( $k = $i; $k < $end; $k++ ) {
					$out[ $k ] = ' ';
				}
				$i = $end;
			}
		}
		return $out;
	}

	/** 0.9.32.6：足す見出しの文字（タグを外し、&amp; などを文字にし、空白をそろえる。何回かけても同じ）。 */
	public static function clean_heading( $h ) {
		$h = html_entity_decode( wp_strip_all_tags( (string) $h ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '#\s+#u', ' ', $h ) );
	}

	/** 0.9.32.6：本文の中に、その文が何か所あるか（重なる場所も数える。「ああ」は「あああ」に2か所）。 */
	public static function occ( $content, $find ) {
		$content = (string) $content;
		$find    = (string) $find;
		if ( '' === $find ) {
			return 0;
		}
		$n  = 0;
		$at = 0;
		while ( false !== ( $at = strpos( $content, $find, $at ) ) ) {
			++$n;
			++$at;
		}
		return $n;
	}

	public static function is_tail_heading( $text ) {
		return Text::is_faq_heading( $text ) || (bool) preg_match( '/まとめ|おわりに|終わりに|最後に|お問い合わせ|お問合せ/u', $text );
	}

	/**
	 * 本文の作り（エージェントに渡す）。
	 * blocks：見出しブロックの間に足す／html：カスタムHTMLの中に足す／classic：クラシックエディターのHTML。
	 */
	public static function layout( $content ) {
		if ( ! has_blocks( (string) $content ) ) {
			return 'classic';
		}
		return null === self::html_block_index( parse_blocks( (string) $content ) ) ? 'blocks' : 'html';
	}

	/**
	 * 本文がカスタムHTMLブロックで作られているなら、H2を足すブロックの番号を返す（そうでなければ null）。
	 * - 見出しブロック（core/heading のH2）があるページは、今までどおりブロックの間に足す。
	 * - 中身のあるブロックがカスタムHTMLだけなら、いちばん長いカスタムHTMLブロック。
	 * - ほかのブロックもあるときは、H2を含むカスタムHTMLブロック（H2がいちばん多いもの）。
	 */
	public static function html_block_index( array $blocks ) {
		$html  = array(); // 番号 => array(長さ, H2の数)
		$other = false;
		foreach ( $blocks as $i => $b ) {
			$name = (string) ( $b['blockName'] ?? '' );
			if ( 'core/heading' === $name && 2 === (int) ( $b['attrs']['level'] ?? 2 ) ) {
				return null;
			}
			if ( 'core/html' === $name ) {
				$inner      = (string) $b['innerHTML'];
				$html[ $i ] = array( strlen( $inner ), preg_match_all( '#<h2\b#i', self::mask_html( $inner ) ) );
			} elseif ( '' !== $name || '' !== trim( (string) ( $b['innerHTML'] ?? '' ) ) ) {
				$other = true;
			}
		}
		if ( ! $html ) {
			return null;
		}
		$best = null;
		foreach ( $html as $i => $x ) {
			if ( $other && 0 === $x[1] ) {
				continue;
			}
			if ( null === $best || ( $other ? $x[1] > $html[ $best ][1] : $x[0] > $html[ $best ][0] ) ) {
				$best = $i;
			}
		}
		return $best;
	}

	/* ---------- 検証と保存（エージェント） ---------- */

	/**
	 * @return array|\WP_Error {post_id, reason, sections[], advice[]}
	 */
	public static function validate( $in ) {
		$in      = (array) $in;
		$post_id = (int) ( $in['post_id'] ?? 0 );
		if ( ! self::target_ok( $post_id ) ) {
			return Errors::make( 'aiag_invalid', '公開中の投稿・固定ページを post_id で指定してください。', 422 );
		}
		$age = self::age_days( $post_id );
		if ( $age < self::min_age_days() ) {
			return Errors::make( 'aiag_too_new', '公開から ' . $age . '日のページです。' . self::min_age_days() . '日たつまでは、検索の数字がそろわないので直しません。', 409, 'このキーワードは、別のページ（公開から' . self::min_age_days() . '日以上）で直すか、今週は記事を書く側に回してください。' );
		}
		// 0.9.32：「守る」ページ（1〜9位）は中身を変えない。10位以下に下がった「検討」のときだけ、小さな直しを1つ
		$guard = Protect::check_proposal( $post_id, ! empty( $in['sections'] ) );
		if ( $guard ) {
			return $guard;
		}
		$review = Protect::in_review( $post_id );
		$nchg   = count( (array) ( $in['sections'] ?? array() ) );
		foreach ( (array) ( $in['advice'] ?? array() ) as $a ) {
			$nchg += max( 1, Protect::change_count( (array) $a ) );
		}
		if ( $review && $nchg > 1 ) {
			return Errors::make( 'aiag_protected', 'このページは「守る」ページで、今は「検討」（10位以下に下がった）です。直しは小さなものを1つだけにしてください（H2を1つか、アドバイスを1件）。', 422, 'reason に、下がった理由の見立てを書いてください。' );
		}
		$reason = trim( sanitize_textarea_field( (string) ( $in['reason'] ?? '' ) ) );
		if ( '' === $reason || mb_strlen( $reason ) > 1000 ) {
			return Errors::make( 'aiag_invalid', 'reason（なぜ直すのか。順位・検索語など）を1〜1000文字で入れてください。', 422 );
		}
		$content  = (string) get_post_field( 'post_content', $post_id );
		$existing = array_map( static function ( $h ) {
			return self::norm( $h['text'] );
		}, self::headings( $content ) );

		$w        = self::writer();
		$sections = array();
		$raw      = (array) ( $in['sections'] ?? array() );
		if ( count( $raw ) > self::MAX_SECTIONS ) {
			return Errors::make( 'aiag_invalid', '1回に足せるH2は' . self::MAX_SECTIONS . '個までです。', 422 );
		}
		foreach ( $raw as $i => $s ) {
			$s       = (array) $s;
			$raw_h   = (string) ( $s['heading'] ?? '' );
			$heading = self::clean_heading( $raw_h );
			$n       = $i + 1;
			if ( '' === $heading || mb_strlen( $heading ) > 80 ) {
				return Errors::make( 'aiag_invalid', $n . '個目の heading（足すH2）は1〜80文字にしてください。', 422 );
			}
			if ( preg_match( '#[<>]#', $heading ) || preg_match( '#<(?![a-zA-Z/!?])#', $raw_h ) ) { // タグではない「<」（費用<相場 など）も、外される前に見つける
				return Errors::make( 'aiag_invalid', $n . '個目の heading（足すH2）に「<」「>」は使えません。', 422, '「より安い」「以上」などの言葉にしてください。' );
			}
			if ( in_array( self::norm( $heading ), $existing, true ) ) {
				return Errors::make( 'aiag_invalid', '「' . $heading . '」と同じ見出しが、もう本文にあります。', 422 );
			}
			$existing[] = self::norm( $heading ); // 0.9.32.6：同じ案の中で、同じ見出しを2つ足さない
			if ( $w ) {
				$body = $w::clean_body( $s['body'] ?? '' );
				$bad  = method_exists( $w, 'body_problem' ) ? $w::body_problem( $body ) : '';
				if ( '' !== $bad ) {
					return Errors::make( 'aiag_invalid', $n . '個目の body：' . $bad, 422 );
				}
				$len  = mb_strlen( trim( wp_strip_all_tags( $body ) ) );
				if ( $len < 100 || $len > 3000 ) {
					return Errors::make( 'aiag_invalid', $n . '個目の body（H2の下の文章）は100〜3000文字にしてください（今は' . $len . '文字）。', 422, '使えるタグは p・ul・ol・li・h3・strong・em・a・br です。' );
				}
			} elseif ( '' !== trim( (string) ( $s['body'] ?? '' ) ) ) {
				return self::no_writer();
			}
			$aim = trim( sanitize_textarea_field( (string) ( $s['aim'] ?? '' ) ) );
			if ( mb_strlen( $aim ) < 10 || mb_strlen( $aim ) > 200 ) {
				return Errors::make( 'aiag_invalid', $n . '個目の aim（このH2で何を書き、読む人の何に答えるか）を10〜200文字で入れてください。', 422, '例：「予約・確認・前日連絡のメールが、予約システムでどう自動になるかを、今までの流れと比べて説明する」' );
			}
			$sec = array(
				'after'   => mb_substr( trim( wp_strip_all_tags( (string) ( $s['after'] ?? '' ) ) ), 0, 200 ),
				'heading' => $heading,
				'aim'     => $aim,
			);
			if ( $w ) {
				$sec['body'] = $body;
			}
			$sections[] = $sec;
		}
		$plan = null;
		if ( $sections ) {
			if ( $w ) {
				$test = $w::insert_sections( $content, $sections );
				if ( is_wp_error( $test ) ) {
					return $test;
				}
			}
			// どう厚くするか（0.7.2）：今の字数・目標の字数・足す内容を、必ず言葉と数字で出す。
			$current = Text::length( $content );
			$target  = (int) ( $in['target_chars'] ?? 0 );
			$summary = trim( sanitize_textarea_field( (string) ( $in['plan'] ?? '' ) ) );
			if ( $target <= $current || $target > 20000 ) {
				return Errors::make( 'aiag_invalid', 'target_chars（直した後の目標の字数）を、今の字数（' . $current . '字）より大きく、20000字以下で入れてください。', 422, '薄いページなら、同じ検索語で上位のページの字数を目安にします（例：3000）。' );
			}
			if ( mb_strlen( $summary ) < 20 || mb_strlen( $summary ) > 600 ) {
				return Errors::make( 'aiag_invalid', 'plan（何が足りないか・どう厚くするか）を20〜600文字で入れてください。', 422, '例：「今は機能の一覧だけで、導入するとどう楽になるか・事務所ごとの違い・申し込みの流れがない。この3つをH2で足し、1,209字を約3,000字にする」' );
			}
			$added = 0;
			foreach ( $sections as $s ) {
				$added += Text::length( $s['heading'] ) + Text::length( $s['body'] ?? '' );
			}
			if ( $w && $current + $added < (int) floor( $target * 0.9 ) ) {
				return Errors::make( 'aiag_invalid', 'この案では約' . ( $current + $added ) . '字になり、目標の' . $target . '字に届きません（足すのは' . $added . '字）。', 422, 'body を書き足すか、H2を増やすか（3個まで）、目標の字数を見直してください。' );
			}
			$plan = array(
				'current_chars' => $current,
				'added_chars'   => $w ? $added : null, // 無料版の案は見出しだけなので、足す字数はまだ無い
				'target_chars'  => $target,
				'summary'       => $summary,
			);
		}

		$advice = array();
		$raw    = (array) ( $in['advice'] ?? array() );
		if ( count( $raw ) > self::MAX_ADVICE ) {
			return Errors::make( 'aiag_invalid', 'アドバイスは1回に' . self::MAX_ADVICE . '件までです。', 422 );
		}
		foreach ( $raw as $i => $a ) {
			$a       = (array) $a;
			$n       = $i + 1;
			$kind    = (string) ( $a['kind'] ?? 'other' );
			$where   = trim( sanitize_textarea_field( (string) ( $a['where'] ?? '' ) ) );
			$problem = trim( sanitize_textarea_field( (string) ( $a['problem'] ?? '' ) ) );
			$suggest = trim( sanitize_textarea_field( (string) ( $a['suggestion'] ?? '' ) ) );
			$find    = (string) ( $a['find'] ?? '' );
			$replace = (string) ( $a['replace'] ?? '' );
			if ( '' === $where || '' === $suggest ) {
				return Errors::make( 'aiag_invalid', $n . '件目のアドバイスに where（どこ）と suggestion（どう直すか）を入れてください。', 422 );
			}
			if ( ! $w && ( '' !== $find || '' !== $replace || ! empty( $a['replacements'] ) || ! empty( $a['meta'] ) ) ) {
				return self::no_writer();
			}
			if ( '' !== $find ) {
				if ( mb_strlen( $find ) > 2000 || mb_strlen( $replace ) > 4000 ) {
					return Errors::make( 'aiag_invalid', $n . '件目の find / replace が長すぎます。', 422 );
				}
				if ( 1 !== self::occ( $content, $find ) ) {
					return Errors::make( 'aiag_invalid', $n . '件目の find が本文に1か所だけ見つかりません（' . self::occ( $content, $find ) . 'か所）。', 422, '本文（content）からそのまま、前後を少し広めに写してください。' );
				}
				if ( wp_kses_post( $replace ) !== wp_kses_normalize_entities( $replace ) ) {
					return Errors::make( 'aiag_invalid', $n . '件目の replace に使えないタグがあります。', 422 );
				}
				if ( $w && method_exists( $w, 'check_replacements' ) ) {
					$chk = $w::check_replacements( $content, array( array( 'find' => $find, 'replace' => $replace ) ) ); // 場所と、つないだあとの形
					if ( is_wp_error( $chk ) ) {
						return Errors::make( 'aiag_invalid', $n . '件目：' . $chk->get_error_message(), 422, (string) ( $chk->get_error_data()['hint'] ?? '' ) );
					}
				}
			}
			$item = array(
				'kind'       => isset( self::ADVICE_KINDS[ $kind ] ) ? $kind : 'other',
				'where'      => mb_substr( $where, 0, 300 ),
				'problem'    => mb_substr( $problem, 0, 1000 ),
				'suggestion' => mb_substr( $suggest, 0, 2000 ),
				'find'       => $find,
				'replace'    => '' === $find ? '' : $replace,
			);
			// 0.7.3：何か所もまとめて置き換える（replacements）／SEOプラグインの題名・説明文（meta）
			if ( ! empty( $a['replacements'] ) ) {
				$reps = $w::check_replacements( $content, (array) $a['replacements'], '' !== $find ? array( array( 'find' => $find, 'replace' => $replace ) ) : array() );
				if ( is_wp_error( $reps ) ) {
					return Errors::make( 'aiag_invalid', $n . '件目のアドバイス：' . $reps->get_error_message(), 422, (string) ( $reps->get_error_data()['hint'] ?? '' ) );
				}
				$item['replacements'] = $reps;
			}
			if ( ! empty( $a['meta'] ) ) {
				$meta = $w::check_meta( (array) $a['meta'] );
				if ( is_wp_error( $meta ) ) {
					return Errors::make( 'aiag_invalid', $n . '件目のアドバイス：' . $meta->get_error_message(), 422, (string) ( $meta->get_error_data()['hint'] ?? '' ) );
				}
				$item['meta'] = $meta;
			}
			$advice[] = $item;
		}
		if ( ! $sections && ! $advice ) {
			return Errors::make( 'aiag_invalid', 'sections（足すH2）か advice（アドバイス）を1件以上入れてください。', 422 );
		}
		// 0.9.32.6：AI が読んだページの版（GET /improve/posts/{id} の page_hash）。あれば、保存のときに今の版と照らす
		$base = (string) ( $in['base_hash'] ?? '' );
		$base = preg_match( '/^[0-9a-f]{40}$/', $base ) ? $base : '';
		// 0.9.34：読んだ版は必ず付ける（読まずに出した案・古い版への案で、記事がずれないように）
		if ( '' === $base ) {
			return Errors::make( 'aiag_invalid', 'base_hash（読んだときのページの版）を付けてください。', 422, 'GET /improve/posts/' . $post_id . ' でページを読み、返ってきた page_hash を base_hash に入れて送ってください。' );
		}
		return array( 'post_id' => $post_id, 'reason' => $reason, 'sections' => $sections, 'plan' => $plan, 'advice' => $advice, 'protect_review' => $review, 'base_hash' => $base );
	}

	/**
	 * 0.9.32：足す見出しに、上げたいキーワードの言葉（またはサブキーワード）が入っているか。
	 * 入っていない見出しは断らずに印（needs_ok）を付け、管理者が［この見出しで OK］を押したときだけ反映する。
	 *
	 * @return string[] 見出しで探す言葉
	 */
	public static function target_words( $target ) {
		if ( ! $target || empty( $target['term'] ) ) {
			return array();
		}
		global $wpdb;
		$words = array_filter( explode( ' ', Normalizer::norm( (string) $target['term'] ) ), static function ( $w ) {
			return mb_strlen( $w ) >= 2 || preg_match( '/[\p{Han}]/u', $w );
		} );
		$kid = (int) ( $target['keyword_id'] ?? 0 );
		if ( $kid ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT search_term FROM %i WHERE parent_id = %d AND status = 'active'", Db::t( 'keywords' ), $kid ) ) as $sub ) {
				$words[] = Normalizer::norm( (string) $sub );
				$words[] = Normalizer::norm( Keywords::word_of( (string) $sub, (string) $target['term'] ) ); // 0.9.34：サブの短い言葉（「導入」）でもよい
			}
		}
		return array_values( array_unique( array_filter( $words ) ) );
	}

	/** 見出しに印（needs_ok）を付ける。印を付けた数を返す。通常の案と、AIの直しの両方で使う。 */
	public static function mark_headings( array &$sections, $target ) {
		$words = self::target_words( $target );
		$need  = 0;
		foreach ( $sections as $k => $sec ) {
			unset( $sections[ $k ]['needs_ok'] );
			if ( ! self::heading_has_word( $sec['heading'] ?? '', $words ) ) {
				$sections[ $k ]['needs_ok'] = true; // キーワードの言葉が入っていない見出し（管理者の OK が要る）
				++$need;
			}
		}
		return $need;
	}

	public static function heading_has_word( $heading, array $words ) {
		if ( ! $words ) {
			return true; // 上げたいキーワードが分からない案は確かめない
		}
		$h  = Normalizer::norm( (string) $heading );
		$hs = str_replace( ' ', '', $h );
		foreach ( $words as $w ) {
			if ( false !== mb_strpos( $h, $w ) || false !== mb_strpos( $hs, str_replace( ' ', '', $w ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** 直販版が無いサイトに、本文や置き換える文が送られてきたとき。 */
	private static function no_writer() {
		return Errors::make( 'aiag_write_unavailable', 'このサイトでは、本文（body）や置き換える文（find・replace・replacements・meta）は受け付けません。', 422, '見出し（heading）と狙い（aim）、どこを・どう直すか（where・problem・suggestion）だけを送ってください。改善案は管理者が見て判断します。' );
	}

	/** H2を足してよいか（確認待ちの案がなく、前の反映から14日たっている）。 */
	public static function h2_blocked( $post_id, $except_id = 0 ) {
		global $wpdb;
		$t    = self::table();
		// 0.9.32.6：AI がアドバイスを H2 で直したもの（kind は advice・中身に sections）も、H2 の案として数える
		$like = '%' . $wpdb->esc_like( '"sections":[{' ) . '%';
		$open = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_id = %d AND ( kind = 'h2' OR ( kind = 'advice' AND payload LIKE %s ) ) AND status = 'proposed' AND id <> %d", $t, $post_id, $like, (int) $except_id ) );
		if ( $open ) {
			return Errors::make( 'aiag_conflict', 'この記事には、確認待ちのH2の案がもうあります。', 409, '管理者が［反映する］か［見送る］を選ぶまで待ってください。' );
		}
		$last = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(applied_at) FROM %i WHERE post_id = %d AND ( kind = 'h2' OR ( kind = 'advice' AND payload LIKE %s ) ) AND status = 'applied' AND id <> %d", $t, $post_id, $like, (int) $except_id ) );
		if ( $last && strtotime( $last . ' UTC' ) > time() - self::CHECK_DAYS * DAY_IN_SECONDS ) {
			$next = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( $last . ' UTC' ) + self::CHECK_DAYS * DAY_IN_SECONDS ), 'Y-m-d' );
			return Errors::make( 'aiag_too_soon', 'この記事は前回H2を足してから14日たっていません（' . $next . ' から足せます）。', 409, '順位の変化を確かめてから次の手を打ちます。アドバイスだけなら今でも出せます。' );
		}
		return null;
	}

	/**
	 * 保存する（simple_write のトランザクションとゲートの中で呼ぶ）。
	 * AIの記事のH2は、設定が on ならその場で反映する。
	 */
	public static function save( array $v, $request_key, $actor_id ) {
		global $wpdb;
		$post_id = (int) $v['post_id'];
		if ( $v['sections'] ) {
			$blocked = self::h2_blocked( $post_id );
			if ( $blocked ) {
				return $blocked;
			}
		}
		$cur = self::page_hash( $post_id );
		if ( '' !== (string) ( $v['base_hash'] ?? '' ) && $cur !== $v['base_hash'] ) {
			return Errors::make( 'aiag_changed', '読んだあとで、記事の本文か SEO の題名・説明文が変わりました。', 409, 'GET /improve/posts/' . $post_id . ' を読み直し、page_hash を base_hash に入れて、案を作り直してください。' );
		}
		$now   = Db::now();
		$ids   = array();
		$h2    = null;
		$need  = self::mark_headings( $v['sections'], $v['target'] ?? null );
		$extra = array(
			'target'    => $v['target'] ?? null,
			'base_hash' => $cur, // 0.9.32：提案したときのページ（本文・SEOの題名と説明文）。反映のときに、変わっていないか確かめる
			'hash_v'    => 2,                           // 版の作り方（2＝本文と SEO の題名・説明文）
		);
		if ( ! empty( $v['protect_review'] ) ) {
			$extra['protect_review'] = true; // 守るページの「検討」で出た案（人が［反映する］を押したときだけ書ける）
		}
		if ( $v['sections'] ) {
			$h2 = self::insert_row( $post_id, 'h2', array( 'sections' => $v['sections'], 'plan' => $v['plan'] ?? null ) + $extra, $v['reason'], $request_key, $actor_id, $now );
			$ids[] = $h2;
		}
		foreach ( $v['advice'] as $a ) {
			$ids[] = self::insert_row( $post_id, 'advice', $a + $extra, $v['reason'], $request_key, $actor_id, $now );
		}
		$auto = false;
		$w    = self::writer();
		if ( $h2 && $w && ! $need && empty( $v['protect_review'] ) && ! Protect::is_on( $post_id ) && self::is_ai_post( $post_id ) && 'on' === Settings::get( 'improve_auto' ) ) {
			$r = $w::apply( $h2, 0 );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$auto = true;
		}
		Logger::log( 'info', 'agent', 'improve_proposed', 'post', $post_id, 'H2 ' . count( $v['sections'] ) . '個・アドバイス ' . count( $v['advice'] ) . '件' . ( $auto ? '（AIの記事なので自動で反映）' : '' ) );
		return array(
			'ids'          => $ids,
			'auto_applied' => $auto,
			'status'       => $auto ? 'applied' : 'proposed',
			'hint'         => ( $auto ? 'AIが作った記事なので、H2はすぐ反映しました。アドバイスは管理者の確認を待ちます。14日後に GET /improve で順位の変化を確かめてください。' : '管理者の確認を待ちます。管理画面の「MISAGO SEO」→［改善］に出ています。' ) . ( $need ? ' 足す見出しのうち ' . $need . '個に、上げたいキーワードの言葉（またはサブキーワード）が入っていません。自然なら、そのままで構いません。管理者が［この見出しで OK］を押すと反映されます。報告で、入れなかった理由を伝えてください。' : '' ),
			'headings_without_keyword' => $need,
		);
	}

	private static function insert_row( $post_id, $kind, array $payload, $reason, $request_key, $actor_id, $now ) {
		global $wpdb;
		Db::check(
			$wpdb->insert(
				self::table(),
				array(
					'post_id'     => $post_id,
					'kind'        => $kind,
					'status'      => 'proposed',
					'payload'     => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ),
					'reason'      => $reason,
					'request_key' => $request_key,
					'actor_id'    => (int) $actor_id,
					'created_at'  => $now,
					'updated_at'  => $now,
				)
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) ); // phpcs:ignore
	}

	/* ---------- 見送り・元に戻す（反映は直販版） ---------- */

	/**
	 * 本文を書き換えるクラス（直販版の ImproveWriter）。直販版が無ければ null。
	 *
	 * @return string|null クラス名
	 */
	public static function writer() {
		$w = apply_filters( 'aiag_improve_writer', null );
		return is_string( $w ) && class_exists( $w ) ? $w : null;
	}

	/** メタ値の今の状態（無い と 空 を区別する）。 */
	public static function meta_state( $post_id, $key ) {
		wp_cache_delete( (int) $post_id, 'post_meta' );
		$exists = metadata_exists( 'post', (int) $post_id, $key );
		return array( 'exists' => $exists, 'value' => $exists ? (string) get_post_meta( (int) $post_id, $key, true ) : '' );
	}

	/** メタ値を、決めた状態にする（無い状態も含む）。できたら true。 */
	public static function meta_put( $post_id, $key, array $st ) {
		if ( empty( $st['exists'] ) ) {
			delete_post_meta( (int) $post_id, $key );
		} else {
			update_post_meta( (int) $post_id, $key, wp_slash( (string) $st['value'] ) );
		}
		$now = self::meta_state( $post_id, $key );
		return (bool) $now['exists'] === (bool) ! empty( $st['exists'] ) && ( empty( $st['exists'] ) || $now['value'] === (string) $st['value'] );
	}

	/** 0.7.3 の形（文字だけ）も読む。 */
	public static function meta_before_state( $v ) {
		if ( is_array( $v ) ) {
			return array( 'exists' => ! empty( $v['exists'] ), 'value' => (string) ( $v['value'] ?? '' ) );
		}
		return array( 'exists' => '' !== (string) $v, 'value' => (string) $v );
	}

	/** 管理者の操作：skip（見送る）/ request_fix（AIに直してもらう）。 */
	public static function decide( $id, $action, $by ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return Errors::make( 'aiag_not_found', '見つかりません。', 404 );
		}
		if ( 'skip' === $action && in_array( $row->status, array( 'proposed', 'fix_requested' ), true ) ) {
			$status = 'skipped';
		} elseif ( 'request_fix' === $action && 'advice' === $row->kind && 'proposed' === $row->status && self::writer() ) {
			$status = 'fix_requested';
		} else {
			return Errors::make( 'aiag_invalid_state', 'この操作はできません（今の状態：' . $row->status . '）。', 409 );
		}
		$wpdb->update( self::table(), array( 'status' => $status, 'decided_by' => (int) $by, 'decided_at' => Db::now(), 'updated_at' => Db::now() ), array( 'id' => (int) $id ) );
		return array( 'id' => (int) $id, 'status' => $status );
	}

	/**
	 * 元に戻す。反映の後に本文が変わっていたら、force なしでは断る（その後の変更も消えるため）。
	 */
	public static function revert( $id, $by, $force = false ) {
		$row = self::get( $id );
		if ( ! $row || 'applied' !== $row->status || null === $row->before_content ) {
			return Errors::make( 'aiag_invalid_state', '反映済みのものだけ元に戻せます。', 409 );
		}
		return Lock::with(
			array( array( 'post', (int) $row->post_id ) ),
			function () use ( $row, $by, $force ) {
				global $wpdb;
				// 0.9.32.6：あとで反映した改善が残っているときは、新しいほうから戻す（古いほうを先に戻すと、あとの記録が合わなくなる）
				$t     = self::table();
				$later = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_id = %d AND status = 'applied' AND before_content IS NOT NULL AND id <> %d AND ( applied_at > %s OR ( applied_at = %s AND id > %d ) )", $t, (int) $row->post_id, (int) $row->id, (string) $row->applied_at, (string) $row->applied_at, (int) $row->id ) ); // phpcs:ignore
				if ( $later ) {
					return Errors::make( 'aiag_invalid_state', 'この記事には、あとで反映した改善があります。', 409, '新しい改善から順に［元に戻す］を押してください。' );
				}
				$cur     = (string) get_post_field( 'post_content', (int) $row->post_id );
				$pl      = json_decode( (string) $row->payload, true ) ?: array();
				$changed = array();
				if ( sha1( $cur ) !== (string) $row->after_hash ) {
					$changed[] = '本文';
				}
				// 題名・説明文も、反映した後に人が変えていないか確かめる（0.7.4）
				$labels = array( 'rank_math_title' => 'SEOタイトル', 'rank_math_description' => '説明文' );
				// 0.7.3 の記録（meta_before はあるが meta_after が無い）は、反映後の値が分からず人の変更を見分けられない（0.7.5）
				$legacy = array();
				if ( ! empty( $pl['meta_before'] ) && ! isset( $pl['meta_after'] ) ) {
					foreach ( array_keys( (array) $pl['meta_before'] ) as $mk ) {
						$legacy[] = $labels[ $mk ] ?? (string) $mk;
					}
				}
				if ( $legacy && ! $force ) {
					return Errors::make( 'aiag_changed', 'この記録は古い版で作られたため、反映した後に' . implode( '・', $legacy ) . 'を人が変えたかどうか確かめられません。元に戻すと、その後の変更も消えるかもしれません。', 409, '記事の編集画面で今の' . implode( '・', $legacy ) . 'を確かめてから、もう一度［元に戻す］を押してください。' );
				}
				foreach ( (array) ( $pl['meta_after'] ?? array() ) as $mk => $mv ) {
					$st = self::meta_state( (int) $row->post_id, (string) $mk );
					if ( ! $st['exists'] || $st['value'] !== (string) $mv ) {
						$changed[] = $labels[ $mk ] ?? (string) $mk;
					}
				}
				if ( $changed && ! $force ) {
					return Errors::make( 'aiag_changed', '反映した後に、この記事の' . implode( '・', $changed ) . 'が変わっています。元に戻すと、その後の変更も消えます。', 409, 'それでもよければ、もう一度［元に戻す］を押して確かめてください。' );
				}
				$had = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
				kses_remove_filters();
				self::$internal = true;
				try {
					$r = wp_update_post( wp_slash( array( 'ID' => (int) $row->post_id, 'post_content' => (string) $row->before_content ) ), true );
				} finally {
					self::$internal = false;
					if ( $had ) {
						kses_init_filters();
					}
				}
				if ( is_wp_error( $r ) ) {
					return Errors::make( 'aiag_write_failed', '元に戻せませんでした：' . $r->get_error_message(), 500 );
				}
				// 題名・説明文も、直す前の状態に戻す（無かったものは消す。空だったものは空に）
				foreach ( (array) ( $pl['meta_before'] ?? array() ) as $mk => $mv ) {
					if ( 0 !== strpos( (string) $mk, 'rank_math_' ) ) {
						continue;
					}
					if ( ! self::meta_put( (int) $row->post_id, (string) $mk, self::meta_before_state( $mv ) ) ) {
						Logger::log( 'error', 'system', 'improve_revert_meta', 'post', (int) $row->post_id, $mk . ' を戻せませんでした（#' . (int) $row->id . '）' );
						return Errors::make( 'aiag_write_failed', '本文は戻しましたが、' . ( $labels[ $mk ] ?? $mk ) . 'を戻せませんでした。', 500, 'もう一度［元に戻す］を押すか、記事の編集画面で直してください。' );
					}
				}
				clean_post_cache( (int) $row->post_id );
				$wpdb->update( self::table(), array( 'status' => 'reverted', 'decided_by' => (int) $by, 'decided_at' => Db::now(), 'updated_at' => Db::now() ), array( 'id' => (int) $row->id ) );
				Logger::log( 'info', 'admin', 'improve_reverted', 'post', (int) $row->post_id, '改善を元に戻しました（#' . (int) $row->id . '）' );
				return array( 'id' => (int) $row->id, 'status' => 'reverted' );
			}
		);
	}

	/* ---------- 順位の比べ方 ---------- */

	public static function latest_day() {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(d) FROM %i', Db::t( 'gsc_days' ) ) ); // phpcs:ignore
	}

	/** ページの検索の数字（期間の合計）。 */
	public static function stats( $post_id, $from, $to ) {
		global $wpdb;
		$url = (string) get_permalink( $post_id );
		$r   = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(impressions) i, SUM(clicks) c, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM %i WHERE (post_id = %d OR page_hash = %s) AND d BETWEEN %s AND %s', Db::t( 'gsc_pages' ), $post_id, sha1( $url ), $from, $to ) ); // phpcs:ignore
		$days = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1 );
		$i    = (int) ( $r->i ?? 0 );
		return array(
			'from'      => $from,
			'to'        => $to,
			'impr'      => $i,
			'clicks'    => (int) ( $r->c ?? 0 ),
			'position'  => $i && null !== $r->p ? round( (float) $r->p, 1 ) : null,
			'impr_day'  => round( $i / $days, 1 ),
			'days'      => $days,
		);
	}

	/** 反映する前の14日（データがある最後の日まで。反映後と同じ長さ）。 */
	/** Search Console の日付（米国太平洋時間）での、その時刻の日。 */
	public static function gsc_date( $utc ) {
		$d = new \DateTime( (string) $utc, new \DateTimeZone( 'UTC' ) );
		$d->setTimezone( new \DateTimeZone( 'America/Los_Angeles' ) );
		return $d->format( 'Y-m-d' );
	}

	public static function stats_before( $post_id, $now ) {
		$day    = self::gsc_date( $now ); // 0.9.32：比べる期間は Search Console の日付で区切る
		$latest = self::latest_day();
		if ( '' === $latest ) {
			return null;
		}
		$to = min( $latest, gmdate( 'Y-m-d', strtotime( $day . ' -1 day' ) ) );
		// 0.9.32：反映後（14日）と同じ長さで比べる（前は28日の合計で、半分に減ったように見えていた）
		return self::stats( $post_id, gmdate( 'Y-m-d', strtotime( $to . ' -' . ( self::CHECK_DAYS - 1 ) . ' days' ) ), $to );
	}

	/** 14日たったものの順位を比べて記録する（データが届いていなければ待つ）。 */
	public static function check_due() {
		global $wpdb;
		$t      = self::table();
		$latest = self::latest_day();
		if ( '' === $latest ) {
			return;
		}
		// 0.9.34：見届けの途中（表示回数が少なく、28日・56日に延ばしているもの）も、期限が来たら確かめる
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'applied' AND (result IS NULL OR result LIKE %s) AND check_at <= %s LIMIT 50", $t, '%' . $wpdb->esc_like( '"next_days"' ) . '%', Db::now() ) ); // phpcs:ignore
		foreach ( (array) $rows as $row ) {
			$prev = json_decode( (string) $row->result, true );
			$days = is_array( $prev ) && ! empty( $prev['next_days'] ) ? (int) $prev['next_days'] : self::CHECK_DAYS;
			$day  = self::gsc_date( (string) $row->applied_at );
			$to   = gmdate( 'Y-m-d', strtotime( $day . ' +' . $days . ' days' ) );
			if ( $latest < $to ) {
				continue; // Search Console の数字は数日遅れて届く
			}
			$after = self::stats( (int) $row->post_id, gmdate( 'Y-m-d', strtotime( $day . ' +1 day' ) ), $to );
			$base  = json_decode( (string) $row->base, true );
			if ( $days !== self::CHECK_DAYS ) {
				// 延ばしたときは、反映する前も同じ長さで比べる（前の数字は残っているので、ここで数え直す）
				$bto  = gmdate( 'Y-m-d', strtotime( $day . ' -1 day' ) );
				$base = self::stats( (int) $row->post_id, gmdate( 'Y-m-d', strtotime( $bto . ' -' . ( $days - 1 ) . ' days' ) ), $bto );
			}
			$verdict = self::verdict( is_array( $base ) ? $base : null, $after );
			$next    = array_values( array_filter( self::EXTEND_DAYS, static function ( $d ) use ( $days ) { return $d > $days; } ) );
			if ( 'little' === $verdict && $next ) {
				// 表示回数が少ないので、まだ決めない。次の日数（28日 → 56日）まで延ばす
				$res = array( 'verdict' => 'measuring', 'next_days' => $next[0], 'after' => $after, 'checked_at' => Db::now(), 'note' => '表示回数が少ないので、見届けを' . $next[0] . '日に延ばしました。' );
				$wpdb->update( $t, array( 'result' => wp_json_encode( $res, JSON_UNESCAPED_UNICODE ), 'check_at' => gmdate( 'Y-m-d H:i:s', strtotime( (string) $row->applied_at . ' UTC' ) + $next[0] * DAY_IN_SECONDS ), 'updated_at' => Db::now() ), array( 'id' => (int) $row->id ) );
				continue;
			}
			$res = array( 'after' => $after, 'verdict' => $verdict, 'checked_at' => Db::now(), 'days' => $days );
			if ( $days !== self::CHECK_DAYS ) {
				$res['base'] = $base;
				$res['note'] = '表示回数が少なかったので、反映の前後' . $days . '日ずつで比べました。';
			} elseif ( is_array( $base ) && (int) ( $base['days'] ?? 28 ) !== (int) $after['days'] ) {
				$res['reference'] = true; // 前の版の記録（反映前28日）を、長さをならして比べた参考の結果
			}
			$wpdb->update( $t, array( 'result' => wp_json_encode( $res, JSON_UNESCAPED_UNICODE ), 'updated_at' => Db::now() ), array( 'id' => (int) $row->id ) );
		}
	}

	/** 0.9.32：比べるのに要る表示回数（各期間）。足りないときは EXTEND_DAYS まで延ばす。 */
	const MIN_IMPR = 100;

	/** 0.9.34：表示回数が少ないときに延ばす、見届けの日数（14日 → 28日 → 56日）。 */
	const EXTEND_DAYS = array( 28, 56 );

	/**
	 * up（上がってきた）/ more（表示が増えた）/ down（下がった）/ mixed（指標が分かれている）/ flat（大きな変化はまだ見えない）/ little（データ不足）/ no_data
	 * 0.9.32：表示回数が少ないのに、順位が1つ動いただけで「よくなった」にしない。
	 */
	public static function verdict( $base, $after ) {
		if ( ! $base || ( ! $base['impr'] && ! $after['impr'] ) ) {
			return 'no_data';
		}
		// 前の版の記録（反映前が28日）は、反映後の長さにならして比べる
		$bd = (int) ( $base['days'] ?? 28 );
		$ad = (int) ( $after['days'] ?? self::CHECK_DAYS );
		if ( $bd > 0 && $ad > 0 && $bd !== $ad ) {
			$base['impr']   = (int) round( (int) $base['impr'] * $ad / $bd );
			$base['clicks'] = (int) round( (int) ( $base['clicks'] ?? 0 ) * $ad / $bd );
		}
		if ( (int) $base['impr'] < self::MIN_IMPR || (int) $after['impr'] < self::MIN_IMPR ) {
			return 'little';
		}
		$bp  = $base['position'];
		$ap  = $after['position'];
		$pos = 0; // 1：よくなった／-1：下がった
		if ( null !== $bp && null !== $ap ) {
			$pos = ( $ap <= $bp - 2 ) ? 1 : ( ( $ap >= $bp + 2 ) ? -1 : 0 );
		}
		$di   = (int) $after['impr'] - (int) $base['impr'];
		$impr = ( $di >= 20 && $di >= 0.2 * (int) $base['impr'] ) ? 1 : ( ( -$di >= 20 && -$di >= 0.2 * (int) $base['impr'] ) ? -1 : 0 );
		$dc   = (int) ( $after['clicks'] ?? 0 ) - (int) ( $base['clicks'] ?? 0 );
		if ( 1 === $pos ) {
			return ( $dc < 0 && -$dc >= 3 ) ? 'mixed' : 'up';
		}
		if ( -1 === $pos ) {
			return ( 1 === $impr ) ? 'mixed' : 'down';
		}
		if ( 1 === $impr ) {
			return 'more';
		}
		if ( -1 === $impr ) {
			return 'down';
		}
		return 'flat';
	}

	const VERDICT_LABEL = array(
		'up'      => '上がってきた',
		'more'    => '表示が増えた',
		'down'    => '下がった',
		'mixed'   => '指標が分かれている',
		'flat'    => '大きな変化はまだ見えない',
		'little'  => 'データ不足（56日見ても表示回数が少ない）',
		'measuring' => '計測中（表示回数が少ないので、見届けを延ばしています）',
		'no_data' => '数字が足りない',
	);

	/* ---------- 一覧 ---------- */

	/**
	 * 0.9.32：ページの版（本文と、直すことがある SEO の題名・説明文）。案を出したとき・AIが読んだときの版と、書く直前に照合する。
	 * 同じリクエストの中のキャッシュではなく、データベースの今の値で作る。
	 */
	public static function page_hash( $post_id ) {
		return self::page_snapshot( $post_id )['hash'];
	}

	/** 本文と版を、同じ読み取りから作る（読んでいる間に変わっても、本文と版が食い違わない）。 */
	public static function page_snapshot( $post_id ) {
		$post_id = (int) $post_id;
		clean_post_cache( $post_id );
		wp_cache_delete( $post_id, 'post_meta' );
		$content = (string) get_post_field( 'post_content', $post_id );
		$parts   = array( $content );
		foreach ( array( 'rank_math_title', 'rank_math_description' ) as $k ) {
			$parts[] = metadata_exists( 'post', $post_id, $k ) ? '1:' . (string) get_post_meta( $post_id, $k, true ) : '0:';
		}
		return array( 'content' => $content, 'hash' => sha1( implode( "\0", $parts ) ) );
	}

	/** 0.9.32：案の版。状態か中身が変わると必ず変わる（同じ秒に変わっても見分けられる）。 */
	public static function ver( $r ) {
		return substr( sha1( (string) $r->status . '|' . (string) $r->payload . '|' . (string) $r->updated_at ), 0, 20 );
	}

	public static function row_out( $r ) {
		$pid    = (int) $r->post_id;
		$p      = json_decode( (string) $r->payload, true ) ?: array();
		$result = json_decode( (string) $r->result, true );
		return array(
			'id'          => (int) $r->id,
			'post_id'     => $pid,
			'post_title'  => html_entity_decode( (string) get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ),
			'post_type'   => (string) get_post_type( $pid ),
			'url'         => (string) get_permalink( $pid ),
			'edit_url'    => (string) get_edit_post_link( $pid, 'raw' ),
			'ai_post'     => self::is_ai_post( $pid ),
			'kind'        => (string) $r->kind,
			'status'      => (string) $r->status,
			'reason'      => (string) $r->reason,
			'payload'     => $p,
			'kind_label'  => 'advice' === $r->kind ? ( self::ADVICE_KINDS[ $p['kind'] ?? 'other' ] ?? 'その他' ) : 'H2を足す',
			'auto'        => 'applied' === $r->status && 0 === (int) $r->applied_by && 'h2' === $r->kind,
			'created'     => $r->created_at ? get_date_from_gmt( (string) $r->created_at, 'Y-m-d H:i' ) : '',
			'applied'     => $r->applied_at ? get_date_from_gmt( (string) $r->applied_at, 'Y-m-d H:i' ) : '',
			'check_on'    => $r->check_at ? get_date_from_gmt( (string) $r->check_at, 'Y-m-d' ) : '',
			'base'        => json_decode( (string) $r->base, true ),
			'result'      => $result,
			'verdict'     => $result['verdict'] ?? '',
			'verdict_label' => isset( $result['verdict'] ) ? ( self::VERDICT_LABEL[ $result['verdict'] ] ?? '' ) : '',
			'can_revert'  => 'applied' === $r->status && null !== $r->before_content,
			'ver'         => self::ver( $r ), // 0.9.32：画面で見た案の版（押したときに、案が変わっていないか確かめる）
			'legacy'      => in_array( (string) $r->status, array( 'proposed', 'fix_requested' ), true ) && 2 !== (int) ( $p['hash_v'] ?? 0 ), // 更新前に出た案（今の中身を一度確かめてから）
		);
	}

	/**
	 * @param string $status 空ならすべて
	 */
	public static function list_items( $status = '', $post_id = 0, $limit = 200 ) {
		global $wpdb;
		self::check_due();
		$t     = self::table();
		$where = '1=1';
		$args  = array();
		if ( '' !== $status ) {
			$where .= ' AND status = %s';
			$args[] = $status;
		}
		if ( $post_id ) {
			$where .= ' AND post_id = %d';
			$args[] = (int) $post_id;
		}
		$args[] = (int) $limit;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id DESC LIMIT %d", array_merge( array( $t ), $args ) ) ); // phpcs:ignore
		return array_map( array( __CLASS__, 'row_out' ), (array) $rows );
	}

	/** AIが改善する記事を選ぶための一覧（公開中の投稿・固定ページ）。 */
	public static function candidates() {
		global $wpdb;
		Gsc::relink(); // 0.9.33：記事の番号が分からなかった URL を結び付ける（1日1回）
		$latest = self::latest_day();
		$gsc    = array();
		if ( '' !== $latest ) {
			$from = gmdate( 'Y-m-d', strtotime( $latest . ' -89 days' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, SUM(impressions) i, SUM(clicks) c, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM %i WHERE post_id > 0 AND d BETWEEN %s AND %s GROUP BY post_id ORDER BY i DESC LIMIT 2000', Db::t( 'gsc_pages' ), $from, $latest ) ) as $g ) { // phpcs:ignore
				$gsc[ (int) $g->post_id ] = $g;
			}
		}
		// 0.9.33：検索に出ている記事（表示の多い順に300本）を先に入れ、残りを新しい記事で埋める（記事がとても多いサイトでも、表示の多い記事が候補から漏れない）
		$ids = array();
		foreach ( array_slice( array_keys( $gsc ), 0, 300 ) as $gid ) {
			if ( self::target_ok( $gid ) ) {
				$ids[] = (int) $gid;
			}
		}
		$newest = get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'numberposts' => 500, 'fields' => 'ids', 'has_password' => false, 'orderby' => 'ID', 'order' => 'DESC' ) );
		foreach ( $newest as $nid ) {
			if ( count( $ids ) >= 500 ) {
				break;
			}
			if ( ! in_array( (int) $nid, $ids, true ) ) {
				$ids[] = (int) $nid;
			}
		}
		$t    = self::table();
		$last = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, MAX(applied_at) a, SUM(status = 'proposed') o FROM %i WHERE kind = 'h2' GROUP BY post_id", $t ) ) as $x ) { // phpcs:ignore
			$last[ (int) $x->post_id ] = $x;
		}
		$out = array();
		foreach ( $ids as $id ) {
			$c      = (string) get_post_field( 'post_content', $id );
			$g      = $gsc[ $id ] ?? null;
			$l      = $last[ $id ] ?? null;
			$out[]  = array(
				'post_id'      => (int) $id,
				'type'         => get_post_type( $id ),
				'title'        => html_entity_decode( (string) get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
				'url'          => (string) get_permalink( $id ),
				'ai_post'      => self::is_ai_post( $id ),
				'h2'           => preg_match_all( '#<h2\b#i', self::mask_html( $c ) ),
				'chars'        => Text::length( $c ),
				'impr_90d'     => $g ? (int) $g->i : 0,
				'clicks_90d'   => $g ? (int) $g->c : 0,
				'position_90d' => $g && null !== $g->p ? round( (float) $g->p, 1 ) : null,
				'last_h2_added' => $l && $l->a ? get_date_from_gmt( (string) $l->a, 'Y-m-d' ) : '',
				'h2_open'      => $l ? (int) $l->o > 0 : false,
				'auto_apply'   => self::writer() && self::is_ai_post( $id ) && 'on' === Settings::get( 'improve_auto' ) && ! Protect::is_on( $id ),
				'protected'    => Protect::is_on( $id ),       // 0.9.32：守るページ（中身は変えない。外からリンクで支える）
				'protect_review' => Protect::in_review( $id ), // 10位以下に下がった守るページ（小さな直しを1つだけ）
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return array( $b['impr_90d'], $b['post_id'] ) <=> array( $a['impr_90d'], $a['post_id'] );
			}
		);
		$targets = Targets::all( 30 );
		// 0.9.34：プラグインが数字だけで出せる「直す候補の理由」（AI がいなくても出せるもの）
		$why  = self::number_reasons( $targets, $latest );
		foreach ( $out as $i => $it ) {
			$out[ $i ]['reasons'] = $why['reasons'][ $it['post_id'] ] ?? array();
			$out[ $i ]['skip']    = $why['skip'][ $it['post_id'] ] ?? '';
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$ra = ( $a['reasons'] && '' === $a['skip'] ) ? 0 : 1;
				$rb = ( $b['reasons'] && '' === $b['skip'] ) ? 0 : 1;
				return array( $ra, $b['impr_90d'], $b['post_id'] ) <=> array( $rb, $a['impr_90d'], $a['post_id'] );
			}
		);
		return array(
			'targets'        => $targets,
			'reasons_hint'   => 'reasons は、プラグインが数字だけで見つけた「直す候補の理由」。skip が空でない記事は、今は直さない（理由が skip）。reasons のある記事から、本文を読んで、直す場所・理由・見込みを書く。',
			'targets_hint'   => Targets::hint( count( $targets ) ),
			'items' => $out,
			'gsc_latest_day' => $latest,
			'hint'  => self::writer()
				? 'H2を足すのは、検索に出ているのに順位が11〜30位の記事、文字数が少ない記事、H2が少ない記事から。ログイン・登録・購入手続きのページは対象外。auto_apply が true の記事（AIが作った記事）はH2がすぐ反映される。それ以外は管理者の確認を待つ。誤字・言い回し・古い情報は advice に「どこを・どう直すか」を書き、本文からそのまま写した find と直した replace を付ける。'
				: '見出しを足す案を出すのは、検索に出ているのに順位が11〜30位の記事、文字数が少ない記事、H2が少ない記事から。ログイン・登録・購入手続きのページは対象外。案は sections（heading と aim）・target_chars・plan で出し、本文（body）は書かない。誤字・言い回し・古い情報は advice に where・problem・suggestion で「どこを・どう直すか」を書く。案は管理者が見て判断する。',
		);
	}

	/**
	 * 0.9.34：数字から出す直す候補の理由（設計書 3-2）。
	 *
	 * @return array{reasons:array<int,string[]>,skip:array<int,string>}
	 */
	public static function number_reasons( array $targets, $latest ) {
		global $wpdb;
		$reasons = array();
		$skip    = array();
		if ( '' === (string) $latest ) {
			return compact( 'reasons', 'skip' );
		}
		// 上げたいキーワードで、このページが11〜20位
		foreach ( $targets as $tg ) {
			$pos = null !== $tg['position_7d'] ? $tg['position_7d'] : $tg['position_28d'];
			if ( $tg['page_post_id'] && null !== $pos && $pos >= 11 && $pos <= 20 ) {
				$reasons[ (int) $tg['page_post_id'] ][] = '上げたいキーワード「' . $tg['term'] . '」で ' . $pos . '位（あと少しで1ページ目）';
			}
		}
		// 表示回数が十分あり、前の28日よりクリック率が下がった
		$to   = (string) $latest;
		$from = gmdate( 'Y-m-d', strtotime( $to . ' -27 days' ) );
		$pto  = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
		$pfr  = gmdate( 'Y-m-d', strtotime( $pto . ' -27 days' ) );
		$q    = 'SELECT post_id, SUM(impressions) i, SUM(clicks) c FROM %i WHERE post_id > 0 AND d BETWEEN %s AND %s GROUP BY post_id';
		$tp   = Db::t( 'gsc_pages' );
		$now  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $q, $tp, $from, $to ) ) as $r ) { // phpcs:ignore
			$now[ (int) $r->post_id ] = $r;
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $q, $tp, $pfr, $pto ) ) as $r ) { // phpcs:ignore
			$id = (int) $r->post_id;
			if ( ! isset( $now[ $id ] ) || (int) $now[ $id ]->i < 200 || (int) $r->i < 200 ) {
				continue;
			}
			$c1 = (int) $now[ $id ]->c / max( 1, (int) $now[ $id ]->i );
			$c0 = (int) $r->c / max( 1, (int) $r->i );
			if ( $c0 > 0 && $c1 < $c0 * 0.7 ) {
				$reasons[ $id ][] = 'クリック率が前の28日より下がった（' . round( $c0 * 100, 1 ) . '% → ' . round( $c1 * 100, 1 ) . '%）。題名・説明文を見直す候補';
			}
		}
		// 直したが、見届けで変化が見えない
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, result FROM %i WHERE status = 'applied' AND result IS NOT NULL ORDER BY id DESC LIMIT 300", self::table() ) ) as $r ) { // phpcs:ignore
			$res = json_decode( (string) $r->result, true );
			if ( is_array( $res ) && 'flat' === ( $res['verdict'] ?? '' ) ) {
				$reasons[ (int) $r->post_id ][] = '前に直したが、まだ大きな変化が見えない（内容・リンク・検索の意図を見直す候補）';
			}
		}
		// 今は直さないもの
		$min = self::min_age_days();
		$t   = self::table();
		foreach ( array_keys( $reasons ) as $id ) {
			$reasons[ $id ] = array_values( array_unique( $reasons[ $id ] ) );
			if ( Protect::is_on( $id ) && ! Protect::in_review( $id ) ) {
				$skip[ $id ] = '守るページ（中身は変えず、外からリンクで支える）';
			} elseif ( self::age_days( $id ) < $min ) {
				$skip[ $id ] = '公開から' . $min . '日たっていない';
			} elseif ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_id = %d AND status IN ('proposed','fix_requested')", $t, $id ) ) ) { // phpcs:ignore
				$skip[ $id ] = 'もう確認待ちの案がある';
			} else {
				$last = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(applied_at) FROM %i WHERE post_id = %d AND status = 'applied'", $t, $id ) ); // phpcs:ignore
				if ( '' !== $last && strtotime( $last . ' UTC' ) > time() - 28 * DAY_IN_SECONDS ) {
					$skip[ $id ] = '前に直してから28日たっていない（' . get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( $last . ' UTC' ) + 28 * DAY_IN_SECONDS ), 'n月j日' ) . 'から直せます）';
				}
			}
		}
		return compact( 'reasons', 'skip' );
	}

	/** 0.9.34：管理画面に出す、数字から見た直す候補（理由つき・10件まで）。 */
	public static function number_candidates( $targets = null ) {
		$why = self::number_reasons( null === $targets ? Targets::all( 30 ) : $targets, self::latest_day() );
		$out = array();
		foreach ( $why['reasons'] as $id => $rs ) {
			if ( ! self::target_ok( $id ) ) {
				continue;
			}
			$out[] = array( 'post_id' => (int) $id, 'title' => html_entity_decode( (string) get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), 'url' => (string) get_permalink( $id ), 'reasons' => $rs, 'skip' => $why['skip'][ $id ] ?? '' );
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return array( '' === $a['skip'] ? 0 : 1, -count( $a['reasons'] ) ) <=> array( '' === $b['skip'] ? 0 : 1, -count( $b['reasons'] ) );
			}
		);
		return array_slice( $out, 0, 10 );
	}

	/** 改善のために記事1本を読む（本文・見出し・検索語）。 */
	public static function post_for_agent( $post_id ) {
		global $wpdb;
		if ( ! self::target_ok( $post_id ) ) {
			return Errors::make( 'aiag_not_found', '公開中の投稿・固定ページが見つかりません。', 404 );
		}
		$snap    = self::page_snapshot( $post_id ); // 本文と版を同じ読み取りから
		$c       = $snap['content'];
		$latest  = self::latest_day();
		$queries = array();
		if ( '' !== $latest ) {
			$queries = $wpdb->get_results( $wpdb->prepare( 'SELECT MAX(query) query, SUM(impressions) impr, SUM(clicks) clicks, ROUND(SUM(position*impressions)/NULLIF(SUM(impressions),0),1) position FROM %i WHERE (post_id = %d OR page_hash = %s) AND d BETWEEN %s AND %s GROUP BY query_hash ORDER BY impr DESC LIMIT 30', Db::t( 'gsc_daily' ), $post_id, sha1( (string) get_permalink( $post_id ) ), gmdate( 'Y-m-d', strtotime( $latest . ' -89 days' ) ), $latest ), ARRAY_A ); // phpcs:ignore
		}
		return array(
			'post_id'   => (int) $post_id,
			'type'      => get_post_type( $post_id ),
			'title'     => html_entity_decode( (string) get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
			'url'       => (string) get_permalink( $post_id ),
			'ai_post'   => self::is_ai_post( $post_id ),
			'auto_apply' => self::writer() && self::is_ai_post( $post_id ) && 'on' === Settings::get( 'improve_auto' ),
			'content'   => $c,
			'page_hash' => $snap['hash'], // 0.9.32：直す（POST /improve/{id}/fix）ときに base_hash として送る
			'headings'  => self::headings( $c ),
			'layout'    => self::layout( $c ),
			'chars'     => Text::length( $c ),
			'queries_90d' => $queries,
			'stats_28d' => '' === $latest ? null : self::stats( $post_id, gmdate( 'Y-m-d', strtotime( $latest . ' -27 days' ) ), $latest ),
			'history'   => self::list_items( '', $post_id, 20 ),
			'can_add_h2' => null === self::h2_blocked( $post_id ),
		);
	}
}
