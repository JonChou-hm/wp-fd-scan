<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 設定（aiag_settings。無料版・直販版で1つ）。
 *
 * 無料版が受け持つのは、サイトの情報・ターゲット・ブラウザ方式・通知。
 * 記事のデザイン・公開のやり方・月の上限などは直販版が aiag_settings_defaults / aiag_settings_save で足す。
 * 保存してある値は、受け持つプラグインが無くても消さない（直販版を外しても、戻せば同じ設定で動く）。
 */
final class Settings {

	/** サイト情報の項目（キー => 見出し, 最大文字数）。 */
	const PROFILE_FIELDS = array(
		'company'      => array( '会社名・店舗名', 100 ),
		'industry'     => array( '業種', 100 ),
		'address'      => array( '所在地', 200 ),
		'areas'        => array( '対応地域', 300 ),
		'services'     => array( 'サービス内容', 2000 ),
		'strengths'    => array( '強み・特徴', 1000 ),
		'contact_url'  => array( '問い合わせページURL', 300 ),
		'about_url'    => array( '会社概要URL', 300 ),
		'service_urls' => array( '主要サービスページURL（1行に1つ）', 1500 ),
	);

	public static function defaults() {
		$free = array(
			'site_profile'     => array(),   // 会社名・業種・所在地・対応地域・サービス内容・問い合わせURL など（空でよい。AIがサイトを読んで入れる）
			'site_profile_ai'  => array(),   // AIが入れた項目（キー => AIが入れた値）。値が同じ間は「AIが入れた」と表示し、AIが入れ直せる
			'targets'          => array(),   // 誰に向けた記事か（複数）
			'service_page_ids' => array(),   // 内部リンク候補の先頭に出すサービスページ
			'browser_mode'     => 'on',      // ブラウザ方式（管理画面から AI に頼む）を使う（on / off）
			'head_meta'        => 'on',      // SEOプラグインが無いとき、説明文とOGPを出す（on / off）
			'indexnow'         => 'off',     // 公開・変更のときに IndexNow で Bing などへ知らせる（on / off）。無料版は外へ送るので初めはオフ（直販版は初めからオン）
			'notify'           => 'each',    // each（1件ごと）/ daily（1日まとめ）/ off
			'notify_email'     => '',        // 空なら管理者のメール
		);
		return (array) apply_filters( 'aiag_settings_defaults', $free );
	}

