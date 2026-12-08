<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 0.9.34：やることが少ない日の作業（毎日開いても、することがある）。
 *
 * 「次にすること」の1〜8が全部済んでいる日に、前にやった日がいちばん古いものを1つ選ぶ。
 * どの作業も、書き換えは管理者の確認のあと。AI は終わったら POST /handoff に routine（作業の名前）を付けて残す。
 * どれをいつやったかは、作業メモとは別に、作業ごとの最後の日として覚える。
 */
final class Routine {

	const OPTION = 'aiag_routine_last';

	/** 作業の一覧（key => [間隔の日数, 名前, 何のためか, AI への頼み]）。直販版が足す。 */
	public static function all() {
		$list = array(
			'daily_compare'  => array( 1, '検索の数字を取り込み、昨日と比べる', '大きく動いた言葉・ページに早く気づいて手を打つため', '私に「MISAGO SEO」→「調べる・なおす」→「検索順位」タブの［Search Console から取り込む］を押してもらってから（押す前に頼んでください）、GET /rankings と GET /improve/targets で、昨日と比べて大きく動いた言葉・ページを短く報告してください。手を打つとよいものがあれば、案を1つだけ出してください（書き換えは私の OK のあと）。' ),
			'new_queries'    => array( 1, '新しく出始めた言葉を見る', '思っていなかった言葉で来る人を逃さないため', 'このサイトが検索に出始めた新しい言葉（GET /rankings の、まだ登録していない言葉）を見て、キーワード表に足すとよいものを、どの段のどこに入れるか（上の段の言葉は書かない決まり）とあわせて私に見せてください。私が OK したものだけ登録してください。' ),
			'weekly_targets' => array( 7, '上げたいキーワードの見直し', '力を入れる言葉を、今の順位に合わせて入れ替えるため', '上げたいキーワード（GET /improve/targets）の順位の動きを見て、もう上がった言葉・関係のない言葉を整理し、次に上げるとよい言葉を3つまで、理由をつけて私に見せてください。私が「MISAGO SEO」→「調べる・なおす」→「検索順位」タブで［目標］［重要］を押せるように、1つずつ案内してください。' ),
			'protect_check'  => array( 7, '守るページの確認', '1〜9位から落ちたページを、早めに支える・小さく直すため', '守るページ（GET /context の protected_pages）が1〜9位から落ちていないかを確かめて、短く報告してください。落ちたページ（in_review が true）があれば、理由の見立てと小さな直しを1つだけ提案してください（書き換えは私の OK のあと）。' ),
			'ctr_titles'     => array( 7, '表示は多いのにクリックが少ないページの、題名・説明文の直し案', '同じ順位のままでも、来る人を増やせるため', '表示回数は多いのにクリックが少ないページ（GET /rankings のページの表）を3つまで選び、検索した人の目的に合う題名・説明文の直し案を POST /improve の advice（kind：meta）で出してください。守るページは直さないでください。' ),
			'link_gaps'      => array( 7, '上げたいページへのリンクを足す案', '大事なページに力を集めるため', '上げたいページ（GET /context の site.targets と target_links）へのリンクが足りない記事を探し、リンクを足す案を POST /improve の advice（kind：link）で3件まで出してください。守るページは直さないでください。' ),
			'stale_info'     => array( 30, '古い情報（料金・版・日付）が残っている記事の点検', 'まちがった情報で信頼を落とさないため', '料金・版・日付など、古くなりやすい情報が残っている記事を探し、「どこを・どう直すか」の案を POST /improve の advice（kind：fact）で出してください。正しい今の情報が分からないところは、直さずに私に質問してください。' ),
			'kw_cleanup'     => array( 30, 'キーワード表の大掃除と、方向性の見直しが要るか', '表を使いやすく保つため', 'キーワード表（GET /keywords）の、ずっと表示0の言葉・重なっている言葉（空白だけ違う・意味が同じ）・上の段の言葉をくり返している言葉を一覧にして、整理の案を私に見せてください（消す・直すのは私が「記事の提案」→「キーワード」タブでします）。方向性の見直しが要りそうなら、その理由も短く書いてください。' ),
		);
		return (array) apply_filters( 'aiag_routines', $list );
	}

	/** 作業ごとの最後の日（サイトの日付 Y-m-d）。 */
	public static function lasts() {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function last( $key ) {
		$l = self::lasts();
		return (string) ( $l[ $key ] ?? '' );
	}

	/** 済んだ日を記録する（作業の名前が一覧に無ければ、improve などの決まった名前だけ受ける）。 */
	public static function mark( $keys ) {
		$all  = self::all();
		$l    = self::lasts();
		$done = array();
		foreach ( (array) $keys as $k ) {
			$k = sanitize_key( (string) $k );
			if ( isset( $all[ $k ] ) || in_array( $k, array( 'improve', 'weekly_posts' ), true ) ) {
				$l[ $k ] = wp_date( 'Y-m-d' );
				$done[]  = $k;
			}
		}
		if ( $done ) {
			update_option( self::OPTION, $l, false );
		}
		return $done;
	}

	/** その作業の次の日（最後の日＋間隔。まだ一度もなければ今日）。 */
	private static function due_date( $key, $days ) {
		$last = self::last( $key );
		if ( '' === $last ) {
			return wp_date( 'Y-m-d' );
		}
		return gmdate( 'Y-m-d', strtotime( $last . ' 00:00:00 UTC' ) + (int) $days * DAY_IN_SECONDS );
	}

	/** 今日する作業を1つ（期限の来たもののうち、前にやった日がいちばん古いもの）。無ければ null。 */
	public static function pick() {
		if ( ! Gsc::imported() ) {
			return null; // 検索の数字が無いと、どの作業もできない
		}
		$today = wp_date( 'Y-m-d' );
		$best  = null;
		foreach ( self::all() as $k => $r ) {
			$due = self::due_date( $k, $r[0] );
			if ( $due > $today ) {
				continue;
			}
			$last = self::last( $k );
			if ( null === $best || $last < $best['last'] ) {
				$best = array( 'key' => $k, 'days' => (int) $r[0], 'label' => $r[1], 'why' => $r[2], 'ask' => $r[3], 'last' => $last );
			}
		}
		return $best;
	}

	/** 次に期限の来る作業（今日する作業が無いときの案内）。 */
	public static function next_due() {
		$best = null;
		foreach ( self::all() as $k => $r ) {
			$due = self::due_date( $k, $r[0] );
			if ( null === $best || $due < $best['date'] ) {
				$best = array( 'key' => $k, 'label' => $r[1], 'date' => $due );
			}
		}
		return $best;
	}

	/** AI に渡す分（GET /context）。 */
	public static function for_agent() {
		$out = array();
		foreach ( self::all() as $k => $r ) {
			$out[] = array( 'key' => $k, 'every_days' => (int) $r[0], 'label' => $r[1], 'why' => $r[2], 'last' => self::last( $k ), 'due' => self::due_date( $k, $r[0] ) );
		}
		return array(
			'items' => $out,
			'hint'  => 'やることが少ない日の作業。next_action の code が routine_◯◯ のときは、その作業をする。終わったら POST /handoff に routine（作業の key。例："ctr_titles"）を付けて残すと、最後の日が記録される。書き換えはどれも管理者の OK のあと。',
		);
	}
}
