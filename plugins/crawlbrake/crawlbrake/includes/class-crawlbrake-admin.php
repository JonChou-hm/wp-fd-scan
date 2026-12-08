<?php
/**
 * Admin screens: dashboard, settings, activity log, Pro tools.
 *
 * @package CrawlBrake
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class CrawlBrake_Admin {

	/**
	 * Hook.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CRAWLBRAKE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1 2 4v6c0 4.4 3.4 8.3 8 9 4.6-.7 8-4.6 8-9V4l-8-3Zm-4 8h8v2H6V9Z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		add_menu_page( 'CrawlBrake', 'CrawlBrake', 'manage_options', 'crawlbrake', array( __CLASS__, 'page_dashboard' ), $icon, 81 );
		add_submenu_page( 'crawlbrake', __( 'Dashboard', 'crawlbrake' ), __( 'Dashboard', 'crawlbrake' ), 'manage_options', 'crawlbrake', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'crawlbrake', __( 'Settings', 'crawlbrake' ), __( 'Settings', 'crawlbrake' ), 'manage_options', 'crawlbrake-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'crawlbrake', __( 'Activity log', 'crawlbrake' ), __( 'Activity log', 'crawlbrake' ), 'manage_options', 'crawlbrake-log', array( __CLASS__, 'page_log' ) );
		add_submenu_page( 'crawlbrake', __( 'Server rules', 'crawlbrake' ), __( 'Server rules', 'crawlbrake' ) . ( crawlbrake_is_pro() ? '' : ' <span class="crawlbrake-pro-tag">PRO</span>' ), 'manage_options', 'crawlbrake-rules', array( __CLASS__, 'page_rules' ) );
	}

	/**
	 * Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'crawlbrake',
			CrawlBrake_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'CrawlBrake_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Redirect to dashboard after activation.
	 */
	public static function activation_redirect() {
		if ( get_transient( 'crawlbrake_activation_redirect' ) ) {
			delete_transient( 'crawlbrake_activation_redirect' );
			if ( ! isset( $_GET['activate-multi'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( admin_url( 'admin.php?page=crawlbrake&welcome=1' ) );
				exit;
			}
		}
	}

	/**
	 * Assets.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		wp_enqueue_style( 'crawlbrake-admin-menu', false, array(), CRAWLBRAKE_VERSION );
		wp_add_inline_style( 'crawlbrake-admin-menu', '.crawlbrake-pro-tag{font-size:9px;background:#7c3aed;color:#fff;border-radius:3px;padding:1px 4px;margin-left:3px;vertical-align:middle}' );
		if ( false === strpos( (string) $hook, 'crawlbrake' ) ) {
			return;
		}
		wp_enqueue_style( 'crawlbrake-admin', CRAWLBRAKE_URL . 'admin/css/admin.css', array(), CRAWLBRAKE_VERSION );
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=crawlbrake-settings' ) ) . '">' . esc_html__( 'Settings', 'crawlbrake' ) . '</a>' );
		if ( ! crawlbrake_is_pro() ) {
			$links[] = '<a href="' . esc_url( crawlbrake_upgrade_url() ) . '" style="color:#7c3aed;font-weight:600">' . esc_html__( 'Go Pro', 'crawlbrake' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Format milliseconds as human time.
	 *
	 * @param int $ms Milliseconds.
	 * @return string
	 */
	private static function human_ms( $ms ) {
		$s = $ms / 1000;
		if ( $s < 60 ) {
			return number_format_i18n( $s, 1 ) . 's';
		}
		if ( $s < 3600 ) {
			return number_format_i18n( $s / 60, 1 ) . ' min';
		}
		return number_format_i18n( $s / 3600, 1 ) . ' h';
	}

	/**
	 * Page header.
	 *
	 * @param string $title Title.
	 */
	private static function header( $title ) {
		$mode = CrawlBrake_Settings::get( 'mode' );
		echo '<div class="wrap crawlbrake-wrap">';
		echo '<div class="bb-header"><h1>' . esc_html( $title ) . '</h1>';
		echo '<span class="bb-badge ' . ( 'monitor' === $mode ? 'bb-badge-warn' : 'bb-badge-ok' ) . '">' . ( 'monitor' === $mode ? esc_html__( 'Monitor mode – nothing is blocked', 'crawlbrake' ) : esc_html__( 'Protection on', 'crawlbrake' ) ) . '</span>';
		if ( crawlbrake_is_pro() ) {
			echo '<span class="bb-badge bb-badge-pro">PRO</span>';
		}
		echo '</div>';
	}

	/**
	 * Upsell box.
	 *
	 * @param string $context Where it's shown.
	 */
	private static function upsell( $context = 'dashboard' ) {
		if ( crawlbrake_is_pro() ) {
			return;
		}
		?>
		<div class="bb-card bb-upsell">
			<h2><?php esc_html_e( 'Stop bots before they reach PHP with CrawlBrake Pro', 'crawlbrake' ); ?></h2>
			<ul>
				<li><?php esc_html_e( 'Fake-Googlebot detection: verifies search engines by reverse DNS and blocks impostors', 'crawlbrake' ); ?></li>
				<li><?php esc_html_e( 'Per-bot rate limiting so even allowed crawlers can’t flood you', 'crawlbrake' ); ?></li>
				<li><?php esc_html_e( 'One-click Cloudflare, Nginx and .htaccess rules that block at the edge, before WordPress loads', 'crawlbrake' ); ?></li>
				<li><?php esc_html_e( 'Custom URL rules, weekly email reports and CSV export', 'crawlbrake' ); ?></li>
			</ul>
			<a class="button button-primary bb-btn-pro" href="<?php echo esc_url( crawlbrake_upgrade_url() ); ?>"><?php esc_html_e( 'Start 14-day free trial', 'crawlbrake' ); ?></a>
		</div>
		<?php
	}

	/**
	 * Dashboard.
	 */
	public static function page_dashboard() {
		$days    = isset( $_GET['days'] ) && 30 === absint( $_GET['days'] ) ? 30 : 7; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$totals  = CrawlBrake_Stats::totals( $days );
		$series  = CrawlBrake_Stats::by_day( $days );
		$top     = CrawlBrake_Stats::top_bots( $days, 15 );
		$by_cat  = CrawlBrake_Stats::by_category( $days );
		$cats    = CrawlBrake_Bots::categories();
		$avg_ms  = CrawlBrake_Stats::avg_allowed_ms( 30 );
		$blocked = $totals['blocked']['hits'] + $totals['limited']['hits'];
		$all     = $blocked + $totals['allowed']['hits'] + $totals['monitored']['hits'];
		$saved   = $blocked * $avg_ms;
		$would   = $totals['monitored']['hits'] * $avg_ms;

		self::header( __( 'CrawlBrake', 'crawlbrake' ) );

		if ( isset( $_GET['welcome'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p><strong>' . esc_html__( 'CrawlBrake is protecting your expensive URLs.', 'crawlbrake' ) . '</strong> ' . esc_html__( 'Search engines and AI search can still crawl your normal pages. Numbers appear here as bots visit; check back in a few hours.', 'crawlbrake' ) . '</p></div>';
		}
		?>
		<p class="bb-period">
			<a class="<?php echo 7 === $days ? 'current' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=crawlbrake&days=7' ) ); ?>"><?php esc_html_e( 'Last 7 days', 'crawlbrake' ); ?></a> |
			<a class="<?php echo 30 === $days ? 'current' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=crawlbrake&days=30' ) ); ?>"><?php esc_html_e( 'Last 30 days', 'crawlbrake' ); ?></a>
		</p>

		<div class="bb-tiles">
			<div class="bb-tile"><span class="bb-tile-label"><?php esc_html_e( 'Bot requests', 'crawlbrake' ); ?></span><span class="bb-tile-value"><?php echo esc_html( number_format_i18n( $all ) ); ?></span></div>
			<div class="bb-tile"><span class="bb-tile-label"><?php esc_html_e( 'Blocked', 'crawlbrake' ); ?></span><span class="bb-tile-value"><?php echo esc_html( number_format_i18n( $blocked ) ); ?></span>
				<?php if ( $all ) : ?>
					<span class="bb-tile-sub"><?php echo esc_html( sprintf( /* translators: %s: percent */ __( '%s%% of bot traffic', 'crawlbrake' ), number_format_i18n( 100 * $blocked / $all, 1 ) ) ); ?></span>
				<?php endif; ?>
			</div>
			<div class="bb-tile bb-tile-good"><span class="bb-tile-label"><?php esc_html_e( 'Server time saved (est.)', 'crawlbrake' ); ?></span><span class="bb-tile-value"><?php echo esc_html( self::human_ms( $saved ) ); ?></span>
				<span class="bb-tile-sub"><?php echo esc_html( sprintf( /* translators: %d: ms */ __( '≈ %d ms per blocked request', 'crawlbrake' ), $avg_ms ) ); ?></span></div>
			<div class="bb-tile"><span class="bb-tile-label"><?php esc_html_e( 'PHP time still spent on bots', 'crawlbrake' ); ?></span><span class="bb-tile-value"><?php echo esc_html( self::human_ms( $totals['allowed']['ms'] ) ); ?></span></div>
		</div>

		<?php if ( $totals['monitored']['hits'] ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of requests, 2: time */
						__( 'Monitor mode: %1$s bot requests would have been blocked, saving about %2$s of server time.', 'crawlbrake' ),
						number_format_i18n( $totals['monitored']['hits'] ),
						self::human_ms( $would )
					)
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=crawlbrake-settings' ) ); ?>"><?php esc_html_e( 'Turn protection on', 'crawlbrake' ); ?></a>
			</p></div>
		<?php endif; ?>

		<div class="bb-grid">
			<div class="bb-card">
				<h2><?php esc_html_e( 'Bot requests per day', 'crawlbrake' ); ?></h2>
				<?php self::chart( $series ); ?>
			</div>
			<div class="bb-card">
				<h2><?php esc_html_e( 'Who is crawling', 'crawlbrake' ); ?></h2>
				<?php
				$cat_total = max( 1, array_sum( $by_cat ) );
				foreach ( $cats as $key => $cat ) :
					$hits = isset( $by_cat[ $key ] ) ? $by_cat[ $key ] : 0;
					?>
					<div class="bb-catrow">
						<span class="bb-catname"><?php echo esc_html( $cat['label'] ); ?></span>
						<span class="bb-catbar"><span class="bb-cat-<?php echo esc_attr( $key ); ?>" style="width:<?php echo esc_attr( round( 100 * $hits / $cat_total, 1 ) ); ?>%"></span></span>
						<span class="bb-catnum"><?php echo esc_html( number_format_i18n( $hits ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="bb-card">
			<h2><?php esc_html_e( 'Top bots', 'crawlbrake' ); ?></h2>
			<?php if ( ! $top ) : ?>
				<p class="bb-empty"><?php esc_html_e( 'No bot traffic recorded yet. Crawlers usually show up within a few hours.', 'crawlbrake' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Bot', 'crawlbrake' ); ?></th>
						<th><?php esc_html_e( 'Type', 'crawlbrake' ); ?></th>
						<th class="num"><?php esc_html_e( 'Requests', 'crawlbrake' ); ?></th>
						<th class="num"><?php esc_html_e( 'Blocked', 'crawlbrake' ); ?></th>
						<th class="num"><?php esc_html_e( 'Avg PHP time (allowed)', 'crawlbrake' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $top as $row ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $row['bot_name'] ); ?></strong></td>
							<td><?php echo esc_html( isset( $cats[ $row['category'] ] ) ? $cats[ $row['category'] ]['label'] : $row['category'] ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $row['hits'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $row['blocked'] ) ); ?></td>
							<td class="num"><?php echo $row['allowed'] ? esc_html( number_format_i18n( $row['allowed_ms'] / $row['allowed'] ) . ' ms' ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
		self::upsell();
		echo '</div>';
	}

	/**
	 * Simple stacked bar chart (inline SVG, no JS).
	 *
	 * @param array $series day => [ allowed, blocked ].
	 */
	private static function chart( array $series ) {
		$max = 1;
		foreach ( $series as $v ) {
			$max = max( $max, $v['allowed'] + $v['blocked'] );
		}
		$n   = count( $series );
		$w   = 640;
		$h   = 200;
		$gap = 4;
		$bw  = ( $w - $gap * ( $n - 1 ) ) / max( 1, $n );
		echo '<svg class="bb-chart" viewBox="0 0 ' . (int) $w . ' ' . (int) ( $h + 22 ) . '" role="img" aria-label="' . esc_attr__( 'Bot requests per day', 'crawlbrake' ) . '">';
		$i = 0;
		foreach ( $series as $day => $v ) {
			$x  = $i * ( $bw + $gap );
			$ha = $h * $v['allowed'] / $max;
			$hb = $h * $v['blocked'] / $max;
			printf(
				'<g><title>%1$s: %2$s allowed, %3$s blocked</title><rect class="bb-bar-allowed" x="%4$.1f" y="%5$.1f" width="%6$.1f" height="%7$.1f" rx="2"/><rect class="bb-bar-blocked" x="%4$.1f" y="%8$.1f" width="%6$.1f" height="%9$.1f" rx="2"/></g>',
				esc_html( $day ),
				esc_html( number_format_i18n( $v['allowed'] ) ),
				esc_html( number_format_i18n( $v['blocked'] ) ),
				(float) $x,
				(float) ( $h - $ha - $hb ),
				(float) $bw,
				(float) $ha,
				(float) ( $h - $hb ),
				(float) $hb
			);
			if ( $n <= 7 || 0 === $i % 5 || $i === $n - 1 ) {
				printf( '<text x="%.1f" y="%d" class="bb-axis">%s</text>', (float) ( $x + $bw / 2 ), (int) ( $h + 16 ), esc_html( gmdate( 'M j', strtotime( $day ) ) ) );
			}
			$i++;
		}
		echo '</svg>';
		echo '<p class="bb-legend"><span class="bb-key bb-key-allowed"></span>' . esc_html__( 'Allowed', 'crawlbrake' ) . ' <span class="bb-key bb-key-blocked"></span>' . esc_html__( 'Blocked', 'crawlbrake' ) . '</p>';
	}

	/**
	 * Settings page.
	 */
	public static function page_settings() {
		$s      = CrawlBrake_Settings::all();
		$name   = CrawlBrake_Settings::OPTION;
		$pro    = crawlbrake_is_pro();
		$labels = array(
			'allow'     => __( 'Allow everything', 'crawlbrake' ),
			'expensive' => __( 'Block expensive URLs only (recommended)', 'crawlbrake' ),
			'block'     => __( 'Block completely', 'crawlbrake' ),
		);

		self::header( __( 'CrawlBrake Settings', 'crawlbrake' ) );
		settings_errors();
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'crawlbrake' ); ?>

			<div class="bb-card">
				<h2><?php esc_html_e( 'Mode', 'crawlbrake' ); ?></h2>
				<label class="bb-radio"><input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="enforce" <?php checked( $s['mode'], 'enforce' ); ?>> <strong><?php esc_html_e( 'Protect', 'crawlbrake' ); ?></strong> – <?php esc_html_e( 'block bot requests that match your rules.', 'crawlbrake' ); ?></label>
				<label class="bb-radio"><input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="monitor" <?php checked( $s['mode'], 'monitor' ); ?>> <strong><?php esc_html_e( 'Monitor only', 'crawlbrake' ); ?></strong> – <?php esc_html_e( 'log what would be blocked, block nothing.', 'crawlbrake' ); ?></label>
			</div>

			<div class="bb-card">
				<h2><?php esc_html_e( 'What each kind of bot may do', 'crawlbrake' ); ?></h2>
				<table class="form-table bb-policy">
					<?php foreach ( CrawlBrake_Bots::categories() as $key => $cat ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $cat['label'] ); ?><p class="description"><?php echo esc_html( $cat['desc'] ); ?></p></th>
							<td>
								<select name="<?php echo esc_attr( $name ); ?>[policy_<?php echo esc_attr( $key ); ?>]">
									<?php foreach ( $labels as $val => $label ) : ?>
										<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $s[ 'policy_' . $key ], $val ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php if ( 'search' === $key ) : ?>
									<label class="bb-small"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[confirm_block_search]" value="1" <?php checked( 'block' === $s['policy_search'] ); ?>> <?php esc_html_e( 'I understand that fully blocking search engines removes my site from Google.', 'crawlbrake' ); ?></label>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			</div>

			<div class="bb-card">
				<h2><?php esc_html_e( 'Expensive URLs to protect', 'crawlbrake' ); ?></h2>
				<p class="description"><?php esc_html_e( 'These pages can’t be cached and make WordPress do real work on every hit. Real visitors are never affected.', 'crawlbrake' ); ?></p>
				<?php
				$flags = array(
					'protect_cart'     => __( 'Cart actions: ?add-to-cart=, wishlist/compare, wc-ajax, cart, checkout, my-account, Store API', 'crawlbrake' ),
					'protect_filters'  => __( 'Product filters & sorting: filter_*, query_type_*, orderby, min/max price and popular filter plugins', 'crawlbrake' ),
					'protect_search'   => __( 'Site search: ?s= and /search/', 'crawlbrake' ),
					'protect_comments' => __( 'Comment reply links: ?replytocom=', 'crawlbrake' ),
				);
				foreach ( $flags as $flag => $label ) :
					?>
					<label class="bb-check"><input type="checkbox" name="<?php echo esc_attr( $name . '[' . $flag . ']' ); ?>" value="1" <?php checked( $s[ $flag ] ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
				<label class="bb-check"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[protect_params]" value="1" <?php checked( $s['protect_params'] ); ?>>
					<?php
					printf(
						/* translators: %s: number input */
						esc_html__( 'Any URL with more than %s query parameters (tracking tags like utm_* are ignored)', 'crawlbrake' ),
						'<input type="number" min="1" max="20" class="small-text" name="' . esc_attr( $name ) . '[max_params]" value="' . esc_attr( $s['max_params'] ) . '">'
					);
					?>
				</label>
				<label class="bb-check"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[robots_rules]" value="1" <?php checked( $s['robots_rules'] ); ?>> <?php esc_html_e( 'Also add matching rules to robots.txt (polite bots stop asking)', 'crawlbrake' ); ?> – <a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank"><?php esc_html_e( 'view robots.txt', 'crawlbrake' ); ?></a></label>
			</div>

			<div class="bb-card">
				<h2><?php esc_html_e( 'Response & exceptions', 'crawlbrake' ); ?></h2>
				<table class="form-table">
					<tr><th scope="row"><?php esc_html_e( 'Status code for blocked bots', 'crawlbrake' ); ?></th><td>
						<select name="<?php echo esc_attr( $name ); ?>[block_status]">
							<?php foreach ( array( 403 => '403 Forbidden', 410 => '410 Gone', 429 => '429 Too Many Requests' ) as $code => $label ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( (int) $s['block_status'], $code ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Never block these IPs', 'crawlbrake' ); ?></th><td>
						<textarea name="<?php echo esc_attr( $name ); ?>[allow_ips]" rows="3" class="large-text code" placeholder="203.0.113.10&#10;198.51.100.0/24"><?php echo esc_textarea( $s['allow_ips'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One IP or CIDR range per line — e.g. your uptime monitor or your own scripts. Logged-in users are never blocked.', 'crawlbrake' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Keep activity log for', 'crawlbrake' ); ?></th><td>
						<input type="number" min="1" max="365" class="small-text" name="<?php echo esc_attr( $name ); ?>[retention_days]" value="<?php echo esc_attr( $s['retention_days'] ); ?>"> <?php esc_html_e( 'days', 'crawlbrake' ); ?></td></tr>
				</table>
			</div>

			<?php if ( $pro ) : ?>
			<div class="bb-card">
				<h2><?php esc_html_e( 'Advanced protection', 'crawlbrake' ); ?> <span class="bb-badge bb-badge-pro">PRO</span></h2>
					<label class="bb-check"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[verify_search_bots]" value="1" <?php checked( $s['verify_search_bots'] ); ?>> <?php esc_html_e( 'Verify search engines by reverse DNS and block fake Googlebots / Bingbots', 'crawlbrake' ); ?></label>
					<label class="bb-check"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[rate_limit]" value="1" <?php checked( $s['rate_limit'] ); ?>>
						<?php
						printf(
							/* translators: %s: number input */
							esc_html__( 'Rate-limit every bot to %s requests per minute per IP (429 above that)', 'crawlbrake' ),
							'<input type="number" min="5" max="10000" class="small-text" name="' . esc_attr( $name ) . '[rate_limit_per_min]" value="' . esc_attr( $s['rate_limit_per_min'] ) . '">'
						);
						?>
					</label>
					<p><strong><?php esc_html_e( 'Custom URL rules', 'crawlbrake' ); ?></strong><br><span class="description"><?php esc_html_e( 'One pattern per line; * is a wildcard. Matching URLs are treated as expensive. Example: /events/*?date=*', 'crawlbrake' ); ?></span></p>
					<textarea name="<?php echo esc_attr( $name ); ?>[custom_rules]" rows="4" class="large-text code"><?php echo esc_textarea( $s['custom_rules'] ); ?></textarea>
					<label class="bb-check"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[weekly_report]" value="1" <?php checked( $s['weekly_report'] ); ?>> <?php esc_html_e( 'Email me a weekly bot report at', 'crawlbrake' ); ?>
						<input type="email" name="<?php echo esc_attr( $name ); ?>[report_email]" value="<?php echo esc_attr( $s['report_email'] ? $s['report_email'] : get_option( 'admin_email' ) ); ?>"></label>
			</div>
			<?php else : ?>
			<div class="bb-card bb-upsell">
				<h2><?php esc_html_e( 'More with CrawlBrake Pro', 'crawlbrake' ); ?></h2>
				<p><?php esc_html_e( 'Pro adds fake-Googlebot detection, per-bot rate limiting, Cloudflare/Nginx/Apache rules, custom URL rules, weekly email reports and CSV export.', 'crawlbrake' ); ?></p>
				<p><a class="button bb-btn-pro" href="<?php echo esc_url( crawlbrake_upgrade_url() ); ?>"><?php esc_html_e( 'See Pro – 14-day free trial', 'crawlbrake' ); ?></a></p>
			</div>
			<?php endif; ?>

			<?php submit_button(); ?>
		</form>
		</div>
		<?php
	}

	/**
	 * Activity log page.
	 */
	public static function page_log() {
		$rows    = CrawlBrake_Stats::recent( 200 );
		$cats    = CrawlBrake_Bots::categories();
		$reasons = array(
			'cart'      => __( 'Cart / checkout', 'crawlbrake' ),
			'filter'    => __( 'Filter / sort', 'crawlbrake' ),
			'search'    => __( 'Search', 'crawlbrake' ),
			'comments'  => __( 'Reply link', 'crawlbrake' ),
			'params'    => __( 'Too many parameters', 'crawlbrake' ),
			'category'  => __( 'Bot type blocked', 'crawlbrake' ),
			'fake'      => __( 'Fake search bot', 'crawlbrake' ),
			'ratelimit' => __( 'Rate limit', 'crawlbrake' ),
			'custom'    => __( 'Custom rule', 'crawlbrake' ),
		);
		self::header( __( 'Activity log', 'crawlbrake' ) );
		?>
		<p class="description">
			<?php esc_html_e( 'The most recent blocked (or, in monitor mode, would-be-blocked) bot requests.', 'crawlbrake' ); ?>
			<?php if ( crawlbrake_is_pro() ) : ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=crawlbrake_export' ), 'crawlbrake_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'crawlbrake' ); ?></a>
			<?php endif; ?>
		</p>
		<div class="bb-card">
		<?php if ( ! $rows ) : ?>
			<p class="bb-empty"><?php esc_html_e( 'Nothing blocked yet.', 'crawlbrake' ); ?></p>
		<?php else : ?>
			<table class="widefat striped bb-log">
				<thead><tr>
					<th><?php esc_html_e( 'Time (UTC)', 'crawlbrake' ); ?></th>
					<th><?php esc_html_e( 'Bot', 'crawlbrake' ); ?></th>
					<th><?php esc_html_e( 'Action', 'crawlbrake' ); ?></th>
					<th><?php esc_html_e( 'Why', 'crawlbrake' ); ?></th>
					<th><?php esc_html_e( 'URL', 'crawlbrake' ); ?></th>
					<th><?php esc_html_e( 'IP', 'crawlbrake' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><?php echo esc_html( $r['ts'] ); ?></td>
						<td title="<?php echo esc_attr( $r['ua'] ); ?>"><strong><?php echo esc_html( $r['bot_name'] ); ?></strong><br><span class="bb-small"><?php echo esc_html( isset( $cats[ $r['category'] ] ) ? $cats[ $r['category'] ]['label'] : $r['category'] ); ?></span></td>
						<td><span class="bb-pill bb-pill-<?php echo esc_attr( $r['action'] ); ?>"><?php echo esc_html( $r['action'] ); ?></span></td>
						<td><?php echo esc_html( isset( $reasons[ $r['reason'] ] ) ? $reasons[ $r['reason'] ] : $r['reason'] ); ?></td>
						<td class="bb-url"><code><?php echo esc_html( $r['url'] ); ?></code></td>
						<td><?php echo esc_html( $r['ip'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		</div>
		</div>
		<?php
	}

	/**
	 * Server rules page (Pro renders content via filter).
	 */
	public static function page_rules() {
		self::header( __( 'Server & CDN rules', 'crawlbrake' ) );
		echo '<p class="description">' . esc_html__( 'CrawlBrake blocks bots inside WordPress, early and cheaply. Rules at your CDN or web server stop them before PHP runs at all — the biggest possible saving under heavy crawling.', 'crawlbrake' ) . '</p>';
		if ( has_action( 'crawlbrake_render_rules_page' ) ) {
			do_action( 'crawlbrake_render_rules_page' );
		} else {
			self::upsell( 'rules' );
		}
		echo '</div>';
	}
}
