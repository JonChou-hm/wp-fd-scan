<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 1.0.2（Pro 0.9.35）：お店への来店対策（Google マップ）。
 *
 * - お店の形（お客さまとどこで会うか）：管理者が選ぶ。AI は案を言うだけ。
 * - Google マップへの登録の状態：管理者がボタンで記録する（Google の画面を自動で読むことはしない）。
 * - お店の情報：管理者が入れたもの（live）と、AI の案（proposed）を分けて持つ。外に出すのは live だけ。
 * - 「伺う」形（service_area）のお店は、外に出すものを public_view() で1から組み立てる：店名・営業の状態と、
 *   管理者が選んだ「伺う地域・電話・問い合わせ」だけ（0.9.35.2。ほかの欄に何が残っていても出ない）。
 *   ショートコード・ブロック・記事の最後・構造化データ・GET /store は、どれも public_view() だけを使う。
 * - 保存は Atomic::update()（比べると書くを一体に）。点検・表示の設定などは、新しい中身に足すので、お店の情報を巻き戻さない。
 * - 確認コード・パスワード・証明の書類は、どこにも保存しない（欄を作らない）。
 */
final class Store {

	const SHAPE_OPTION    = 'aiag_business_shape';
	const OPTION          = 'aiag_store_locations';
	const PROPOSAL_OPTION = 'aiag_store_proposal'; // AI の案は、公開する情報とは別に持つ（同時に書いても、公開の情報を消さない）
	const SCHEMA       = 1;
	const LOC          = 'loc1'; // 最初の版は1店だけ

	/** お店の形（内部の名前 => [画面の言葉, 説明と例, Google マップの対象か]）。 */
	public static function shapes() {
		return array(
			'storefront'   => array( 'お店に来てもらう', 'お店・事務所・教室に、お客さまが来ます。例：飲食店・美容室・整体・小売店・塾・病院・士業の事務所（相談に来てもらう）・店頭で受け取りもできる通販', true ),
			'service_area' => array( 'こちらからお客さまの所へ伺う', 'お客さまの家や会社へ出向いて仕事をします。お店にお客さまは来ません。例：出張修理（水道・エアコン・パソコン）・リフォーム・工務店・ハウスクリーニング・引っ越し・訪問マッサージ・出張撮影・機器の設置工事', true ),
			'hybrid'       => array( '両方（来てもらうことも、伺うこともある）', 'お店にも来てもらえるし、こちらからも伺います。例：店があって出張修理もするパソコン修理店・お店でも受け付ける出張修理・来店も出張もある美容室・ショールームがあり現場にも行くリフォーム会社', true ),
			'online_shop'  => array( 'ネットで売る（お店はない）', '商品やサービスを、ネットショップで売って届けます。例：ネットショップ・発送だけの通販・ダウンロード販売', false ),
			'info_site'    => array( 'ホームページで紹介するだけ', '会社やサービスの紹介、問い合わせの受け付けが中心です。例：会社案内のサイト・オンラインだけの相談・ブログ。オンライン相談でも事務所に来てもらうことがあれば、「お店に来てもらう」か「両方」を選んでください。', false ),
		);
	}

	/** 登録の状態（内部の名前 => 画面の言葉）。 */
	const STATES = array(
		'unknown'         => 'まだ確かめていない',
		'found_unclaimed' => 'Google マップに出ているが、持ち主の確認がまだ',
		'found_other'     => 'Google マップに出ていて、ほかの人が管理している',
		'not_found'       => 'Google マップに出ていない（これから登録する）',
		'pending'         => 'オーナー確認の結果を待っている',
		'verified'        => 'オーナー確認が済んだ',
	);

	const DAYS = array(
		'mon' => '月曜日',
		'tue' => '火曜日',
		'wed' => '水曜日',
		'thu' => '木曜日',
		'fri' => '金曜日',
		'sat' => '土曜日',
		'sun' => '日曜日',
	);

	/** お店の情報の項目（キー => [画面の言葉, 文字数の上限]）。 */
	const FIELDS = array(
		'name'        => array( '店名（看板の名前）', 100 ),
		'category'    => array( '業種', 100 ),
		'status'      => array( '営業の状態', 20 ),
		'postal'      => array( '郵便番号', 10 ),
		'address'     => array( '住所', 200 ),
		'areas'       => array( '伺う地域（1行に1つ）', 600 ),
		'phone'       => array( '電話番号', 30 ),
		'hours'       => array( '営業時間', 400 ),
		'special'     => array( '特別な営業時間（祝日・臨時休業）', 1500 ),
		'access'      => array( '行き方（最寄りの駅・バス停・駐車場・目印）', 1000 ),
		'photo_ids'   => array( '写真', 200 ),
		'reserve_url' => array( '予約のページ', 300 ),
		'contact_url' => array( '問い合わせのページ', 300 ), // 0.9.35.2：管理者がここで確かめて保存した URL だけを［問い合わせ］に使う
		'gbp_url'     => array( 'Google マップのお店のページ', 300 ),
		'place_id'    => array( 'Place ID（分かれば）', 100 ),
		'review_url'  => array( 'クチコミを書いてもらう URL', 300 ),
		'map_src'     => array( '地図（埋め込み）', 1200 ),
	);

	public static function init() {
		add_filter( 'aiag_setup_items', array( __CLASS__, 'setup_item' ) );
		add_filter( 'aiag_setup_order', array( __CLASS__, 'setup_order' ) );
		add_filter( 'aiag_setup_auto_reason', array( __CLASS__, 'setup_reason' ), 10, 2 );
		add_filter( 'aiag_next_steps', array( __CLASS__, 'next_steps' ) );
		add_filter( 'aiag_agent_context', array( __CLASS__, 'context' ), 5, 2 );
		// ほかの道（update_option など）で変わったときも、覚えている中身を捨てる
		foreach ( array( 'added_option', 'updated_option', 'deleted_option', 'aiag_atomic_changed' ) as $h ) {
			add_action( $h, array( __CLASS__, 'forget_memo' ) );
		}
		StoreFront::init();
	}