	/**
	 * 管理画面からの保存。許可した項目だけを、範囲を確かめて保存する。
	 * 送られてきた項目だけを変える（ほかの項目はそのまま）。
	 *
	 * @return array|\WP_Error 保存後の設定
	 */
	public static function save( array $in ) {
		$s   = self::all();
		$err = function ( $m ) {
			return Errors::make( 'aiag_invalid', $m, 422 );
		};
		if ( isset( $in['service_page_ids'] ) ) {
			$ids                   = is_array( $in['service_page_ids'] ) ? $in['service_page_ids'] : preg_split( '/[,\s]+/', (string) $in['service_page_ids'] );
			$s['service_page_ids'] = array_values( array_filter( array_map( 'absint', $ids ) ) );
		}
		if ( isset( $in['site_profile'] ) && is_array( $in['site_profile'] ) ) {
			$p = array();
			foreach ( self::PROFILE_FIELDS as $k => $def ) {
				$v = isset( $in['site_profile'][ $k ] ) ? sanitize_textarea_field( (string) $in['site_profile'][ $k ] ) : (string) ( $s['site_profile'][ $k ] ?? '' );
				if ( mb_strlen( $v ) > $def[1] ) {
					return $err( $def[0] . ' は' . $def[1] . '文字までにしてください。' );
				}
				$p[ $k ] = $v;
			}
			$s['site_profile'] = $p;
		}
		if ( isset( $in['targets'] ) ) {
			$t = is_array( $in['targets'] ) ? $in['targets'] : preg_split( '/\r\n|\r|\n/', (string) $in['targets'] );
			$t = array_values(
				array_filter(
					array_map(
						static function ( $v ) {
							return mb_substr( trim( sanitize_text_field( (string) $v ) ), 0, 200 );
						},
						$t
					)
				)
			);
			if ( count( $t ) > 10 ) {
				return $err( 'ターゲットは10件までにしてください。' );
			}
			$s['targets'] = $t;
		}
		if ( isset( $in['browser_mode'] ) && in_array( $in['browser_mode'], array( 'on', 'off' ), true ) ) {
			$s['browser_mode'] = $in['browser_mode'];
		}
		if ( isset( $in['indexnow'] ) && in_array( $in['indexnow'], array( 'on', 'off' ), true ) ) {
			$s['indexnow'] = $in['indexnow'];
		}
		if ( isset( $in['head_meta'] ) && in_array( $in['head_meta'], array( 'on', 'off' ), true ) ) {
			$s['head_meta'] = $in['head_meta'];
		}
		if ( isset( $in['notify'] ) && in_array( $in['notify'], array( 'each', 'daily', 'off' ), true ) ) {
			$s['notify'] = $in['notify'];
		}
		if ( isset( $in['notify_email'] ) ) {
			$e = sanitize_email( (string) $in['notify_email'] );
			if ( '' !== (string) $in['notify_email'] && ! $e ) {
				return $err( '通知先のメールアドレスが正しくありません。' );
			}
			$s['notify_email'] = $e;
		}
		/**
		 * 直販版の項目（記事のデザイン・公開のやり方など）を確かめて足す。
		 *
		 * @param array $s  保存しようとしている設定
		 * @param array $in 送られてきた値
		 * @return array|\WP_Error
		 */
		$s = apply_filters( 'aiag_settings_save', $s, $in );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		update_option( 'aiag_settings', $s, false );
		return $s;
	}

