<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 管理画面（メニュー「MISAGO SEO」）。1枚の画面の上にタブを並べる。
 * 直販版は aiag_admin_tabs でタブを足し、aiag_settings_page で「設定」→「設定」タブに項目を足す。
 */
final class Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'bar' ), 100 );
		add_action( 'admin_footer', array( __CLASS__, 'bar_script' ) );
		add_action( 'admin_notices', array( __CLASS__, 'php_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_title', array( __CLASS__, 'admin_title' ), 99, 2 );
		add_action( 'wp_dashboard_setup', array( HomePage::class, 'dashboard_setup' ) ); // 0.9.34：WordPress のダッシュボードにも［今日の頼み文をコピー］
	}

	/**
	 * 0.9.10：ブラウザのタブの題名。メニューに出さない画面（aiag-work など）があると、WordPress が別のプラグインの
	 * 画面の題名（「先生のプロフィール」など）を出してしまうことがあるので、MISAGO SEO の画面では決めて出す。
	 */
	public static function admin_title( $title, $orig = '' ) {
		$page = sanitize_key( (string) ( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 0 !== strpos( $page, 'aiag' ) ) {
			return $title;
		}
		$tabs = self::tabs();
		$cur  = sanitize_key( (string) ( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$name = ( 'aiag' === $page && isset( $tabs[ $cur ] ) ) ? wp_strip_all_tags( (string) $tabs[ $cur ][0] ) . ' ‹ ' : '';
		return $name . 'MISAGO SEO ‹ ' . get_bloginfo( 'name' );
	}

	/**
	 * 1.0.0：画面の JavaScript は、WordPress の決まりどおり wp_add_inline_script() でフッターに出す。
	 * 中身の HTML はその前に出ているので、要素はそろっている。
	 *
	 * @param string $js JavaScript（<script> タグなし）。
	 */
	/**
	 * 画面の一部（主に JS）を文字として受け取る。ob_start と ob_get_clean を同じ関数の中で必ず対にする
	 * （WordPress 公式の審査 2026-11-11：出力バッファを開いたままにしない）。
	 */
	public static function capture( callable $fn ) {
		ob_start();
		try {
			$fn();
		} finally {
			$out = (string) ob_get_clean();
		}
		return $out;
	}

	public static function inline_script( $js ) {
		if ( ! wp_script_is( 'aiag-inline', 'registered' ) ) {
			wp_register_script( 'aiag-inline', false, array(), AIAG_VERSION, true );
		}
		wp_enqueue_script( 'aiag-inline' );
		wp_add_inline_script( 'aiag-inline', $js );
	}

	/** 画面の見た目（MISAGO SEO の画面だけ）と、管理バーの［AIを止める］の色（どの画面でも）。 */
	public static function assets() {
		if ( current_user_can( 'aiag_manage' ) && wp_style_is( 'admin-bar', 'registered' ) ) {
			wp_add_inline_style( 'admin-bar', '#wp-admin-bar-aiag-kill>a{background:#b32d2e!important;color:#fff!important;font-weight:600}#wp-admin-bar-aiag-kill.aiag-killed>a{background:#646970!important}' );
		}
		$page = sanitize_key( (string) ( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'dashboard' === $screen->id && current_user_can( 'aiag_manage' ) ) {
			wp_enqueue_style( 'aiag-admin', plugins_url( 'assets/admin.css', AIAG_FILE ), array(), AIAG_VERSION );
			wp_enqueue_script( 'aiag-admin-ui', plugins_url( 'assets/admin-ui.js', AIAG_FILE ), array(), AIAG_VERSION, false );
		}
		if ( 0 === strpos( $page, 'aiag' ) ) {
			wp_enqueue_style( 'aiag-admin', plugins_url( 'assets/admin.css', AIAG_FILE ), array(), AIAG_VERSION );
			// 0.9.10：確認・お知らせを画面の中に出す（AIのアプリの内蔵ブラウザでは confirm・alert・新しいタブが働かないため）
			wp_enqueue_script( 'aiag-admin-ui', plugins_url( 'assets/admin-ui.js', AIAG_FILE ), array(), AIAG_VERSION, false );
		}
	}

	/** PHP の更新をすすめる版（これより古いと、PHP 本体のセキュリティの修正が終わっている・終わりが近い）。 */
	const PHP_RECOMMENDED = '8.2';

	/**
	 * PHP が古いときの案内。8.1 以上で動く（7.4 は対象外・0.9.37）。MISAGO SEO の画面だけに出し、閉じられる。
	 */
	public static function php_notice() {
		if ( version_compare( PHP_VERSION, self::PHP_RECOMMENDED, '>=' ) || ! current_user_can( 'aiag_manage' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_aiag' !== $screen->id || get_user_meta( get_current_user_id(), 'aiag_php_notice_closed', true ) === PHP_VERSION ) {
			return;
		}
		$v = explode( '.', PHP_VERSION );
		echo '<div class="notice notice-warning is-dismissible" id="aiag-php-notice"><p>' . esc_html( sprintf( 'このサイトの PHP は %s です。この版は、PHP 本体のセキュリティの修正が終わっているか、終わりが近い版です。MISAGO SEO はこのままでも動きますが、サイトを守るため、サーバーの管理画面で PHP を %s 以上に上げることをおすすめします（サーバー会社やホームページの制作会社に相談してください）。', $v[0] . '.' . ( $v[1] ?? '0' ), self::PHP_RECOMMENDED ) ) . '</p></div>';
		?>
		<?php $aiag_js = self::capture( function () { ?>
		(function(){
			var n=document.getElementById('aiag-php-notice'); if(!n) return;
			n.addEventListener('click',function(e){
				if(!e.target.classList.contains('notice-dismiss')) return;
				fetch(<?php echo wp_json_encode( rest_url( 'aiag/v1/admin/php-notice-close' ) ); ?>,{method:'POST',headers:{'X-WP-Nonce':<?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>}});
			});
		})();
		<?php } ); self::inline_script( $aiag_js ); ?>
		<?php
	}

	/** 1枚の画面の上に並べるタブ（キー => [見出し, 表示する関数]）。 */
	public static function tabs() {
		$tabs = array(
			'home'     => array( 'ホーム', array( HomePage::class, 'page' ) ), // 0.9.31：いつも最初に開く画面
			'start'    => array( '設定の進み具合', array( Onboarding::class, 'page' ) ), // 入口は「はじめに」
			'settings' => array( '設定', array( __CLASS__, 'page' ) ),
			'keywords' => array( 'キーワード', array( KeywordsPage::class, 'page' ) ),
			'proposals' => array( 'タイトル案', array( ProposalsPage::class, 'page' ) ),
			'rankings' => array( '検索順位', array( SeoPage::class, 'rankings' ) ),
			'access'   => array( 'アクセス解析', array( AccessPage::class, 'page' ) ),
			'improve'  => array( '改善', array( SeoPage::class, 'improve' ) ),
			'store'    => array( 'お店への来店対策', array( StorePage::class, 'page' ) ), // 1.0.2：Google マップ
			'work'     => array( 'AIに頼む', array( WorkPage::class, 'page' ) ),
			'addon'    => array( 'アドオン', array( __CLASS__, 'addon' ) ),
		);
		$tabs = (array) apply_filters( 'aiag_admin_tabs', $tabs );
		// 「ホーム」「はじめに」は、直販版がタブを並べ直しても先頭に置く
		if ( isset( $tabs['start'] ) ) {
			$tabs = array( 'start' => $tabs['start'] ) + $tabs;
		}
		if ( isset( $tabs['home'] ) ) {
			$tabs = array( 'home' => $tabs['home'] ) + $tabs;
		}
		return $tabs;
	}

	public static function default_tab() {
		// 0.9.31：MISAGO SEO を開くと、いつも「ホーム」（AIに頼む文・前回までの作業）。
		// まだAIとつながっていない間だけ「はじめに」を開く。
		$st = Onboarding::state();
		if ( Onboarding::show_first() && ! $st['seen'] && ! $st['skipped'] ) {
			return 'start';
		}
		return (string) apply_filters( 'aiag_admin_default_tab', 'home' );
	}

	public static function menu() {
		add_menu_page( 'MISAGO SEO', 'MISAGO SEO', 'aiag_manage', 'aiag', array( __CLASS__, 'router' ), 'dashicons-chart-line' ); // 位置は指定しない（WordPress の標準メニューより下に出す・公式の審査 2026-11-11）
		// 以前のURL（AIの作業画面など）は、メニューに出さずに残す
		$hidden = array(
			'aiag-work'     => array( WorkPage::class, 'page' ),
			'aiag-keywords' => array( KeywordsPage::class, 'page' ),
		);
		foreach ( $hidden as $slug => $cb ) {
			$hook = add_submenu_page( '', 'MISAGO SEO', '', 'aiag_manage', $slug, $cb );
			if ( $hook ) {
				// メニューに出さない画面は、WordPress が画面の題名を持たないので入れておく（PHP 8.1 以降の注意を出さない）
				add_action(
					'load-' . $hook,
					static function () {
						$GLOBALS['title'] = 'MISAGO SEO'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					}
				);
			}
		}
		do_action( 'aiag_admin_menu' );
	}

	/**
	 * 0.9.16（直販版 0.9.27）：タブを大きな入口にまとめる。
	 * 無料の入口（はじめに・記事の提案・調べる・なおす・設定）に、直販版が「AIでつくる（Pro）」を足す。
	 * 中のタブの URL（?tab=…）は前と同じなので、前の案内・手順のリンクもそのまま開ける。
	 */
	const GROUPS = array(
		'home'     => array( 'label' => 'ホーム', 'icon' => 'admin-home', 'tabs' => array( 'home' ), 'intro' => '' ),
		'start'    => array( 'label' => 'はじめに', 'icon' => 'flag', 'tabs' => array( 'start', 'work' ), 'intro' => '' ),
		'suggest'  => array( 'label' => '記事の提案', 'icon' => 'lightbulb', 'tabs' => array( 'proposals', 'keywords' ), 'intro' => 'AIが、キーワードと検索の数字から、何を書くかを提案します。' ),
		'check'    => array( 'label' => '調べる・なおす', 'icon' => 'chart-line', 'tabs' => array( 'rankings', 'access', 'improve' ), 'intro' => '検索順位とアクセスを見て、AIが直すところを提案します。' ),
		'store'    => array( 'label' => 'Google マップ', 'icon' => 'location', 'tabs' => array( 'store' ), 'intro' => '' ),
		'pro'      => array( 'label' => 'AIでつくる', 'icon' => 'admin-customizer', 'tabs' => array( 'topics', 'posts', 'create', 'references', 'images', 'additions' ), 'intro' => 'AIが記事やページの下書きを作ります。確かめて［承認］すると、予約公開されます。', 'pro' => true, 'split' => 'references' ),
		'settings' => array( 'label' => '設定', 'icon' => 'admin-generic', 'tabs' => array( 'settings', 'addon' ), 'intro' => '' ),
	);

	/** 入口ごとのタブ（今あるタブだけ）。どの入口にも入っていないタブは「設定」に入れる。 */
	public static function groups( array $tabs ) {
		$groups = (array) apply_filters( 'aiag_admin_groups', self::GROUPS );
		$placed = array();
		$out    = array();
		foreach ( $groups as $g => $def ) {
			$keys = array();
			foreach ( (array) $def['tabs'] as $k ) {
				if ( isset( $tabs[ $k ] ) ) {
					$keys[]       = $k;
					$placed[ $k ] = true;
				}
			}
			$out[ $g ] = $def + array( 'keys' => $keys );
		}
		foreach ( array_keys( $tabs ) as $k ) {
			if ( empty( $placed[ $k ] ) && isset( $out['settings'] ) ) {
				$out['settings']['keys'][] = $k;
			}
		}
		return array_filter(
			$out,
			static function ( $g ) {
				return ! empty( $g['keys'] );
			}
		);
	}

	/**
	 * 0.9.34：タブごとの「この画面ですること」（何をするか・何のためか・押すまで何が変わらないか）。直販版が足す。
	 */
	public static function purposes() {
		return (array) apply_filters(
			'aiag_tab_purpose',
			array(
				'home'      => 'いつも最初に開く画面です。「次にすること」を1つだけ出します。AI に頼むときは「今日の頼み文」をコピーして貼るだけです。',
				'start'     => '最初の設定を、上から1つずつ済ませる画面です。済むと AI が正しく動きます。✓ の横に、なぜ済みになったかが出ます。',
				'work'      => 'AI が作業に使う画面です。AI に頼むときは、ホームの「今日の頼み文」を使ってください（ここで押すものはありません）。',
				'proposals' => 'AI が出した記事のタイトル案から、書いてほしいものを選ぶ画面です。選ぶまで記事は作られません。',
				'keywords'  => '検索されたい言葉を、メイン → サブ → サブサブの木の形で登録する画面です。下の段には、上の段の言葉を書きません（つないだ言葉で検索を追います）。',
				'rankings'  => 'Search Console の数字を取り込み、検索の順位を見て、上げたいキーワードに［目標］［重要］を付ける画面です。付けた言葉を AI が上げにいきます。',
				'access'    => 'どのページが読まれているか、どこから来たかを見る画面です。見るだけで、何も変わりません。',
				'improve'   => 'AI が出した直し方を確かめて、［反映する］か［見送る］を選ぶ画面です。押すまで記事は変わりません。反映したものは、あとで順位を比べます。',
				'store'     => 'お店に来てもらう・伺う商売のための画面です。お客さまとどこで会うかを選び、Google マップへの登録を一歩ずつ進め、ホームページに地図つきのアクセスのページを作ります。押すまで何も変わりません。',
				'settings'  => 'サイトの情報や、AI の動き方を決める画面です。［保存］を押すまで変わりません。',
				'addon'     => 'MISAGO Pro（記事を書く・直す機能）の案内です。',
			)
		);
	}

	/** その入口のタブが全部、鍵付き（ライセンスが無い）か。 */
	private static function group_locked( array $g, array $tabs ) {
		foreach ( $g['keys'] as $k ) {
			if ( false === strpos( (string) ( $tabs[ $k ][2] ?? '' ), 'aiag-locked' ) ) {
				return false;
			}
		}
		return true;
	}

	/** 「はじめに」の、まだ済んでいない項目の数（5分覚える）。 */
	public static function setup_left() {
		$n = get_transient( 'aiag_setup_left' );
		if ( false === $n ) {
			$st = Setup::status();
			$n  = 0;
			foreach ( $st['items'] as $it ) {
				if ( ! $it['done'] && empty( $it['optional'] ) && ( 'free' === $it['group'] || $st['paid'] ) ) {
					++$n;
				}
			}
			set_transient( 'aiag_setup_left', $n, 5 * MINUTE_IN_SECONDS );
		}
		return (int) $n;
	}

	/** 1枚の画面：上に入口、その下に入口の中のタブ、下に選んだタブの中身。 */
	public static function router() {
		$tabs = self::tabs();
		$cur  = sanitize_key( (string) ( $_GET['tab'] ?? self::default_tab() ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $tabs[ $cur ] ) ) {
			$cur = isset( $tabs[ self::default_tab() ] ) ? self::default_tab() : 'settings';
		}
		$groups = self::groups( $tabs );
		$curg   = 'settings';
		foreach ( $groups as $g => $def ) {
			if ( in_array( $cur, $def['keys'], true ) ) {
				$curg = $g;
			}
		}
		$badges = array();
		if ( 'start' === $cur ) {
			delete_transient( 'aiag_setup_left' ); // 「はじめに」を開いたときは、一覧と同じ数にする
		}
		$left   = self::setup_left();
		if ( $left > 0 ) {
			$badges['start'] = 'あと' . $left;
		}
		$badges = (array) apply_filters( 'aiag_admin_badges', $badges );

		echo '<div class="wrap aiag-system"><h1>MISAGO SEO</h1>';
		echo '<nav class="aiag-groups" aria-label="MISAGO SEO の入口">';
		$i = 0;
		foreach ( $groups as $g => $def ) {
			$locked = ! empty( $def['pro'] ) && self::group_locked( $def, $tabs );
			if ( ! empty( $def['pro'] ) ) {
				echo '<span class="sep"></span>';
			}
			$cls  = ( $g === $curg ? 'on ' : '' ) . ( ! empty( $def['pro'] ) ? 'pro ' : '' ) . ( 'settings' === $g ? 'last' : '' );
			$href = admin_url( 'admin.php?page=aiag&tab=' . $def['keys'][0] );
			if ( ! empty( $badges[ $g ] ) && 'start' === $g ) {
				$href .= '&next=1'; // 0.9.28：まだの項目までスクロールする
			} elseif ( ! empty( $badges[ $g ] ) && 'pro' === $g && isset( $tabs['posts'] ) ) {
				$href = admin_url( 'admin.php?page=aiag&tab=posts' ); // 確認待ちの記事へ
			}
			echo '<a class="' . esc_attr( trim( $cls ) ) . '" href="' . esc_url( $href ) . '"><span class="dashicons dashicons-' . esc_attr( $locked ? 'lock' : $def['icon'] ) . '" aria-hidden="true"></span>' . esc_html( $def['label'] );
			if ( ! empty( $def['pro'] ) ) {
				echo ' <span class="tag">Pro</span>';
			}
			if ( ! empty( $badges[ $g ] ) && ! $locked ) {
				echo ' <span class="bdg">' . esc_html( (string) $badges[ $g ] ) . '</span>';
			}
			echo '</a>';
			++$i;
		}
		echo '</nav>';

		$def    = $groups[ $curg ];
		$locked = ! empty( $def['pro'] ) && self::group_locked( $def, $tabs );
		if ( ! $locked && count( $def['keys'] ) > 1 ) {
			echo '<nav class="aiag-sub">';
			foreach ( $def['keys'] as $k ) {
				if ( ! empty( $def['split'] ) && $def['split'] === $k ) {
					echo '<span class="lbl">AIの書き方：</span>';
				}
				echo '<a class="' . ( $k === $cur ? 'on' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=aiag&tab=' . $k ) ) . '">' . esc_html( $tabs[ $k ][0] ) . '</a>';
			}
			echo '</nav>';
		}
		// 0.9.34：どの画面にも、いちばん上に「この画面ですること」を1行（何をするか・何のためか）
		$purpose = self::purposes();
		if ( ! $locked && isset( $purpose[ $cur ] ) ) {
			echo '<p class="aiag-purpose"><strong>' . esc_html( wp_strip_all_tags( (string) $tabs[ $cur ][0] ) . '：' ) . '</strong>' . esc_html( $purpose[ $cur ] ) . '</p>';
		} elseif ( ! $locked && '' !== $def['intro'] ) {
			echo '<p class="aiag-intro">' . esc_html( $def['intro'] ) . '</p>';
		} elseif ( $locked || count( $def['keys'] ) <= 1 ) {
			echo '<div style="height:12px"></div>';
		}
		self::weekly_notice( $cur );
		$html = self::capture( function () use ( $cur, $curg, $def, $locked, $tabs ) {
		if ( $locked && has_action( 'aiag_admin_group_locked' ) ) {
			do_action( 'aiag_admin_group_locked', $curg, $def ); // 直販版が「Pro のライセンスで使えます」をまとめて出す
		} else {
			call_user_func( $tabs[ $cur ][1] );
		}
		} );
		// 各タブの中身の大見出しは、上のタブと重なるので外す
		echo preg_replace( '#<h1>.*?</h1>#s', '', $html, 1 ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
	}

	/**
	 * 週に1回の作業の案内：AIとつないだあと、7日以上AIの作業が無ければ、今週の作業を頼む文を出す。
	 * 直販版なら「今週の記事（7日分）」、無料版なら「改善案」。
	 */
	private static function weekly_notice( $tab ) {
		if ( 'start' === $tab || 'work' === $tab || 'home' === $tab ) {
			return;
		}
		$seen = Onboarding::state()['seen'];
		if ( ! $seen || time() - (int) $seen['last'] < 7 * DAY_IN_SECONDS ) {
			return;
		}
		$days = (int) floor( ( time() - (int) $seen['last'] ) / DAY_IN_SECONDS );
		// 0.9.34：頼む文は、ホームの「今日の頼み文」1つにそろえる
		echo '<div class="notice notice-warning inline aiag-weekly"><p><strong>' . esc_html( $days . '日間、AIの作業がありません。' ) . '</strong>' . esc_html( 'ホームの「今日の頼み文」をコピーして、AI のチャットに貼ってください。' ) . ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=aiag&tab=home' ) ) . '">' . esc_html( 'ホームを開く' ) . '</a></p></div>';
	}

	/** 管理画面の上部に常に［AIを止める］を表示する。 */
	public static function bar( $bar ) {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			return;
		}
		$killed = Control::is_killed();
		$bar->add_node(
			array(
				'id'    => 'aiag-kill',
				'title' => $killed ? '■ AI停止中（再開する）' : '■ AIを止める',
				'href'  => '#',
				'meta'  => array( 'class' => $killed ? 'aiag-killed' : '' ),
			)
		);
	}

	public static function bar_script() {
		if ( ! current_user_can( 'aiag_manage' ) ) {
			return;
		}
		$killed = Control::is_killed() ? 'true' : 'false';
		$nonce  = wp_create_nonce( 'wp_rest' );
		$root   = esc_url_raw( rest_url( 'aiag/v1/' ) );
		$what   = Plugin::agent_active() ? 'AIの書き込みと予約公開' : 'AIの書き込み';
		?>
		<?php $aiag_js = self::capture( function () use ( $killed, $nonce, $root, $what ) { ?>
		(function(){
			var a=document.querySelector('#wp-admin-bar-aiag-kill>a'); if(!a) return;
			a.addEventListener('click',function(e){
				e.preventDefault();
				var killed=<?php echo $killed; // phpcs:ignore ?>;
				var what='<?php echo esc_js( $what ); ?>';
				var msg=killed?(what+'を再開しますか？'):(what+'を止めますか？（記事の状態はそのまま残ります）');
				(window.aiagConfirm?window.aiagConfirm(msg):Promise.resolve(window.confirm(msg))).then(function(ok){ if(!ok) return;
				fetch('<?php echo esc_js( $root ); ?>admin/'+(killed?'unkill':'kill'),{method:'POST',headers:{'X-WP-Nonce':'<?php echo esc_js( $nonce ); ?>'}})
				.then(function(r){return r.json();}).then(function(){location.reload();});
				});
			});
		})();
		<?php } ); self::inline_script( $aiag_js ); ?>
		<?php
	}

	/** 「設定」→「アドオン」タブ：直販版の紹介と、試すまでの流れ（直販版が入ると、直販版がライセンスの画面に置き換える）。 */
	public static function addon() {
		$try = Onboarding::links()['agent_page'];
		$cta = '<p class="aiag-ad-cta"><a class="button button-primary button-hero" href="' . esc_url( $try ) . '" target="_blank" rel="noopener">3か月無料で始める（CIHWEB）</a><span><strong>お名前・サイトのURL・メールアドレスだけで、今すぐ始められます。</strong><br>最初の3か月は無料です。順位とアクセスがどう変わったかを確かめてから、続けるかを決められます。続けるときだけ、お支払いの登録をしていただきます。</span></p><p class="aiag-ad-privacy"><span class="dashicons dashicons-shield" aria-hidden="true"></span> 最近の個人情報の流出の問題を受けて、ご登録いただくのはお名前・サイトのURL・メールアドレスだけにしています。それ以外の個人情報はいただきません。お支払いのクレジットカードの情報は、カード決済の会社（Stripe）にだけ渡り、当社では受け取らず、保存もしません。</p>';
		?>
		<div class="wrap aiag-addon">
			<h1>アドオン</h1>

			<div class="aiag-addon-card aiag-ad-hero">
				<p class="aiag-ad-kicker">追加のプラグイン　MISAGO Pro</p>
				<h2>改善案どおりに直す。記事を書く。ページも作る。<br>AIが、毎週の順位を見ながら進めます。</h2>
				<p>このプラグイン（MISAGO SEO Check）は、検索の動きを確かめて、AIが改善案を出すところまでです。本文は書き換えません。<br>MISAGO Pro を足すと、AIが案を記事に反映し、上げたいキーワードのための新しい記事を、1日1本ずつ下書きで用意します。<strong>公開するかどうかは、いつもあなたが決めます。</strong></p>
				<p class="aiag-ad-free"><strong>最初の3か月は無料です。</strong>無料の間に、順位の変化をご自身の目で確かめてください。</p>
				<?php echo $cta; // phpcs:ignore WordPress.Security.EscapeOutput -- 上で組み立てたもの ?>
			</div>

			<div class="aiag-addon-card">
				<h2>できるようになること</h2>
				<table class="widefat aiag-ad-compare">
					<thead><tr><th></th><th>MISAGO SEO Check（今のまま・無料）</th><th>＋ MISAGO Pro</th></tr></thead>
					<tbody>
						<tr><th>上げたいキーワード</th><td>選べる・順位を見られる</td><td>同じ（AIが、選んだキーワードを上から順に取りかかります）</td></tr>
						<tr><th>改善案</th><td>AIが案を出す（直すのはご自身で）</td><td><strong>［反映する］［直して］で、AIの案が記事に入ります</strong></td></tr>
						<tr><th>新しい記事</th><td>記事の案（タイトル・見出し）まで</td><td><strong>キーワードとサブキーワードから、AIが下書きを書きます</strong>（1日1本〜7日に1本）</td></tr>
						<tr><th>ページづくり</th><td>—</td><td><strong>新しいページ・LP・ECショップ・アフィリエイトのページを、AIが下書きで作ります</strong></td></tr>
						<tr><th>公開</th><td>—</td><td>あなたが承認した記事を、決めた間隔で予約公開</td></tr>
						<tr><th>結果の確認</th><td>検索順位の表</td><td>反映した改善は14日後に順位を比べ、毎週の作業の最初に順位を報告します</td></tr>
						<tr><th>AI 検索</th><td>—</td><td><strong>Google と Bing の AI の答えに、どのページが何回出たかを、AI が週1回読んで記録します</strong></td></tr>
					</tbody>
				</table>
			</div>

			<div class="aiag-addon-card">
				<h2>AI 検索にも対応：Google と Bing の「AI の答え」に、あなたのページは出ていますか？</h2>
				<p>今は、検索するといちばん上に AI の答え（Google の「AI による概要」・Bing の Copilot の答え）が出ることが増えました。ふつうの順位だけでは、AI の答えに自分のページが使われているかは分かりません。</p>
				<ul class="aiag-ad-grid">
					<li><b>AI の答えに出たページ</b>Google と Bing が出している数（ページごとに何回出たか）を、AI が週1回読んで、表にまとめます</li>
					<li><b>前の週とくらべる</b>増えたページ・減ったページ・新しく出たページが、ひと目で分かります</li>
					<li><b>AI が見つけた言葉</b>Bing の AI が、どんな言葉であなたのサイトを見つけたかも分かります</li>
					<li><b>キーワードごとの確かめ</b>頼めば、上げたいキーワードを実際に検索して、AI の答えが出るか・引用されているかを記録します</li>
					<li><b>AI から来た人</b>ChatGPT・Gemini・Copilot などから、ホームページに何人来たかも見られます（アクセス解析とつないだとき）</li>
					<li><b>直し方の案</b>AI の答えに出ていない大事なページには、出やすくする直し方（冒頭に答えを1文で・よくある質問など）を案にします</li>
				</ul>
				<p class="description">数字は、Google と Bing が出しているものを AI が読んだ記録です。AI の答えは、見る人・時間・場所で変わります。「AI の答えに必ず出る」ことは、だれにも約束できません。使うときは、AI のアプリの中のブラウザで Google Search Console と Bing Webmaster Tools に1回ログインしておきます。</p>
			</div>

			<div class="aiag-addon-card">
				<h2>ブログだけでなく、ホームページづくりもAIに頼めます</h2>
				<p>MISAGO Pro のAIは、あなたの WordPress の画面を操作して作業します。ホームページ制作会社に頼んでいたようなことも、AIのチャットで頼むだけで、あなたのドメインの中に作れます。</p>
				<ul class="aiag-ad-grid">
					<li><b>新しいページ</b>サービスの紹介・料金・よくある質問・会社概要など</li>
					<li><b>LP（販売ページ）</b>「ここにこの写真」「この順番で」と伝えるだけで、1枚の販売ページに</li>
					<li><b>ECショップ</b>WooCommerce か Welcart を選んで、ショップの設定・商品の登録・商品説明まで</li>
					<li><b>アフィリエイト</b>A8.net・もしも・Amazon・楽天などの広告を登録して、紹介記事やLPに。「広告（PR）」の表示も自動で</li>
					<li><b>そのページのSEO</b>タイトル・説明文・見出し・構造化データを入れ、ページへ人を呼ぶ記事も書きます</li>
					<li><b>今のページの直し</b>順位を見て、見出しと中身を足して厚くします</li>
				</ul>
				<p class="description">作ったものは、すべて下書きで保存されます。あなたが確かめて公開するまで、ホームページは変わりません。決済の申し込み・特定商取引法の表記・商品の値段など、お客様ご自身に決めていただくことは、AIが場所と書き方を1つずつ案内します。</p>
			</div>

			<div class="aiag-addon-card">
				<h2>MISAGO SEO と相性のいいプラグイン</h2>
				<table class="widefat">
					<tbody>
						<tr><th style="width:220px"><a href="https://wordpress.org/plugins/cihweb-anywhere-cart/" target="_blank" rel="noopener">CIHWEB Anywhere Cart</a><br><span class="description">WordPress.org で公開（無料）</span></th><td>記事やページの好きな場所に「購入ボタン」を置けるプラグインです。商品を1つ登録すると、販売ページ・ブロック・バナーができます。銀行振込・クレジットカード（Stripe）・JPYC で支払えます。特定商取引法の表記なども用意されます。MISAGO SEO のAIに、商品の紹介記事やLPを書いてもらい、そこに購入ボタンを置く使い方ができます。</td></tr>
					</tbody>
				</table>
				<p class="description">設定が難しいときは、CIH が代わりに設定します（有料）。</p>
			</div>

			<div class="aiag-addon-card">
				<h2>改善の［反映する］［直して］</h2>
				<ul class="aiag-ad-list">
					<li>上げたいキーワードで今出ているページを、AIが読みます。検索している人が知りたいのに、まだ書かれていない話題を見つけ、<strong>見出し（H2）とその中身を書き足して、記事に厚みを出します。</strong>今ある文章は消しません。</li>
					<li>誤字・分かりにくい文・古い情報は、「どこを・どう直すか」の案として出し、［直して］を押すと直ります。</li>
					<li>押すまで記事は変わりません。使わない案は［見送る］で、何も変えずに片付けます。</li>
					<li>反映する前の本文を残すので、いつでも［元に戻す］で戻せます。反映した14日後に、順位と表示回数を前と比べます。</li>
				</ul>
			</div>

			<div class="aiag-addon-card">
				<h2>1週間の流れ（週に1回、AIに頼むだけ）</h2>
				<ol class="aiag-ad-steps">
					<li><b>順位を確かめる</b>　上げたいキーワードの、直近7日と28日の順位をAIが読み、上がった・下がった・まだ圏外のものを報告します。</li>
					<li><b>7本のテーマを決める</b>　まだ記事の無いキーワード・圏外のキーワードを先に。今のページを支える関連の言葉も選びます。</li>
					<li><b>タイトル案を7件</b>　チャットに番号つきで出します。書いてほしい番号を返すだけです（「全部」でも）。</li>
					<li><b>下書きを書く</b>　1本ずつ、違う書き方で書きます。会社の情報と参考ページに書いてある事実だけを使います。</li>
					<li><b>あなたが確かめて承認</b>　「AIでつくる」→「記事」タブで読んで、承認するだけです。</li>
					<li><b>毎日1本ずつ公開</b>　承認した記事を、決めた間隔（1日1本〜7日に1本）で予約公開します。</li>
					<li><b>翌週、また順位から</b>　順位の動きを見て、次の7本と改善を決めます。</li>
				</ol>
				<p class="description">一度にたくさん公開することはしません。短い間に大量の記事を出すと、検索エンジンに好まれないためです（月31本より多い設定には、注意の確認が出ます）。</p>
			</div>

			<div class="aiag-addon-card aiag-ad-example">
				<h2>たとえば、こんなふうに進みます（説明のための例です）</h2>
				<p>上げたいキーワードに「○○市 居酒屋」（今 12位）と「○○市 日帰り温泉」（圏外）を選んだ場合：</p>
				<table class="widefat">
					<thead><tr><th>キーワード</th><th>今</th><th>目標</th><th>AIがすること</th></tr></thead>
					<tbody>
						<tr><td>○○市 居酒屋</td><td>12位</td><td>10位以内</td><td>今出ている「居酒屋の案内」ページに、「予算と人数で選ぶ」「予約のときに確かめること」の見出しを足す案。関連の記事「○○駅前で一人で入りやすい居酒屋の探し方」を書き、案内ページへリンクする。</td></tr>
						<tr><td>○○市 日帰り温泉</td><td>圏外</td><td>50位以内</td><td>まだ専用のページが無いので、「○○市 日帰り温泉の選び方（エリア・料金の目安・休館日の確かめ方）」の記事を書く。既存の温泉の一覧ページからリンクする。</td></tr>
					</tbody>
				</table>
				<p>翌週は、2つの順位の動きを報告し、上がっていれば次の段（10位以内なら3位以内）へ、動きが無ければ別の話題で記事を足します。</p>
			</div>

			<div class="aiag-addon-card">
				<h2>人が書いたように、ていねいに書く工夫</h2>
				<ul class="aiag-ad-list">
					<li><b>21,600通りの書き方</b>　記事の型（手順・悩み解決・比較・料金・地域・依頼の流れ・チェックリスト・よくある失敗・初心者向け・質問集の10種類）、書き出し・進め方・締め・語り口・見出しの数を組み合わせ、1本ごとに変えます。続けて読んでも、同じ形の記事が並びません。</li>
					<li><b>決まり文句を使わない</b>　「いかがでしたか」のような言い回しや、同じ文末の繰り返しを避け、見出しごとに具体的な場面や例を入れます。</li>
					<li><b>上位のページを調べてから書く</b>　検索で上位のページが扱っている話題を調べ、足りない話題を補います。文章はまねません。</li>
					<li><b>事実だけを書く</b>　料金・実績・体験談は、会社のページや登録した資料にあるものだけ。分からないことは本文に書かずに「未確認事項」としてあなたに質問し、答えるまで公開されません。</li>
					<li><b>同じ記事を作らない</b>　過去の記事と似すぎたタイトルは出さず、同じキーワードは180日あけて使います。</li>
				</ul>
			</div>

			<div class="aiag-addon-card">
				<h2>SEOの基本の作業を、毎回きちんと</h2>
				<p>SEOの専門家が基本的に行っている作業を、AIが手順どおりに、記事ごとに行います。</p>
				<ul class="aiag-ad-grid">
					<li><b>キーワード</b>メイン＋サブキーワードの組み合わせで、検索する人の言葉に合わせる</li>
					<li><b>内部リンク</b>関連する記事・サービスのページへ、自然につなぐ</li>
					<li><b>問い合わせへの案内</b>記事の最後に、問い合わせページへやわらかく案内（入れる・入れないを選べます）</li>
					<li><b>説明文・キーワード</b>Rank Math などのSEOプラグインにも反映</li>
					<li><b>構造化データ</b>SEOプラグインが無いサイトでも、記事・パンくず・運営者の情報を出力</li>
					<li><b>図解・写真・アイキャッチ</b>手順・比較・チェックリストの図解、写真、アイキャッチを自動で</li>
				</ul>
			</div>

			<div class="aiag-addon-card">
				<h2>安心して任せられるように</h2>
				<ul class="aiag-ad-list">
					<li>AIが作るのは下書きだけです。公開はあなたの承認のあとです。</li>
					<li>画面上部の赤い［AIを止める］で、いつでもAIの書き込みと予約公開を止められます。</li>
					<li>今のデータ（サイトの情報・キーワード・順位の記録・改善案）は、そのまま引き継がれます。</li>
					<li>期限が切れても、このプラグインの機能（検索順位・アクセス解析・改善案・［元に戻す］）はそのまま使えます。書いた記事もそのまま残ります。</li>
				</ul>
				<p class="description">検索の順位は Google が決めるもので、MISAGO Pro が順位を約束するものではありません。上げたいキーワードの順位を毎週確かめ、改善と記事を積み重ねていくための道具です。</p>
			</div>

			<div class="aiag-addon-card aiag-ad-hero">
				<h2>始め方</h2>
				<ol class="aiag-addon-steps">
					<li>下のボタンから CIHWEB のページを開き、お名前・お使いになるサイトのURL・メールアドレスで申し込みます。</li>
					<li>ライセンスキーと、MISAGO Pro の入れ方の案内が表示されます（同じものがメールでも届きます）。</li>
					<li>このメニューに「設定」→「ライセンス」タブが出るので、ライセンスキーを入れます。<strong>キーを入れた日から3か月、無料で使えます。</strong></li>
					<li>続けるときは、「設定」→「ライセンス」タブの［更新の手続き］から、月払い・年払いを選びます。期限が近づくと、画面とメールでお知らせします。</li>
				</ol>
				<?php echo $cta; // phpcs:ignore WordPress.Security.EscapeOutput -- 上で組み立てたもの ?>
				<p class="description">MISAGO Pro には、このプラグイン（MISAGO SEO Check）の機能もすべて入っています。入れたあとは、このプラグインを無効にしてかまいません。今のデータは、そのまま引き継がれます。</p>
			</div>
		</div>
		<?php
	}

	/** 「設定」→「設定」タブ：状態・AIの接続・サイトの情報・AIへの頼み方。 */
	public static function page() {
		$nonce = wp_create_nonce( 'wp_rest' );
		$root  = esc_url_raw( rest_url( 'aiag/v1/' ) );
		?>
		<div class="wrap" id="aiag-app">
<h1>設定</h1>			<h2>状態</h2><table class="widefat striped" style="max-width:640px" id="aiag-status"><tbody><tr><td>読み込み中…</td></tr></tbody></table>
			<?php do_action( 'aiag_settings_page_top' ); ?>
			<h2>接続</h2>
			<p><button class="button" data-act="agent-user">エージェント用ユーザーを作る／パスワードを発行</button>
			<button class="button" data-act="revoke">接続用パスワードを失効させる</button></p>
			<p class="description">失効で止まるのは、接続用パスワードを使うAI（Claude Code・Codex など）だけです。ブラウザ方式も含めてAIの書き込みを全部止めるときは、画面上部の赤い［AIを止める］を押してください。</p>
			<pre id="aiag-secret"></pre>
			<h2>サイトの情報（入れなくてもかまいません）</h2>
			<p>空のままでかまいません。AIとつなぐと、AIがサイトのページを読んで入れます（<a href="<?php echo esc_url( admin_url( 'admin.php?page=aiag&tab=start' ) ); ?>">「はじめに」</a>）。AIが入れた項目には「AIが入れた」と出ます。ご自身で直した項目は、AIが上書きしません。</p>
			<table class="form-table" id="aiag-settings">
				<tr><th>ターゲット <span class="aiag-ai-badge" data-for="targets" hidden>AIが入れた</span></th><td><textarea name="targets" rows="3" class="large-text" placeholder="例：○○市で相続について相談したい50代以上&#10;例：会社設立を考えている個人事業主"></textarea><p class="description">誰に向けたサイトか。1行に1つ（10件まで）。AIはキーワードの組み合わせと書き方に使います。</p></td></tr>
				<?php foreach ( Settings::PROFILE_FIELDS as $pk => $pdef ) : ?>
				<tr><th><?php echo esc_html( $pdef[0] ); ?> <span class="aiag-ai-badge" data-for="<?php echo esc_attr( $pk ); ?>" hidden>AIが入れた</span></th><td><?php if ( in_array( $pk, array( 'services', 'strengths', 'service_urls', 'areas' ), true ) ) : ?><textarea name="profile_<?php echo esc_attr( $pk ); ?>" rows="3" class="large-text"></textarea><?php else : ?><input name="profile_<?php echo esc_attr( $pk ); ?>" class="regular-text"><?php endif; ?></td></tr>
				<?php endforeach; ?>
				<tr><th>ブラウザ方式</th><td><label><input type="checkbox" name="browser_mode" value="on"> 使う（管理者がログインした画面から、ClaudeなどのAIに頼める）</label></td></tr>
				<tr><th>説明文とSNS用の表示</th><td><label><input type="checkbox" name="head_meta" value="on"> SEOプラグイン（Rank Math・Yoast など）が無いとき、検索結果の説明文（meta description）とSNSで共有したときの表示（OGP）を出す</label><p class="description"><?php echo esc_html( Head::seo_plugin() ? Head::seo_plugin() . ' が有効なので、MISAGO からは出していません（SEOプラグインの設定が使われます）。' : 'SEOプラグインは見つかりませんでした。オンなら MISAGO が出します。' ); ?></p></td></tr>
				<tr><th>Bing などへの通知（IndexNow）</th><td><label><input type="checkbox" name="indexnow" value="on"> 記事・ページの公開・変更・公開取りやめのときに、自動で知らせる（おすすめ。送るのはページのURLだけです）</label><p class="description" id="aiag-inow"></p></td></tr>
			</table>
			<p><button class="button button-primary" data-act="save-settings">設定を保存</button></p>
			<h2 id="aiag-bing">Bing の検索の数字（任意）</h2>
			<div class="aiag-box" id="aiag-bing-box">
				<p>Bing Webmaster Tools の APIキーを貼ると、1日1回 Bing の数字（言葉ごとの表示・クリック・順位）を取ってきて、「調べる・なおす」→「検索順位」タブで Google と並べて見られます。</p>
				<p class="description">キーの場所：Bing Webmaster Tools の右上の歯車（設定）→「API アクセス」→「API キー」。キーはパスワードと同じです。AI のチャットには貼らないでください。ここに保存したキーは画面に最後の4文字だけ出し、AI には渡しません。</p>
				<p id="bing-state">読み込み中…</p>
				<p id="bing-key-row"><input type="password" id="bing-key" class="regular-text" autocomplete="off" placeholder="APIキーを貼る"> <button type="button" class="button button-primary" id="bing-save">保存して取り込む</button></p>
				<p id="bing-site-row" hidden>Bing に登録しているサイト：<select id="bing-site"></select> <button type="button" class="button" id="bing-site-save">このサイトにする</button></p>
				<p id="bing-actions" hidden><button type="button" class="button" id="bing-fetch">今すぐ取り込む</button> <button type="button" class="button-link" id="bing-forget" style="color:#b32d2e">キーを消す</button> <span id="bing-msg"></span></p>
			</div>
			<?php do_action( 'aiag_settings_page' ); ?>
			<h2>AIに頼む：ブラウザ方式（Claudeアプリなど）</h2>
			<p>このWordPressに管理者としてログインしたブラウザを、AIに操作してもらう方式です。接続用パスワードは要りません。<br>
			AIのチャットに次の文を貼り付けて、書き換える行だけ書き換えて送ってください。AIは<a href="<?php echo esc_url( admin_url( 'admin.php?page=aiag&tab=work' ) ); ?>">「はじめに」→「AIに頼む」タブ</a>で作業します。</p>
			<textarea id="aiag-browser-request" rows="7" class="large-text" readonly><?php echo esc_textarea( Prompts::get( 'browser-request' ) ); ?></textarea>
			<p><button class="button" data-act="copy" data-target="aiag-browser-request">コピー</button></p>
			<h2 id="aiag-api">AIに頼む：API方式（Claude Code・Codex）</h2>
			<p>Claude Code・Codex のチャットに、次の文をそのまま貼り付けてください。上の［エージェント用ユーザーを作る／パスワードを発行］で出た接続用パスワードを使います。</p>
			<textarea id="aiag-guide" rows="10" class="large-text" readonly></textarea>
			<p><button class="button" data-act="copy" data-target="aiag-guide">コピー</button></p>
		</div>
		<?php $aiag_js = self::capture( function () use ( $nonce, $root ) { ?>
		(function(){
			var root='<?php echo esc_js( $root ); ?>', nonce='<?php echo esc_js( $nonce ); ?>';
			function api(path,method,body){if(root.indexOf('?')>=0)path=path.replace('?','&');return fetch(root+path,{method:method||'GET',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined}).then(function(r){return r.json();});}
			function bingShow(b){
				var e=function(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;};
				if(!b||b.code){ document.getElementById('bing-state').textContent=b&&b.message?b.message:''; return; }
				var st=document.getElementById('bing-state');
				if(!b.has_key){ st.textContent='まだ登録していません。'; }
				else { st.innerHTML='登録済み（キーの最後の4文字：<code>'+e(b.key_last4)+'</code>）'+(b.fetched_at?'　最後に取り込んだ日時：'+e(b.fetched_at)+'（'+e(b.from)+'〜'+e(b.to)+'・'+b.queries+'語）':'')+(b.next?'　次の自動取り込み：'+e(b.next):'')+(b.error?'<br><span style="color:#b32d2e">'+e(b.error)+'</span>':''); }
				document.getElementById('bing-key').placeholder=b.has_key?'キーを変えるときだけ貼る':'APIキーを貼る';
				var sel=document.getElementById('bing-site'); sel.innerHTML=(b.sites||[]).map(function(x){return '<option value="'+e(x.url)+'"'+(x.url===b.site?' selected':'')+'>'+e(x.url)+(x.verified?'':'（未確認）')+'</option>';}).join('');
				document.getElementById('bing-site-row').hidden=!(b.has_key&&(b.sites||[]).length);
				document.getElementById('bing-actions').hidden=!b.has_key;
			}
			function loadBing(){ api('admin/bing').then(bingShow); }
			document.getElementById('bing-save').addEventListener('click',function(){
				var k=document.getElementById('bing-key'), m=document.getElementById('bing-msg'); if(!k.value.trim()){alert('APIキーを貼ってください。');return;}
				this.disabled=true; var btn=this; document.getElementById('bing-state').textContent='Bing に確かめています…';
				api('admin/bing/key','POST',{key:k.value.trim()}).then(function(r){ btn.disabled=false; k.value=''; if(r.code){ alert(r.message); loadBing(); return; } bingShow(r); m.textContent=r.fetch_error?r.fetch_error:'保存して取り込みました。「調べる・なおす」→「検索順位」タブで Google と並べて見られます。'; });
			});
			document.getElementById('bing-site-save').addEventListener('click',function(){ var m=document.getElementById('bing-msg'); m.textContent='取り込み中…'; api('admin/bing/site','POST',{site:document.getElementById('bing-site').value}).then(function(r){ if(r.code){m.textContent=r.message;loadBing();return;} bingShow(r); m.textContent='このサイトの数字を取り込みました。'; }); });
			document.getElementById('bing-fetch').addEventListener('click',function(){ var m=document.getElementById('bing-msg'); m.textContent='取り込み中…'; api('admin/bing/fetch','POST',{}).then(function(r){ if(r.code){m.textContent=r.message;loadBing();return;} bingShow(r); m.textContent='取り込みました。'; }); });
			document.getElementById('bing-forget').addEventListener('click',function(){ aiagConfirm('Bing の APIキーと取り込んだ数字を消しますか？').then(function(ok){ if(!ok) return; api('admin/bing/forget','POST',{}).then(function(r){ bingShow(r); document.getElementById('bing-msg').textContent='消しました。'; }); }); });
			function loadSettings(){
				api('admin/settings').then(function(d){
					var f=document.getElementById('aiag-settings'), s=d.settings;
					f.querySelector('[name=browser_mode]').checked=(s.browser_mode==='on');
					f.querySelector('[name=indexnow]').checked=(s.indexnow!=='off');
					f.querySelector('[name=head_meta]').checked=(s.head_meta!=='off');
					f.querySelector('[name=targets]').value=(s.targets||[]).join('\n');
					var prof=s.site_profile||{}, ai=s.site_profile_ai||{}; f.querySelectorAll('[name^=profile_]').forEach(function(el){el.value=prof[el.name.slice(8)]||'';});
					f.querySelectorAll('.aiag-ai-badge').forEach(function(b){var k=b.dataset.for, v=(k==='targets')?(s.targets||[]).join('\n'):(prof[k]||'');b.hidden=!(ai[k]!==undefined&&v!==''&&ai[k]===v);});
				});
				api('admin/prompts/install-guide').then(function(p){document.getElementById('aiag-guide').value=p.text||'';});
				loadBing();
				api('admin/indexnow').then(function(n){ var el=document.getElementById('aiag-inow'); if(!el||!n||n.code) return; var e=function(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;}; var h=e(n.message)+(n.pending?'（送る予定 '+n.pending+'件）':''); if(n.log&&n.log.length){ h+='<br>最近の結果：'+n.log.slice(0,3).map(function(l){return e(l.at)+' '+l.count+'件 ― '+e(l.message);}).join('<br>'); } h+='<br><small>Google には送りません（Google はサイトマップで見に来ます）。</small>'; el.innerHTML=h; });
			}
			function saveSettings(ack){
				var f=document.getElementById('aiag-settings'), body={spam_ack:!!ack};
				body.browser_mode=f.querySelector('[name=browser_mode]').checked?'on':'off';
				body.indexnow=f.querySelector('[name=indexnow]').checked?'on':'off';
				body.head_meta=f.querySelector('[name=head_meta]').checked?'on':'off';
				body.targets=f.querySelector('[name=targets]').value;
				body.site_profile={}; f.querySelectorAll('[name^=profile_]').forEach(function(el){body.site_profile[el.name.slice(8)]=el.value;});
				api('admin/settings','POST',body).then(function(r){
					if(r.code==='aiag_spam_ack_required'){ aiagConfirm(r.message+'\n'+r.data.hint.replace(' spam_ack を付けて保存してください。','')+'\n\n了承して保存しますか？').then(function(ok){ if(ok) saveSettings(true); }); return; }
					alert(r.code?(r.message+'\n'+(r.data&&r.data.hint||'')):'保存しました。'); loadSettings();
				});
			}
			function load(){
				api('admin/status').then(function(s){
					var rows=[], L={active:'有効',grace:'期限が切れました（猶予の期間）',expired:'期限が切れました',none:'まだ登録していません',invalid:'確かめられません',revoked:'止められています'};
					rows.push(['AI',s.control.kill?'止めています（画面上部の［AIを止める］で再開できます）':'動かせます']);
					var ob=s.onboarding||{}; rows.push(['AIとの接続',ob.seen?('つながっています（最後の連絡：'+new Date(ob.seen.last*1000).toLocaleString()+'）'):'まだつながっていません（「はじめに」から）']);
					if(s.license){var ls=s.license.effective_status||s.license.status||'none';rows.push(['ライセンス',(L[ls]||ls)+(s.license.plan==='trial'?'（お試し）':(s.license.kind==='internal'?'（社内用）':''))+(s.license.expires_at?'・期限 '+String(s.license.expires_at).slice(0,10):'')]);}
					if(s.quota&&typeof s.quota==='object'){var q=s.quota;rows.push(['今月の記事',(q.counted||0)+' 本'+(q.limit?('（上限 '+q.limit+' 本）'):'')]);}
					document.querySelector('#aiag-status tbody').innerHTML=rows.map(function(r){var a=document.createElement('td'),b=document.createElement('td');a.textContent=r[0];b.textContent=r[1];a.style.width='9em';a.style.fontWeight='600';return '<tr>'+a.outerHTML+b.outerHTML+'</tr>';}).join('');
				});
			}
			window.aiagReloadStatus=load;
			document.getElementById('aiag-app').addEventListener('click',function(e){
				var t=e.target;
				if(t.dataset.act==='save-settings') saveSettings(false);
				if(t.dataset.act==='copy'){var g=document.getElementById(t.dataset.target);window.aiagCopy(g.value);}
				if(t.dataset.act==='agent-user'){api('admin/agent-user','POST').then(function(r){document.getElementById('aiag-secret').textContent=r.code?r.message:('ユーザー名: '+r.username+'\nパスワード: '+r.password+'\n'+r.note);});}
				if(t.dataset.act==='revoke'){aiagConfirm('接続用パスワードを失効させますか？').then(function(ok){ if(!ok) return; api('admin/agent-user/revoke','POST').then(function(r){alert(r.note||r.message);load();}); });}
			});
			load(); loadSettings();
		})();
		<?php } ); self::inline_script( $aiag_js ); ?>
		<?php
	}
}