	/** 全角の数字・英字・記号・空白を半角にする（mbstring が無いサーバーでも動くように）。 */
	public static function half( $s, $no_mb = false ) {
		$s = (string) $s;
		if ( ! $no_mb && function_exists( 'mb_convert_kana' ) ) {
			return mb_convert_kana( $s, 'as' );
		}
		static $map = null;
		if ( null === $map ) {
			$map = array( '　' => ' ' );
			foreach ( preg_split( '//u', '０１２３４５６７８９ＡＢＣＤＥＦＧＨＩＪＫＬＭＮＯＰＱＲＳＴＵＶＷＸＹＺａｂｃｄｅｆｇｈｉｊｋｌｍｎｏｐｑｒｓｔｕｖｗｘｙｚ：－（）＋／，．', -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
				$cp         = self::ord_utf8( $w );
				$map[ $w ] = chr( $cp - 0xFEE0 );
			}
		}
		return strtr( $s, $map );
	}

	private static function ord_utf8( $c ) {
		$b = array_values( unpack( 'C*', $c ) );
		return ( ( $b[0] & 0x0F ) << 12 ) | ( ( $b[1] & 0x3F ) << 6 ) | ( $b[2] & 0x3F ); // 全角の英数字・記号は3バイト
	}

	/* ---------- お店の形 ---------- */

	/** @return string 選んでいなければ '' */
	public static function shape() {
		// 0.9.35.3：お店の形で「住所を出すか」が決まるので、共有のキャッシュを通さずデータベースから読む（1回の表示の中では覚えておく）
		if ( null === self::$shape_memo ) {
			$raw              = Atomic::raw( self::SHAPE_OPTION );
			$o                = null === $raw ? array() : maybe_unserialize( $raw );
			self::$shape_memo = is_array( $o ) ? (string) ( $o['shape'] ?? '' ) : '';
		}
		$s = self::$shape_memo;
		return isset( self::shapes()[ $s ] ) ? $s : '';
	}

	private static $shape_memo = null;

	public static function has_shape() {
		return '' !== self::shape();
	}

	/** Google マップの対象の形か（ネットだけなら false）。 */
	public static function eligible() {
		$s = self::shape();
		return '' !== $s && self::shapes()[ $s ][2];
	}

	/** 住所を外に出してよい形か（伺う形は出さない）。 */
	public static function address_allowed() {
		return in_array( self::shape(), array( 'storefront', 'hybrid' ), true );
	}

	/** 伺う地域を出す形か。 */
	public static function areas_allowed() {
		return in_array( self::shape(), array( 'service_area', 'hybrid' ), true );
	}

	public static function set_shape( $shape, $by = 0 ) {
		$shape = sanitize_key( (string) $shape );
		if ( ! isset( self::shapes()[ $shape ] ) ) {
			return Errors::make( 'aiag_invalid', 'お客さまと会う場所を、5つの中から1つ選んでください。', 422 );
		}
		// 0.9.36（Codex の残り）：お店の形の写しと版を、お店の記録の中で「一度に」書く（同じ照らし合わせ）。
		// 形が変わると画面の欄も変わるので、版を進めて、前の形のまま開いている画面からの保存を断る。
		// お店の情報の保存は、この写しで形を確かめる（形と版が、別々に書かれる隙間を作らない）。
		$r = self::change(
			static function ( array $loc ) use ( $shape ) {
				if ( $shape !== (string) ( $loc['shape'] ?? '' ) ) {
					$loc['shape'] = $shape;
					if ( '' !== (string) $loc['live']['name'] ) {
						$loc['live_meta']['ver'] = (int) ( $loc['live_meta']['ver'] ?? 0 ) + 1; // まだ何も保存していなければ、版はそのまま
					}
				}
				return $loc;
			}
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		// 共有のキャッシュに自分の値を入れない書き方（Atomic）。遅れた保存が、新しい形をキャッシュで上書きしないように
		$row = array(
			'shape' => $shape,
			'at'    => time(),
			'by'    => (int) $by,
		);
		$r   = Atomic::update(
			self::SHAPE_OPTION,
			static function () use ( $row, $shape ) {
				// 0.9.36：書く直前に、記録の中の写しがまだ自分の形か確かめる（2つの画面で同時に形を変えたとき、写しと形をずらさない）
				$o   = maybe_unserialize( (string) Atomic::raw( self::OPTION ) );
				$cur = is_array( $o ) ? (string) ( $o['locations'][ self::LOC ]['shape'] ?? '' ) : '';
				if ( '' !== $cur && $cur !== $shape ) {
					return Errors::make( 'aiag_busy', 'ほかの画面でも、お店の形が変えられました。', 409, '画面を読み直して、①でもう一度選んで［この形で保存］を押してください。' );
				}
				return $row;
			}
		);
		self::$shape_memo = null;
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		delete_transient( 'aiag_setup_left' );
		do_action( 'aiag_business_shape_changed', $shape );
		return self::admin_state();
	}

	/* ---------- お店の記録 ---------- */

	public static function blank_info() {
		$out = array_fill_keys( array_keys( self::FIELDS ), '' );
		$out['status']    = 'open';
		$out['areas']     = array();
		$out['hours']     = array_fill_keys( array_keys( self::DAYS ), '' );
		$out['special']   = array();
		$out['photo_ids'] = array();
		return $out;
	}

	/** 保存されている1店の記録（足りない所は空で補う）。 */
	public static function loc() {
		// 0.9.35.3：共有のオブジェクトキャッシュを通さず、データベースから読む（古い値がキャッシュに残って公開されないように）。
		// 1回の表示の中では覚えておき、保存したとき・option が変わったときに読み直す。
		if ( null === self::$memo ) {
			$raw        = Atomic::raw( self::OPTION );
			self::$memo = null === $raw ? array() : maybe_unserialize( $raw );
		}
		return self::from_stored( self::$memo );
	}

	/** loc() が覚えている中身（1回の表示の中だけ）。 */
	private static $memo = null;

	public static function forget_memo( $name = null ) {
		if ( null === $name || self::OPTION === $name ) {
			self::$memo = null;
		}
		if ( null === $name || self::SHAPE_OPTION === $name ) {
			self::$shape_memo = null;
		}
	}

	/** option の中身から、1店の記録を作る。 */
	private static function from_stored( $o ) {
		$o   = is_array( $o ) ? $o : array();
		$loc = (array) ( $o['locations'][ self::LOC ] ?? array() );
		return array(
			'id'       => self::LOC,
			'shape'    => (string) ( $loc['shape'] ?? '' ), // お店の形の写し（0.9.36。版と一緒に書く）
			'live'     => array_merge( self::blank_info(), (array) ( $loc['live'] ?? array() ) ),
			'live_meta' => (array) ( $loc['live_meta'] ?? array() ),
			'proposed' => ( function () {
				$raw = Atomic::raw( self::PROPOSAL_OPTION );
				$p   = null === $raw ? null : maybe_unserialize( $raw );
				return is_array( $p ) && ! empty( $p['info'] ) ? $p : null;
			} )(),
			'reg'      => array(
				'state'   => isset( self::STATES[ $loc['reg']['state'] ?? '' ] ) ? (string) $loc['reg']['state'] : 'unknown',
				'history' => array_values( (array) ( $loc['reg']['history'] ?? array() ) ),
			),
			'page_id'  => (int) ( $loc['page_id'] ?? 0 ),
			'check'    => (array) ( $loc['check'] ?? array() ),
			'snooze'   => (array) ( $loc['snooze'] ?? array() ),
			'schema'   => in_array( $loc['schema'] ?? 'auto', array( 'auto', 'on', 'off' ), true ) ? (string) ( $loc['schema'] ?? 'auto' ) : 'auto',
			'article_box' => 'on' === ( $loc['article_box'] ?? 'off' ) ? 'on' : 'off', // 0.9.35.1：管理者が選ぶ（初めは出さない）
			'track'       => 'on' === ( $loc['track'] ?? 'off' ) ? 'on' : 'off',       // クリックを GA4 に送るか（初めは送らない）
			// 伺う形で出すもの：管理者が選ぶまで、どれも出さない（0.9.35.2）
			'sa_show'     => array_merge( array( 'areas' => false, 'phone' => false, 'contact' => false ), array_map( 'boolval', (array) ( $loc['sa_show'] ?? array() ) ) ),
			'sa_set'      => ! empty( $loc['sa_set'] ), // 管理者が一度でも選んで保存したか
		);
	}

	/**
	 * 1店の記録を書き換える。データベースの今の中身を読み、$fn で直して、読んだときと同じなら書く（Atomic::update）。
	 * ほかの保存が先に入っていたら、その新しい中身で $fn をやり直す（古い値を書き戻さない）。
	 *
	 * @param callable $fn function( array $loc ) { return $loc | WP_Error; }
	 * @return true|\WP_Error
	 */
	private static function change( callable $fn ) {
		$r = Atomic::update(
			self::OPTION,
			static function ( $o ) use ( $fn ) {
				$o   = is_array( $o ) ? $o : array();
				$loc = $fn( self::from_stored( $o ) );
				if ( is_wp_error( $loc ) ) {
					return $loc;
				}
				unset( $loc['id'], $loc['proposed'] );
				$o['schema_version']          = self::SCHEMA;
				$o['locations']               = (array) ( $o['locations'] ?? array() );
				$o['locations'][ self::LOC ] = $loc;
				return $o;
			}
		);
		self::$memo = null;
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		do_action( 'aiag_store_changed' );
		return true;
	}

	/** 伺う形の画面で入れる項目（ほかの項目は伺う形では外に出さないので、画面にも出さず、前の値をそのまま残す）。 */
	const SA_FIELDS = array( 'name', 'category', 'status', 'areas', 'phone', 'contact_url' );

	/* ---------- 入力を整える（管理者の入力も、AI の案も、ここを通す） ---------- */

	/**
	 * お店の情報を整える。おかしな値は落として、理由を $warn に足す。
	 *
	 * @param array $in   入力
	 * @param array $warn 注意（参照で返す）
	 * @return array
	 */
	public static function clean_info( array $in, array &$warn = array() ) {
		$out = self::blank_info();
		foreach ( array( 'name', 'category', 'postal', 'address', 'phone', 'access' ) as $k ) {
			$v = 'access' === $k ? sanitize_textarea_field( (string) ( $in[ $k ] ?? '' ) ) : sanitize_text_field( (string) ( $in[ $k ] ?? '' ) );
			$v = trim( $v );
			if ( mb_strlen( $v ) > self::FIELDS[ $k ][1] ) {
				$warn[] = self::FIELDS[ $k ][0] . ' は' . self::FIELDS[ $k ][1] . '文字までです。後ろを切りました。';
				$v      = mb_substr( $v, 0, self::FIELDS[ $k ][1] );
			}
			$out[ $k ] = $v;
		}
		if ( '' !== $out['phone'] ) {
			// 0.9.36：全角の数字・いろいろな横棒（−‐‑–—―ー ｰ など・音声入力で入るもの）・全角のかっこは、半角に直して受け付ける
			$p = self::half( $out['phone'] );
			$p = (string) preg_replace( '/[\x{2010}-\x{2015}\x{2212}\x{FF0D}\x{30FC}\x{FF70}\x{2043}\x{FE58}\x{FE63}]/u', '-', $p );
			$p = strtr( $p, array( '（' => '(', '）' => ')', '＋' => '+', '　' => ' ' ) );
			$p = trim( (string) preg_replace( '/\s+/u', ' ', $p ) );
			if ( preg_match( '/^[0-9+()\- ]{6,30}$/', $p ) && preg_match_all( '/[0-9]/', $p ) >= 6 ) {
				$out['phone'] = $p;
			} else {
				$bad = array();
				foreach ( preg_split( '//u', $p, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
					if ( ! preg_match( '/^[0-9+()\- ]$/', $c ) && ! in_array( $c, $bad, true ) && count( $bad ) < 3 ) {
						$bad[] = $c;
					}
				}
				$warn[]       = '電話番号は、数字とハイフンだけで書いてください（例：0138-00-0000）。' . ( $bad ? '使えない文字：「' . implode( '」「', $bad ) . '」。' : '数字が足りません。' );
				$out['phone'] = '';
			}
		}
		$st            = (string) ( $in['status'] ?? 'open' );
		$out['status'] = in_array( $st, array( 'open', 'temp_closed', 'closed' ), true ) ? $st : 'open';
		// 伺う地域：1行に1つ、20まで
		$areas = is_array( $in['areas'] ?? null ) ? $in['areas'] : preg_split( '/[\r\n、,]+/u', (string) ( $in['areas'] ?? '' ) );
		$areas = array_values( array_unique( array_filter( array_map( static function ( $a ) {
			return mb_substr( trim( sanitize_text_field( (string) $a ) ), 0, 40 );
		}, (array) $areas ), 'strlen' ) ) );
		if ( count( $areas ) > 20 ) {
			$warn[] = '伺う地域は20までです。';
			$areas  = array_slice( $areas, 0, 20 );
		}
		$out['areas'] = $areas;
		// 営業時間：曜日ごとに「9:00-18:00」「9:00-12:00,13:00-18:00」、休みは空
		$hours = (array) ( $in['hours'] ?? array() );
		foreach ( array_keys( self::DAYS ) as $d ) {
			$v = self::clean_ranges( (string) ( $hours[ $d ] ?? '' ) );
			if ( false === $v ) {
				$warn[]             = self::DAYS[ $d ] . 'の営業時間「' . mb_substr( (string) ( $hours[ $d ] ?? '' ), 0, 40 ) . '」が読めません。「9:00-18:00」の形で、1日に3つまで、早い時間から書いてください（休みは空。日をまたぐときは「22:00-26:00」）。';
				$out['hours'][ $d ] = '';
			} else {
				$out['hours'][ $d ] = $v;
			}
		}
		// 特別な営業時間：1行に1日「2026-12-31 休み」「2026-12-30 10:00-15:00 年末」
		$special = is_array( $in['special'] ?? null ) ? $in['special'] : self::parse_special( (string) ( $in['special'] ?? '' ), $warn );
		$sp      = array();
		foreach ( (array) $special as $row ) {
			$row  = (array) $row;
			$date = (string) ( $row['date'] ?? '' );
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dm ) || ! checkdate( (int) $dm[2], (int) $dm[3], (int) $dm[1] ) ) {
				$warn[] = '特別な営業時間の日付「' . mb_substr( $date, 0, 20 ) . '」が正しくありません。';
				continue;
			}
			$closed = ! empty( $row['closed'] );
			$range  = $closed ? '' : self::clean_ranges( (string) ( $row['hours'] ?? '' ) );
			if ( false === $range || ( ! $closed && '' === $range ) ) {
				$warn[] = '特別な営業時間の' . $date . 'の時間が正しくありません（例：10:00-15:00、休みなら「休み」）。';
				continue;
			}
			$sp[ $date ] = array(
				'date'   => $date,
				'closed' => $closed,
				'hours'  => $range,
				'note'   => mb_substr( sanitize_text_field( (string) ( $row['note'] ?? '' ) ), 0, 40 ),
			);
		}
		ksort( $sp );
		if ( count( $sp ) > 60 ) {
			$warn[] = '特別な営業時間は60日分までです。';
		}
		$out['special'] = array_slice( array_values( $sp ), 0, 60 );
		// 写真（メディアの ID）
		$ids              = is_array( $in['photo_ids'] ?? null ) ? $in['photo_ids'] : preg_split( '/[\s,]+/', (string) ( $in['photo_ids'] ?? '' ) );
		$out['photo_ids'] = array_slice( array_values( array_filter( array_map( 'absint', (array) $ids ), static function ( $id ) {
			return $id > 0 && wp_attachment_is_image( $id );
		} ) ), 0, 6 );
		// URL
		foreach ( array( 'reserve_url', 'contact_url', 'gbp_url', 'review_url' ) as $k ) {
			$v = self::tidy_url( (string) ( $in[ $k ] ?? '' ) );
			if ( '' === $v ) {
				continue;
			}
			if ( 'contact_url' === $k ) {
				$ok = self::is_http_url( $v ) && ! self::is_map_url( $v );
			} else {
				$ok = 'reserve_url' === $k ? self::is_http_url( $v ) : self::is_google_url( $v );
			}
			if ( ! $ok ) {
				$why    = array(
					'reserve_url' => '（https:// で始まる URL を入れてください）',
					'contact_url' => '（問い合わせのページや問い合わせのフォームの URL を入れてください。地図の URL は入れられません）',
				);
				$warn[] = '「' . self::FIELDS[ $k ][0] . '」が正しくありません。' . ( $why[ $k ] ?? '（Google のページの URL だけ入れられます）' );
				continue;
			}
			$clean = esc_url_raw( $v );
			// 整えたあとの形でも、もう一度確かめる（保存する形と、確かめた形を同じにする）
			if ( ! self::is_http_url( $clean ) || ( 'contact_url' === $k && self::is_map_url( $clean ) ) ) {
				$warn[] = '「' . self::FIELDS[ $k ][0] . '」が正しくありません。';
				continue;
			}
			$out[ $k ] = $clean;
		}
		$pid             = trim( (string) ( $in['place_id'] ?? '' ) );
		$out['place_id'] = preg_match( '/^[A-Za-z0-9_-]{10,100}$/', $pid ) ? $pid : '';
		if ( '' !== $pid && '' === $out['place_id'] ) {
			$warn[] = 'Place ID の形が正しくありません。';
		}
		// 地図：貼られたコードから、安全な src だけを取り出す
		$map = trim( (string) ( $in['map_src'] ?? '' ) );
		if ( '' !== $map ) {
			$src = self::map_src( $map );
			if ( '' === $src ) {
				$warn[] = '地図のコードが、Google マップの［共有］→［地図を埋め込む］のものではありません。';
			}
			$out['map_src'] = $src;
		}
		return $out;
	}

	/** 「9:00-18:00」「9:00-12:00,13:00-18:00」を整える。空は ''。形がおかしければ false。 */
	public static function clean_ranges( $v ) {
		$v = trim( self::half( $v ) );
		$v = str_replace( array( '〜', '～', '~', '−', '－', 'ー' ), '-', $v );
		$v = (string) preg_replace( '/\s*-\s*/u', '-', $v );   // 「9:00 - 18:00」
		$v = (string) preg_replace( '/\s*[,、，]\s*/u', ',', $v ); // 「9:00-12:00、 13:00-18:00」
		$v = (string) preg_replace( '/\s+/u', ',', trim( $v ) );
		if ( '' === $v || in_array( $v, array( '休み', '定休日', '休', '-' ), true ) ) {
			return '';
		}
		$out  = array();
		$prev = -1;
		$list = array_values( array_filter( explode( ',', $v ), 'strlen' ) );
		if ( count( $list ) > 3 ) {
			return false; // 1日に3つまで
		}
		foreach ( $list as $i => $r ) {
			if ( ! preg_match( '/^(\d{1,2}):?(\d{2})-(\d{1,2}):?(\d{2})$/', $r, $m ) ) {
				return false;
			}
			$a = (int) $m[1] * 60 + (int) $m[2];
			$b = (int) $m[3] * 60 + (int) $m[4];
			if ( (int) $m[1] > 23 || (int) $m[2] > 59 || (int) $m[3] > 29 || (int) $m[4] > 59 ) {
				return false;
			}
			// 終わりは始まりより後（日をまたぐときは「22:00-26:00」と書く。またげるのは最後の時間帯だけ）
			if ( $b <= $a || ( $b > 24 * 60 && $i !== count( $list ) - 1 ) || $a < $prev ) {
				return false;
			}
			$prev  = $b;
			$out[] = sprintf( '%02d:%02d-%02d:%02d', $m[1], $m[2], $m[3], $m[4] );
		}
		return $out ? implode( ',', $out ) : false;
	}

	/** 特別な営業時間の文（1行に1日）を読む。 */
	public static function parse_special( $text, array &$warn = array() ) {
		$rows = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( self::half( $line ) );
			$line = (string) preg_replace( '/\s*[-〜～~]\s*(?=\d)/u', '-', $line ); // 「10:00 - 15:00」
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '#^(\d{4})[-/年](\d{1,2})[-/月](\d{1,2})日?\s+(\S+)\s*(.*)$#u', $line, $m ) ) {
				$warn[] = '特別な営業時間の「' . mb_substr( $line, 0, 30 ) . '」は読めませんでした（例：2026-12-31 休み）。';
				continue;
			}
			$date   = sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] );
			$closed = in_array( $m[4], array( '休み', '休業', '定休日', '休' ), true );
			$range  = $closed ? '' : self::clean_ranges( $m[4] );
			if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || false === $range ) {
				$warn[] = '特別な営業時間の「' . mb_substr( $line, 0, 30 ) . '」は読めませんでした（例：2026-12-30 10:00-15:00 年末）。';
				continue;
			}
			$rows[] = array( 'date' => $date, 'closed' => $closed, 'hours' => $range, 'note' => trim( $m[5] ) );
		}
		return $rows;
	}

	public static function special_text( array $rows ) {
		$lines = array();
		foreach ( $rows as $r ) {
			$lines[] = $r['date'] . ' ' . ( $r['closed'] ? '休み' : $r['hours'] ) . ( '' !== (string) ( $r['note'] ?? '' ) ? ' ' . $r['note'] : '' );
		}
		return implode( "\n", $lines );
	}

	/**
	 * http(s) の URL か（0.9.35.3：あいまいな書き方は断る）。
	 * PHP とブラウザで読み方が分かれる形（ホストの中の % ・バックスラッシュ・ユーザー情報 @・空白や制御文字・
	 * 日本語のホスト・末尾の点・[ ] の IP など）を受け付けない。ホストは英数字・ハイフン・点だけ（punycode の xn-- は可）。
	 */
	public static function is_http_url( $u ) {
		$u = (string) $u;
		if ( '' === $u || strlen( $u ) > 2000 || preg_match( '/[\x00-\x20\x7f"\'<>\\\\^`{|}]/', $u ) ) {
			return false;
		}
		if ( ! preg_match( '#^https?://([^/?\#]*)([^?\#]*)#is', $u, $m ) ) {
			return false;
		}
		if ( ! preg_match( '/^([a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*)(?::([0-9]{1,5}))?$/i', $m[1], $h ) ) {
			return false;
		}
		if ( isset( $h[2] ) && '' !== $h[2] && ( (int) $h[2] < 1 || (int) $h[2] > 65535 ) ) {
			return false;
		}
		// 数字の IP（3627732046・0xd83ad44e・0330.072…・1.2.3.4）：ブラウザは最後のラベルが数字なら IP として読むので断る
		$labels = explode( '.', strtolower( $h[1] ) );
		if ( preg_match( '/^(?:[0-9]+|0x[0-9a-f]*)$/', (string) end( $labels ) ) ) {
			return false;
		}
		// パスの「.」「..」（%2e の形も）：ブラウザが詰めて、確かめたのと違うページになるので断る
		foreach ( explode( '/', $m[2] ) as $seg ) {
			if ( in_array( strtolower( str_ireplace( '%2e', '.', $seg ) ), array( '.', '..' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * 管理者が貼った URL を、確かめる前に整える：前後の空白を取り、パス・クエリの | { } ^ ` と空白を %xx にする
	 * （ブラウザのアドレス欄からコピーした URL に入っていることがある）。ホストの中は変えない（あいまいなら断る）。
	 */
	public static function tidy_url( $u ) {
		$u = trim( (string) $u );
		if ( ! preg_match( '#^(https?://[^/?\#]*)(.*)$#is', $u, $m ) ) {
			return $u;
		}
		return $m[1] . strtr( $m[2], array( ' ' => '%20', '|' => '%7C', '{' => '%7B', '}' => '%7D', '^' => '%5E', '`' => '%60' ) );
	}

	/** URL のホスト（小文字）。is_http_url() を通った URL だけに使う。 */
	private static function host_of( $u ) {
		preg_match( '#^https?://([^/?\#:]*)#i', (string) $u, $m );
		return strtolower( (string) ( $m[1] ?? '' ) );
	}

	/** 地図・場所のページの URL か（Google の地図・共有の短い URL など）。問い合わせの欄には入れない。 */
	public static function is_map_url( $u, $depth = 0 ) {
		if ( ! self::is_http_url( $u ) ) {
			return true; // 読み方があいまいな URL は、地図かもしれないものとして扱う（入れない・出さない）
		}
		$p     = wp_parse_url( (string) $u );
		$host  = self::host_of( $u );
		$path  = strtolower( (string) ( $p['path'] ?? '' ) );
		$query = strtolower( (string) ( $p['query'] ?? '' ) );
		// 地図のサービス（maps.〜・map.〜 で始まるもの・共有の短い URL・ナビ）
		// 下の名前そのもの・その下の名前（www.g.page など）も同じに扱う
		$under = static function ( array $list ) use ( $host ) {
			foreach ( $list as $d ) {
				if ( $host === $d || substr( $host, -strlen( $d ) - 1 ) === '.' . $d ) {
					return true;
				}
			}
			return false;
		};
		if ( preg_match( '/(^|\.)maps?\./', $host ) || $under( array( 'goo.gl', 'goo.gle', 'posts.gle', 'g.page', 'g.co', 'share.google', 'openstreetmap.org', 'osm.org', 'mapion.co.jp', 'navitime.co.jp', 'waze.com', 'mapfan.com', 'loco.yahoo.co.jp', 'what3words.com', 'w3w.co', 'plus.codes', 'mapquest.com', 'here.com', 'its-mo.com', 'zenrin.co.jp' ) ) ) {
			return true;
		}
		// 中に地図の URL を入れて転送する形（example.com/redirect?u=https://www.google.com/maps/… など）も、地図とみなす。
		// %xx を戻せなくなるまで戻してから、中の URL を同じ決まりで確かめる（できる範囲の見張り。すべてを見つけるとは限らない）
		if ( $depth < 2 ) {
			$rest = (string) preg_replace( '#^https?://[^/?\#]*#i', '', (string) $u );
			for ( $n = 0; $n < 5; $n++ ) {
				$d = rawurldecode( $rest );
				if ( $d === $rest ) {
					break;
				}
				$rest = $d;
			}
			$low = strtolower( $rest );
			if ( preg_match( '#(google\.[a-z.]+(:\d+)?/(maps|url|search)|maps\.(app\.)?goo|goo\.gl/maps|g\.page/|maps\.apple\.|map\.yahoo\.)#', $low ) ) {
				return true;
			}
			if ( preg_match_all( '#https?:/*[^\s"\'<>]+#i', $rest, $mm ) ) {
				foreach ( $mm[0] as $inner ) {
					$inner = self::tidy_url( (string) preg_replace( '#^(https?):/*#i', '$1://', $inner ) );
					if ( self::is_map_url( $inner, $depth + 1 ) ) {
						return true;
					}
				}
			}
			// 0.9.36（Codex の残り）：「//bit.ly/…」のように、http: の無い形で中に入っている URL も確かめる
			if ( preg_match_all( '#(?<![a-z0-9:/])/{2,}([a-z0-9-]+(\.[a-z0-9-]+)+)([^\s"\'<>]*)#i', $rest, $mm, PREG_SET_ORDER ) ) {
				foreach ( $mm as $m2 ) {
					if ( self::is_map_url( self::tidy_url( 'https://' . $m2[1] . $m2[3] ), $depth + 1 ) ) {
						return true;
					}
				}
			}
		}
		// 短縮 URL（行き先が分からないので入れない）
		if ( $under( array( 'bit.ly', 't.co', 'tinyurl.com', 'ow.ly', 'is.gd', 'buff.ly', 'x.gd', 'goo.su', 'cutt.ly', 'rebrand.ly', 't.ly', 'shorturl.at' ) ) ) {
			return true;
		}
		if ( preg_match( '/(^|\.)bing\.com$/', $host ) && 0 === strpos( $path, '/maps' ) ) {
			return true;
		}
		if ( preg_match( '/(^|\.)google\.[a-z.]+$/', $host ) ) {
			// Google のページは、フォームの決まった形（docs.google.com/forms/d/…/viewform）だけ。地図・検索・転送・お店のプロフィールは入れない
			return ! ( 'docs.google.com' === $host && preg_match( '#^/forms/d/(e/)?[a-z0-9_-]+(/(viewform|formresponse))?/?$#', $path ) );
		}
		return false;
	}

	/** Google のお店のページ・クチコミの URL か（Google が出す形だけ）。 */
	public static function is_google_url( $u ) {
		if ( ! self::is_http_url( $u ) ) {
			return false;
		}
		$p = wp_parse_url( (string) $u );
		if ( ! is_array( $p ) || empty( $p['host'] ) ) {
			return false;
		}
		$host = strtolower( (string) $p['host'] );
		if ( 'https' !== strtolower( (string) ( $p['scheme'] ?? '' ) ) ) {
			return false;
		}
		$path = (string) ( $p['path'] ?? '/' );
		if ( preg_match( '#\.\.|%2e#i', (string) $u ) ) {
			return false;
		}
		if ( in_array( $host, array( 'www.google.com', 'google.com', 'maps.google.com', 'www.google.co.jp', 'google.co.jp' ), true ) ) {
			return 0 === strpos( $path, '/maps' ); // 地図のページだけ（/url などの転送は断る）
		}
		if ( 'search.google.com' === $host ) {
			return 0 === strpos( $path, '/local/' ); // クチコミを書くページ
		}
		return in_array( $host, array( 'maps.app.goo.gl', 'g.page' ), true ); // Google マップの共有・クチコミの短い URL
	}

	/**
	 * 地図の埋め込みのコード（または URL）から、安全な src だけを取り出す。
	 * HTTPS・ホストが www.google.com と完全に一致・パスが /maps/embed で始まるものだけ。ほかは ''。
	 */
	public static function map_src( $code ) {
		$code = trim( html_entity_decode( (string) $code, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $code || strlen( $code ) > 4000 ) {
			return '';
		}
		$src = $code;
		if ( false !== strpos( $code, '<' ) ) {
			// iframe のタグが1つだけで、ほかのタグが無いこと
			if ( preg_match_all( '/<\s*([a-z0-9]+)/i', $code, $tags ) !== 1 || 'iframe' !== strtolower( $tags[1][0] ) ) {
				return '';
			}
			if ( preg_match( '/\s(srcdoc|on[a-z]+)\s*=/i', $code ) ) {
				return '';
			}
			if ( ! preg_match( '/\ssrc\s*=\s*"([^"]*)"/i', $code, $m ) && ! preg_match( "/\ssrc\s*=\s*'([^']*)'/i", $code, $m ) ) {
				return '';
			}
			$src = $m[1];
		}
		$src = trim( $src );
		if ( preg_match( '/[\s"\'<>\\\\]/', $src ) || ! self::is_http_url( $src ) ) {
			return ''; // 読み方があいまいな URL は断る
		}
		$p = wp_parse_url( $src );
		if ( ! is_array( $p ) || 'https' !== strtolower( (string) ( $p['scheme'] ?? '' ) ) || 'www.google.com' !== strtolower( (string) ( $p['host'] ?? '' ) ) ) {
			return '';
		}
		if ( isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['port'] ) ) {
			return '';
		}
		if ( ! preg_match( '#^/maps/embed(/v1/[a-z]+)?$#', (string) ( $p['path'] ?? '' ) ) || preg_match( '#\.\.|%2e|%2f|%5c#i', $src ) ) {
			return '';
		}
		return $src;
	}

	/* ---------- 保存（管理者） ---------- */

	/**
	 * お店の情報を保存する（管理者だけ）。
	 *
	 * @param array $in  入力
	 * @param int   $by  保存した人
	 * @param int   $ver 画面を開いたときの版（live_meta.ver）。今の版と違えば保存しない（409）。
	 * @param string|null $form_shape 画面を開いたときのお店の形（送られてきたら、今の形と同じか確かめる）
	 */
	public static function save_info( array $in, $by, $ver, $form_shape = null ) {
		if ( null === $ver || ! is_numeric( $ver ) ) {
			return Errors::make( 'aiag_invalid', '保存する版（ver）がありません。', 422, '画面を読み直してから、もう一度押してください。' );
		}
		if ( null !== $form_shape && (string) $form_shape !== self::shape() ) {
			// 画面を開いたあとに、お店の形が変わった（画面の欄が今の形と違う）
			return Errors::make( 'aiag_stale', 'お店の形が、ほかの画面で変わりました。保存はしていません。', 409, '画面を読み直してから、もう一度入れてください。' );
		}
		$sa = 'service_area' === self::shape();
		if ( $sa ) {
			// 伺う形の画面に無い項目は受け取らない（前の値をそのまま残す。伺う形では外に出ない）
			$in = array_intersect_key( $in, array_flip( self::SA_FIELDS ) );
		}
		$warn = array();
		$info = self::clean_info( $in, $warn );
		if ( '' === $info['name'] ) {
			return Errors::make( 'aiag_invalid', '店名（看板の名前）を入れてください。', 422 );
		}
		if ( $warn ) {
			// まちがいがあるときは保存しない（今出ている情報をそのまま残す）
			return new \WP_Error( 'aiag_invalid', '直してほしいところがあります。保存はしていません：' . implode( ' ', $warn ), array( 'status' => 422, 'errors' => $warn, 'hint' => '直してから、もう一度［お店の情報を保存］を押してください。' ) );
		}
		$sent = array_values( array_intersect( array_keys( self::FIELDS ), array_keys( $in ) ) );
		$r    = self::change(
			static function ( array $loc ) use ( $info, $ver, $by, $sent, $form_shape ) {
				// 版の照らし合わせは、書く直前の中身で行う（同時に2つ来ても、通るのは1つだけ）
				if ( (int) $ver !== (int) ( $loc['live_meta']['ver'] ?? 0 ) ) {
					return Errors::make( 'aiag_stale', 'ほかの画面で、お店の情報が先に保存されました。保存はしていません。', 409, '画面を読み直してから、もう一度入れてください。' );
				}
				// お店の形も、書く直前の中身で確かめる（記録の中の写しと、今の形が同じであること）
				self::forget_memo( self::SHAPE_OPTION );
				$shape = self::shape();
				if ( '' !== $loc['shape'] && $loc['shape'] !== $shape ) {
					return Errors::make( 'aiag_busy', 'お店の形が、まだ保存し終わっていません。保存はしていません。', 409, '画面を読み直して、①のお店の形を確かめて［この形で保存］を押してから、もう一度押してください。' );
				}
				if ( null !== $form_shape && (string) $form_shape !== $shape ) {
					return Errors::make( 'aiag_stale', 'お店の形が、ほかの画面で変わりました。保存はしていません。', 409, '画面を読み直してから、もう一度入れてください。' );
				}
				if ( 'service_area' === $shape ) {
					$sent = array_values( array_intersect( $sent, self::SA_FIELDS ) ); // 伺う形の画面に無い項目は、前の値のまま
				}
				$loc['shape'] = $shape;
				// 送られてこなかった項目は、今の値のまま（伺う形の画面に無い項目・古い画面から送られてきたとき）
				foreach ( array_keys( self::FIELDS ) as $k ) {
					if ( ! in_array( $k, $sent, true ) ) {
						$info[ $k ] = $loc['live'][ $k ];
					}
				}
				$loc['live']      = $info;
				$loc['live_meta'] = array(
					'ver'   => (int) ( $loc['live_meta']['ver'] ?? 0 ) + 1,
					'by'    => (int) $by,
					'at'    => Db::now(),
					'shape' => $shape, // 保存したときのお店の形（伺う形に変えたあとの案内に使う）
				);
				return $loc;
			}
		);
		return is_wp_error( $r ) ? $r : self::admin_state();
	}

	/** AI の案を保存する（Pro が POST /store/proposal で呼ぶ）。live は変えない。 */
	public static function save_proposal( array $in, array $sources = array() ) {
		$warn = array();
		$info = self::clean_info( $in, $warn );
		$src  = array();
		foreach ( $sources as $k => $v ) {
			if ( isset( self::FIELDS[ $k ] ) ) {
				$src[ $k ] = mb_substr( sanitize_text_field( (string) $v ), 0, 300 );
			}
		}
		$prop = array(
			'info'     => $info,
			'given'    => array_values( array_intersect( array_keys( self::FIELDS ), array_keys( $in ) ) ),
			'sources'  => $src,
			'at'       => Db::now(),
			'warnings' => $warn,
		);
		// 新しい案で置き換える（Atomic を通すので、古い表でも絵文字で失敗しない）
		$r = Atomic::update(
			self::PROPOSAL_OPTION,
			static function () use ( $prop ) {
				return $prop;
			}
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array(
			'ok'       => true,
			'warnings' => $warn,
			'next'     => '管理者に「MISAGO SEO」→「Google マップ」→「お店への来店対策」タブの「AI の案」を見て、［案を入力欄に入れる］→ 確かめて［お店の情報を保存］を押してもらう。保存するまで外には出ない。',
		);
	}

	/**
	 * お店の情報を、すべて消す（0.9.36。試したあとのやり直し用）。管理者が画面で2回押したときだけ。
	 * 消すもの：お店の情報・登録の状態・点検・ホームページに出すものの選択・AI の案（Pro は文の案も）。
	 * 残すもの：お店の形（①で選び直せる）・作ったページ（中身はそのまま。要らなければ管理者がゴミ箱へ）。
	 */
	public static function reset_all() {
		// 版の数は続きから（0 に戻すと、消す前から開いていた古い画面の保存が、版が同じになって通ってしまう）
		$r = self::change(
			static function ( array $loc ) {
				return array(
					'shape'     => (string) $loc['shape'],
					'live'      => self::blank_info(),
					'live_meta' => array( 'ver' => (int) ( $loc['live_meta']['ver'] ?? 0 ) + 1 ),
				);
			}
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		delete_option( self::PROPOSAL_OPTION );
		self::forget_memo();
		do_action( 'aiag_store_reset' );
		do_action( 'aiag_store_changed' );
		delete_transient( 'aiag_setup_left' );
		return self::admin_state();
	}

	public static function clear_proposal() {
		delete_option( self::PROPOSAL_OPTION );
		return self::admin_state();
	}

	public static function set_state( $state, $note, $by ) {
		$state = sanitize_key( (string) $state );
		if ( ! isset( self::STATES[ $state ] ) ) {
			return Errors::make( 'aiag_invalid', '登録の状態が正しくありません。', 422 );
		}
		$row = array(
			'state' => $state,
			'at'    => Db::now(),
			'by'    => (int) $by,
			'note'  => mb_substr( sanitize_text_field( (string) $note ), 0, 200 ),
		);
		$r   = self::change(
			static function ( array $loc ) use ( $state, $row ) {
				$loc['reg']['state']     = $state;
				$loc['reg']['history'][] = $row;
				$loc['reg']['history']   = array_slice( $loc['reg']['history'], -20 );
				unset( $loc['snooze']['store_reg'] );
				return $loc;
			}
		);
		return is_wp_error( $r ) ? $r : self::admin_state();
	}

	public static function set_option( $key, $val ) {
		if ( ( 'schema' === $key && in_array( $val, array( 'auto', 'on', 'off' ), true ) ) || ( in_array( $key, array( 'article_box', 'track' ), true ) && in_array( $val, array( 'on', 'off' ), true ) ) ) {
			$set = $val;
		} elseif ( 'sa_show' === $key && is_array( $val ) ) {
			$set = array(
				'areas'   => ! empty( $val['areas'] ),
				'phone'   => ! empty( $val['phone'] ),
				'contact' => ! empty( $val['contact'] ),
			);
		} else {
			return Errors::make( 'aiag_invalid', '設定が正しくありません。', 422 );
		}
		// 変えるのはこの1つだけ（お店の情報など、ほかの値は今の中身のまま）
		$r = self::change(
			static function ( array $loc ) use ( $key, $set ) {
				$loc[ $key ] = $set;
				if ( 'sa_show' === $key ) {
					$loc['sa_set'] = true;
				}
				return $loc;
			}
		);
		return is_wp_error( $r ) ? $r : self::admin_state();
	}

	/** 週1回の点検を済ませた（管理者が ✓ を付けて保存）。 */
	public static function save_check( array $items, $by ) {
		$keys = array_keys( self::check_items() );
		$done = array_values( array_intersect( $keys, array_map( 'sanitize_key', $items ) ) );
		$check = array(
			'last_at' => time(),
			'by'      => (int) $by,
			'items'   => $done,
		);
		$r     = self::change(
			static function ( array $loc ) use ( $check ) {
				$loc['check'] = $check;
				unset( $loc['snooze']['store_check'] );
				return $loc;
			}
		);
		return is_wp_error( $r ) ? $r : self::admin_state();
	}

	/** 週1回の点検表の項目。 */
	public static function check_items() {
		return array(
			'hours'   => 'Google マップの営業時間が今と合っている（祝日・臨時休業・年末年始の特別な営業時間も入れた）',
			'info'    => 'Google マップの店名・住所（または伺う地域）・電話が、ホームページと同じ書き方になっている',
			'photos'  => '新しい写真を1枚以上足した（外観・店内・商品・仕事のようす）',
			'reviews' => '返事をしていないクチコミが無い（あれば、ていねいに返事をした）',
			'post'    => '最新情報（お知らせ・キャンペーン・新しいブログ記事）を1つ投稿した',
		);
	}

	public static function check_due() {
		$last = (int) ( self::loc()['check']['last_at'] ?? 0 );
		return 0 === $last || time() - $last >= 7 * DAY_IN_SECONDS;
	}

	public static function snooze( $code, $days = 7 ) {
		$code = sanitize_key( (string) $code );
		if ( ! in_array( $code, array( 'store_shape', 'store_reg', 'store_finish', 'store_check', 'store_wait' ), true ) ) {
			return Errors::make( 'aiag_invalid', '後にできない項目です。', 422 );
		}
		$until = time() + max( 1, min( 30, (int) $days ) ) * DAY_IN_SECONDS;
		$r     = self::change(
			static function ( array $loc ) use ( $code, $until ) {
				$loc['snooze'][ $code ] = $until;
				return $loc;
			}
		);
		return is_wp_error( $r ) ? $r : self::admin_state();
	}

	private static function snoozed( $code ) {
		return (int) ( self::loc()['snooze'][ $code ] ?? 0 ) > time();
	}

	/** @return true|\WP_Error */
	public static function set_page( $page_id ) {
		$page_id = (int) $page_id;
		return self::change(
			static function ( array $loc ) use ( $page_id ) {
				$loc['page_id'] = $page_id;
				return $loc;
			}
		);
	}

	/* ---------- 外に出す形（住所を出さない形は、ここで落とす） ---------- */

	/**
	 * 外（ページ・ブロック・記事の最後・構造化データ・GET /store）に出してよいお店の情報。保存されていなければ null。
	 * 外に出す道は、どれもここだけを使う。
	 */
	public static function public_view() {
		if ( ! self::eligible() ) {
			return null;
		}
		$loc  = self::loc();
		$live = $loc['live'];
		if ( '' === (string) $live['name'] ) {
			return null;
		}
		if ( 'service_area' === self::shape() ) {
			// 伺う形：出してよいものだけで、1から組み立てる（予約・営業時間・ご案内・写真・地図・Google のリンクなど、
			// ほかの欄に何が残っていても出ない。森さん決定 11/9：伺う地域・電話・問い合わせから管理者が選ぶ）
			$show            = $loc['sa_show'];
			$info            = self::blank_info();
			$info['name']    = (string) $live['name'];
			$info['status']  = (string) $live['status'];
			$info['areas']   = ! empty( $show['areas'] ) ? array_values( (array) $live['areas'] ) : array();
			$info['phone']   = ! empty( $show['phone'] ) ? (string) $live['phone'] : '';
			$contact         = (string) $live['contact_url'];
			$info['contact_url'] = ! empty( $show['contact'] ) && self::is_http_url( $contact ) && ! self::is_map_url( $contact ) ? $contact : '';
		} else {
			$info = $live;
			if ( ! self::areas_allowed() ) {
				$info['areas'] = array();
			}
			if ( '' !== $info['map_src'] && '' === self::map_src( $info['map_src'] ) ) {
				$info['map_src'] = ''; // 出すときも確かめ直す
			}
			if ( '' !== $info['contact_url'] && ( ! self::is_http_url( $info['contact_url'] ) || self::is_map_url( $info['contact_url'] ) ) ) {
				$info['contact_url'] = '';
			}
		}
		$info            = Atomic::decode4( $info ); // 古い表のために &#x…; にした文字を元に戻す（esc_html・JSON で正しく出る）
		$info['shape']   = self::shape();
		$info['page_id'] = $loc['page_id'] && 'publish' === get_post_status( $loc['page_id'] ) ? $loc['page_id'] : 0;
		return $info;
	}

	/** 伺う形に変えたあと、まだ伺う形で保存し直していないか（画面に「あわせて確かめてください」を出す）。 */
	public static function moved_to_service_area() {
		$loc = self::loc();
		if ( 'service_area' !== self::shape() || '' === (string) $loc['live']['name'] ) {
			return false;
		}
		$was = (string) ( $loc['live_meta']['shape'] ?? '' );
		return '' === $was || in_array( $was, array( 'storefront', 'hybrid' ), true );
	}

	/** Google マップのボタンのリンク（Google Maps URLs の形）。 */
	public static function links( array $v ) {
		$q   = trim( $v['name'] . ' ' . ( $v['address'] ?? '' ) );
		$out = array();
		$tel = preg_replace( '/[^0-9+]/', '', self::half( $v['phone'] ) );
		if ( ! self::address_allowed() ) {
			if ( strlen( $tel ) >= 6 ) {
				$out['tel'] = 'tel:' . $tel; // 伺う形は電話だけ（問い合わせは画面の側で足す）
			}
			return $out;
		}
		if ( '' !== (string) $v['gbp_url'] ) {
			$out['view'] = $v['gbp_url'];
		} elseif ( '' !== $q ) {
			$out['view'] = add_query_arg( array_filter( array( 'api' => '1', 'query' => rawurlencode( $q ), 'query_place_id' => $v['place_id'] ) ), 'https://www.google.com/maps/search/' );
		}
		if ( self::address_allowed() && ( '' !== (string) $v['address'] || '' !== (string) $v['place_id'] ) ) {
			$out['route'] = add_query_arg( array_filter( array( 'api' => '1', 'destination' => rawurlencode( $q ), 'destination_place_id' => $v['place_id'] ) ), 'https://www.google.com/maps/dir/' );
		}
		if ( strlen( $tel ) >= 6 ) {
			$out['tel'] = 'tel:' . $tel;
		}
		if ( '' !== (string) $v['review_url'] ) {
			$out['review'] = $v['review_url'];
		}
		return $out;
	}

	/* ---------- 画面・AI に渡す形 ---------- */

	public static function admin_state() {
		// 画面の版（ver）は、キャッシュではなくデータベースの今の中身から（古いキャッシュで保存が通らなくならないように）
		$raw    = Atomic::raw( self::OPTION );
		$loc    = Atomic::decode4( self::from_stored( null === $raw ? array() : maybe_unserialize( $raw ) ) );
		$shapes = array();
		foreach ( self::shapes() as $k => $s ) {
			$shapes[] = array( 'key' => $k, 'label' => $s[0], 'desc' => $s[1], 'maps' => $s[2] );
		}
		$live            = $loc['live'];
		$live['special'] = self::special_text( (array) $live['special'] );
		$live['areas']   = implode( "\n", (array) $live['areas'] );
		$live['photo_ids'] = implode( ',', (array) $live['photo_ids'] );
		$prop            = $loc['proposed'];
		if ( $prop ) {
			$prop['info']['special']   = self::special_text( (array) $prop['info']['special'] );
			$prop['info']['areas']     = implode( "\n", (array) $prop['info']['areas'] );
			$prop['info']['photo_ids'] = implode( ',', (array) $prop['info']['photo_ids'] );
		}
		$page = $loc['page_id'] ? get_post( $loc['page_id'] ) : null;
		return array(
			'shape'     => self::shape(),
			'shapes'    => $shapes,
			'eligible'  => self::eligible(),
			'address_allowed' => self::address_allowed(),
			'areas_allowed'   => self::areas_allowed(),
			'state'     => $loc['reg']['state'],
			'states'    => self::STATES,
			'history'   => array_reverse( $loc['reg']['history'] ),
			'live'      => $live,
			'live_meta' => $loc['live_meta'],
			'moved'     => self::moved_to_service_area(),
			'sa_fields' => 'service_area' === self::shape() ? self::SA_FIELDS : array_keys( self::FIELDS ),
			'profile_contact' => (string) ( Settings::get( 'site_profile' )['contact_url'] ?? '' ), // 入力の候補（保存はしない）
			'proposed'  => $prop,
			'page'      => $page && 'trash' !== $page->post_status ? array( 'id' => $page->ID, 'title' => get_the_title( $page ), 'status' => $page->post_status, 'edit' => get_edit_post_link( $page->ID, 'raw' ), 'view' => get_permalink( $page ) ) : null,
			'check'     => $loc['check'] + array( 'due' => self::check_due() ),
			'check_items' => self::check_items(),
			'schema'    => $loc['schema'],
			'schema_by' => StoreFront::schema_owner(),
			'article_box' => $loc['article_box'],
			'track'       => $loc['track'],
			'sa_show'     => $loc['sa_show'],
			'sa_set'      => $loc['sa_set'],
			'ver'         => (int) ( $loc['live_meta']['ver'] ?? 0 ),
			'in_app'      => Protect::from_ai_browser(),
			'utm_url'   => self::utm_url(),
			'menu'      => StoreFront::menu_info(),
			'pro'       => (bool) apply_filters( 'aiag_store_pro', false ),
		);
	}

	/** Google マップの「ウェブサイト」欄に入れる URL（0.9.34 の「Google マップ用の URL」と同じ目印）。 */
	public static function utm_url() {
		$v    = self::public_view();
		$base = $v && $v['page_id'] ? get_permalink( $v['page_id'] ) : home_url( '/' );
		return add_query_arg( array( 'utm_source' => 'google', 'utm_medium' => 'organic', 'utm_campaign' => 'gbp_listing' ), $base );
	}

	/** GET /store（AI が読む）。住所を出さない形では住所を渡さない。 */
	public static function for_agent() {
		$loc  = self::loc();
		$v    = self::public_view();
		$pro  = (bool) apply_filters( 'aiag_store_pro', false );
		return array(
			'shape'        => self::shape(),
			'shape_label'  => self::shape() ? self::shapes()[ self::shape() ][0] : '',
			'maps'         => self::eligible(),
			'address_public' => self::address_allowed(),
			'state'        => $loc['reg']['state'],
			'state_label'  => self::STATES[ $loc['reg']['state'] ],
			'info'         => $v,
			'info_saved'   => '' !== (string) $loc['live']['name'],
			'proposal_waiting' => (bool) $loc['proposed'],
			'access_page'  => $v && $v['page_id'] ? get_permalink( $v['page_id'] ) : '',
			'guide'        => StoreGuide::steps( self::shape() ),
			'check_due'    => self::eligible() && 'verified' === $loc['reg']['state'] && self::check_due(),
			'can_propose'  => $pro,
			'hint'         => self::agent_hint( $pro ),
		);
	}

	public static function agent_hint( $pro ) {
		$h = 'お店への来店対策（Google マップ）。shape はお客さまと会う場所（管理者が選ぶ。AI は案を言うだけで保存しない）。'
			. 'Google マップへの登録の手伝いを頼まれたら、guide の段の順に、1回に1つだけ案内する。Google の画面は、頼まれたときだけ内蔵ブラウザで一緒に見る。'
			. 'ログイン・パスワード・確認コード・本人確認の書類は管理者が入れる（AI は聞かない・入れない・メモに書かない）。'
			. '登録の状態（state）・お店の形・お店の情報・アクセスのページは、管理者にボタンを押してもらう。AI は内蔵ブラウザで「Google マップ」タブを開き、欄を入れたり選んだりしてよい（お店の形・お店の情報など）。ただし保存・公開・記録・消すのボタンは押さず、入れた内容を伝えて、管理者に確かめて押してもらう。'
			. '店名は看板の本当の名前。地名や業種を足す案は出さない。うそのクチコミ・特典と引き換えのクチコミの頼み方は案内しない。「上位に必ず出る」とは書かない。';
		if ( ! self::address_allowed() && self::eligible() ) {
			$h .= 'このお店は「伺う」形なので、記事・改善案・投稿文に住所を書かない（伺う地域を書く）。';
		}
		if ( $pro ) {
			$h .= 'お店の情報の案は POST /store/proposal（body：{"info":{name, category, postal, address, areas, phone, hours:{mon..sun:"9:00-18:00"}, special, access, reserve_url, contact_url, gbp_url, review_url}, "sources":{項目:どのページのどこに書いてあったか}}）。サイトに書いてあることだけを入れ、分からない項目は入れない。'
				. '説明文（750字まで・リンクなし）・最新情報の投稿文・クチコミの返事の案は POST /store/text（body：{"kind":"description|post|reply","text":"…","source":"…"}）。どちらも管理者が確かめるまで外には出ない。';
		}
		return $h;
	}

	/* ---------- はじめに・次にすること・AI の情報 ---------- */

	public static function setup_item( $items ) {
		$items                   = (array) $items;
		$items['business_shape'] = array(
			'free',
			'お客さまとは、どこで会いますか？（お店の形を選ぶ）',
			'お客様',
			array( __CLASS__, 'has_shape' ),
			array(
				'「MISAGO SEO」→「Google マップ」を開きます。',
				'「お客さまとは、どこで会いますか？」で、いちばん近いものを1つ選び、［この形で保存］を押します（例が付いています。あとで変えられます）。',
				'迷ったら：お客さまと会って仕事をするなら、上の3つのどれか。会わずにネットだけで済むなら、下の2つのどれか。',
			),
			'お店に来てもらう・伺う商売なら、Google マップへの登録の手引きが出ます。ネットだけの商売なら、検索の対策だけで進めます。',
		);
		return $items;
	}

	public static function setup_order( $order ) {
		$order = array_values( array_diff( (array) $order, array( 'business_shape' ) ) );
		$at    = array_search( 'profile', $order, true );
		array_splice( $order, false === $at ? 0 : $at + 1, 0, array( 'business_shape' ) );
		return $order;
	}

	public static function setup_reason( $r, $key ) {
		return 'business_shape' === $key ? 'お店の形を選んだので、済み（自動）' : $r;
	}

	/** ホームの「次にすること」に足す（今の段の1つだけ）。 */
	public static function next_steps( $steps ) {
		$steps = (array) $steps;
		$N     = array( NextStep::class, 'step' );
		$url   = admin_url( 'admin.php?page=aiag&tab=store' );
		if ( ! self::has_shape() ) {
			if ( ! self::snoozed( 'store_shape' ) ) {
				$steps[] = call_user_func( $N, 24, 'store_shape', 'お客さまとは、どこで会いますか？（お店の形を選ぶ）', 'お店に来てもらう・伺う商売なら、Google マップへの登録を一歩ずつ案内します。ネットだけなら、検索の対策だけで進めます。', '「Google マップ」を開く', $url . '#shape', '選ぶと、Google マップの次の段が出ます（ネットだけなら出ません）。', 'admin', 'お店の形（お客さまとどこで会うか）がまだ選ばれていません。サイトを読んで「たぶん◯◯です。理由：◯◯」と私に伝え、私が「MISAGO SEO」→「Google マップ」で選べるように案内してください（保存は私がします）。' );
			}
			return $steps;
		}
		if ( ! self::eligible() ) {
			return $steps;
		}
		$loc   = self::loc();
		$state = $loc['reg']['state'];
		$ask   = 'Google マップへの登録を手伝ってください。GET /store の guide を見て、今の段（state：' . $state . '）から、1回に1つだけ案内してください。Google の画面を一緒に見るときは内蔵ブラウザで開き、ログイン・確認コードは私がします。MISAGO の「Google マップ」タブの欄は、あなたが内蔵ブラウザで入れたり選んだりしてかまいません。保存・記録のボタンは、私が確かめてから押します。';
		$map   = array(
			'unknown'         => array( 'Google マップに、もうお店が出ていないか探す', '出ていれば「持ち主の確認」から、出ていなければ「新しく登録」から進めます。' ),
			'found_unclaimed' => array( 'Google マップのお店を、自分のものにする（オーナー確認）', '持ち主の確認が済むまで、営業時間や写真を直せず、まちがった情報が出たままになることがあります。' ),
			'found_other'     => array( '管理している人に、使えるようにしてもらう（アクセスのリクエスト）', 'ほかの人が管理していると、自分では直せません。' ),
			'not_found'       => array( 'Google マップに、お店を登録する', '「地名＋業種」で探す人の地図に、お店が出るようになる可能性があります。' ),
		);
		if ( isset( $map[ $state ] ) && ! self::snoozed( 'store_reg' ) ) {
			$steps[] = call_user_func( $N, 25, 'store_reg', $map[ $state ][0], $map[ $state ][1] . ' 登録は無料で、手引きが一歩ずつ案内します。', '登録の手引きを開く', $url . '#guide', '1つの段が済んだら、手引きの中のボタンで記録します。', 'admin', $ask );
			return $steps;
		}
		$saved = '' !== (string) $loc['live']['name'];
		$v     = self::public_view();
		$page  = $v && $v['page_id'];
		if ( 'pending' === $state && ! self::snoozed( 'store_wait' ) ) {
			if ( ! $saved || ! $page ) {
				$steps[] = call_user_func( $N, 85, 'store_wait', 'オーナー確認を待つ間に、' . ( $saved ? 'アクセスのページを作る' : 'お店の情報を入れる' ), '待つ間に、ホームページ側の準備ができます。確認が済んだら［確認が済んだ］を押します。', '「Google マップ」を開く', $url . ( $saved ? '#page' : '#info' ), '済むと、次の段が出ます。', 'admin', $ask );
			} else {
				// 準備が済んだあとも、Google 側の確認が済んだかを見るきっかけを出す（［あとで］なら7日後にまた出る）
				$steps[] = call_user_func( $N, 85, 'store_wait', 'Google ビジネスプロフィールで、オーナー確認が済んだか見る', 'Google のメールか、ビジネスプロフィールの画面で分かります。済んでいたら、手引きの［確認が済んだ］を押すと、仕上げと週1回の点検に進みます。', '登録の手引きを開く', $url . '#guide', 'まだなら［あとで］を押すと、7日後にまた出ます。', 'admin', $ask );
			}
			return $steps;
		}
		if ( 'verified' === $state ) {
			if ( ( ! $saved || ! $page ) && ! self::snoozed( 'store_finish' ) ) {
				$steps[] = call_user_func( $N, 85, 'store_finish', 'Google マップの仕上げ：' . ( $saved ? 'アクセスのページを作って公開する' : 'お店の情報を入れる' ), '地図・ボタン・営業時間をホームページにも出すと、地図とホームページの両方からお店へ来てもらいやすくなります。', '「Google マップ」を開く', $url . ( $saved ? '#page' : '#info' ), '済むと、週1回の点検が出るようになります。', 'admin', $ask );
			} elseif ( $saved && $page && self::check_due() && ! self::snoozed( 'store_check' ) ) {
				$steps[] = call_user_func( $N, 88, 'store_check', 'Google マップの週1回の点検', '営業時間・写真・クチコミの返事を見ておくと、来る人が迷わずに済みます。', '点検表を開く', $url . '#check', '✓ を付けて保存すると、次は7日後です。', 'admin', 'Google マップの週1回の点検をします。「Google マップ」タブの点検表の項目を、1つずつ私に確かめるよう案内してください。私が保存したら終わりです。' );
			}
		}
		return $steps;
	}

	public static function context( $out, $s ) {
		$out             = (array) $out;
		$out['business'] = array(
			'shape'          => self::shape(),
			'maps'           => self::eligible(),
			'address_public' => self::address_allowed(),
			'state'          => self::loc()['reg']['state'],
			'hint'           => 'GET /store に、お店の形・Google マップの登録の状態・登録の手引き（guide）がある。' . ( self::has_shape() && ! self::address_allowed() && self::eligible() ? 'このお店は「伺う」形なので、記事・改善案に住所を書かない。' : '' ) . ( ! self::has_shape() ? 'お店の形はまだ選ばれていない（管理者が「MISAGO SEO」→「Google マップ」で選ぶ）。' : '' ),
		);
		return $out;
	}
}