	/** このサイトの中のページの URL か（http・https、ホストが同じ。www の有り無しは同じとみなす）。 */
	public static function own_url( $u ) {
		if ( ! Store::is_http_url( $u ) ) {
			return false; // 読み方があいまいな URL は断る
		}
		$p = wp_parse_url( (string) $u );
		$h = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $p ) || ! in_array( strtolower( (string) ( $p['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) || empty( $p['host'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || preg_match( '/[\s"\'<>]/', (string) $u ) ) {
			return false;
		}
		$strip = static function ( $x ) {
			return preg_replace( '/^www\./', '', strtolower( (string) $x ) );
		};
		$port = static function ( $x ) {
			return (int) ( $x['port'] ?? ( 'https' === strtolower( (string) ( $x['scheme'] ?? '' ) ) ? 443 : 80 ) );
		};
		// ポートも同じこと（同じホストの別のポートの管理画面などを、このサイトのページとみなさない）。http と https は同じサイトとみなす
		$same_port = $port( $p ) === $port( $h ) || ( ! isset( $p['port'] ) && ! isset( $h['port'] ) );
		return $strip( $p['host'] ) === $strip( $h['host'] ?? '' ) && $same_port;
	}

	/**
	 * 記事の最後などの［問い合わせ］に使ってよい、サイトの情報の問い合わせページ。使えなければ ''。
	 * http(s) の URL か、サイトの中の「/contact/」の形。地図・短縮 URL は使わない（場所が分かるリンクを出さない）。
	 * AI が新しく入れられるのは、このサイトの中のページだけ（fill_from_ai で確かめる）。前から入っている値は、そのまま使う。
	 */
	public static function public_contact_url() {
		$url = trim( (string) ( self::all()['site_profile']['contact_url'] ?? '' ) );
		if ( '' === $url ) {
			return '';
		}
		if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
			$url = home_url( $url ); // 「/contact/」はサイトの中のページ
		}
		return Store::is_http_url( $url ) && ! Store::is_map_url( $url ) ? $url : '';
	}

	/**
	 * AIがサイトを読んで、サイトの情報を入れる（POST /site-profile）。
	 * 入れるのは、空の項目と、前にAIが入れたまま管理者が変えていない項目だけ。管理者が入れた値は上書きしない。
	 *
	 * @return array|\WP_Error ['filled'=>[キー…], 'kept'=>[キー…]]
	 */
	public static function fill_from_ai( array $profile, $targets = null ) {
		$s      = self::all();
		$cur    = (array) $s['site_profile'];
		$ai     = (array) $s['site_profile_ai'];
		$filled = array();
		$kept   = array();
		foreach ( $profile as $k => $v ) {
			if ( ! isset( self::PROFILE_FIELDS[ $k ] ) ) {
				return Errors::make( 'aiag_invalid', '知らない項目です：' . sanitize_key( (string) $k ), 422, '使える項目：' . implode( '・', array_keys( self::PROFILE_FIELDS ) ) );
			}
			$v = trim( sanitize_textarea_field( (string) $v ) );
			if ( '' === $v ) {
				continue;
			}
			if ( mb_strlen( $v ) > self::PROFILE_FIELDS[ $k ][1] ) {
				return Errors::make( 'aiag_invalid', self::PROFILE_FIELDS[ $k ][0] . ' は' . self::PROFILE_FIELDS[ $k ][1] . '文字までにしてください。', 422 );
			}
			if ( in_array( $k, array( 'contact_url', 'about_url', 'service_urls' ), true ) ) {
				// 0.9.35.2：AI が入れられる URL は、このサイトの中のページだけ（地図や、ほかのサイトへのリンクを、公開のボタンに入れさせない）
				foreach ( preg_split( '/\r\n|\r|\n/', $v ) as $u ) {
					$u = trim( $u );
					if ( '' !== $u && ! self::own_url( $u ) ) {
						return Errors::make( 'aiag_invalid', self::PROFILE_FIELDS[ $k ][0] . ' には、このサイトの中のページの URL だけ入れられます：' . mb_substr( $u, 0, 100 ), 422, 'ほかのサイトのフォームを使うときは、管理者に「設定」で入れてもらう。' );
					}
				}
			}
			$now = (string) ( $cur[ $k ] ?? '' );
			if ( '' !== $now && ( ! isset( $ai[ $k ] ) || $ai[ $k ] !== $now ) ) {
				$kept[] = $k; // 管理者が入れた（または直した）値
				continue;
			}
			$cur[ $k ] = $v;
			$ai[ $k ]  = $v;
			$filled[]  = $k;
		}
		if ( null !== $targets ) {
			$t = array_slice(
				array_values(
					array_filter(
						array_map(
							static function ( $x ) {
								return mb_substr( trim( sanitize_text_field( (string) $x ) ), 0, 200 );
							},
							is_array( $targets ) ? $targets : preg_split( '/\r\n|\r|\n/', (string) $targets )
						)
					)
				),
				0,
				10
			);
			$now_t = (array) $s['targets'];
			if ( $t && ( ! $now_t || ( isset( $ai['targets'] ) && $ai['targets'] === implode( "\n", $now_t ) ) ) ) {
				$s['targets']  = $t;
				$ai['targets'] = implode( "\n", $t );
				$filled[]      = 'targets';
			} elseif ( $t ) {
				$kept[] = 'targets';
			}
		}
		$s['site_profile']    = $cur;
		$s['site_profile_ai'] = $ai;
		update_option( 'aiag_settings', $s, false );
		return array(
			'filled' => $filled,
			'kept'   => $kept,
			'note'   => $kept ? '管理者が入れた項目は変えていません。' : '',
		);
	}

	public static function all() {
		$v = get_option( 'aiag_settings', array() );
		return array_merge( self::defaults(), is_array( $v ) ? $v : array() );
	}

	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}
}
