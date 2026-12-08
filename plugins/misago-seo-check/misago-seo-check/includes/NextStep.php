<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 0.9.34：「次にすること」を、いつもの1週間の流れにそって1つだけ決める（ホーム・今日の頼み文・GET /context で同じもの）。
 *
 * 上から順に確かめて、当てはまった1つだけを出す。どれも「やること・なぜ・ボタン・終わったら次に出ること」をそろえる。
 *   1 最初の設定がまだ（AI が正しく動くのに要る項目だけ）
 *   2 方向性が決まっていない（直販版）
 *   3 検索の数字が古い（最後の取り込みから3日以上）
 *   4 確認待ちの記事・改善案がある
 *   5 反映から14日たった改善の結果が出た
 *   6 上げたいキーワードが選ばれていない
 *   7 次の7日間の記事が足りない（直販版）
 *   8 今週の改善がまだ
 *   9 全部済み → やることが少ない日の作業（Routine）か、「今日はすることがありません」
 * 直販版は aiag_next_steps で 2・4・7 を足す（4 は aiag_review_counts で記事の数を足す）。
 */
final class NextStep {

	/** 検索の数字を「古い」とする、最後の取り込みからの日数。 */
	const STALE_DAYS = 3;

	/** AI が正しく動くのに要る設定（これがまだなら、ほかより先に出す）。直販版はライセンスを足す。 */
	public static function essential_keys() {
		return (array) apply_filters( 'aiag_setup_essential', array( 'ai_connect', 'site_public', 'profile', 'keywords', 'sitekit_install', 'sitekit_gsc' ) );
	}

	/* ---------- 検索の数字の古さ ---------- */

	/**
	 * 検索の数字がいつまでのものか。
	 *
	 * @return array{state:string,last_day:string,days:int|null,import_days:int|null,stale:bool,label:string,import_url:string}
	 */
	public static function freshness() {
		$out = array(
			'state'       => 'none',
			'last_day'    => '',
			'days'        => null,
			'import_days' => null,
			'stale'       => false,
			'label'       => '',
			'import_url'  => admin_url( 'admin.php?page=aiag&tab=rankings&autoimport=1' ),
		);
		if ( ! Gsc::available() ) {
			$out['label'] = '検索の数字：まだつながっていません（Site Kit の Search Console）';
			return $out;
		}
		global $wpdb;
		$t    = Db::t( 'gsc_days' );
		$last = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(d) FROM %i WHERE status IN ('ok','partial','empty')", $t ) );
		$imp  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(fetched_at) FROM %i WHERE status IN ('ok','partial','empty')", $t ) ); // 取り込めなかった日（failed）は数えない
		if ( '' === $last ) {
			$out['state'] = 'never';
			$out['stale'] = true;
			$out['label'] = '検索の数字：まだ取り込んでいません';
			return $out;
		}
		if ( ! Gsc::imported() ) {
			// 取り込んだが、まだ数字が無い（Search Console に登録したばかりのサイト）
			$out['import_days'] = $imp ? max( 0, (int) floor( ( time() - strtotime( $imp . ' UTC' ) ) / DAY_IN_SECONDS ) ) : null;
			$out['state']       = 'empty';
			$out['stale']       = null === $out['import_days'] || $out['import_days'] >= self::STALE_DAYS;
			$out['label']       = '検索の数字：まだ届いていません（登録したばかりのサイトは、数日かかります）';
			return $out;
		}
		$today              = wp_date( 'Y-m-d' );
		$out['state']       = 'ok';
		$out['last_day']    = $last;
		$out['days']        = max( 0, (int) round( ( strtotime( $today . ' 00:00:00 UTC' ) - strtotime( $last . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS ) );
		$out['import_days'] = $imp ? max( 0, (int) floor( ( time() - strtotime( $imp . ' UTC' ) ) / DAY_IN_SECONDS ) ) : null;
		$out['stale']       = null === $out['import_days'] || $out['import_days'] >= self::STALE_DAYS;
		$out['label']       = '検索の数字：' . self::md( $last ) . 'まで（' . $out['days'] . '日前）';
		if ( $out['stale'] ) {
			$out['state'] = 'stale';
		}
		return $out;
	}

	/** 「11月6日」の形。 */
	public static function md( $ymd ) {
		$ts = strtotime( (string) $ymd . ' 00:00:00 UTC' );
		return $ts ? gmdate( 'n', $ts ) . '月' . gmdate( 'j', $ts ) . '日' : (string) $ymd;
	}

	/**
	 * 数字の古さを1行で（ホーム・検索順位・改善の画面の上）。古ければ取り込みのボタンを横に。
	 *
	 * @param bool $here 検索順位の画面（ボタンでその場の取り込みを始める）
	 */
	public static function freshness_bar( $here = false ) {
		$f = self::freshness();
		if ( 'none' === $f['state'] ) {
			return;
		}
		$cls = $f['stale'] ? 'aiag-fresh stale' : 'aiag-fresh';
		echo '<p class="' . esc_attr( $cls ) . '"><span class="dashicons dashicons-' . ( $f['stale'] ? 'warning' : 'calendar-alt' ) . '" aria-hidden="true"></span> ' . esc_html( $f['label'] );
		if ( $f['stale'] ) {
			$why = 'never' === $f['state'] ? '取り込むと、順位と改善の候補が出ます。' : '順位が変わっているかもしれないので、取り込み直してください（古い数字で直すと、的外れになります）。';
			echo '　<span>' . esc_html( $why ) . '</span> ';
			if ( $here ) {
				echo '<button type="button" class="button button-primary" onclick="var b=document.getElementById(\'gsc-import\');if(b){b.scrollIntoView({block:\'center\'});b.click();}">' . esc_html( 'Search Console の数字を取り込む' ) . '</button>';
			} else {
				echo '<a class="button button-primary" href="' . esc_url( $f['import_url'] ) . '">' . esc_html( 'Search Console の数字を取り込む' ) . '</a>';
			}
		}
		echo '</p>';
	}

	/* ---------- 数 ---------- */

	/** 確認待ちの数（無料版は改善案。直販版が記事を足す）。 */
	public static function review_counts() {
		global $wpdb;
		$imp = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'proposed'", Improve::table() ) ); // phpcs:ignore
		return (array) apply_filters( 'aiag_review_counts', array( 'improve' => $imp ) );
	}

	/** 反映した改善で、結果（順位の比べ）が出て、まだ見ていない数。 */
	public static function new_results() {
		global $wpdb;
		Improve::check_due();
		$seen = (string) get_option( 'aiag_results_seen', '' );
		$sql  = "SELECT COUNT(*) FROM %i WHERE status = 'applied' AND result IS NOT NULL AND result NOT LIKE %s";
		$like = '%' . $wpdb->esc_like( '"next_days"' ) . '%';
		if ( '' !== $seen ) {
			return (int) $wpdb->get_var( $wpdb->prepare( $sql . ' AND updated_at > %s', Improve::table(), $like, $seen ) ); // phpcs:ignore
		}
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, Improve::table(), $like ) ); // phpcs:ignore
	}

