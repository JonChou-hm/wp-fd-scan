<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 1.0.2：お店の情報をホームページに出す（アクセスのページ・部品・地図・ボタン・構造化データ）。
 *
 * - 出すのは Store::public_view() が組み立てたものだけ（伺う形は、店名と、選んだ「伺う地域・電話・問い合わせ」だけ）。
 *   部品・ブロック・記事の最後・構造化データは、どれも public_view() の値だけを見る（ほかの設定を直接読まない）。
 * - 部品は、ショートコード [misago_store part="…"] と、同じ表示処理のブロック（misago/store）。
 * - 地図は、Google マップの［地図を埋め込む］の src だけを、出すときにも確かめ直して出す。
 * - 構造化データ（LocalBusiness）は、公開中のアクセスのページにだけ1件。SEO プラグインが出しているときは任せる。
 */
final class StoreFront {

	const PARTS = array( 'all', 'info', 'hours', 'map', 'buttons', 'area', 'access', 'photos' );

	private static $used = false;

	public static function init() {
		add_shortcode( 'misago_store', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'wp_head', array( __CLASS__, 'schema' ), 30 );
		add_action( 'wp_footer', array( __CLASS__, 'footer_script' ), 30 );
		// 0.9.36：アクセスのページを、AI のアプリの中のブラウザで止めることはやめた（管理者が内蔵ブラウザで保存・公開できるように）
	}

	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'misago-store-block', plugins_url( 'assets/store-block.js', AIAG_FILE ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), AIAG_VERSION, true );
		register_block_type(
			'misago/store',
			array(
				'api_version'     => 2,
				'editor_script'   => 'misago-store-block',
				'attributes'      => array(
					'part' => array(
						'type'    => 'string',
						'default' => 'all',
					),
				),
				'render_callback' => static function ( $attrs ) {
					return self::render( (string) ( $attrs['part'] ?? 'all' ) );
				},
			)
		);
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'part' => 'all' ), (array) $atts, 'misago_store' );
		return self::render( (string) $atts['part'] );
	}

	/** 部品を作る（保存した情報が無ければ、何も出さない）。 */
	public static function render( $part = 'all', $compact = false ) {
		$part = in_array( $part, self::PARTS, true ) ? $part : 'all';
		$v    = Store::public_view();
		if ( ! $v ) {
			return '';
		}
		self::$used = true;
		self::style();
		$want = 'all' === $part ? array( 'info', 'hours', 'map', 'buttons', 'access', 'photos' ) : array( $part );
		$h    = '';
		foreach ( $want as $p ) {
			$h .= call_user_func( array( __CLASS__, 'part_' . $p ), $v, $compact );
		}
		return '' === $h ? '' : '<div class="misago-store' . ( $compact ? ' is-compact' : '' ) . '">' . $h . '</div>';
	}

	private static function part_info( array $v ) {
		$rows = '<p class="misago-store-name">' . esc_html( $v['name'] ) . '</p>';
		if ( 'temp_closed' === $v['status'] ) {
			$rows .= '<p class="misago-store-note">ただいま臨時休業中です。</p>';
		} elseif ( 'closed' === $v['status'] ) {
			$rows .= '<p class="misago-store-note">閉店しました。</p>';
		}
		$dl = '';
		if ( '' !== $v['address'] ) {
			$dl .= '<dt>住所</dt><dd>' . ( '' !== $v['postal'] ? '〒' . esc_html( $v['postal'] ) . ' ' : '' ) . esc_html( $v['address'] ) . '</dd>';
		}
		if ( $v['areas'] ) {
			$dl .= '<dt>伺う地域</dt><dd>' . esc_html( implode( '・', $v['areas'] ) ) . '</dd>';
		}
		if ( '' !== $v['phone'] ) {
			$dl .= '<dt>電話</dt><dd>' . esc_html( $v['phone'] ) . '</dd>';
		}
		return $rows . ( '' !== $dl ? '<dl class="misago-store-dl">' . $dl . '</dl>' : '' );
	}

	private static function part_hours( array $v ) {
		$rows = '';
		$any  = false;
		foreach ( Store::DAYS as $d => $label ) {
			$t    = (string) ( $v['hours'][ $d ] ?? '' );
			$any  = $any || '' !== $t;
			$rows .= '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( '' !== $t ? str_replace( array( '-', ',' ), array( '〜', '、' ), $t ) : '休み' ) . '</td></tr>';
		}
		if ( 'closed' === $v['status'] ) {
			return '';
		}
		$h     = $any ? '<p class="misago-store-h">営業時間</p><table class="misago-store-hours">' . $rows . '</table>' : '';
		$today = wp_date( 'Y-m-d' );
		$sp    = array_filter( (array) $v['special'], static function ( $r ) use ( $today ) {
			return $r['date'] >= $today;
		} );
		if ( $sp ) {
			$h .= '<p class="misago-store-h">特別な営業時間</p><ul class="misago-store-special">';
			foreach ( array_slice( $sp, 0, 10 ) as $r ) {
				$h .= '<li>' . esc_html( wp_date( 'n月j日', strtotime( $r['date'] . ' 12:00:00' ) ) . '：' . ( $r['closed'] ? '休み' : str_replace( array( '-', ',' ), array( '〜', '、' ), $r['hours'] ) ) . ( '' !== $r['note'] ? '（' . $r['note'] . '）' : '' ) ) . '</li>';
			}
			$h .= '</ul>';
		}
		return $h;
	}

	private static function part_map( array $v, $compact = false ) {
		$src = '' !== $v['map_src'] ? Store::map_src( $v['map_src'] ) : '';
		if ( '' === $src ) {
			return '';
		}
		return '<div class="misago-store-map"><iframe src="' . esc_url( $src ) . '" width="600" height="' . ( $compact ? 240 : 360 ) . '" style="border:0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="' . esc_attr( $v['name'] . 'の地図' ) . '"></iframe></div>';
	}

	private static function part_buttons( array $v ) {
		$l     = Store::links( $v );
		$names = array(
			'route'  => array( 'ルート案内', 'store_directions' ),
			'view'   => array( 'Google マップで見る', 'store_map' ),
			'tel'    => array( '電話する', 'store_call' ),
			'review' => array( 'クチコミを書く', 'store_review' ),
		);
		$h = '';
		foreach ( $names as $k => $n ) {
			if ( empty( $l[ $k ] ) ) {
				continue;
			}
			$ext = 'tel' !== $k;
			$h  .= '<a class="misago-store-btn' . ( '' === $h ? ' is-main' : '' ) . '" href="' . esc_url( $l[ $k ], array( 'https', 'http', 'tel' ) ) . '" data-misago-ev="' . esc_attr( $n[1] ) . '"' . ( $ext ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $n[0] ) . '</a>';
		}
		// 問い合わせ：お店の情報で管理者が保存した URL だけ（サイトの情報の URL は使わない。AI が変えられるため）
		if ( '' !== (string) $v['contact_url'] ) {
			$h .= '<a class="misago-store-btn' . ( '' === $h ? ' is-main' : '' ) . '" href="' . esc_url( $v['contact_url'] ) . '" data-misago-ev="store_contact">問い合わせ</a>';
		}
		if ( '' !== (string) $v['reserve_url'] ) {
			$h .= '<a class="misago-store-btn" href="' . esc_url( $v['reserve_url'] ) . '" data-misago-ev="store_reserve">予約する</a>';
		}
		return '' === $h ? '' : '<p class="misago-store-btns">' . $h . '</p>';
	}

	/** 伺う地域だけ（全部を出すときは info の中に出すので、単独で置いたときだけ使う）。 */
	private static function part_area( array $v ) {
		return self::render_area_only( $v );
	}

	private static function part_access( array $v ) {
		if ( '' === trim( (string) $v['access'] ) ) {
			return '';
		}
		return '<p class="misago-store-h">' . esc_html( '' !== $v['address'] ? '行き方' : 'ご案内' ) . '</p><div class="misago-store-access">' . wpautop( esc_html( $v['access'] ) ) . '</div>';
	}

	private static function part_photos( array $v ) {
		$h = '';
		foreach ( (array) $v['photo_ids'] as $id ) {
			$img = wp_get_attachment_image( (int) $id, 'medium', false, array( 'loading' => 'lazy' ) );
			if ( $img ) {
				$h .= '<figure>' . $img . '</figure>';
			}
		}
		return '' === $h ? '' : '<div class="misago-store-photos">' . $h . '</div>';
	}

	/** 単独で「伺う地域」だけを置いたとき。 */
	public static function render_area_only( array $v ) {
		return $v['areas'] ? '<p class="misago-store-h">伺う地域</p><p>' . esc_html( implode( '・', $v['areas'] ) ) . '</p>' : '';
	}

	private static function style() {
		if ( wp_style_is( 'misago-store', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'misago-store', false, array(), AIAG_VERSION );
		wp_enqueue_style( 'misago-store' );
		wp_add_inline_style( 'misago-store', '.misago-store{margin:1.5em 0}.misago-store-name{font-weight:bold;font-size:1.15em;margin:0 0 .4em}.misago-store-note{color:#b32d2e}.misago-store-dl{display:grid;grid-template-columns:auto 1fr;gap:.2em 1em;margin:0 0 1em}.misago-store-dl dt{font-weight:bold}.misago-store-dl dd{margin:0}.misago-store-h{font-weight:bold;margin:1em 0 .3em}.misago-store-hours{border-collapse:collapse;margin:0 0 .5em}.misago-store-hours th,.misago-store-hours td{padding:.2em 1em .2em 0;text-align:left;border:0}.misago-store-map iframe{width:100%;max-width:100%;border:0}.misago-store-btns{display:flex;flex-wrap:wrap;gap:.5em;margin:1em 0}.misago-store-btn{display:inline-block;padding:.6em 1.1em;border:1px solid #2271b1;border-radius:6px;text-decoration:none;color:#2271b1;background:#fff}.misago-store-btn.is-main{background:#2271b1;color:#fff}.misago-store-photos{display:flex;flex-wrap:wrap;gap:.5em}.misago-store-photos figure{margin:0;max-width:48%}.misago-store.is-compact .misago-store-h{margin-top:.6em}' );
	}

	/** ［電話する］［ルート案内］などのクリックを、アクセス解析（GA4）に送る（Site Kit でつながっているときだけ）。 */
	public static function footer_script() {
		// 0.9.35.1：管理者が「送る」にしたときだけ。送るのはボタンの種類だけ（URL は送らない）
		if ( ! self::$used || is_admin() || 'on' !== Store::loc()['track'] || ! Ga::available() ) {
			return;
		}
		wp_print_inline_script_tag( "document.addEventListener('click',function(e){var a=e.target&&e.target.closest?e.target.closest('[data-misago-ev]'):null;if(a&&typeof window.gtag==='function'){window.gtag('event',a.getAttribute('data-misago-ev'),{misago_button:a.getAttribute('data-misago-ev')});}});" );
	}

	/* ---------- 構造化データ ---------- */

	/** だれが LocalBusiness を出すか：rank_math / yoast_local / aioseo_local / misago。 */
	public static function schema_owner() {
		if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'local-seo' ) ) {
			return 'rank_math';
		}
		if ( defined( 'WPSEO_LOCAL_VERSION' ) ) {
			return 'yoast_local';
		}
		if ( class_exists( '\AIOSEO\Plugin\Addon\LocalBusiness\LocalBusiness' ) || function_exists( 'aioseoLocalBusiness' ) ) {
			return 'aioseo_local';
		}
		return 'misago';
	}

	public static function schema_data() {
		$v = Store::public_view();
		if ( ! $v || ! $v['page_id'] ) {
			return null;
		}
		$url = get_permalink( $v['page_id'] );
		$d   = array(
			'@context' => 'https://schema.org',
			'@type'    => 'LocalBusiness',
			'@id'      => home_url( '/#store-' . Store::LOC ),
			'name'     => $v['name'],
			'url'      => $url,
		);
		if ( '' !== $v['phone'] ) {
			$d['telephone'] = $v['phone'];
		}
		if ( '' !== $v['address'] ) {
			$d['address'] = array_filter(
				array(
					'@type'          => 'PostalAddress',
					'postalCode'     => $v['postal'],
					'streetAddress'  => $v['address'],
					'addressCountry' => 'JP',
				)
			);
		}
		if ( $v['areas'] ) {
			$d['areaServed'] = array_map( static function ( $a ) {
				return array( '@type' => 'Place', 'name' => $a );
			}, $v['areas'] );
		}
		$spec = array();
		if ( 'closed' === $v['status'] ) {
			$v['hours'] = array(); // 閉店したお店に営業時間は出さない
		}
		$map  = array( 'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday' );
		foreach ( $map as $k => $day ) {
			foreach ( array_filter( explode( ',', (string) ( $v['hours'][ $k ] ?? '' ) ) ) as $r ) {
				list( $o, $c ) = explode( '-', $r );
				$ch            = (int) substr( $c, 0, 2 );
				if ( $ch >= 24 ) {
					$c = sprintf( '%02d', $ch - 24 ) . substr( $c, 2 ); // 「22:00-26:00」→ 閉店は 02:00
				}
				$spec[] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $day, 'opens' => $o, 'closes' => $c );
			}
		}
		if ( $spec ) {
			$d['openingHoursSpecification'] = $spec;
		}
		$imgs = array_values( array_filter( array_map( static function ( $id ) {
			return wp_get_attachment_image_url( (int) $id, 'large' );
		}, (array) $v['photo_ids'] ) ) );
		if ( $imgs ) {
			$d['image'] = $imgs;
		}
		$l = Store::links( $v );
		if ( ! empty( $l['view'] ) ) {
			$d['hasMap'] = $l['view'];
		}
		return $d; // クチコミの星（aggregateRating）は出さない
	}

	public static function schema() {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$loc = Store::loc();
		$set = $loc['schema'];
		if ( 'off' === $set || ( 'auto' === $set && 'misago' !== self::schema_owner() ) ) {
			return;
		}
		$v = Store::public_view();
		if ( ! $v || (int) get_queried_object_id() !== (int) $v['page_id'] ) {
			return;
		}
		$d = self::schema_data();
		if ( $d ) {
			wp_print_inline_script_tag( wp_json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/* ---------- アクセスのページ・メニュー ---------- */

	/** アクセスのページの下書きを作る（公開は管理者）。 */
	public static function create_page() {
		if ( ! Store::eligible() ) {
			return Errors::make( 'aiag_invalid', 'お店の形が「ネットだけ」なので、アクセスのページは作りません。', 422 );
		}
		$loc = Store::loc();
		if ( '' === (string) $loc['live']['name'] ) {
			return Errors::make( 'aiag_invalid', '先に「お店の情報」を入れて保存してください。', 422 );
		}
		if ( $loc['page_id'] && get_post( $loc['page_id'] ) && 'trash' !== get_post_status( $loc['page_id'] ) ) {
			return Errors::make( 'aiag_exists', 'アクセスのページは、もう作ってあります。', 409, '「固定ページ」の一覧で開いてください。' );
		}
		$lock = Atomic::lock( 'aiag_store_page_busy', 60 );
		if ( false === $lock ) {
			return Errors::make( 'aiag_busy', 'いま、アクセスのページを作っています。少し待ってから画面を読み直してください。', 409 );
		}
		try {
			return self::create_page_inner();
		} finally {
			Atomic::unlock( 'aiag_store_page_busy', $lock );
		}
	}

	/** アクセスのページの印（作るときに guid に入れる。ページの行と同時に入るので、途中で止まっても見つけられる）。 */
	public static function page_mark() {
		return '?misago_store_page=' . Store::LOC;
	}

	/** 前に作ったアクセスのページ（ゴミ箱以外）。無ければ 0。 */
	public static function find_made_page() {
		global $wpdb;
		$st = array( 'publish', 'future', 'draft', 'pending', 'private' );
		$in = implode( ',', array_fill( 0, count( $st ), '%s' ) );
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type = 'page' AND post_status IN ($in) AND guid LIKE %s ORDER BY ID ASC LIMIT 1", array_merge( array( $wpdb->posts ), $st, array( '%' . $wpdb->esc_like( self::page_mark() ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders
		if ( $id ) {
			return $id;
		}
		$found = get_posts( array( 'post_type' => 'page', 'post_status' => $st, 'meta_key' => '_aiag_store_page', 'meta_value' => Store::LOC, 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
		return $found ? (int) $found[0] : 0;
	}

	private static function create_page_inner() {
		$loc = Store::loc();
		if ( $loc['page_id'] && get_post( $loc['page_id'] ) && 'trash' !== get_post_status( $loc['page_id'] ) ) {
			return Errors::make( 'aiag_exists', 'アクセスのページは、もう作ってあります。', 409, '「固定ページ」の一覧で開いてください。' );
		}
		// 前に作ったのに、ページの番号だけ覚えられなかったとき：印の付いたページを拾う（2つ作らない）
		$found = self::find_made_page();
		if ( $found ) {
			$r = Store::set_page( $found );
			return is_wp_error( $r ) ? $r : Store::admin_state();
		}
		$go    = ! Store::address_allowed();
		$title = $go ? '対応地域・お問い合わせ' : '店舗案内・アクセス';
		$intro = $go ? 'お伺いできる地域と、ご連絡先のご案内です。' : 'お店の場所・営業時間・行き方のご案内です。';
		$id    = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_name'    => $go ? 'area' : 'access',
				'guid'         => home_url( '/' . self::page_mark() ), // 行と一緒に入る印
				'post_content' => "<!-- wp:paragraph -->\n<p>" . esc_html( $intro ) . "</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[misago_store]\n<!-- /wp:shortcode -->",
				'meta_input'   => array( '_aiag_store_page' => Store::LOC ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return Errors::make( 'aiag_save_failed', 'ページを作れませんでした。', 500 );
		}
		$r = Store::set_page( (int) $id );
		return is_wp_error( $r ) ? $r : Store::admin_state();
	}

	/** 今あるページを、アクセスのページとして使う（中身は変えない。部品のショートコードを案内する）。 */
	public static function use_page( $page_id ) {
		$p = get_post( (int) $page_id );
		if ( ! $p || 'page' !== $p->post_type || 'trash' === $p->post_status ) {
			return Errors::make( 'aiag_invalid', '固定ページを選んでください。', 422 );
		}
		$r = Store::set_page( (int) $p->ID );
		return is_wp_error( $r ) ? $r : Store::admin_state();
	}

	public static function menu_info() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return array( 'kind' => 'block', 'editor' => admin_url( 'site-editor.php?path=%2Fnavigation' ) );
		}
		$menus = array();
		foreach ( wp_get_nav_menus() as $m ) {
			$menus[] = array( 'id' => (int) $m->term_id, 'name' => $m->name, 'has' => self::menu_has_page( (int) $m->term_id ) );
		}
		$locs = get_nav_menu_locations();
		return array( 'kind' => 'classic', 'menus' => $menus, 'primary' => $locs ? (int) reset( $locs ) : 0 );
	}

	private static function menu_has_page( $menu_id ) {
		$pid = Store::loc()['page_id'];
		if ( ! $pid ) {
			return false;
		}
		foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $it ) {
			if ( 'post_type' === $it->type && (int) $it->object_id === (int) $pid ) {
				return true;
			}
		}
		return false;
	}

	/** クラシックテーマで、選んだメニューの最後に「アクセス」を1つ足す（同じものがあれば足さない）。 */
	public static function add_to_menu( $menu_id ) {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return Errors::make( 'aiag_invalid', 'このテーマのメニューは、サイトエディターで足します。', 422 );
		}
		$v = Store::public_view();
		if ( ! $v || ! $v['page_id'] ) {
			return Errors::make( 'aiag_invalid', '先にアクセスのページを公開してください。', 422 );
		}
		$menu = wp_get_nav_menu_object( (int) $menu_id );
		if ( ! $menu ) {
			return Errors::make( 'aiag_invalid', 'メニューを選んでください。', 422 );
		}
		if ( self::menu_has_page( (int) $menu->term_id ) ) {
			return Store::admin_state();
		}
		$lock = Atomic::lock( 'aiag_store_menu_busy', 60 );
		if ( false === $lock ) {
			return Errors::make( 'aiag_busy', 'いま、メニューに足しています。少し待ってから画面を読み直してください。', 409 );
		}
		try {
			return self::add_to_menu_inner( $menu, $v );
		} finally {
			Atomic::unlock( 'aiag_store_menu_busy', $lock );
		}
	}

	private static function add_to_menu_inner( $menu, array $v ) {
		if ( self::menu_has_page( (int) $menu->term_id ) ) {
			return Store::admin_state();
		}
		// 前に MISAGO が足している途中で止まった項目（MISAGO の印があり、行き先がまだ書かれていない）だけを片付ける。
		// 印の無い項目（ほかの編集の途中かもしれない）には、手を付けない。
		global $wpdb;
		$half = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM %i p INNER JOIN %i tr ON tr.object_id = p.ID INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'nav_menu' AND tt.term_id = %d LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_menu_item_object_id' WHERE p.post_type = 'nav_menu_item' AND p.guid LIKE %s AND m.meta_id IS NULL LIMIT 20",
				$wpdb->posts,
				$wpdb->term_relationships,
				$wpdb->term_taxonomy,
				(int) $menu->term_id,
				$wpdb->postmeta,
				'%' . $wpdb->esc_like( self::menu_mark() )
			)
		);
		foreach ( (array) $half as $hid ) {
			wp_delete_post( (int) $hid, true );
		}
		// 足す項目に、行と一緒に入る印（guid）を付ける
		$mark = static function ( $data ) {
			if ( 'nav_menu_item' === ( $data['post_type'] ?? '' ) && empty( $data['guid'] ) ) {
				$data['guid'] = home_url( '/' . self::menu_mark() );
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $mark, 1 );
		$r = wp_update_nav_menu_item(
			(int) $menu->term_id,
			0,
			array(
				'menu-item-object-id' => (int) $v['page_id'],
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-status'    => 'publish',
				'menu-item-title'     => Store::address_allowed() ? 'アクセス' : '対応地域',
			)
		);
		remove_filter( 'wp_insert_post_data', $mark, 1 );
		if ( is_wp_error( $r ) ) {
			return Errors::make( 'aiag_save_failed', 'メニューに足せませんでした。', 500 );
		}
		return Store::admin_state();
	}

	/** MISAGO がメニューに足した項目の印。 */
	public static function menu_mark() {
		return '?misago_store_menu=' . Store::LOC;
	}
}
