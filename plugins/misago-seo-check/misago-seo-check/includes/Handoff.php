<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 作業メモ（引き継ぎ）：AI が作業の区切りごとに「やったこと・決まったこと・次にやること」を残す。
 *
 * - AI は POST /handoff で残し、毎回の最初に GET /context の handoff で前回の分を読む。
 * - 管理者は「ホーム」で見られ、間違っていれば消せる。管理者もメモを足せる。
 * - 新しい順に 30 件まで残す（古いものから消える）。
 */
final class Handoff {

	const OPTION = 'aiag_handoff';
	const MAX    = 30;
	const LEN    = 1500;

	/** 新しい順の一覧。 */
	public static function all( $limit = self::MAX ) {
		$list = get_option( self::OPTION, array() );
		$list = is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
		return array_slice( $list, 0, max( 1, (int) $limit ) );
	}

	/** 文を整える（タグを外し、長すぎる分を切る）。 */
	private static function clean( $s ) {
		$s = trim( sanitize_textarea_field( (string) $s ) );
		return mb_substr( $s, 0, self::LEN );
	}

	/**
	 * メモを残す。
	 *
	 * @param array  $in  done・decided・next
	 * @param string $by  agent か admin
	 * @return array|\WP_Error 残したメモ
	 */
	public static function add( array $in, $by = 'agent' ) {
		$item = array(
			'id'      => substr( wp_generate_uuid4(), 0, 8 ),
			'at'      => current_time( 'mysql' ),
			'by'      => 'admin' === $by ? 'admin' : 'agent',
			'done'    => self::clean( $in['done'] ?? '' ),
			'decided' => self::clean( $in['decided'] ?? '' ),
			'next'    => self::clean( $in['next'] ?? '' ),
		);
		if ( '' === $item['done'] && '' === $item['decided'] && '' === $item['next'] ) {
			return Errors::make( 'aiag_invalid', 'done（やったこと）・decided（決まったこと）・next（次にやること）のどれかを書いてください。', 422 );
		}
		$list = self::all();
		array_unshift( $list, $item );
		update_option( self::OPTION, array_slice( $list, 0, self::MAX ), false );
		return $item;
	}

	/** 1件消す（管理者）。 */
	public static function delete( $id ) {
		$id   = (string) $id;
		$list = self::all();
		$keep = array_values(
			array_filter(
				$list,
				static function ( $m ) use ( $id ) {
					return (string) ( $m['id'] ?? '' ) !== $id;
				}
			)
		);
		if ( count( $keep ) === count( $list ) ) {
			return Errors::make( 'aiag_not_found', 'そのメモはありません。', 404 );
		}
		update_option( self::OPTION, $keep, false );
		return array( 'deleted' => $id );
	}

	/** AI に渡す分（GET /context）。 */
	public static function for_agent() {
		return array(
			'latest' => self::all( 3 ),
			'hint'   => '作業メモ（引き継ぎ）。最初に latest を読み、前回の next（次にやること）と、管理者のメモ（by が admin）から続ける。作業の区切りごと（改善案が済んだとき・記事が1本できるごと・止まりそうなとき・最後）に、POST /handoff に done（やったこと）・decided（決まったこと・管理者の答え）・next（次にやること）を、短く具体的に（キーワード・記事の番号・題名を入れて）送る。パスワード・キー・個人の情報は書かない。',
		);
	}
}
