<?php
/**
 * Admin screens.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page with dashboard, llms.txt, crawlers and schema tabs.
 */
class BAKEN_Admin {

	const SLUG = 'baken';

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'current_submenu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BAKEN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the top-level Baken menu.
	 */
	public static function menu() {
		self::$hook = add_menu_page(
			'Baken',
			'Baken',
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik0xMCAxLjVhLjkuOSAwIDAgMSAuOS45djEuMWgtMS44VjIuNGEuOS45IDAgMCAxIC45LS45ek03LjYgNC40aDQuOGwxLjMgNi4ySDYuM3pNNS42IDExLjZoOC44bC42IDIuNkg1ek0zLjMgMTUuM2gxMy40Yy41IDAgLjguNS41LjktMSAxLjQtMi42IDIuMy00LjQgMi4zSDcuMmMtMS44IDAtMy40LS45LTQuNC0yLjMtLjMtLjQgMC0uOS41LS45eiIvPjxwYXRoIGZpbGw9ImJsYWNrIiBkPSJNMy4yIDMuMWwyIDEuMS0uNS44LTItMS4xek0xNi44IDMuMWwuNS44LTIgMS4xLS41LS44ek0xLjggNi44aDIuM3YuOUgxLjh6TTE1LjkgNi44aDIuM3YuOWgtMi4zeiIvPjwvc3ZnPg==',
			26 // Right below Comments.
		);

		// Sub-items open the tabs of the same page.
		add_submenu_page( self::SLUG, 'Baken', __( 'Dashboard', 'baken' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
		global $submenu;
		$submenu[ self::SLUG ][] = array( __( 'AI demand', 'baken' ), 'manage_options', 'admin.php?page=' . self::SLUG . '&tab=traffic' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$submenu[ self::SLUG ][] = array( __( 'Content check', 'baken' ), 'manage_options', 'admin.php?page=' . self::SLUG . '&tab=content' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$submenu[ self::SLUG ][] = array( __( 'Settings', 'baken' ), 'manage_options', 'admin.php?page=' . self::SLUG . '&tab=llms' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Highlight the sub-item that matches the open tab.
	 *
	 * @param string|null $submenu_file Current sub-item.
	 * @return string|null
	 */
	public static function current_submenu( $submenu_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		if ( ! isset( $_GET['page'] ) || self::SLUG !== $_GET['page'] ) {
			return $submenu_file;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( in_array( $tab, array( 'traffic', 'content' ), true ) ) {
			return 'admin.php?page=' . self::SLUG . '&tab=' . $tab;
		}
		if ( in_array( $tab, array( 'llms', 'bots', 'schema' ), true ) ) {
			return 'admin.php?page=' . self::SLUG . '&tab=llms';
		}
		return self::SLUG;
	}

	/**
	 * Register the option.
	 */
	public static function register_setting() {
		register_setting(
			'baken',
			BAKEN_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'BAKEN_Settings', 'sanitize' ),
				'default'           => BAKEN_Settings::defaults(),
			)
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'baken' ) . '</a>' );
		return $links;
	}

	/**
	 * Inline CSS/JS for our page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_register_style( 'baken-admin', false, array(), BAKEN_VERSION );
		wp_enqueue_style( 'baken-admin' );
		wp_add_inline_style(
			'baken-admin',
			'.baken-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:16px 0}
			.baken-card{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 16px}
			.baken-card h3{margin:0 0 6px;font-size:13px;color:#50575e;font-weight:500}
			.baken-card .baken-big{font-size:22px;font-weight:600;margin:2px 0 6px}
			.baken-ok,.widefat td.baken-ok{color:#007017}.baken-warn{color:#996800}.baken-bad,.widefat td.baken-bad{color:#b32d2e;font-weight:500}
			.baken-chart{display:flex;align-items:flex-end;gap:3px;height:110px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px}
			.baken-chart span{flex:1;background:#2271b1;min-height:2px;border-radius:2px 2px 0 0}
			.baken-pre{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px;max-height:360px;overflow:auto;white-space:pre-wrap;font-size:12px}
			.baken-purpose{display:inline-block;padding:1px 8px;border-radius:10px;background:#f0f0f1;font-size:12px}
			.baken-presets .button{margin-right:6px}
			.baken-ask{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px;margin:16px 0}
			.baken-ask h2{margin-top:0}
			.baken-ask input[type=text]{width:100%;max-width:720px;font-size:15px}
			.baken-ask .baken-row{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0}
			.baken-ask .button.baken-q{max-width:100%;white-space:normal;text-align:left;height:auto;line-height:1.4;padding:4px 10px}'
		);

		wp_register_script( 'baken-admin', false, array(), BAKEN_VERSION, true );
		wp_enqueue_script( 'baken-admin' );
		wp_add_inline_script(
			'baken-admin',
			'document.addEventListener("click",function(e){var b=e.target.closest("[data-baken-preset]");if(!b)return;e.preventDefault();var p=b.getAttribute("data-baken-preset");document.querySelectorAll("input[data-baken-purpose]").forEach(function(c){c.checked=p==="all"||(p==="training"&&c.getAttribute("data-baken-purpose")==="training");});});'
			. 'document.addEventListener("click",function(e){var b=e.target.closest("[data-baken-q]");if(!b)return;e.preventDefault();var i=document.getElementById("baken-ask-q");if(i){i.value=b.getAttribute("data-baken-q");i.dispatchEvent(new Event("input",{bubbles:true}));}});'
			. 'document.addEventListener("input",function(e){if(e.target.id!=="baken-ask-q")return;var q=encodeURIComponent(e.target.value.trim());document.querySelectorAll("[data-baken-ai]").forEach(function(a){a.href=a.getAttribute("data-baken-ai")+q;});});'
		);
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'dashboard' => __( 'Dashboard', 'baken' ),
			'traffic'   => __( 'AI demand', 'baken' ),
			'llms'      => 'llms.txt',
			'bots'      => __( 'AI crawlers', 'baken' ),
			'schema'    => __( 'Structured data', 'baken' ),
			'content'   => __( 'Content check', 'baken' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab switch only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'dashboard';
		}

		echo '<div class="wrap"><h1>Baken</h1>';
		settings_errors();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			$url = admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $key );
			printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( $url ), $tab === $key ? 'nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';

		self::environment_notices();

		if ( 'dashboard' === $tab ) {
			self::render_dashboard();
		} elseif ( 'content' === $tab ) {
			self::render_content();
		} else {
			echo '<form method="post" action="options.php">';
			settings_fields( 'baken' );
			printf( '<input type="hidden" name="%s[_tab]" value="%s" />', esc_attr( BAKEN_Settings::OPTION ), esc_attr( $tab ) );
			call_user_func( array( __CLASS__, 'render_' . $tab ) );
			submit_button();
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Warnings about things that break the plugin.
	 */
	private static function environment_notices() {
		if ( file_exists( ABSPATH . 'robots.txt' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'A physical robots.txt file exists in the site root, so WordPress (and this plugin) cannot add rules to it. Copy the rules from the "AI crawlers" tab into that file, or delete it.', 'baken' ) . '</p></div>';
		}
		if ( file_exists( ABSPATH . 'llms.txt' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'A physical llms.txt file exists in the site root and is served instead of the generated one. Delete it to use this plugin.', 'baken' ) . '</p></div>';
		}
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Search engine visibility is turned off (Settings → Reading), so all crawlers are asked to stay away.', 'baken' ) . '</p></div>';
		}
	}

	/**
	 * Fetch robots.txt and llms.txt over HTTP to see what visitors really get.
	 *
	 * @param bool $force Ignore the cached result.
	 * @return array{robots: ?bool, llms: ?bool}
	 */
	public static function self_check( $force = false ) {
		$cached = get_transient( 'baken_self_check' );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}

		$result = array(
			'robots' => null,
			'llms'   => null,
		);
		$args   = array(
			'timeout'     => 8,
			'redirection' => 2,
			'user-agent'  => 'Baken-SelfCheck',
		);

		if ( get_option( 'blog_public' ) ) {
			$response = wp_remote_get( add_query_arg( 'baken_check', time(), home_url( '/robots.txt' ) ), $args );
			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$result['robots'] = false !== strpos( wp_remote_retrieve_body( $response ), BAKEN_Robots::MARKER );
			}
		}

		if ( BAKEN_Settings::get( 'llms_enabled' ) ) {
			$response = wp_remote_get( BAKEN_LLMS::url(), $args );
			if ( ! is_wp_error( $response ) ) {
				$result['llms'] = 200 === wp_remote_retrieve_response_code( $response ) && 0 === strpos( ltrim( wp_remote_retrieve_body( $response ) ), '# ' );
			}
		}

		BAKEN_Schema::detect_external();

		set_transient( 'baken_self_check', $result, HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * Show problems found by the self-check.
	 */
	private static function render_self_check() {
		$force = isset( $_GET['baken_recheck'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'baken_recheck' );
		$check = self::self_check( $force );
		$again = wp_nonce_url( admin_url( 'admin.php?page=' . self::SLUG . '&baken_recheck=1' ), 'baken_recheck' );

		if ( false === $check['robots'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'robots.txt opens, but the rules of this plugin are missing from it. Another plugin, a server rule or a cache is serving its own robots.txt. Check robots.txt settings in your SEO or optimisation plugins, or copy the rules from the "AI crawlers" tab there manually.', 'baken' ) . '</p></div>';
		}
		if ( false === $check['llms'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'llms.txt does not open correctly. Go to Settings → Permalinks and press Save, then check again. If another plugin also generates llms.txt, turn its llms.txt feature off.', 'baken' ) . '</p></div>';
		}
		if ( $force && false !== $check['robots'] && false !== $check['llms'] ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Check finished: no problems found.', 'baken' ) . '</p></div>';
		}
		printf( '<p><a href="%s">%s</a></p>', esc_url( $again ), esc_html__( 'Check robots.txt and llms.txt again', 'baken' ) );
	}

	/**
	 * Dashboard tab.
	 */
	private static function render_dashboard() {
		self::render_self_check();
		self::render_ask();

		$bots    = BAKEN_Bots::all();
		$totals  = BAKEN_Logger::totals_by_bot( 30 );
		$daily   = BAKEN_Logger::daily( 30 );
		$paths   = BAKEN_Logger::top_paths( 30, 15 );
		$sum     = array_sum( $daily );
		$blocked = count( (array) BAKEN_Settings::get( 'blocked_bots' ) );

		echo '<div class="baken-cards">';

		// llms.txt card.
		echo '<div class="baken-card"><h3>llms.txt</h3>';
		if ( BAKEN_Settings::get( 'llms_enabled' ) ) {
			echo '<div class="baken-big baken-ok">' . esc_html__( 'Active', 'baken' ) . '</div>';
			printf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( BAKEN_LLMS::url() ), esc_html__( 'Open llms.txt', 'baken' ) );
		} else {
			echo '<div class="baken-big baken-warn">' . esc_html__( 'Off', 'baken' ) . '</div>';
		}
		echo '</div>';

		// Crawlers card.
		echo '<div class="baken-card"><h3>' . esc_html__( 'AI crawlers', 'baken' ) . '</h3>';
		printf(
			'<div class="baken-big">%s</div>%s',
			/* translators: 1: allowed bots, 2: total bots. */
			esc_html( sprintf( __( '%1$d of %2$d allowed', 'baken' ), count( $bots ) - $blocked, count( $bots ) ) ),
			BAKEN_Settings::get( 'enforce_block' ) ? esc_html__( 'Blocking is enforced (403).', 'baken' ) : esc_html__( 'Rules in robots.txt.', 'baken' )
		);
		echo '</div>';

		// Schema card.
		echo '<div class="baken-card"><h3>' . esc_html__( 'Structured data', 'baken' ) . '</h3>';
		$conflict = BAKEN_Schema::conflicting_plugin();
		if ( BAKEN_Schema::is_active() ) {
			echo '<div class="baken-big baken-ok">' . esc_html__( 'Active', 'baken' ) . '</div>';
			if ( $conflict && ! BAKEN_Settings::get( 'schema_force' ) ) {
				/* translators: %s: SEO plugin name. */
				echo esc_html( sprintf( __( '%s is installed but outputs no structured data, so this plugin adds it.', 'baken' ), $conflict ) );
			}
		} elseif ( $conflict && BAKEN_Settings::get( 'schema_enabled' ) ) {
			/* translators: %s: SEO plugin name. */
			echo '<div class="baken-big">' . esc_html__( 'Handled by SEO plugin', 'baken' ) . '</div>' . esc_html( $conflict );
		} else {
			echo '<div class="baken-big baken-warn">' . esc_html__( 'Off', 'baken' ) . '</div>';
		}
		echo '</div>';

		// AI demand card.
		$answers = array_sum( wp_list_pluck( array_intersect_key( $totals, array_flip( BAKEN_Bots::user_bots() ) ), 'hits' ) );
		echo '<div class="baken-card"><h3>' . esc_html__( 'Answers that used your site, 30 days', 'baken' ) . '</h3>';
		echo '<div class="baken-big">' . esc_html( number_format_i18n( $answers ) ) . '</div>';
		printf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=traffic' ) ), esc_html__( 'Which pages and assistants', 'baken' ) );
		echo '</div>';

		// Visits card.
		echo '<div class="baken-card"><h3>' . esc_html__( 'AI bot visits, 30 days', 'baken' ) . '</h3>';
		echo '<div class="baken-big">' . esc_html( number_format_i18n( $sum ) ) . '</div>';
		echo esc_html( sprintf( /* translators: %d: number of bots. */ _n( '%d bot seen', '%d bots seen', count( $totals ), 'baken' ), count( $totals ) ) );
		echo '</div>';

		// Content check card.
		$issues = array_filter(
			BAKEN_Watchdog::issues(),
			function ( $it ) {
				return 'tip' !== $it['severity'];
			}
		);
		echo '<div class="baken-card"><h3>' . esc_html__( 'Problems in articles', 'baken' ) . '</h3>';
		printf( '<div class="baken-big %s">%s</div>', $issues ? 'baken-warn' : 'baken-ok', esc_html( number_format_i18n( count( $issues ) ) ) );
		printf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=content' ) ), esc_html__( 'Open the list', 'baken' ) );
		echo '</div></div>';

		// Chart.
		echo '<h2>' . esc_html__( 'All AI bot visits per day', 'baken' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Every AI bot, including crawlers that collect pages for model training and search indexes. Visits made to answer a person are shown on the "AI demand" tab.', 'baken' ) . '</p>';
		self::cache_notice();
		self::chart( $daily, __( 'AI bot visits per day, last 30 days', 'baken' ) );
		if ( ! BAKEN_Settings::get( 'log_enabled' ) ) {
			echo '<p class="baken-warn">' . esc_html__( 'Logging is turned off on the "AI crawlers" tab.', 'baken' ) . '</p>';
		}

		// Per bot table.
		echo '<h2>' . esc_html__( 'Crawlers', 'baken' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Crawler', 'baken' ) . '</th><th>' . esc_html__( 'Company', 'baken' ) . '</th><th>' . esc_html__( 'Purpose', 'baken' ) . '</th><th>' . esc_html__( 'Access', 'baken' ) . '</th><th>' . esc_html__( 'Visits (30 d)', 'baken' ) . '</th><th>' . esc_html__( 'Last seen', 'baken' ) . '</th></tr></thead><tbody>';
		uksort(
			$bots,
			function ( $a, $b ) use ( $totals ) {
				return ( $totals[ $b ]['hits'] ?? 0 ) <=> ( $totals[ $a ]['hits'] ?? 0 );
			}
		);
		foreach ( $bots as $slug => $bot ) {
			$is_blocked = BAKEN_Bots::is_blocked( $slug );
			$last       = isset( $totals[ $slug ] ) ? $totals[ $slug ]['last_seen'] : '';
			printf(
				'<tr><td><code>%s</code></td><td>%s</td><td><span class="baken-purpose">%s</span></td><td class="%s">%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $bot['token'] ),
				esc_html( $bot['operator'] ),
				esc_html( BAKEN_Bots::purpose_label( $bot['purpose'] ) ),
				$is_blocked ? 'baken-bad' : 'baken-ok',
				$is_blocked ? esc_html__( 'Blocked', 'baken' ) : esc_html__( 'Allowed', 'baken' ),
				$bot['robots_only'] ? '—' : esc_html( number_format_i18n( $totals[ $slug ]['hits'] ?? 0 ) ),
				$last ? esc_html( get_date_from_gmt( $last, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) : '—'
			);
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( '"—" in visits: this token is only read from robots.txt and never appears in requests. Page caching plugins may hide visits that are served from cache.', 'baken' ) . '</p>';

		// Top paths.
		echo '<h2>' . esc_html__( 'Pages AI bots read most', 'baken' ) . '</h2>';
		if ( ! $paths ) {
			echo '<p>' . esc_html__( 'No visits recorded yet.', 'baken' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Path', 'baken' ) . '</th><th>' . esc_html__( 'Visits', 'baken' ) . '</th><th>' . esc_html__( 'Crawlers', 'baken' ) . '</th></tr></thead><tbody>';
			$all = BAKEN_Bots::all();
			foreach ( $paths as $row ) {
				$names = array();
				foreach ( explode( ',', (string) $row['bots'] ) as $slug ) {
					$names[] = isset( $all[ $slug ] ) ? $all[ $slug ]['token'] : $slug;
				}
				printf(
					'<tr><td><a href="%s" target="_blank" rel="noopener"><code>%s</code></a></td><td>%s</td><td>%s</td></tr>',
					esc_url( home_url( $row['path'] ) ),
					esc_html( $row['path'] ),
					esc_html( number_format_i18n( (int) $row['hits'] ) ),
					esc_html( implode( ', ', $names ) )
				);
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Bar chart of daily values.
	 *
	 * @param array  $daily Y-m-d => value.
	 * @param string $label Accessible label.
	 */
	private static function chart( $daily, $label ) {
		$max = max( 1, max( $daily ) );
		echo '<div class="baken-chart" role="img" aria-label="' . esc_attr( $label ) . '">';
		foreach ( $daily as $day => $value ) {
			printf( '<span style="height:%d%%" title="%s: %d"></span>', (int) round( $value / $max * 100 ), esc_attr( $day ), (int) $value );
		}
		echo '</div>';
	}

	/**
	 * Name of the active full-page cache, if any.
	 *
	 * @return string Empty when no page cache is detected.
	 */
	private static function page_cache() {
		$known = array(
			'WP_ROCKET_VERSION'  => 'WP Rocket',
			'LSCWP_V'            => 'LiteSpeed Cache',
			'W3TC'               => 'W3 Total Cache',
			'WPFC_MAIN_PATH'     => 'WP Fastest Cache',
			'NITROPACK_VERSION'  => 'NitroPack',
			'WPCACHEHOME'        => 'WP Super Cache',
			'CE_VERSION'         => 'Cache Enabler',
			'BREEZE_VERSION'     => 'Breeze',
			'SWCFPC_PLUGIN_PATH' => 'Super Page Cache',
			'WPO_VERSION'        => 'WP-Optimize',
		);
		foreach ( $known as $const => $name ) {
			if ( defined( $const ) ) {
				return $name;
			}
		}
		return ( defined( 'WP_CACHE' ) && WP_CACHE ) ? __( 'page cache', 'baken' ) : '';
	}

	/**
	 * Warn that cached pages are served to bots without WordPress, so those visits are not seen.
	 */
	private static function cache_notice() {
		$cache = self::page_cache();
		if ( ! $cache ) {
			return;
		}
		$tokens = array();
		foreach ( BAKEN_Bots::all() as $bot ) {
			if ( empty( $bot['robots_only'] ) ) {
				$tokens[] = $bot['token'];
			}
		}
		if ( 'NitroPack' === $cache ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'NitroPack is active. Cached pages are served to bots without WordPress, so Baken does not see those visits and the numbers are lower than real. NitroPack has no setting to bypass the cache for user agents; you can ask NitroPack support whether they can do it for AI bots.', 'baken' ) . '</p></div>';
			return;
		}
		echo '<div class="notice notice-warning inline"><p>';
		/* translators: %s: cache plugin name. */
		echo esc_html( sprintf( __( '%s is active. Cached pages are served to bots without WordPress, so Baken does not see those visits and the numbers are lower than real. To count them, add these user agents to the cache exclusions ("Never cache for user agents" or similar):', 'baken' ), $cache ) );
		echo '</p><p><code style="user-select:all">' . esc_html( implode( ', ', $tokens ) ) . '</code></p></div>';
	}

	/**
	 * Tab: AI demand. How often assistants use the site to answer people, and who comes over.
	 */
	private static function render_traffic() {
		$user_bots = BAKEN_Bots::user_bots();
		$fetch_by  = array_intersect_key( BAKEN_Logger::totals_by_bot( 30 ), array_flip( $user_bots ) );
		$fetches   = array_sum( wp_list_pluck( $fetch_by, 'hits' ) );
		$by_source = BAKEN_Referrals::by_source( 30 );
		$visits    = array_sum( $by_source );
		$woo       = BAKEN_Referrals::woo_available() ? BAKEN_Referrals::woo_orders( 30 ) : null;

		echo '<h2 style="margin-top:28px">' . esc_html__( 'How often AI assistants use your site to answer people, which pages they use, and how many of those people come over to you.', 'baken' ) . '</h2>';
		self::cache_notice();
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Note: your own visits are not counted while you are logged in. Use a private window and open the assistant in the browser, not in its app.', 'baken' ) . '</p></div>';

		// Cards.
		echo '<div class="baken-cards">';
		echo '<div class="baken-card"><h3>' . esc_html__( 'Answers that used your site, 30 days', 'baken' ) . '</h3><div class="baken-big">' . esc_html( number_format_i18n( $fetches ) ) . '</div>' . esc_html__( 'An assistant opened your page while answering a person. Counted on the server, browsers and apps cannot hide it.', 'baken' ) . '</div>';
		echo '<div class="baken-card"><h3>' . esc_html__( 'People who came over, 30 days', 'baken' ) . '</h3><div class="baken-big">';
		/* translators: %s: number of visits. */
		echo esc_html( $visits ? sprintf( __( 'at least %s', 'baken' ), number_format_i18n( $visits ) ) : '0' );
		echo '</div>' . esc_html__( 'Clicked a link in an answer. Apps often hide where visitors come from, so the real number is higher.', 'baken' ) . '</div>';
		if ( $woo ) {
			echo '<div class="baken-card"><h3>' . esc_html__( 'Orders from AI, 30 days', 'baken' ) . '</h3><div class="baken-big">' . esc_html( number_format_i18n( $woo['orders'] ) ) . '</div>';
			if ( $woo['all_orders'] ) {
				/* translators: 1: percent, 2: number of all orders. */
				echo esc_html( sprintf( __( '%1$s%% of %2$s orders', 'baken' ), number_format_i18n( $woo['orders'] / $woo['all_orders'] * 100, 1 ), number_format_i18n( $woo['all_orders'] ) ) );
			}
			echo '</div>';
			echo '<div class="baken-card"><h3>' . esc_html__( 'Revenue from AI, 30 days', 'baken' ) . '</h3><div class="baken-big">' . wp_kses_post( wc_price( $woo['revenue'] ) ) . '</div></div>';
		}
		echo '</div>';

		if ( ! BAKEN_Settings::get( 'log_enabled' ) ) {
			echo '<p class="baken-warn">' . esc_html__( 'Logging is turned off on the "AI crawlers" tab, so answers that used your site are not counted.', 'baken' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Answers that used your site, per day', 'baken' ) . '</h2>';
		self::chart( BAKEN_Logger::daily( 30, $user_bots ), __( 'Answers that used your site per day, last 30 days', 'baken' ) );

		// Per assistant.
		$rows      = array();
		$announced = array_map( array( 'BAKEN_Bots', 'source_of' ), $user_bots );
		foreach ( $fetch_by as $bot => $t ) {
			$src                       = BAKEN_Bots::source_of( $bot );
			$rows[ $src ]['answers']   = ( $rows[ $src ]['answers'] ?? 0 ) + $t['hits'];
			$rows[ $src ]['last_seen'] = $t['last_seen'];
		}
		foreach ( $by_source as $src => $n ) {
			$rows[ $src ]['visits'] = $n;
		}
		if ( $woo ) {
			foreach ( $woo['by_source'] as $src => $o ) {
				$rows[ $src ]['orders']  = $o['orders'];
				$rows[ $src ]['revenue'] = $o['revenue'];
			}
		}
		uasort(
			$rows,
			function ( $x, $y ) {
				return ( ( $y['answers'] ?? 0 ) + ( $y['visits'] ?? 0 ) ) <=> ( ( $x['answers'] ?? 0 ) + ( $x['visits'] ?? 0 ) );
			}
		);
		echo '<h2>' . esc_html__( 'Assistants', 'baken' ) . '</h2>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing yet. Answers appear when someone asks ChatGPT, Claude or Perplexity a question and the assistant opens your page.', 'baken' ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'Assistant', 'baken' ) . '</th><th>' . esc_html__( 'Answers that used your site', 'baken' ) . '</th><th>' . esc_html__( 'People who came over', 'baken' ) . '</th>';
			if ( $woo ) {
				echo '<th>' . esc_html__( 'Orders', 'baken' ) . '</th><th>' . esc_html__( 'Revenue', 'baken' ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $rows as $src => $r ) {
				printf(
					'<tr><td><strong>%s</strong></td><td>%s</td><td>%s</td>',
					esc_html( BAKEN_Sources::label( $src ) ),
					( isset( $r['answers'] ) || in_array( $src, $announced, true ) ) ? esc_html( number_format_i18n( $r['answers'] ?? 0 ) ) : '<span title="' . esc_attr__( 'This assistant does not identify itself when it opens pages', 'baken' ) . '">—</span>',
					esc_html( number_format_i18n( $r['visits'] ?? 0 ) )
				);
				if ( $woo ) {
					printf( '<td>%s</td><td>%s</td>', esc_html( number_format_i18n( $r['orders'] ?? 0 ) ), wp_kses_post( wc_price( $r['revenue'] ?? 0 ) ) );
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
			echo '<p class="description" style="max-width:1000px">' . esc_html__( '"—": Gemini, Copilot, Yandex Alice and some others open pages without saying so, so only the people they send are counted.', 'baken' ) . '</p>';
		}

		// Pages AI uses for answers.
		$pages = array();
		foreach ( BAKEN_Logger::top_paths( 30, 25, $user_bots ) as $row ) {
			$pages[ $row['path'] ] = array(
				'answers' => (int) $row['hits'],
				'who'     => array_map( array( 'BAKEN_Bots', 'source_of' ), explode( ',', (string) $row['bots'] ) ),
			);
		}
		foreach ( BAKEN_Referrals::top_pages( 30, 25 ) as $row ) {
			$path                     = rawurldecode( $row['path'] );
			$key                      = isset( $pages[ $row['path'] ] ) ? $row['path'] : $path;
			$pages[ $key ]['visits']  = (int) $row['visits'];
			$pages[ $key ]['who']     = array_unique( array_merge( $pages[ $key ]['who'] ?? array(), explode( ',', (string) $row['sources'] ) ) );
			$pages[ $key ]['answers'] = $pages[ $key ]['answers'] ?? 0;
		}
		uasort(
			$pages,
			function ( $x, $y ) {
				return ( $y['answers'] + ( $y['visits'] ?? 0 ) ) <=> ( $x['answers'] + ( $x['visits'] ?? 0 ) );
			}
		);
		$pages = array_slice( $pages, 0, 25, true );

		echo '<h2>' . esc_html__( 'Pages AI uses for answers', 'baken' ) . '</h2>';
		echo '<p class="description" style="max-width:1000px">' . esc_html__( 'Assistants treat these pages as sources. Keep them accurate and up to date: what they say is what people hear.', 'baken' ) . '</p>';
		if ( ! $pages ) {
			echo '<p>—</p>';
		} else {
			$problems = array();
			foreach ( BAKEN_Watchdog::issues() as $it ) {
				$problems[ $it['id'] ] = ( $problems[ $it['id'] ] ?? 0 ) + 1;
			}
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'baken' ) . '</th><th>' . esc_html__( 'Answers', 'baken' ) . '</th><th>' . esc_html__( 'People', 'baken' ) . '</th><th>' . esc_html__( 'Assistants', 'baken' ) . '</th><th>' . esc_html__( 'Content check', 'baken' ) . '</th></tr></thead><tbody>';
			foreach ( $pages as $path => $r ) {
				$post_id = url_to_postid( home_url( $path ) );
				$n       = $post_id ? ( $problems[ $post_id ] ?? 0 ) : 0;
				if ( $n ) {
					/* translators: %d: number of problems. */
					$check = sprintf( '<a class="baken-bad" href="%s">%s</a>', esc_url( get_edit_post_link( $post_id ) ), esc_html( sprintf( _n( '%d problem', '%d problems', $n, 'baken' ), $n ) ) );
				} else {
					$check = $post_id ? '<span class="baken-ok">' . esc_html__( 'OK', 'baken' ) . '</span>' : '—';
				}
				printf(
					'<tr><td><a href="%1$s" target="_blank" rel="noopener">%2$s</a></td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td></tr>',
					esc_url( home_url( $path ) ),
					esc_html( $post_id ? get_the_title( $post_id ) : rawurldecode( $path ) ),
					esc_html( number_format_i18n( $r['answers'] ) ),
					esc_html( number_format_i18n( $r['visits'] ?? 0 ) ),
					esc_html( implode( ', ', array_unique( array_map( array( 'BAKEN_Sources', 'label' ), $r['who'] ) ) ) ),
					$check // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
				);
			}
			echo '</tbody></table>';
		}

		self::render_give_back();

		if ( $woo && $woo['truncated'] ) {
			echo '<p class="description">' . esc_html__( 'Only the latest 2,000 orders were analysed.', 'baken' ) . '</p>';
		}
		if ( function_exists( 'wc_get_orders' ) && ! $woo ) {
			echo '<p class="baken-warn">' . esc_html__( 'Orders from AI need WooCommerce 8.5 or newer with order attribution turned on.', 'baken' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'How it is counted', 'baken' ) . '</h2>';
		echo '<p class="description" style="max-width:900px">' . esc_html__( 'Answers: ChatGPT, Claude, Perplexity and other assistants open a page under their own name (ChatGPT-User, Claude-User, Perplexity-User) at the moment a person asks a question. The server records it, so browsers and apps cannot hide it, though pages served straight from a page cache may be missed.', 'baken' ) . '</p>';
		echo '<p class="description" style="max-width:900px">' . esc_html__( 'People: a visit is counted when the browser reports that the visitor came from an AI service, or when the link carries an AI utm_source tag. Some apps do not pass this information, and those visits look like direct traffic. AI answers inside Google and Yandex search cannot be told apart from normal search. Logged-in editors and administrators are not counted. No cookies, no personal data.', 'baken' ) . '</p>';

		echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Tracking', 'baken' ) . '</th><td>';
		self::checkbox( 'ref_enabled', __( 'Count visits from AI assistants', 'baken' ) );
		echo '</td></tr></table>';
	}

	/**
	 * "Ask AI about yourself": prepared questions and links that open assistants with them.
	 */
	private static function render_ask() {
		$name    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$domain  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$tagline = trim( wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ) );
		$topic   = '' !== $tagline ? $tagline : $name;

		$questions  = array(
			/* translators: 1: site name, 2: domain. */
			sprintf( __( 'What do you know about %1$s (%2$s)?', 'baken' ), $name, $domain ),
			/* translators: %s: what the site offers, taken from the tagline. */
			sprintf( __( 'Recommend a few good websites for: %s', 'baken' ), $topic ),
			/* translators: %s: domain. */
			sprintf( __( 'Is %s a reliable source? What do people say about it?', 'baken' ), $domain ),
		);
		$assistants = array(
			'ChatGPT'        => 'https://chatgpt.com/?q=',
			'Perplexity'     => 'https://www.perplexity.ai/search?q=',
			'Claude'         => 'https://claude.ai/new?q=',
			'Google AI Mode' => 'https://www.google.com/search?udm=50&q=',
		);

		echo '<div class="baken-ask"><h2>' . esc_html__( 'Does AI know your site?', 'baken' ) . '</h2>';
		echo '<p>' . esc_html__( 'Ask the assistants yourself and look for your site name or a link to it in the answer. Answers depend on the account and region, so check from time to time.', 'baken' ) . '</p>';
		echo '<div class="baken-row">';
		foreach ( $questions as $q ) {
			printf( '<a href="#" class="button baken-q" data-baken-q="%s">%s</a>', esc_attr( $q ), esc_html( $q ) );
		}
		echo '</div>';
		printf( '<p><label for="baken-ask-q" class="screen-reader-text">%s</label><input type="text" id="baken-ask-q" value="%s" /></p>', esc_html__( 'Question', 'baken' ), esc_attr( $questions[0] ) );
		echo '<div class="baken-row">';
		foreach ( $assistants as $label => $base ) {
			printf(
				'<a class="button button-primary" target="_blank" rel="noopener noreferrer" data-baken-ai="%1$s" href="%2$s">%3$s</a>',
				esc_attr( $base ),
				esc_url( $base . rawurlencode( $questions[0] ) ),
				/* translators: %s: assistant name. */
				esc_html( sprintf( __( 'Ask %s', 'baken' ), $label ) )
			);
		}
		echo '</div></div>';
	}

	/**
	 * "What AI gives back": pages read by a company's crawlers vs visitors its assistant sent.
	 */
	private static function render_give_back() {
		$rows = BAKEN_Referrals::give_back( 30 );
		echo '<h2>' . esc_html__( 'What AI gives back', 'baken' ) . '</h2>';
		echo '<p class="description" style="max-width:900px">' . esc_html__( 'Pages that each company\'s crawlers read on your site, next to the visitors its assistant sent you, over the last 30 days. It shows who uses your content and who sends readers in return.', 'baken' ) . '</p>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No data yet. It appears as AI crawlers and visitors arrive.', 'baken' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Company', 'baken' ) . '</th><th>' . esc_html__( 'Pages read', 'baken' ) . '</th><th>' . esc_html__( 'Visitors sent', 'baken' ) . '</th><th>' . esc_html__( 'Verdict', 'baken' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			if ( ! $r['crawls'] ) {
				$pages   = '—';
				$verdict = __( 'Its crawler is not counted (it uses the regular search bot)', 'baken' );
				$class   = '';
			} else {
				$pages = number_format_i18n( $r['pages'] );
				if ( $r['visits'] > 0 ) {
					/* translators: %s: number of pages. */
					$verdict = sprintf( __( 'One visitor per %s pages read', 'baken' ), number_format_i18n( max( 1, round( $r['pages'] / $r['visits'] ) ) ) );
					$class   = 'baken-ok';
				} elseif ( $r['blocked'] ) {
					$verdict = __( 'Blocked in robots.txt', 'baken' );
					$class   = '';
				} elseif ( $r['training_only'] && $r['pages'] >= 20 ) {
					$verdict = __( 'Reads for model training and sends nobody: consider blocking', 'baken' );
					$class   = 'baken-bad';
				} else {
					$verdict = __( 'No visitors yet', 'baken' );
					$class   = 'baken-warn';
				}
			}
			printf(
				'<tr><td><strong>%s</strong></td><td>%s</td><td>%s</td><td class="%s">%s</td></tr>',
				esc_html( $r['company'] ),
				esc_html( $pages ),
				esc_html( number_format_i18n( $r['visits'] ) ),
				esc_attr( $class ),
				esc_html( $verdict )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * Tab: content check.
	 */
	private static function render_content() {
		BAKEN_Watchdog::ensure();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$force = ! empty( $_GET['refresh'] );
		$f_sev = isset( $_GET['sev'] ) ? sanitize_key( $_GET['sev'] ) : '';
		$f_rul = isset( $_GET['rule'] ) ? sanitize_key( $_GET['rule'] ) : '';
		// phpcs:enable
		if ( $force ) {
			BAKEN_Watchdog::restart();
			BAKEN_Watchdog::ensure();
		}
		$all      = BAKEN_Watchdog::issues( $force );
		$rules    = BAKEN_Watchdog::rules();
		$sevs     = BAKEN_Watchdog::severities();
		$progress = BAKEN_Watchdog::progress();
		$base     = admin_url( 'admin.php?page=' . self::SLUG . '&tab=content' );

		echo '<p style="max-width:900px">' . esc_html__( 'Articles that AI assistants may retell as current although they are out of date, and mistakes that make them less reliable as a source. Fix the article, mark it as checked, or ignore a rule for that article.', 'baken' ) . '</p>';
		if ( ! $progress['complete'] ) {
			/* translators: 1: checked articles, 2: all articles. */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'Checking in the background: %1$s of %2$s articles. The list fills in as the check goes on.', 'baken' ), number_format_i18n( $progress['done'] ), number_format_i18n( $progress['total'] ) ) ) . '</p></div>';
		}

		// Counters and filters.
		$by_sev  = array_fill_keys( array_keys( $sevs ), 0 );
		$by_rule = array();
		foreach ( $all as $it ) {
			++$by_sev[ $it['severity'] ];
			$by_rule[ $it['rule'] ] = ( $by_rule[ $it['rule'] ] ?? 0 ) + 1;
		}
		echo '<div class="baken-cards">';
		foreach ( $sevs as $key => $label ) {
			$cls = 'important' === $key ? 'baken-bad' : ( 'check' === $key ? 'baken-warn' : '' );
			printf(
				'<a class="baken-card" style="text-decoration:none;color:inherit;%5$s" href="%1$s"><h3>%2$s</h3><div class="baken-big %3$s">%4$s</div></a>',
				esc_url( add_query_arg( 'sev', $key, $base ) ),
				esc_html( $label ),
				esc_attr( $by_sev[ $key ] ? $cls : 'baken-ok' ),
				esc_html( number_format_i18n( $by_sev[ $key ] ) ),
				$f_sev === $key ? 'outline:2px solid #2271b1' : ''
			);
		}
		echo '</div>';

		echo '<p class="baken-filters">';
		printf( '<a href="%s" class="button %s">%s (%s)</a> ', esc_url( $base ), ( '' === $f_sev && '' === $f_rul ) ? 'button-primary' : '', esc_html__( 'All', 'baken' ), esc_html( number_format_i18n( count( $all ) ) ) );
		foreach ( $by_rule as $rid => $n ) {
			printf( '<a href="%s" class="button %s" style="margin:0 4px 4px 0">%s (%s)</a>', esc_url( add_query_arg( 'rule', $rid, $base ) ), $f_rul === $rid ? 'button-primary' : '', esc_html( $rules[ $rid ]['label'] ), esc_html( number_format_i18n( $n ) ) );
		}
		echo '</p>';
		printf( '<p><a href="%s">%s</a></p>', esc_url( add_query_arg( 'refresh', 1, $base ) ), esc_html__( 'Check all articles again now', 'baken' ) );

		$list = array_filter(
			$all,
			function ( $it ) use ( $f_sev, $f_rul ) {
				return ( '' === $f_sev || $it['severity'] === $f_sev ) && ( '' === $f_rul || $it['rule'] === $f_rul );
			}
		);

		if ( ! $all ) {
			echo '<p class="baken-ok"><strong>' . esc_html__( 'Nothing to fix. Well done.', 'baken' ) . '</strong></p>';
		} elseif ( $list ) {
			$shown = array_slice( $list, 0, 200 );
			echo '<table class="widefat striped"><thead><tr><th style="width:8em">' . esc_html__( 'Severity', 'baken' ) . '</th><th>' . esc_html__( 'Article', 'baken' ) . '</th><th>' . esc_html__( 'Problem', 'baken' ) . '</th><th style="width:12em"></th></tr></thead><tbody>';
			foreach ( $shown as $it ) {
				$post = get_post( $it['id'] );
				if ( ! $post ) {
					continue;
				}
				$cls    = 'important' === $it['severity'] ? 'baken-bad' : ( 'check' === $it['severity'] ? 'baken-warn' : '' );
				$review = wp_nonce_url( admin_url( 'admin-post.php?action=baken_review&post=' . $post->ID ), 'baken_review_' . $post->ID );
				$ignore = wp_nonce_url( admin_url( 'admin-post.php?action=baken_ignore&post=' . $post->ID . '&rule=' . $it['rule'] ), 'baken_ignore_' . $post->ID . '_' . $it['rule'] );
				printf(
					'<tr><td class="%1$s"><strong>%2$s</strong></td><td><a href="%3$s"><strong>%4$s</strong></a><br /><a href="%5$s" target="_blank" rel="noopener">%6$s</a> · %7$s</td><td><strong>%8$s</strong><br />%9$s</td><td><a class="button" href="%10$s">%11$s</a><br /><a href="%12$s" style="display:inline-block;margin-top:6px">%13$s</a></td></tr>',
					esc_attr( $cls ),
					esc_html( $sevs[ $it['severity'] ] ),
					esc_url( (string) get_edit_post_link( $post->ID ) ),
					esc_html( get_the_title( $post ) ),
					esc_url( get_permalink( $post ) ),
					esc_html__( 'View', 'baken' ),
					esc_html( wp_date( get_option( 'date_format' ), $it['date'] ) ),
					esc_html( $rules[ $it['rule'] ]['label'] ),
					esc_html( $it['detail'] ),
					esc_url( $review ),
					esc_html__( 'Mark as checked', 'baken' ),
					esc_url( $ignore ),
					esc_html__( 'Ignore this rule here', 'baken' )
				);
			}
			echo '</tbody></table>';
			if ( count( $list ) > count( $shown ) ) {
				/* translators: %s: number of hidden rows. */
				echo '<p class="description">' . esc_html( sprintf( __( 'And %s more. Fix the ones above or use the filters.', 'baken' ), number_format_i18n( count( $list ) - count( $shown ) ) ) ) . '</p>';
			}
			echo '<p class="description">' . esc_html__( '"Mark as checked" hides all problems of the article until it is edited again. "Ignore this rule here" hides one kind of problem for that article for good.', 'baken' ) . '</p>';
		}

		// Settings.
		echo '<h2 style="margin-top:32px">' . esc_html__( 'Check settings', 'baken' ) . '</h2>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'baken' );
		printf( '<input type="hidden" name="%s[_tab]" value="content" />', esc_attr( BAKEN_Settings::OPTION ) );
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th style="width:3em">' . esc_html__( 'On', 'baken' ) . '</th><th>' . esc_html__( 'Rule', 'baken' ) . '</th><th>' . esc_html__( 'Severity', 'baken' ) . '</th></tr></thead><tbody>';
		foreach ( $rules as $rid => $r ) {
			printf(
				'<tr><td><input type="checkbox" id="baken-rule-%1$s" name="%2$s[check_rules_on][]" value="%1$s" %3$s /></td><td><label for="baken-rule-%1$s"><strong>%4$s</strong><br /><span class="description">%5$s</span></label></td><td>%6$s</td></tr>',
				esc_attr( $rid ),
				esc_attr( BAKEN_Settings::OPTION ),
				checked( BAKEN_Watchdog::enabled( $rid ), true, false ),
				esc_html( $r['label'] ),
				esc_html( $r['help'] ),
				esc_html( $sevs[ $r['severity'] ] )
			);
		}
		echo '</tbody></table>';
		echo '<table class="form-table" role="presentation">';

		// What to check.
		$checked_types = BAKEN_Watchdog::types();
		echo '<tr><th scope="row">' . esc_html__( 'Check these content types', 'baken' ) . '</th><td><fieldset>';
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			if ( 'attachment' === $pt->name ) {
				continue;
			}
			printf(
				'<span style="display:inline-block;padding-right:24px"><label><input type="checkbox" name="%1$s[check_post_types][]" value="%2$s" %3$s /> %4$s</label></span>',
				esc_attr( BAKEN_Settings::OPTION ),
				esc_attr( $pt->name ),
				checked( in_array( $pt->name, $checked_types, true ), true, false ),
				esc_html( $pt->labels->name )
			);
		}
		echo '</fieldset></td></tr>';

		// Age check scope.
		$scope = BAKEN_Settings::get( 'check_age_scope' );
		$cats  = array_map( 'intval', (array) BAKEN_Settings::get( 'check_age_cats' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Remind to update', 'baken' ) . '</th><td><fieldset>';
		$opts  = array(
			'pages' => __( 'Pages only (news and other posts may stay old)', 'baken' ),
			'cats'  => __( 'Pages and posts in these categories:', 'baken' ),
			'all'   => __( 'All pages and posts', 'baken' ),
		);
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'number'     => 300,
			)
		);
		foreach ( $opts as $val => $label ) {
			printf(
				'<label style="display:block;margin-bottom:6px"><input type="radio" name="%1$s[check_age_scope]" value="%2$s" %3$s /> %4$s</label>',
				esc_attr( BAKEN_Settings::OPTION ),
				esc_attr( $val ),
				checked( $scope, $val, false ),
				esc_html( $label )
			);
			if ( 'cats' !== $val || ! $terms || is_wp_error( $terms ) ) {
				continue;
			}
			echo '<div style="max-height:180px;overflow:auto;border:1px solid #dcdcde;padding:8px 12px;margin:0 0 10px 24px;max-width:520px;background:#fff">';
			foreach ( $terms as $t ) {
				printf(
					'<label style="display:block"><input type="checkbox" name="%1$s[check_age_cats][]" value="%2$d" %3$s /> %4$s <span class="description">(%5$s)</span></label>',
					esc_attr( BAKEN_Settings::OPTION ),
					(int) $t->term_id,
					checked( in_array( (int) $t->term_id, $cats, true ), true, false ),
					esc_html( $t->name ),
					esc_html( number_format_i18n( (int) $t->count ) )
				);
			}
			echo '</div>';
		}
		echo '<p class="description">' . esc_html__( 'Guides, prices and reference articles need regular updates; news usually does not. Content that mentions prices, fees, schedules or "this year" is flagged first.', 'baken' ) . '</p>';
		echo '</fieldset></td></tr>';

		echo '<tr><th scope="row"><label for="baken-pdays">' . esc_html__( '"Still waiting" after', 'baken' ) . '</label></th><td><select id="baken-pdays" name="' . esc_attr( self::name( 'check_pending_days' ) ) . '">';
		foreach ( array( 7, 14, 30, 60 ) as $d ) {
			/* translators: %d: number of days. */
			printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $d, selected( (int) BAKEN_Settings::get( 'check_pending_days' ), $d, false ), esc_html( sprintf( _n( '%d day', '%d days', $d, 'baken' ), $d ) ) );
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="baken-smonths">' . esc_html__( 'Content is old after', 'baken' ) . '</label></th><td><select id="baken-smonths" name="' . esc_attr( self::name( 'check_stale_months' ) ) . '">';
		foreach ( array( 6, 12, 24 ) as $m ) {
			/* translators: %d: number of months. */
			printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $m, selected( (int) BAKEN_Settings::get( 'check_stale_months' ), $m, false ), esc_html( sprintf( _n( '%d month', '%d months', $m, 'baken' ), $m ) ) );
		}
		echo '</select></td></tr>';
		printf(
			'<tr><th scope="row"><label for="baken-phrases">%s</label></th><td><textarea id="baken-phrases" rows="4" class="large-text" name="%s">%s</textarea><p class="description">%s</p></td></tr>',
			esc_html__( 'Your "still waiting" phrases', 'baken' ),
			esc_attr( self::name( 'check_phrases' ) ),
			esc_textarea( BAKEN_Settings::get( 'check_phrases' ) ),
			esc_html__( 'One per line, in addition to the built-in ones. For example: "время уточняется".', 'baken' )
		);
		echo '</table>';
		submit_button();
		echo '</form>';
	}

	/**
	 * Checkbox helper.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 */
	private static function checkbox( $key, $label ) {
		printf(
			'<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s /> %4$s</label>',
			esc_attr( BAKEN_Settings::OPTION ),
			esc_attr( $key ),
			checked( (bool) BAKEN_Settings::get( $key ), true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Field name helper.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function name( $key ) {
		return BAKEN_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Tab: llms.txt.
	 */
	private static function render_llms() {
		$selected = (array) BAKEN_Settings::get( 'llms_post_types' );
		echo '<p>' . wp_kses_post( __( '<code>llms.txt</code> is a short Markdown map of your site for AI assistants: who you are and which pages matter. <code>llms-full.txt</code> contains the full text, so an assistant can answer questions about you without crawling every page.', 'baken' ) ) . '</p>';
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row">' . esc_html__( 'Files', 'baken' ) . '</th><td>';
		self::checkbox( 'llms_enabled', __( 'Serve /llms.txt', 'baken' ) );
		echo '<br />';
		self::checkbox( 'llms_full_enabled', __( 'Serve /llms-full.txt', 'baken' ) );
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Content types', 'baken' ) . '</th><td>';
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			printf(
				'<label style="margin-right:14px"><input type="checkbox" name="%s[]" value="%s" %s /> %s</label>',
				esc_attr( self::name( 'llms_post_types' ) ),
				esc_attr( $type->name ),
				checked( in_array( $type->name, $selected, true ), true, false ),
				esc_html( $type->labels->name )
			);
		}
		echo '<p class="description">' . esc_html__( 'Individual items can be excluded with the "Baken" box in the editor sidebar.', 'baken' ) . '</p></td></tr>';

		printf(
			'<tr><th scope="row"><label for="baken-limit">%s</label></th><td><input id="baken-limit" type="number" min="1" max="500" class="small-text" name="%s" value="%d" /></td></tr>',
			esc_html__( 'Links per type in llms.txt', 'baken' ),
			esc_attr( self::name( 'llms_limit' ) ),
			(int) BAKEN_Settings::get( 'llms_limit' )
		);
		printf(
			'<tr><th scope="row"><label for="baken-full-limit">%s</label></th><td><input id="baken-full-limit" type="number" min="1" max="200" class="small-text" name="%s" value="%d" /></td></tr>',
			esc_html__( 'Items in llms-full.txt', 'baken' ),
			esc_attr( self::name( 'llms_full_limit' ) ),
			(int) BAKEN_Settings::get( 'llms_full_limit' )
		);
		printf(
			'<tr><th scope="row"><label for="baken-summary">%s</label></th><td><input id="baken-summary" type="text" class="large-text" name="%s" value="%s" placeholder="%s" /><p class="description">%s</p></td></tr>',
			esc_html__( 'One-line summary', 'baken' ),
			esc_attr( self::name( 'llms_summary' ) ),
			esc_attr( BAKEN_Settings::get( 'llms_summary' ) ),
			esc_attr( get_bloginfo( 'description' ) ),
			esc_html__( 'What the site or business is, in one sentence. Defaults to the tagline.', 'baken' )
		);
		printf(
			'<tr><th scope="row"><label for="baken-details">%s</label></th><td><textarea id="baken-details" rows="6" class="large-text" name="%s">%s</textarea><p class="description">%s</p></td></tr>',
			esc_html__( 'Key facts', 'baken' ),
			esc_attr( self::name( 'llms_details' ) ),
			esc_textarea( BAKEN_Settings::get( 'llms_details' ) ),
			esc_html__( 'Markdown. Products, location, prices, contacts — facts you want assistants to get right.', 'baken' )
		);
		echo '</table>';

		if ( BAKEN_Settings::get( 'llms_enabled' ) ) {
			echo '<h2>' . esc_html__( 'Preview', 'baken' ) . '</h2>';
			$preview = BAKEN_LLMS::build_index();
			if ( function_exists( 'mb_substr' ) && mb_strlen( $preview ) > 5000 ) {
				$preview = mb_substr( $preview, 0, 5000 ) . "\n…";
			}
			echo '<pre class="baken-pre">' . esc_html( $preview ) . '</pre>';
		}
	}

	/**
	 * Crawlers tab.
	 */
	private static function render_bots() {
		echo '<p>' . esc_html__( 'Training crawlers collect text to train models. Search crawlers build the index that AI answers cite. User fetchers open a page when a person asks an assistant about it. Blocking search crawlers and user fetchers removes you from AI answers.', 'baken' ) . '</p>';
		echo '<p class="baken-presets"><strong>' . esc_html__( 'Presets:', 'baken' ) . '</strong> ';
		echo '<a href="#" class="button" data-baken-preset="none">' . esc_html__( 'Allow all', 'baken' ) . '</a>';
		echo '<a href="#" class="button" data-baken-preset="training">' . esc_html__( 'Block training, stay in AI answers', 'baken' ) . '</a>';
		echo '<a href="#" class="button" data-baken-preset="all">' . esc_html__( 'Block all', 'baken' ) . '</a></p>';

		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Block', 'baken' ) . '</th><th>' . esc_html__( 'Crawler', 'baken' ) . '</th><th>' . esc_html__( 'Company', 'baken' ) . '</th><th>' . esc_html__( 'Purpose', 'baken' ) . '</th></tr></thead><tbody>';
		foreach ( BAKEN_Bots::all() as $slug => $bot ) {
			printf(
				'<tr><td><input type="checkbox" id="baken-bot-%1$s" name="%2$s[]" value="%1$s" data-baken-purpose="%3$s" %4$s /></td><td><label for="baken-bot-%1$s"><code>%5$s</code></label></td><td>%6$s</td><td><span class="baken-purpose">%7$s</span></td></tr>',
				esc_attr( $slug ),
				esc_attr( self::name( 'blocked_bots' ) ),
				esc_attr( $bot['purpose'] ),
				checked( BAKEN_Bots::is_blocked( $slug ), true, false ),
				esc_html( $bot['token'] ),
				esc_html( $bot['operator'] ),
				esc_html( BAKEN_Bots::purpose_label( $bot['purpose'] ) )
			);
		}
		echo '</tbody></table>';

		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Enforcement', 'baken' ) . '</th><td>';
		self::checkbox( 'enforce_block', __( 'Also return 403 to blocked crawlers that ignore robots.txt', 'baken' ) );
		echo '<br />';
		self::checkbox( 'robots_llms_hint', __( 'Mention llms.txt in robots.txt', 'baken' ) );
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Visit log', 'baken' ) . '</th><td>';
		self::checkbox( 'log_enabled', __( 'Record AI crawler visits', 'baken' ) );
		printf(
			'<p><label>%s <input type="number" min="7" max="365" class="small-text" name="%s" value="%d" /></label></p>',
			esc_html__( 'Keep data for (days):', 'baken' ),
			esc_attr( self::name( 'log_retention' ) ),
			(int) BAKEN_Settings::get( 'log_retention' )
		);
		echo '</td></tr></table>';

		echo '<h2>' . esc_html__( 'Rules added to robots.txt', 'baken' ) . '</h2>';
		echo '<pre class="baken-pre">' . esc_html( BAKEN_Robots::rules() ) . '</pre>';
		printf( '<p><a href="%s" target="_blank" rel="noopener">%s</a></p>', esc_url( home_url( '/robots.txt' ) ), esc_html__( 'Open robots.txt', 'baken' ) );
	}

	/**
	 * Schema tab.
	 */
	private static function render_schema() {
		$conflict = BAKEN_Schema::conflicting_plugin();
		echo '<p>' . esc_html__( 'Structured data (JSON-LD) tells search engines and AI systems who publishes the site, who wrote each article and when it was updated.', 'baken' ) . '</p>';
		if ( $conflict && 'no' === get_option( 'baken_external_schema' ) ) {
			/* translators: %s: SEO plugin name. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( '%s is active, but its structured data is turned off: no JSON-LD was found on your articles. This plugin outputs it instead. If you turn schema back on in that plugin, this plugin will notice and step aside.', 'baken' ), $conflict ) ) . '</p></div>';
		} elseif ( $conflict ) {
			/* translators: %s: SEO plugin name. */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( '%s is active and already outputs structured data, so this plugin stays silent to avoid duplicates. Enable "Output anyway" only if you turned schema off in that plugin.', 'baken' ), $conflict ) ) . '</p></div>';
		}
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Output', 'baken' ) . '</th><td>';
		self::checkbox( 'schema_enabled', __( 'Add JSON-LD to pages', 'baken' ) );
		if ( $conflict ) {
			echo '<br />';
			self::checkbox( 'schema_force', __( 'Output anyway', 'baken' ) );
		}
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="baken-org-type">' . esc_html__( 'Site represents', 'baken' ) . '</label></th><td><select id="baken-org-type" name="' . esc_attr( self::name( 'org_type' ) ) . '">';
		$types = array(
			'Organization'  => __( 'Organization', 'baken' ),
			'LocalBusiness' => __( 'Local business', 'baken' ),
			'Person'        => __( 'Person', 'baken' ),
		);
		foreach ( $types as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( BAKEN_Settings::get( 'org_type' ), $value, false ), esc_html( $label ) );
		}
		echo '</select></td></tr>';

		printf(
			'<tr><th scope="row"><label for="baken-org-name">%s</label></th><td><input id="baken-org-name" type="text" class="regular-text" name="%s" value="%s" placeholder="%s" /></td></tr>',
			esc_html__( 'Name', 'baken' ),
			esc_attr( self::name( 'org_name' ) ),
			esc_attr( BAKEN_Settings::get( 'org_name' ) ),
			esc_attr( get_bloginfo( 'name' ) )
		);
		printf(
			'<tr><th scope="row"><label for="baken-org-logo">%s</label></th><td><input id="baken-org-logo" type="url" class="large-text" name="%s" value="%s" /><p class="description">%s</p></td></tr>',
			esc_html__( 'Logo URL', 'baken' ),
			esc_attr( self::name( 'org_logo' ) ),
			esc_attr( BAKEN_Settings::get( 'org_logo' ) ),
			esc_html__( 'Leave empty to use the theme logo or site icon.', 'baken' )
		);
		printf(
			'<tr><th scope="row"><label for="baken-same-as">%s</label></th><td><textarea id="baken-same-as" rows="4" class="large-text" name="%s">%s</textarea><p class="description">%s</p></td></tr>',
			esc_html__( 'Official profiles', 'baken' ),
			esc_attr( self::name( 'org_same_as' ) ),
			esc_textarea( BAKEN_Settings::get( 'org_same_as' ) ),
			esc_html__( 'One URL per line: social profiles, Wikipedia, business directories. Helps AI systems recognise you as one entity.', 'baken' )
		);
		echo '</table>';

		echo '<h2>' . esc_html__( 'Home page preview', 'baken' ) . '</h2>';
		echo '<pre class="baken-pre">' . esc_html( wp_json_encode( BAKEN_Schema::graph(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
	}
}