	/** 結果を見た（「改善」の［反映済み］を開いた）。 */
	public static function mark_results_seen() {
		update_option( 'aiag_results_seen', Db::now(), false );
	}

	/** 直近7日に改善案を出したか（今週の改善が済んだか）。 */
	public static function improved_this_week() {
		global $wpdb;
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', Improve::table(), gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		if ( $n > 0 ) {
			return true;
		}
		$last = Routine::last( 'improve' );
		if ( '' !== $last && $last >= wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS ) ) {
			return true;
		}
		return ! self::has_improvable(); // 直せるページが1つも無いときは、毎日「改善」を出さない
	}

	/** 今、改善案を出せるページがあるか（上げたいキーワードのページ・数字から見た候補）。 */
	public static function has_improvable() {
		foreach ( Targets::all( 30 ) as $tg ) {
			$pid = (int) $tg['page_post_id'];
			if ( ! $pid ) {
				return true; // まだページが無い言葉は、記事で上げる（改善の相談はできる）
			}
			if ( $tg['page_ready'] && ( ! Protect::is_on( $pid ) || Protect::in_review( $pid ) ) && empty( $tg['proposals']['proposed'] ) && empty( $tg['proposals']['fix_requested'] ) ) {
				return true;
			}
		}
		foreach ( Improve::number_candidates() as $c ) {
			if ( '' === $c['skip'] ) {
				return true;
			}
		}
		return false;
	}

	/* ---------- 次にすること ---------- */

	/**
	 * 1つの「次にすること」の形。
	 *
	 * @param int    $order  順（小さいほど先）
	 * @param string $code   AI が見分ける名前
	 * @param string $title  やること（管理者に向けた1文）
	 * @param string $why    なぜ（画面に出す）
	 * @param string $button ボタンの文字
	 * @param string $url    ボタンの行き先（'copy' なら今日の頼み文をコピー）
	 * @param string $after  終わったら次に出ること
	 * @param string $who    admin（管理者がする）か ai（AI に頼む）
	 * @param string $ask    AI への頼み（今日の頼み文の「今日やること」）
	 */
	public static function step( $order, $code, $title, $why, $button, $url, $after, $who = 'admin', $ask = '' ) {
		return compact( 'order', 'code', 'title', 'why', 'button', 'url', 'after', 'who', 'ask' );
	}

	/** 候補を全部（当てはまるものだけ）。 */
	public static function candidates() {
		$steps = array();
		$aiag  = admin_url( 'admin.php?page=aiag' );

		// 1 最初の設定（AI が正しく動くのに要る項目）
		$st  = Setup::status();
		$ess = self::essential_keys();
		foreach ( $st['items'] as $it ) {
			if ( ! $it['done'] && in_array( $it['key'], $ess, true ) ) {
				$steps[] = self::step(
					10,
					'setup_' . $it['key'],
					'設定の次の1項目：「' . $it['title'] . '」',
					'これが済まないと、AI が正しく動きません。' . ( $it['why'] ? $it['why'] : '' ),
					'AI' === $it['who'] ? 'AI に頼む文をコピーする' : '「はじめに」で続きをする',
					'AI' === $it['who'] ? 'copy' : $aiag . '&tab=start&next=1',
					'済むと、次の設定（全部済めば、次の作業）が出ます。',
					'AI' === $it['who'] ? 'ai' : 'admin',
					'AI' === $it['who']
						? '設定の「' . $it['title'] . '」（' . $it['key'] . '）をしてください。GET /setup の手順（steps）のとおりに進め、終わったら内容を私に見せて OK をもらってから保存してください。'
						: '設定の「' . $it['title'] . '」（' . $it['key'] . '）を、私が1つずつできるように案内してください。GET /setup の手順（steps）を見て、1回に1つだけ、どの画面のどこを押すかを書いてください。'
				);
				break;
			}
		}

		// 3 検索の数字が古い
		$f = self::freshness();
		if ( $f['stale'] && 'none' !== $f['state'] ) {
			$steps[] = self::step(
				30,
				'data_stale',
				'never' === $f['state'] ? 'Search Console の数字を取り込む（はじめて）' : 'Search Console の数字を取り込む（最後は' . self::md( $f['last_day'] ) . 'までの数字・' . $f['days'] . '日前）',
				'never' === $f['state'] ? '取り込むと、今の順位と、直すとよいページが分かります。' : '順位が変わっているかもしれません。古い数字で直すと、的外れになります。',
				'Search Console の数字を取り込む',
				$f['import_url'],
				'取り込みが終わると、次の作業が出ます。',
				'admin',
				'検索の数字が古いので、私が取り込めるように案内してください（「MISAGO SEO」→「調べる・なおす」→「検索順位」タブの［Search Console から取り込む］）。私が「取り込んだ」と書いたら、順位の動きを短く報告してください。'
			);
		}

		// 4 確認待ち
		$rc  = self::review_counts();
		$sum = array_sum( array_map( 'intval', $rc ) );
		if ( $sum > 0 ) {
			$parts = array();
			if ( ! empty( $rc['drafts'] ) ) {
				$parts[] = '記事' . (int) $rc['drafts'] . '本';
			}
			if ( ! empty( $rc['improve'] ) ) {
				$parts[] = '改善案' . (int) $rc['improve'] . '件';
			}
			$tab     = ! empty( $rc['improve'] ) ? 'improve' : 'posts';
			$steps[] = self::step(
				40,
				'review',
				'確かめる：' . implode( '・', $parts ),
				'あなたが［承認］（［反映する］）しないと、公開されません・記事に反映されません。',
				'確かめる',
				$aiag . '&tab=' . $tab,
				'全部確かめると、次の作業が出ます。',
				'admin',
				'私の確認待ち（' . implode( '・', $parts ) . '）があります。どこを開いて何を押すかを、1つだけ短く案内してください。私が「確かめた」と書いたら、次へ進んでください。'
			);
		}

		// 5 結果が出た改善
		$nr = self::new_results();
		if ( $nr > 0 ) {
			$steps[] = self::step(
				50,
				'results',
				'直した結果を見る：' . $nr . '件（反映から14日以上たちました）',
				'効いたかを確かめて、次の手（続ける・別の手）を決めます。',
				'結果を見る',
				$aiag . '&tab=improve&f=applied&_aiag_seen=' . wp_create_nonce( 'aiag_results_seen' ),
				'見ると、次の作業が出ます。',
				'admin',
				'反映した改善の結果（GET /improve?status=applied の result）を読んで、効いたもの・変化が見えないものを短く報告し、次の手を1つずつ提案してください。'
			);
		}

		// 6 上げたいキーワード
		if ( Gsc::imported() && ! Setup::has_targets() ) {
			$steps[] = self::step(
				60,
				'targets',
				'上げたいキーワードを選ぶ（「検索順位」の表で［目標］［重要］を押す）',
				'選ばないと、AI が何を上げればよいか分かりません。',
				'検索順位を開く',
				$aiag . '&tab=rankings',
				'選ぶと、AI に改善と記事を頼めるようになります。',
				'admin',
				'上げたいキーワードがまだ選ばれていません。検索順位の表（GET /improve/targets・GET /rankings）を見て、目標にするとよい言葉を3〜5個、理由をつけて私に見せてください。私が「MISAGO SEO」→「調べる・なおす」→「検索順位」タブで［目標］を押せるように、1つずつ案内してください。'
			);
		}

		// 8 今週の改善
		if ( Gsc::imported() && Setup::has_targets() && ! self::improved_this_week() ) {
			$steps[] = self::step(
				80,
				'improve',
				'AI に今週の改善を頼む',
				'書いた記事・前からある記事の順位を上げるためです。',
				'AI に頼む文をコピーする',
				'copy',
				'AI が案を出したら、「改善」タブで確かめます。',
				'ai',
				'上げたいキーワードの改善案を出してください。「AIへの説明」の「改善の進め方」のとおりに、上から順に（［重要］→ 圏外 → 51位以下 → 21〜50位 → 11〜20位 → 4〜10位）、1日3ページまで、H2 を足す案を出してください。公開から28日たっていないページと、守るページ（1〜9位）は直さないでください。直せるページが1つも無いときは、その理由を教えて、POST /handoff に "routine":"improve" を付けて残してください（今週の改善は済み、になります）。'
			);
		}

		$steps = (array) apply_filters( 'aiag_next_steps', $steps );
		usort(
			$steps,
			static function ( $a, $b ) {
				return (int) $a['order'] <=> (int) $b['order'];
			}
		);
		return $steps;
	}

	/**
	 * 次にすること（1つ）と、ほかの仕事の数。
	 *
	 * @return array{next_action:array,pending_actions:array,data_as_of:string,freshness:array}
	 */
	public static function get() {
		$pending = array();
		$rc      = self::review_counts();
		$sum     = array_sum( array_map( 'intval', $rc ) );
		if ( $sum ) {
			$pending['review'] = $sum;
		}
		$miss = count( (array) get_option( 'aiag_change_record_missing', array() ) );
		if ( $miss ) {
			$pending['record_missing'] = $miss;
		}
		$fresh = self::freshness();
		$pack  = static function ( $a ) use ( $pending, $fresh ) {
			$a['message'] = $a['title'] . ( '' !== $a['why'] ? '（' . $a['why'] . '）' : '' );
			return array(
				'next_action'     => $a,
				'pending_actions' => $pending,
				'data_as_of'      => Improve::latest_day(),
				'freshness'       => $fresh,
			);
		};
		$work = admin_url( 'admin.php?page=aiag-work' );
		$c    = Control::fresh();
		if ( ! empty( $c['kill'] ) ) {
			return $pack( self::step( 0, 'stopped', 'AI の作業を止めています', '再開するまで、AI は書き込めません。', 'AI を再開する（画面の上の赤いボタン）', $work, '再開すると、次の作業が出ます。' ) );
		}
		global $wpdb;
		$failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'needs_review' AND updated_at >= %s", Db::t( 'requests' ), gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		if ( $failed ) {
			return $pack( self::step( 1, 'problem', '保存できなかった作業が ' . $failed . '件あります', '同じ作業をやり直す前に、何が起きたかを確かめます。', '作業の画面を開く', $work, '確かめると、次の作業が出ます。', 'admin', '保存できなかった作業（needs_review）があります。作業画面の記録で何が起きたかを確かめ、私に短く伝えてください。やり直すときは同じ Idempotency-Key で送ってください。' ) );
		}
		$list = self::candidates();
		if ( $list ) {
			return $pack( $list[0] );
		}
		// 9 全部済み
		$r    = Routine::pick();
		$next = Routine::next_due();
		if ( $r ) {
			return $pack( self::step( 90, 'routine_' . $r['key'], '今週の作業は終わりです。今日は「' . $r['label'] . '」をします', $r['why'] . '。', 'AI に頼む文をコピーする', 'copy', '終わると、次の日の作業が出ます。', 'ai', $r['ask'] ) );
		}
		$when = $next ? self::md( $next['date'] ) . 'に「' . $next['label'] . '」をします' : '数日後に、検索の数字を取り込みます';
		return $pack( self::step( 99, 'idle', '今日はすることがありません。次は' . $when, '待つことも作業のうちです（検索の数字は数日おくれて届きます）。', '', '', '', 'admin', '今日はすることがありません。そう私に伝えて終わってください（無理に作業を作らないでください）。' ) );
	}
}
