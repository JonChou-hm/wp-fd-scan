<?php
/**
 * The getReport screens in wp-admin (docs/05 §3.1, mockup WP-Dashboard). Everything printed is
 * escaped; charts are inline SVG, so the admin loads no chart library and no remote asset.
 *
 * @package GetReport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Screen renderers.
 */
class GetReport_Admin_Pages {

	/**
	 * The colour of a 0-100 score.
	 *
	 * @param int|null $s Score.
	 */
	public static function score_colour( $s ) {
		if ( null === $s ) {
			return '#6b7280';
		}
		return $s >= 80 ? '#1e8e5a' : ( $s >= 50 ? '#b76e00' : '#c0392b' );
	}

	/**
	 * The bots worth a colour in a chart: those with counted (not fake) visits, most first.
	 *
	 * @param array $totals GetReport_Bots::totals().
	 * @param int   $n At most.
	 * @return string[]
	 */
	private static function chart_bots( $totals, $n ) {
		$out = array();
		foreach ( $totals as $bot => $t ) {
			if ( $t['verified'] + $t['unverifiable'] > 0 ) {
				$out[] = $bot;
			}
		}
		return array_slice( $out, 0, $n );
	}

	/** Short labels for the five sub-scores (mockup WP-Dashboard). */
	private static function sub_labels() {
		return array(
			'access' => __( 'Access', 'getreport' ),
			'nojs'   => __( 'Without JS', 'getreport' ),
			'answer' => __( 'Answer quality', 'getreport' ),
			'trust'  => __( 'Freshness & trust', 'getreport' ),
			'entity' => __( 'Entity', 'getreport' ),
		);
	}

	/**
	 * Evidence badge.
	 *
	 * @param string $e strong | mixed | weak.
	 */
	private static function evidence( $e ) {
		$labels = array(
			'strong' => __( 'Strong evidence', 'getreport' ),
			'mixed'  => __( 'Mixed evidence', 'getreport' ),
			'weak'   => __( 'Weak evidence', 'getreport' ),
		);
		return isset( $labels[ $e ] ) ? '<span class="gr-pill gr-ev-' . esc_attr( $e ) . '">' . esc_html( $labels[ $e ] ) . '</span>' : '';
	}

	/**
	 * A score ring (SVG).
	 *
	 * @param int|null $v Score.
	 * @param int      $size Pixels.
	 */
	private static function ring( $v, $size = 76 ) {
		$r   = $size / 2 - 6;
		$c   = 2 * M_PI * $r;
		$val = null === $v ? 0 : max( 0, min( 100, (int) $v ) );
		$mid = $size / 2;
		return '<svg class="gr-ring" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 ' . (int) $size . ' ' . (int) $size . '" role="img" aria-label="' . esc_attr(
			/* translators: %s: score. */
			sprintf( __( 'Score %s out of 100', 'getreport' ), null === $v ? '-' : $val )
		) . '"><circle cx="' . $mid . '" cy="' . $mid . '" r="' . $r . '" fill="none" stroke="#e7e5e4" stroke-width="7"/>'
			. '<circle cx="' . $mid . '" cy="' . $mid . '" r="' . $r . '" fill="none" stroke="' . esc_attr( self::score_colour( $v ) ) . '" stroke-width="7" stroke-linecap="round" stroke-dasharray="' . round( $c * $val / 100, 2 ) . ' ' . round( $c, 2 ) . '" transform="rotate(-90 ' . $mid . ' ' . $mid . ')"/>'
			. '<text x="' . $mid . '" y="' . ( $mid + 8 ) . '" text-anchor="middle" font-size="' . round( $size / 3.4 ) . '" font-weight="600" fill="#1c1917">' . esc_html( null === $v ? '-' : (string) $val ) . '</text></svg>';
	}

	/**
	 * A labelled horizontal bar.
	 *
	 * @param string   $label Label.
	 * @param int|null $value 0-100 (or a count with $max).
	 * @param int      $max Scale.
	 * @param string   $colour Colour; default by score.
	 */
	private static function bar( $label, $value, $max = 100, $colour = '' ) {
		$w = ( null === $value || $max <= 0 ) ? 0 : max( 2, min( 100, round( 100 * $value / $max ) ) );
		$c = $colour ? $colour : self::score_colour( $value );
		return '<div class="gr-bar"><span class="gr-bar-label">' . esc_html( $label ) . '</span><span class="gr-bar-track"><span style="width:' . (int) $w . '%;background:' . esc_attr( $c ) . '"></span></span><span class="gr-bar-value">' . esc_html( null === $value ? '-' : number_format_i18n( $value ) ) . '</span></div>';
	}

	/**
	 * The page header: logo, title, status and actions.
	 *
	 * @param string $title Screen title.
	 * @param string $actions Buttons (escaped HTML).
	 */
	private static function header( $title, $actions = '' ) {
		echo '<div class="wrap gr-wrap"><div class="gr-head"><h1><span class="gr-logo" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28"><rect width="24" height="24" rx="6" fill="#1d4ed8"/><circle cx="12" cy="12" r="6.5" fill="none" stroke="#fff" stroke-width="2"/><path d="M12 12l4-3" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg></span> ' . esc_html( $title ) . '</h1>';
		if ( GetReport_Plugin::connected() ) {
			echo '<span class="gr-pill gr-ok">' . esc_html__( '✓ Connected', 'getreport' ) . '</span>';
		} else {
			echo '<span class="gr-pill">' . esc_html__( 'Local only: nothing is sent', 'getreport' ) . '</span>';
		}
		echo wp_kses( '<span class="gr-head-actions">' . $actions . ' ' . self::help_link() . '</span></div><hr class="wp-header-end">', GetReport_Admin::allowed_html() );
		self::nav();
		self::notice();
	}

	/** Help and support on getreport.app: the wordpress.org support forum and the project inbox (a plain link). */
	public static function support_url() {
		return GetReport_Api::site_url() . '/wordpress/support';
	}

	/**
	 * The documentation on getreport.app for one section (a plain link, nothing is sent).
	 *
	 * @param string $anchor Section id on /wordpress/docs.
	 */
	public static function docs_url( $anchor = '' ) {
		return GetReport_Api::site_url() . '/wordpress/docs' . ( '' !== $anchor ? '#' . $anchor : '' );
	}

	/** "Help" for the current screen: its section of the documentation. */
	private static function help_link() {
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : GetReport_Admin::PAGE; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only
		$anchor = array(
			'getreport'           => 'overview',
			'getreport-audit'     => 'audit',
			'getreport-crawlers'  => 'crawlers',
			'getreport-referrals' => 'referrals',
			'getreport-fixes'     => 'fixes',
			'getreport-report'    => 'connect',
			'getreport-settings'  => 'settings',
		)[ $page ] ?? '';
		return '<a class="button-link" href="' . esc_url( self::docs_url( $anchor ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Help', 'getreport' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens getreport.app in a new tab)', 'getreport' ) . '</span></a>';
	}

	/** Tabs across the screens (the same as the submenu, for people who don't look left). */
	private static function nav() {
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : GetReport_Admin::PAGE; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only
		echo '<nav class="nav-tab-wrapper gr-nav" aria-label="' . esc_attr__( 'getReport screens', 'getreport' ) . '">';
		foreach ( GetReport_Admin::screens() as $suffix => $s ) {
			$slug = GetReport_Admin::PAGE . $suffix;
			echo '<a class="nav-tab' . ( $slug === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( GetReport_Admin::url( $suffix ) ) . '"' . ( $slug === $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $s[0] ) . '</a>';
		}
		echo '</nav>';
	}

	/** Notices after a handler redirected back. */
	private static function notice() {
		$code     = isset( $_GET['getreport_notice'] ) ? sanitize_key( wp_unslash( $_GET['getreport_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
		$messages = array(
			'connected'       => __( 'Connected to getreport.app.', 'getreport' ),
			'connected_key'   => __( 'Connected, and getreport.app confirmed this is your site. Check now, re-tests after fixes and the weekly email now work from WordPress.', 'getreport' ),
			'connected_nokey' => __( 'Connected. Your scores show here, but getreport.app could not confirm this site yet, so checks still open on getreport.app. The reason is under Automatic checks.', 'getreport' ),
			'disconnected'    => __( 'Disconnected. The plugin no longer contacts getReport; fixes you applied stay on.', 'getreport' ),
			'key'             => __( 'API key saved.', 'getreport' ),
			'checking'        => __( 'Check started. Scores update here in a few minutes.', 'getreport' ),
			'applied'         => __( 'Fix applied. Undo is next to it whenever you want.', 'getreport' ),
			'undone'          => __( 'Fix undone. The previous setting is back.', 'getreport' ),
			'weekly'          => __( 'Weekly email updated.', 'getreport' ),
			'audit'           => __( 'Audit started. Keep this page open to finish faster; it also continues in the background.', 'getreport' ),
			'robots'          => __( 'AI crawler rules saved. They are in your robots.txt now.', 'getreport' ),
			'saved'           => __( 'Settings saved.', 'getreport' ),
			'imported'        => __( 'Log imported.', 'getreport' ),
			'log_bad'         => __( 'That file could not be read as an access log. Upload the file, or give the full path of a readable access log.', 'getreport' ),
			'ips'             => __( 'Bot IP lists updated.', 'getreport' ),
			'purged'          => __( 'Collected data deleted.', 'getreport' ),
			'error'           => __( 'That did not work. Try again.', 'getreport' ),
		);
		if ( isset( $messages[ $code ] ) ) {
			$bad  = in_array( $code, array( 'error', 'log_bad' ), true );
			$warn = 'connected_nokey' === $code;
			echo '<div class="notice notice-' . ( $bad ? 'error' : ( $warn ? 'warning' : 'success' ) ) . ' is-dismissible"><p>' . esc_html( $messages[ $code ] ) . '</p></div>';
		}
	}

	/**
	 * A link button.
	 *
	 * @param string $url URL.
	 * @param string $label Label.
	 * @param bool   $primary Primary.
	 * @param bool   $external Opens getreport.app.
	 */
	private static function link_button( $url, $label, $primary = false, $external = false ) {
		return '<a class="button' . ( $primary ? ' button-primary' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $external ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $label ) . ( $external ? '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'getreport' ) . '</span> ↗' : '' ) . '</a>';
	}

	/**
	 * A form button as a string (for header actions).
	 *
	 * @param string $action Action.
	 * @param string $label Label.
	 * @param array  $fields Fields.
	 * @param string $button_class Button class.
	 */
	private static function form_html( $action, $label, $fields = array(), $button_class = 'button' ) {
		ob_start();
		GetReport_Admin::form( $action, $label, $fields, $button_class );
		return (string) ob_get_clean();
	}

	/**
	 * "3 minutes ago".
	 *
	 * @param int $ts Timestamp.
	 */
	private static function ago( $ts ) {
		/* translators: %s: time span such as "3 minutes". */
		return sprintf( __( '%s ago', 'getreport' ), human_time_diff( (int) $ts, time() ) );
	}

	// ---- Overview ----

	/** Overview (wp-admin → getReport). */
	public static function overview() {
		if ( ! current_user_can( GetReport_Admin::CAP ) ) {
			return;
		}
		$summary  = GetReport_Audit::summary();
		$progress = GetReport_Audit::progress();
		$actions  = self::form_html( 'audit', $summary['posts'] ? __( 'Run the audit again', 'getreport' ) : __( 'Run site audit', 'getreport' ), array( 'screen' => 'audit' ) );
		if ( GetReport_Plugin::connected() ) {
			$actions .= ' ' . self::link_button( GetReport_Admin::hub_link(), __( 'Open web report', 'getreport' ), true, true );
		}
		self::header( __( 'getReport', 'getreport' ), $actions );

		echo '<div class="gr-grid">';
		self::score_card( $summary, $progress );
		self::crawler_card();
		self::referral_card();
		echo '</div>';

		self::top_fixes_card( $summary );

		if ( $summary['posts'] ) {
			echo '<div class="gr-card"><div class="gr-card-head"><h2>' . esc_html__( 'Site audit · worst first', 'getreport' ) . '</h2>';
			/* translators: %d: number of posts. */
			echo '<a href="' . esc_url( GetReport_Admin::url( '-audit' ) ) . '">' . esc_html( sprintf( __( 'All %d →', 'getreport' ), $summary['posts'] ) ) . '</a></div>';
			self::audit_table( GetReport_Audit::rows( 'worst', 1, 5 )['rows'] );
			echo '</div>';
		}
		echo '<p class="gr-foot">' . esc_html__( 'getReport is free, with no Pro version. Everything on this screen is computed on your site.', 'getreport' ) . ' <a href="' . esc_url( GetReport_Api::site_url() . '/funding' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Support getReport', 'getreport' ) . '</a> · <a href="' . esc_url( self::docs_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'getreport' ) . '</a> · <a href="' . esc_url( self::support_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get help', 'getreport' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * The site score card.
	 *
	 * @param array $summary Audit summary.
	 * @param array $progress Audit progress.
	 */
	private static function score_card( $summary, $progress ) {
		echo '<section class="gr-card"><h2>' . esc_html__( 'Site score', 'getreport' ) . '</h2>';
		if ( ! $summary['posts'] ) {
			echo '<p>' . esc_html__( 'How ready are your posts to be found and quoted by ChatGPT, Perplexity, Claude and Google\'s AI? The audit reads every published post on your own server and scores it. Nothing is sent anywhere.', 'getreport' ) . '</p>';
			if ( $progress['running'] ) {
				/* translators: 1: posts done, 2: all posts. */
				echo '<p><strong>' . esc_html( sprintf( __( 'Running: %1$d of %2$d posts…', 'getreport' ), $progress['done'], $progress['total'] ) ) . '</strong> <a href="' . esc_url( GetReport_Admin::url( '-audit' ) ) . '">' . esc_html__( 'Watch it', 'getreport' ) . '</a></p>';
			} else {
				GetReport_Admin::form( 'audit', __( 'Run site audit', 'getreport' ), array( 'screen' => 'audit' ), 'button button-primary' );
			}
			echo '</section>';
			return;
		}
		$finished = (int) get_option( 'getreport_audit_finished' );
		echo wp_kses( '<div class="gr-score">' . self::ring( $summary['score'] ) . '<div><strong>' . esc_html__( 'AI visibility', 'getreport' ) . '</strong><br><span class="gr-muted">', GetReport_Admin::allowed_html() );
		/* translators: %d: number of posts. */
		echo esc_html( sprintf( _n( '%d post audited', '%d posts audited', $summary['posts'], 'getreport' ), $summary['posts'] ) );
		if ( $finished ) {
			echo ' · ' . esc_html( self::ago( $finished ) );
		}
		echo '</span>';
		$latest = GetReport_Admin::latest_cached();
		if ( is_array( $latest ) && ! empty( $latest['scores']['grade'] ) ) {
			/* translators: %s: letter grade. */
			echo '<br><span class="gr-pill gr-ok">' . esc_html( sprintf( __( 'Website report grade %s', 'getreport' ), $latest['scores']['grade'] ) ) . '</span>';
		}
		/* translators: %d: quotability 0-100. */
		echo '<br><span class="gr-pill gr-info">' . esc_html( sprintf( __( 'Quotability %d', 'getreport' ), (int) $summary['quote'] ) ) . '</span></div></div>';
		foreach ( self::sub_labels() as $k => $label ) {
			echo wp_kses( self::bar( $label, $summary['subs'][ $k ] ?? null ), GetReport_Admin::allowed_html() );
		}
		echo '</section>';
	}

	/** The AI crawlers card: 14 days, stacked per bot, verified hits only. */
	private static function crawler_card() {
		$series = GetReport_Bots::series( 14 );
		$totals = GetReport_Bots::totals( 14 );
		$sum    = 0;
		$fake   = 0;
		foreach ( $totals as $t ) {
			$sum  += $t['verified'] + $t['unverifiable'];
			$fake += $t['fake'];
		}
		echo '<section class="gr-card"><div class="gr-card-head"><h2>' . esc_html__( 'AI crawlers · 14 days', 'getreport' ) . '</h2>';
		if ( $sum ) {
			/* translators: %s: number of visits. */
			echo '<span class="gr-pill gr-ok">' . esc_html( sprintf( __( '%s visits', 'getreport' ), number_format_i18n( $sum ) ) ) . '</span>';
		}
		echo '</div>';
		if ( ! $sum ) {
			if ( ! GetReport_Plugin::setting( 'capture_bots' ) ) {
				echo '<p>' . esc_html__( 'Crawler tracking is off.', 'getreport' ) . ' <a href="' . esc_url( GetReport_Admin::url( '-settings', '', array( 'tab' => 'crawlers' ) ) ) . '">' . esc_html__( 'Turn it on', 'getreport' ) . '</a></p>';
			} else {
				echo '<p>' . esc_html__( 'No AI crawler visits recorded yet. They arrive over days, not minutes: GPTBot, ClaudeBot, PerplexityBot and the rest are counted as they come, and checked against the IP addresses their companies publish.', 'getreport' ) . '</p>';
				if ( GetReport_Bots::page_caches() ) {
					echo '<p class="gr-muted">' . esc_html__( 'A page cache is active, so many visits never reach WordPress.', 'getreport' ) . ' <a href="' . esc_url( GetReport_Admin::url( '-crawlers' ) . '#import' ) . '">' . esc_html__( 'Import your server log', 'getreport' ) . '</a></p>';
				}
			}
			echo '</section>';
			return;
		}
		self::stacked_chart( $series, self::chart_bots( $totals, 6 ) );
		echo '<p class="gr-muted">' . esc_html__( 'Verified against the IP lists the AI companies publish.', 'getreport' );
		if ( $fake ) {
			/* translators: %s: number of requests. */
			echo ' ' . esc_html( sprintf( _n( '%s fake-bot request hidden.', '%s fake-bot requests hidden.', $fake, 'getreport' ), number_format_i18n( $fake ) ) );
		}
		echo ' <a href="' . esc_url( GetReport_Admin::url( '-crawlers' ) ) . '">' . esc_html__( 'Details →', 'getreport' ) . '</a></p></section>';
	}

	/**
	 * A stacked bar chart of hits per day and bot, with a legend (inline SVG).
	 *
	 * @param array    $series day → bot → hits.
	 * @param string[] $bots Bots to show; others are summed as "Other".
	 * @param int      $height Chart height.
	 */
	private static function stacked_chart( $series, $bots, $height = 150 ) {
		$all  = GetReport_Registry::bots();
		$days = array_keys( $series );
		$max  = 1;
		foreach ( $series as $d ) {
			$max = max( $max, array_sum( $d ) );
		}
		echo '<ul class="gr-legend">';
		foreach ( $bots as $b ) {
			echo '<li><span style="background:' . esc_attr( $all[ $b ]['colour'] ?? '#6b7280' ) . '"></span>' . esc_html( $all[ $b ]['token'] ?? $b ) . '</li>';
		}
		echo '</ul>';
		$n    = count( $days );
		$w    = 600;
		$gap  = 3;
		$bw   = max( 2, ( $w - 40 ) / max( 1, $n ) - $gap );
		$desc = array();
		echo '<svg class="gr-chart" viewBox="0 0 ' . (int) $w . ' ' . (int) ( $height + 22 ) . '" role="img" aria-labelledby="gr-chart-desc" preserveAspectRatio="none">';
		foreach ( array( 0, 0.5, 1 ) as $f ) {
			$y = round( $height - $f * $height, 1 ) + 2;
			echo '<line x1="36" x2="' . (int) $w . '" y1="' . esc_attr( (string) $y ) . '" y2="' . esc_attr( (string) $y ) . '" stroke="#e7e5e4"/><text x="30" y="' . esc_attr( (string) ( $y + 4 ) ) . '" text-anchor="end" font-size="10" fill="#78716c">' . esc_html( number_format_i18n( round( $max * $f ) ) ) . '</text>';
		}
		foreach ( $days as $i => $day ) {
			$x   = 40 + $i * ( $bw + $gap );
			$y   = $height + 2;
			$sum = 0;
			foreach ( $series[ $day ] as $bot => $hits ) {
				$key  = in_array( $bot, $bots, true ) ? $bot : 'other';
				$h    = $hits / $max * $height;
				$y   -= $h;
				$sum += $hits;
				echo '<rect x="' . esc_attr( (string) round( $x, 1 ) ) . '" y="' . esc_attr( (string) round( $y, 1 ) ) . '" width="' . esc_attr( (string) round( $bw, 1 ) ) . '" height="' . esc_attr( (string) round( $h, 1 ) ) . '" fill="' . esc_attr( 'other' === $key ? '#a8a29e' : ( $all[ $bot ]['colour'] ?? '#6b7280' ) ) . '"><title>' . esc_html( ( $all[ $bot ]['token'] ?? $bot ) . ': ' . $hits ) . '</title></rect>';
			}
			$desc[] = wp_date( 'j M', strtotime( $day ) ) . ': ' . $sum;
			if ( 0 === $i || $n - 1 === $i ) {
				echo '<text x="' . esc_attr( (string) round( $x + $bw / 2, 1 ) ) . '" y="' . (int) ( $height + 18 ) . '" text-anchor="middle" font-size="10" fill="#78716c">' . esc_html( wp_date( 'j M', strtotime( $day ) ) ) . '</text>';
			}
		}
		/* translators: %s: visits per day. */
		echo '<desc id="gr-chart-desc">' . esc_html( sprintf( __( 'Verified AI crawler visits per day: %s', 'getreport' ), implode( ', ', $desc ) ) ) . '</desc></svg>';
	}

	/** The AI referrals card. */
	private static function referral_card() {
		echo '<section class="gr-card"><div class="gr-card-head"><h2>' . esc_html__( 'AI referrals · 14 days', 'getreport' ) . '</h2>';
		$by  = GetReport_Plugin::setting( 'beacon' ) ? GetReport_Referrals::by_source( 14 ) : array();
		$sum = array_sum( $by );
		if ( $sum ) {
			/* translators: %s: number of visits. */
			echo '<span class="gr-pill gr-info">' . esc_html( sprintf( __( '%s visits', 'getreport' ), number_format_i18n( $sum ) ) ) . '</span>';
		}
		echo '</div>';
		if ( ! GetReport_Plugin::setting( 'beacon' ) ) {
			echo '<p>' . esc_html__( 'See how many visitors ChatGPT, Perplexity, Gemini, Copilot and Claude send you, and to which pages. No cookies and no personal data, so no consent banner is needed.', 'getreport' ) . '</p>';
			GetReport_Admin::form(
				'settings',
				__( 'Turn on referral tracking', 'getreport' ),
				array(
					'tab'    => 'referrals',
					'beacon' => '1',
					'screen' => 'referrals',
				),
				'button button-primary'
			);
			echo '</section>';
			return;
		}
		if ( ! $sum ) {
			echo '<p>' . esc_html__( 'Tracking is on. No visits from AI assistants yet; they show up here as they arrive.', 'getreport' ) . '</p></section>';
			return;
		}
		$labels = GetReport_Referrals::sources();
		$max    = max( $by );
		foreach ( array_slice( $by, 0, 6, true ) as $src => $n ) {
			echo wp_kses( self::bar( $labels[ $src ][0] ?? $src, $n, $max, '#20808d' ), GetReport_Admin::allowed_html() );
		}
		echo '<p class="gr-muted">' . esc_html__( 'Cookieless · no personal data', 'getreport' ) . ' · <a href="' . esc_url( GetReport_Admin::url( '-referrals' ) ) . '">' . esc_html__( 'Landing pages →', 'getreport' ) . '</a></p></section>';
	}

	/**
	 * The five highest-value fixes: open checks weighted by how many posts they affect and how
	 * strong the evidence is, each with Apply (automatic fix), Review (content) or How to.
	 *
	 * @param array $summary Audit summary.
	 */
	private static function top_fixes_card( $summary ) {
		$items = self::top_fixes( $summary );
		echo '<section class="gr-card"><div class="gr-card-head"><h2>' . esc_html__( 'Top fixes', 'getreport' ) . '</h2><span class="gr-muted">' . esc_html__( 'every automatic fix can be undone from Fixes', 'getreport' ) . '</span></div>';
		if ( ! $items ) {
			echo '<p>' . esc_html( $summary['posts'] ? __( 'Nothing important left. Well done.', 'getreport' ) : __( 'Run the site audit to see what to fix first.', 'getreport' ) ) . '</p></section>';
			return;
		}
		echo '<ul class="gr-fixes">';
		foreach ( array_slice( $items, 0, 5 ) as $it ) {
			echo wp_kses( '<li><div><strong>' . esc_html( $it['title'] ) . '</strong> ' . self::evidence( $it['evidence'] ) . '<br><span class="gr-muted">' . esc_html( $it['text'] ) . '</span></div><div class="gr-fix-kind gr-muted">' . esc_html( $it['kind'] ) . '</div><div class="gr-fix-action">', GetReport_Admin::allowed_html() );
			echo wp_kses( $it['action'], GetReport_Admin::allowed_html() );
			echo '</div></li>';
		}
		echo '</ul></section>';
	}

	/**
	 * The ranked fix list.
	 *
	 * @param array $summary Audit summary.
	 * @return array<int, array{title:string, text:string, evidence:string, kind:string, action:string, value:float}>
	 */
	public static function top_fixes( $summary ) {
		$items  = array();
		$fixes  = GetReport_Fixes::all();
		$factor = array(
			'strong' => 1.0,
			'mixed'  => 0.6,
			'weak'   => 0.15,
		);
		// Site switched off for search engines: the most important fix of all.
		if ( GetReport_Fixes::available( 'search-visible' ) && ! GetReport_Fixes::is_on( 'search-visible' ) ) {
			$items[] = array(
				'title'    => $fixes['search-visible']['title'],
				'text'     => $fixes['search-visible']['why'],
				'evidence' => 'strong',
				'kind'     => __( 'automatic · undo anytime', 'getreport' ),
				'action'   => self::form_html( 'fix', __( 'Apply', 'getreport' ), array( 'fix' => 'search-visible' ), 'button button-primary' ),
				'value'    => 1000,
			);
		}
		$posts = max( 1, (int) $summary['posts'] );
		foreach ( $summary['fails'] as $id => $count ) {
			$c = GetReport_Registry::check( $id );
			if ( ! $c || empty( $c['weight'] ) ) {
				continue;
			}
			$value = $c['weight'] * ( $count / $posts ) * ( $factor[ $c['evidence'] ] ?? 0.5 );
			// An automatic fix that resolves it.
			$fix_id = null;
			foreach ( $fixes as $fid => $f ) {
				if ( in_array( $id, $f['checks'] ?? array(), true ) && GetReport_Fixes::available( $fid ) && ! GetReport_Fixes::is_on( $fid ) ) {
					$fix_id = $fid;
					break;
				}
			}
			/* translators: 1: number of posts, 2: why it matters. */
			$text = $count >= $posts ? $c['why'] : sprintf( _n( '%1$d post. %2$s', '%1$d posts. %2$s', $count, 'getreport' ), $count, $c['why'] );
			if ( $fix_id ) {
				$items[] = array(
					'title'    => $fixes[ $fix_id ]['title'],
					'text'     => $text,
					'evidence' => $c['evidence'],
					'kind'     => __( 'automatic · undo anytime', 'getreport' ),
					'action'   => self::form_html( 'fix', __( 'Apply', 'getreport' ), array( 'fix' => $fix_id ), 'button button-primary' ),
					'value'    => $value,
				);
			} elseif ( 'ai-bot-robots-blocked' === $id ) {
				$items[] = array(
					'title'    => $c['title'],
					'text'     => $c['fix'],
					'evidence' => $c['evidence'],
					'kind'     => __( 'robots.txt file', 'getreport' ),
					'action'   => self::link_button( GetReport_Admin::url( '-crawlers' ), __( 'How to', 'getreport' ) ),
					'value'    => $value,
				);
			} elseif ( in_array( $c['subscore'], array( 'answer', 'trust' ), true ) || 'nojs' === $c['subscore'] ) {
				$items[] = array(
					'title'    => $c['title'],
					'text'     => $text,
					'evidence' => $c['evidence'],
					'kind'     => __( 'editor · per post', 'getreport' ),
					'action'   => self::link_button( GetReport_Admin::url( '-audit', '', array( 'check' => $id ) ), __( 'Review', 'getreport' ) ),
					'value'    => $value,
				);
			} else {
				$items[] = array(
					'title'    => $c['title'],
					'text'     => $c['fix'],
					'evidence' => $c['evidence'],
					'kind'     => __( 'settings', 'getreport' ),
					'action'   => self::link_button( GetReport_Admin::url( '-settings', '', array( 'tab' => 'facts' ) ), __( 'Review', 'getreport' ) ),
					'value'    => $value,
				);
			}
		}
		// Bots answered with errors or blocks: a firewall or CDN rule.
		$blocked = array_sum( GetReport_Bots::blocked( 14 ) );
		if ( $blocked ) {
			$c       = GetReport_Registry::check( 'ai-bot-ua-blocked' );
			$items[] = array(
				'title'    => $c ? $c['title'] : __( 'AI bots are being blocked', 'getreport' ),
				/* translators: %d: number of requests. */
				'text'     => sprintf( _n( '%d verified AI bot request got an error or a block in the last 14 days.', '%d verified AI bot requests got an error or a block in the last 14 days.', $blocked, 'getreport' ), $blocked ),
				'evidence' => 'strong',
				'kind'     => __( 'manual · 2 min', 'getreport' ),
				'action'   => self::link_button( GetReport_Admin::url( '-crawlers' ) . '#access', __( 'How to', 'getreport' ) ),
				'value'    => 9,
			);
		}
		// One row per fix: keep the most valuable reason.
		$seen = array();
		usort(
			$items,
			function ( $a, $b ) {
				return $b['value'] <=> $a['value'];
			}
		);
		return array_values(
			array_filter(
				$items,
				function ( $it ) use ( &$seen ) {
					if ( isset( $seen[ $it['title'] ] ) ) {
						return false;
					}
					$seen[ $it['title'] ] = true;
					return true;
				}
			)
		);
	}

	/**
	 * Audit results as a table.
	 *
	 * @param array $rows Rows from GetReport_Audit::rows().
	 * @param bool  $details Show every open check under the main issue.
	 */
	private static function audit_table( $rows, $details = false ) {
		$types = array();
		echo '<table class="widefat striped gr-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Type', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Lang', 'getreport' ) . '</th><th scope="col" class="num">' . esc_html__( 'Score', 'getreport' ) . '</th><th scope="col" class="num">' . esc_html__( 'Quotability', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Main issue', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Updated', 'getreport' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			if ( ! isset( $types[ $r['post_type'] ] ) ) {
				$obj                      = get_post_type_object( $r['post_type'] );
				$types[ $r['post_type'] ] = $obj ? $obj->labels->singular_name : $r['post_type'];
			}
			$main  = $r['fails'] ? GetReport_Registry::check( $r['fails'][0] ) : null;
			$stale = in_array( 'stale-content', $r['fails'], true );
			$edit  = get_edit_post_link( $r['post_id'] );
			echo '<tr><td><a href="' . esc_url( $edit ? $edit : get_permalink( $r['post_id'] ) ) . '"><strong>' . esc_html( '' !== $r['post_title'] ? $r['post_title'] : __( '(no title)', 'getreport' ) ) . '</strong></a> <a class="gr-muted" href="' . esc_url( get_permalink( $r['post_id'] ) ) . '" aria-label="' . esc_attr__( 'View', 'getreport' ) . '">↗</a></td>';
			echo '<td>' . esc_html( $types[ $r['post_type'] ] ) . '</td><td><code>' . esc_html( substr( (string) $r['lang'], 0, 2 ) ) . '</code></td>';
			echo '<td class="num"><strong style="color:' . esc_attr( self::score_colour( $r['score'] ) ) . '">' . esc_html( (string) $r['score'] ) . '</strong></td>';
			echo '<td class="num">' . esc_html( (string) $r['quote'] ) . '</td><td>';
			if ( ! $main ) {
				echo '-';
			} elseif ( $details ) {
				echo '<details><summary>' . esc_html( $main['title'] );
				if ( count( $r['fails'] ) > 1 ) {
					/* translators: %d: number of other issues. */
					echo ' <span class="gr-muted">' . esc_html( sprintf( __( '+%d more', 'getreport' ), count( $r['fails'] ) - 1 ) ) . '</span>';
				}
				echo '</summary><ul>';
				foreach ( $r['fails'] as $id ) {
					$c = GetReport_Registry::check( $id );
					if ( $c ) {
						echo '<li><strong>' . esc_html( $c['title'] ) . '</strong>' . ( isset( $r['details'][ $id ] ) ? ' <span class="gr-muted">' . esc_html( $r['details'][ $id ] ) . '</span>' : '' ) . '<br>' . esc_html( $c['fix'] ) . '</li>';
					}
				}
				echo '</ul></details>';
			} else {
				echo esc_html( $main['title'] );
			}
			echo '</td><td' . ( $stale ? ' class="gr-stale"' : '' ) . '>' . esc_html( wp_date( 'M Y', strtotime( $r['post_modified'] ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	// ---- AI audit ----

	/** AI audit (the whole-site audit, results table). */
	public static function audit() {
		if ( ! current_user_can( GetReport_Admin::CAP ) ) {
			return;
		}
		$progress = GetReport_Audit::progress();
		$summary  = GetReport_Audit::summary();
		self::header( __( 'AI audit', 'getreport' ), self::form_html( 'audit', $summary['posts'] ? __( 'Run the audit again', 'getreport' ) : __( 'Run site audit', 'getreport' ), array( 'screen' => 'audit' ), 'button button-primary' ) );
		echo '<p class="gr-intro">' . esc_html__( 'Every published post and page is read from your database and scored for how easily AI assistants can find, understand and quote it. A few pages are also fetched the way a crawler sees them, without JavaScript. Nothing leaves your site. Posts are re-scored each time you update them.', 'getreport' ) . '</p>';
		if ( $progress['running'] ) {
			$pct = $progress['total'] ? round( 100 * $progress['done'] / $progress['total'] ) : 0;
			/* translators: 1: posts done, 2: all posts. */
			echo '<div class="gr-card" id="gr-audit-progress" data-running="1"><p><strong class="gr-progress-text">' . esc_html( sprintf( __( '%1$d of %2$d posts audited…', 'getreport' ), $progress['done'], $progress['total'] ) ) . '</strong></p><progress max="100" value="' . (int) $pct . '" style="width:100%"></progress></div>';
		}
		if ( ! $summary['posts'] ) {
			if ( ! $progress['running'] ) {
				echo '<div class="gr-card"><p>' . esc_html__( 'No audit yet.', 'getreport' ) . '</p>';
				GetReport_Admin::form( 'audit', __( 'Run site audit', 'getreport' ), array( 'screen' => 'audit' ), 'button button-primary' );
				echo '</div>';
			}
			echo '</div>';
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters for display
		$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'worst';
		$check  = isset( $_GET['check'] ) ? sanitize_key( wp_unslash( $_GET['check'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$filters = array(
			'worst'  => __( 'Worst first', 'getreport' ),
			'stale'  => __( 'Stale', 'getreport' ),
			'nojs'   => __( 'Not visible without JS', 'getreport' ),
			'answer' => __( 'No answer in first third', 'getreport' ),
			'all'    => __( 'Recently updated', 'getreport' ),
		);
		echo '<div class="gr-card"><div class="gr-card-head"><h2>' . esc_html__( 'Results', 'getreport' ) . '</h2><div class="gr-filters">';
		foreach ( $filters as $k => $label ) {
			$active = ! $check && $k === $filter;
			echo '<a class="gr-chip' . ( $active ? ' is-active' : '' ) . '" href="' . esc_url( GetReport_Admin::url( '-audit', '', array( 'filter' => $k ) ) ) . '"' . ( $active ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</div></div>';
		if ( $check && GetReport_Registry::check( $check ) ) {
			$c = GetReport_Registry::check( $check );
			echo wp_kses( '<div class="gr-checkinfo"><p><strong>' . esc_html( $c['title'] ) . '</strong> ' . self::evidence( $c['evidence'] ) . '</p><p>' . esc_html( $c['why'] ) . '</p><p><strong>' . esc_html__( 'How to fix:', 'getreport' ) . '</strong> ' . esc_html( $c['fix'] ) . '</p>', GetReport_Admin::allowed_html() );
			if ( ! empty( $c['source'] ) ) {
				echo '<p class="gr-muted">' . esc_html__( 'Source:', 'getreport' ) . ' <a href="' . esc_url( $c['source'] ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $c['source'], PHP_URL_HOST ) ) . '</a></p>';
			}
			echo '</div>';
			$rows = self::rows_with_check( $check, $paged );
		} else {
			$rows = GetReport_Audit::rows( $filter, $paged, 25 );
		}
		if ( ! $rows['rows'] ) {
			echo '<p>' . esc_html__( 'No posts in this view.', 'getreport' ) . '</p>';
		} else {
			self::audit_table( $rows['rows'], true );
			$pages = (int) ceil( $rows['total'] / 25 );
			if ( $pages > 1 ) {
				echo '<p class="gr-pager">';
				for ( $i = 1; $i <= $pages; $i++ ) {
					$args = array( 'paged' => $i ) + ( $check ? array( 'check' => $check ) : array( 'filter' => $filter ) );
					echo $i === $paged ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( GetReport_Admin::url( '-audit', '', $args ) ) . '">' . (int) $i . '</a> ';
				}
				echo '</p>';
			}
		}
		echo '</div>';
		self::issue_summary( $summary );
		echo '</div>';
	}

	/**
	 * Rows that fail one check.
	 *
	 * @param string $check Check id.
	 * @param int    $paged Page.
	 */
	private static function rows_with_check( $check, $paged ) {
		global $wpdb;
		$t    = GetReport_Db::table( 'audit' );
		$like = '%' . $wpdb->esc_like( '"' . $check . '"' ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i a JOIN %i p ON p.ID = a.post_id WHERE a.check_ids LIKE %s AND p.post_status = 'publish'", $t, $wpdb->posts, $like ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, p.post_title, p.post_type, p.post_modified FROM %i a JOIN %i p ON p.ID = a.post_id WHERE a.check_ids LIKE %s AND p.post_status = 'publish' ORDER BY a.score ASC LIMIT 25 OFFSET %d", $t, $wpdb->posts, $like, ( $paged - 1 ) * 25 ), ARRAY_A );
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $r ) {
			$full  = GetReport_Audit::row( (int) $r['post_id'] );
			$out[] = array_merge( $full ? $full : array(), array_intersect_key( $r, array_flip( array( 'post_title', 'post_type', 'post_modified' ) ) ) );
		}
		return array(
			'rows'  => $out,
			'total' => $total,
		);
	}

	/**
	 * How many posts fail each check, most common first.
	 *
	 * @param array $summary Summary.
	 */
	private static function issue_summary( $summary ) {
		if ( ! $summary['fails'] ) {
			return;
		}
		echo '<div class="gr-card"><h2>' . esc_html__( 'Issues across the site', 'getreport' ) . '</h2><table class="widefat striped gr-table"><thead><tr><th scope="col">' . esc_html__( 'Check', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Evidence', 'getreport' ) . '</th><th scope="col" class="num">' . esc_html__( 'Posts', 'getreport' ) . '</th></tr></thead><tbody>';
		foreach ( $summary['fails'] as $id => $n ) {
			$c = GetReport_Registry::check( $id );
			if ( ! $c ) {
				continue;
			}
			echo wp_kses( '<tr><td><a href="' . esc_url( GetReport_Admin::url( '-audit', '', array( 'check' => $id ) ) ) . '">' . esc_html( $c['title'] ) . '</a></td><td>' . self::evidence( $c['evidence'] ) . '</td><td class="num">' . (int) $n . '</td></tr>', GetReport_Admin::allowed_html() );
		}
		echo '</tbody></table></div>';
	}

	// ---- AI crawlers ----

	/** AI crawlers. */
	public static function crawlers() {
		if ( ! current_user_can( GetReport_Admin::CAP ) ) {
			return;
		}
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
		$days = in_array( $days, array( 7, 14, 30, 90 ), true ) ? $days : 30;
		self::header( __( 'AI crawlers', 'getreport' ) );
		echo '<p class="gr-intro">' . esc_html__( 'Which AI companies read your site, how often and which pages. Each visit is checked against the IP addresses the company publishes, so bots that only pretend to be GPTBot or ClaudeBot are counted separately. Only the visitor\'s network (/24) is stored, never the full IP address.', 'getreport' ) . '</p>';

		$totals = GetReport_Bots::totals( $days );
		echo '<div class="gr-card"><div class="gr-card-head"><h2>';
		/* translators: %d: days. */
		echo esc_html( sprintf( __( 'Visits · last %d days', 'getreport' ), $days ) ) . '</h2><div class="gr-filters">';
		foreach ( array( 7, 14, 30, 90 ) as $d ) {
			/* translators: %d: days. */
			echo '<a class="gr-chip' . ( $d === $days ? ' is-active' : '' ) . '" href="' . esc_url( GetReport_Admin::url( '-crawlers', '', array( 'days' => $d ) ) ) . '">' . esc_html( sprintf( __( '%d days', 'getreport' ), $d ) ) . '</a>';
		}
		echo '</div></div>';
		if ( $totals ) {
			self::stacked_chart( GetReport_Bots::series( $days ), self::chart_bots( $totals, 8 ) );
		} else {
			echo '<p>' . esc_html( GetReport_Plugin::setting( 'capture_bots' ) ? __( 'No AI crawler visits recorded in this period yet.', 'getreport' ) : __( 'Crawler tracking is off (Settings → Crawlers).', 'getreport' ) ) . '</p>';
		}
		echo '</div>';

		self::bot_table( $totals );
		$paths = GetReport_Bots::top_paths( $days, null, 15 );
		if ( $paths ) {
			echo '<div class="gr-card"><h2>' . esc_html__( 'Most crawled pages', 'getreport' ) . '</h2><table class="widefat striped gr-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Bots', 'getreport' ) . '</th><th scope="col" class="num">' . esc_html__( 'Visits', 'getreport' ) . '</th></tr></thead><tbody>';
			$bots = GetReport_Registry::bots();
			foreach ( $paths as $p ) {
				$names = array();
				foreach ( explode( ',', (string) $p['bots'] ) as $b ) {
					$names[] = $bots[ $b ]['token'] ?? $b;
				}
				echo '<tr><td><a href="' . esc_url( home_url( $p['path'] ) ) . '" target="_blank" rel="noopener"><code>' . esc_html( $p['path'] ) . '</code></a></td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td class="num">' . esc_html( number_format_i18n( (int) $p['n'] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		self::access_card();
		self::import_card();
		echo '</div>';
	}

	/**
	 * Per-bot table with the robots.txt rule for each AI bot.
	 *
	 * @param array $totals Totals.
	 */
	private static function bot_table( $totals ) {
		list( $robots, $physical ) = GetReport_Bots::robots_txt();
		$rules                     = GetReport_Fixes::config( 'robots-ai-rules' );
		$fix_on                    = GetReport_Fixes::is_on( 'robots-ai-rules' );
		$purpose                   = array(
			'training' => __( 'Training data', 'getreport' ),
			'search'   => __( 'AI search index', 'getreport' ),
			'user'     => __( 'Fetches for a user\'s question', 'getreport' ),
		);
		echo '<div class="gr-card"><h2>' . esc_html__( 'Bots and your robots.txt', 'getreport' ) . '</h2>';
		echo '<p>' . esc_html__( 'Search and user bots fetch pages to answer questions and cite you: keep them allowed. Training bots collect text to train models; blocking them is your choice and does not remove you from AI answers (Google-Extended is the exception: blocking it also stops Gemini from using your pages).', 'getreport' ) . '</p>';
		if ( $physical ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Your site has a robots.txt file on the server, so WordPress (and this plugin) cannot change it. Edit the file with your host\'s file manager; the table shows what it allows today.', 'getreport' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="getreport_robots">';
		wp_nonce_field( 'getreport_robots' );
		echo '<table class="widefat striped gr-table"><thead><tr><th scope="col">' . esc_html__( 'Bot', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Purpose', 'getreport' ) . '</th><th scope="col" class="num">' . esc_html__( 'Verified', 'getreport' ) . '</th><th scope="col" class="num">' . esc_html__( 'Fake', 'getreport' ) . '</th><th scope="col" class="num">' . esc_html__( 'Pages', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'robots.txt today', 'getreport' ) . '</th>' . ( $physical ? '' : '<th scope="col">' . esc_html__( 'Your rule', 'getreport' ) . '</th>' ) . '</tr></thead><tbody>';
		foreach ( GetReport_Registry::bots() as $id => $b ) {
			$t       = $totals[ $id ] ?? array(
				'verified'     => 0,
				'fake'         => 0,
				'unverifiable' => 0,
				'paths'        => 0,
			);
			$allowed = GetReport_Bots::robots_allows( $robots, $b['token'], '/' );
			echo '<tr><td><strong>' . esc_html( $b['token'] ) . '</strong><br><span class="gr-muted">' . esc_html( $b['company'] ) . '</span></td>';
			echo '<td>' . esc_html( 'ai' === $b['family'] ? ( $purpose[ $b['purpose'] ] ?? '' ) : __( 'Classic search', 'getreport' ) ) . '</td>';
			if ( empty( $b['lists'] ) ) {
				/* translators: %s: number of visits. */
				echo '<td class="num" title="' . esc_attr__( 'This company publishes no IP list, so its visits cannot be verified.', 'getreport' ) . '">' . esc_html( number_format_i18n( $t['unverifiable'] ) ) . '*</td>';
			} else {
				echo '<td class="num">' . esc_html( number_format_i18n( $t['verified'] ) ) . '</td>';
			}
			echo '<td class="num">' . esc_html( number_format_i18n( $t['fake'] ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $t['paths'] ) ) . '</td>';
			echo '<td>' . ( $allowed ? '<span class="gr-ok-text">' . esc_html__( 'Allowed', 'getreport' ) . '</span>' : '<span class="gr-bad-text">' . esc_html__( 'Blocked', 'getreport' ) . '</span>' ) . '</td>';
			if ( ! $physical ) {
				echo '<td>';
				if ( 'ai' === $b['family'] ) {
					$rule = $fix_on ? ( $rules[ $b['token'] ] ?? 'allow' ) : ( $allowed ? 'allow' : 'block' );
					echo '<label class="screen-reader-text" for="gr-rule-' . esc_attr( $id ) . '">' . esc_html( $b['token'] ) . '</label><select id="gr-rule-' . esc_attr( $id ) . '" name="rule[' . esc_attr( $b['token'] ) . ']"><option value="allow"' . selected( $rule, 'allow', false ) . '>' . esc_html__( 'Allow', 'getreport' ) . '</option><option value="block"' . selected( $rule, 'block', false ) . '>' . esc_html__( 'Block', 'getreport' ) . '</option></select>';
				} else {
					echo '<span class="gr-muted">-</span>';
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table><p class="gr-muted">' . esc_html__( '* No published IP list: visits are counted but cannot be verified. "Fake" visits used a bot\'s name from an address outside its published list; they are left out of every chart.', 'getreport' ) . '</p>';
		if ( ! $physical ) {
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save rules to robots.txt', 'getreport' ) . '</button> ';
			if ( $fix_on ) {
				echo '<span class="gr-muted">' . esc_html__( 'Rules are on. Undo them on the Fixes screen.', 'getreport' ) . '</span>';
			}
			echo ' <a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View robots.txt', 'getreport' ) . '</a></p>';
		}
		echo '</form></div>';
	}

	/** Blocked responses, firewall hints and the access test. */
	private static function access_card() {
		$blocked = GetReport_Bots::blocked( 30 );
		$cf      = ! empty( $_SERVER['HTTP_CF_RAY'] );
		$hints   = GetReport_Bots::firewall_hints( $cf );
		$test    = get_transient( 'getreport_access_test' );
		$bots    = GetReport_Registry::bots();
		echo '<div class="gr-card" id="access"><h2>' . esc_html__( 'Can AI bots get through?', 'getreport' ) . '</h2>';
		if ( $blocked ) {
			echo '<div class="notice notice-error inline"><p>';
			$parts = array();
			foreach ( $blocked as $b => $n ) {
				$parts[] = ( $bots[ $b ]['token'] ?? $b ) . ' ' . $n;
			}
			/* translators: %s: bots and counts. */
			echo esc_html( sprintf( __( 'In the last 30 days, verified AI bots got an error or a block (401, 403, 429 or 5xx): %s.', 'getreport' ), implode( ', ', $parts ) ) ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'A firewall or CDN in front of WordPress can turn AI bots away even when robots.txt allows them. The test fetches your home page through its public address as each bot and as a browser, and compares the answers.', 'getreport' ) . '</p>';
		GetReport_Admin::form( 'access', __( 'Test access now', 'getreport' ), array( 'screen' => 'crawlers' ) );
		if ( is_array( $test ) ) {
			/* translators: %s: time ago. */
			echo '<p class="gr-muted">' . esc_html( sprintf( __( 'Last test: %s', 'getreport' ), self::ago( $test['at'] ) ) ) . '</p><table class="widefat striped gr-table"><thead><tr><th scope="col">' . esc_html__( 'As', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Answer', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Result', 'getreport' ) . '</th></tr></thead><tbody>';
			foreach ( $test['results'] as $as => $r ) {
				echo '<tr><td>' . esc_html( 'browser' === $as ? __( 'A normal browser', 'getreport' ) : $as ) . '</td><td>' . esc_html( $r['status'] ? 'HTTP ' . $r['status'] : '-' ) . ' · ' . esc_html( size_format( $r['length'] ) ) . '</td><td>' . ( $r['blocked'] ? '<span class="gr-bad-text">' . esc_html( $r['note'] ? $r['note'] : __( 'Blocked', 'getreport' ) ) . '</span>' : '<span class="gr-ok-text">' . esc_html__( 'Gets your page', 'getreport' ) . '</span>' ) . '</td></tr>';
			}
			echo '</tbody></table><p class="gr-muted">' . esc_html__( 'The test comes from your own server, not from the AI companies\' addresses. A firewall that checks addresses may treat real bots differently: a block here is a strong hint, a pass is good news but not proof.', 'getreport' ) . '</p>';
		}
		if ( $hints ) {
			echo '<h3>' . esc_html__( 'Where to look', 'getreport' ) . '</h3><ul class="gr-list">';
			foreach ( $hints as $h ) {
				echo '<li><strong>' . esc_html( $h['name'] ) . ':</strong> ' . esc_html( $h['where'] ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/** Page-cache caveat and the server-log import. */
	private static function import_card() {
		$caches = GetReport_Bots::page_caches();
		$result = get_transient( 'getreport_import_result' );
		echo '<div class="gr-card" id="import"><h2>' . esc_html__( 'Import a server log', 'getreport' ) . '</h2>';
		if ( $caches ) {
			/* translators: %s: plugin names. */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( '%s serves cached pages without running WordPress, so bots that get a cached page are not counted here. Import your server\'s access log to fill the gap.', 'getreport' ), implode( ', ', $caches ) ) ) . '</p></div>';
		} else {
			echo '<p>' . esc_html__( 'Visits are counted as they happen. To see older visits, or visits your host\'s cache answered, import the access log (your host\'s control panel usually offers it under Logs or Statistics).', 'getreport' ) . '</p>';
		}
		if ( is_array( $result ) ) {
			/* translators: 1: lines read, 2: bot visits, 3: days. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Last import: %1$s lines read, %2$s AI bot visits over %3$s days.', 'getreport' ), number_format_i18n( $result['lines'] ), number_format_i18n( $result['hits'] ), number_format_i18n( $result['days'] ) ) ) . '</strong></p>';
		}
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gr-form"><input type="hidden" name="action" value="getreport_import">';
		wp_nonce_field( 'getreport_import' );
		echo '<p><label for="gr-log">' . esc_html__( 'Access log file (.log or .gz, combined format)', 'getreport' ) . '</label><br><input type="file" id="gr-log" name="log" accept=".log,.gz,.txt,text/plain,application/gzip"></p>';
		echo '<p><label for="gr-log-path">' . esc_html__( 'Or the full path of a log file on this server', 'getreport' ) . '</label><br><input type="text" id="gr-log-path" name="log_path" class="regular-text" placeholder="/var/log/apache2/access.log"></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Import', 'getreport' ) . '</button> <span class="gr-muted">' . esc_html__( 'The file is read on your server and then discarded. Only bot visits are kept, with the same rules as live visits. Importing the same days again replaces them.', 'getreport' ) . '</span></p></form></div>';
	}

	// ---- AI referrals ----

	/** AI referrals. */
	public static function referrals() {
		if ( ! current_user_can( GetReport_Admin::CAP ) ) {
			return;
		}
		self::header( __( 'AI referrals', 'getreport' ) );
		$on = GetReport_Plugin::setting( 'beacon' );
		echo '<p class="gr-intro">' . esc_html__( 'Visitors who arrive from ChatGPT, Perplexity, Gemini, Copilot, Claude and other AI assistants. A tiny script (under 1 KB) runs only when a visitor comes from one of them, and records the assistant and the page. No cookies, no IP address, no user id: it needs no consent banner.', 'getreport' ) . '</p>';
		if ( ! $on ) {
			echo '<div class="gr-card">';
			GetReport_Admin::form(
				'settings',
				__( 'Turn on referral tracking', 'getreport' ),
				array(
					'tab'    => 'referrals',
					'beacon' => '1',
					'screen' => 'referrals',
				),
				'button button-primary'
			);
			echo '</div>';
		} else {
			$by = GetReport_Referrals::by_source( 30 );
			echo '<div class="gr-grid gr-grid-2"><section class="gr-card"><h2>' . esc_html__( 'By assistant · 30 days', 'getreport' ) . '</h2>';
			if ( $by ) {
				$labels = GetReport_Referrals::sources();
				$max    = max( $by );
				foreach ( $by as $src => $n ) {
					echo wp_kses( self::bar( $labels[ $src ][0] ?? $src, $n, $max, '#20808d' ), GetReport_Admin::allowed_html() );
				}
			} else {
				echo '<p>' . esc_html__( 'No visits from AI assistants yet.', 'getreport' ) . '</p>';
			}
			echo '</section><section class="gr-card"><h2>' . esc_html__( 'Landing pages · 30 days', 'getreport' ) . '</h2>';
			$pages = GetReport_Referrals::top_pages( 30, 15 );
			if ( $pages ) {
				echo '<table class="widefat striped gr-table"><tbody>';
				foreach ( $pages as $p ) {
					echo '<tr><td><a href="' . esc_url( home_url( $p['path'] ) ) . '" target="_blank" rel="noopener"><code>' . esc_html( $p['path'] ) . '</code></a></td><td class="num">' . esc_html( number_format_i18n( (int) $p['n'] ) ) . '</td></tr>';
				}
				echo '</tbody></table>';
			} else {
				echo '<p>-</p>';
			}
			echo '</section></div>';
		}
		echo '<div class="gr-card"><h2>' . esc_html__( 'Google Analytics 4: an "AI assistants" channel', 'getreport' ) . '</h2><p>' . esc_html__( 'In GA4, Admin → Data display → Channel groups → Create new channel group, add a channel "AI assistants" with the condition "Source matches regex" and this value. Put it above "Referral".', 'getreport' ) . '</p>';
		echo '<p><label for="gr-ga4" class="screen-reader-text">' . esc_html__( 'Regular expression', 'getreport' ) . '</label><input id="gr-ga4" type="text" readonly class="large-text code" value="' . esc_attr( GetReport_Referrals::ga4_regex() ) . '"> <button type="button" class="button gr-copy" data-target="gr-ga4">' . esc_html__( 'Copy', 'getreport' ) . '</button></p></div>';
		echo '<div class="gr-card"><h2>' . esc_html__( 'For your privacy policy', 'getreport' ) . '</h2><p><label for="gr-privacy" class="screen-reader-text">' . esc_html__( 'Privacy policy text', 'getreport' ) . '</label><textarea id="gr-privacy" readonly class="large-text" rows="3">' . esc_textarea( __( 'When you arrive on this site from an AI assistant (such as ChatGPT or Perplexity), we count the visit: the name of the assistant and the page you landed on. We store no cookies, no IP address and nothing that identifies you.', 'getreport' ) ) . '</textarea> <button type="button" class="button gr-copy" data-target="gr-privacy">' . esc_html__( 'Copy', 'getreport' ) . '</button></p>';
		if ( $on ) {
			echo '<p>';
			GetReport_Admin::form(
				'settings',
				__( 'Turn referral tracking off', 'getreport' ),
				array(
					'tab'    => 'referrals',
					'screen' => 'referrals',
				),
				'button-link'
			);
			echo '</p>';
		}
		echo '</div></div>';
	}

	// ---- Fixes ----

	/** Fixes: every fix grouped by area, with Apply / Undo and the history. */
	public static function fixes() {
		if ( ! current_user_can( GetReport_Admin::CAP ) ) {
			return;
		}
		self::header( __( 'Fixes', 'getreport' ) );
		echo '<p class="gr-intro">' . esc_html__( 'Each fix changes one thing and remembers what was there before, so Undo puts it back. None of them edits your theme, .htaccess, wp-config.php or another plugin\'s settings. Deleting the plugin undoes them all.', 'getreport' ) . '</p>';
		$groups = array(
			'ai'        => __( 'AI visibility', 'getreport' ),
			'security'  => __( 'Security', 'getreport' ),
			'seo'       => __( 'SEO', 'getreport' ),
			'schema'    => __( 'Structured data', 'getreport' ),
			'speed'     => __( 'Speed', 'getreport' ),
			'practices' => __( 'Best practices', 'getreport' ),
		);
		$state  = GetReport_Fixes::state();
		foreach ( $groups as $module => $label ) {
			$rows = array();
			foreach ( GetReport_Fixes::all() as $id => $fix ) {
				if ( $module === $fix['module'] && GetReport_Fixes::available( $id ) ) {
					$rows[ $id ] = $fix;
				}
			}
			if ( ! $rows ) {
				continue;
			}
			echo '<div class="gr-card"><h2>' . esc_html( $label ) . '</h2><table class="widefat striped gr-table gr-fixtable"><tbody>';
			foreach ( $rows as $id => $fix ) {
				$on = GetReport_Fixes::is_on( $id );
				echo wp_kses( '<tr><td><strong>' . esc_html( $fix['title'] ) . '</strong> ' . ( $on ? '<span class="gr-pill gr-ok">' . esc_html__( 'On', 'getreport' ) . '</span> ' : '' ) . ( isset( $fix['evidence'] ) ? self::evidence( $fix['evidence'] ) : '' ), GetReport_Admin::allowed_html() );
				echo '<br><span class="gr-muted">' . esc_html( $fix['why'] ) . '</span>';
				if ( 'robots-ai-rules' === $id ) {
					echo '<br><a href="' . esc_url( GetReport_Admin::url( '-crawlers' ) ) . '">' . esc_html__( 'Choose per bot on the AI crawlers screen', 'getreport' ) . '</a>';
				}
				if ( 'organization-schema' === $id ) {
					echo '<br><a href="' . esc_url( GetReport_Admin::url( '-settings', '', array( 'tab' => 'facts' ) ) ) . '">' . esc_html__( 'Organisation facts', 'getreport' ) . '</a>';
				}
				if ( in_array( $id, array( 'show-modified-date', 'author-box' ), true ) ) {
					echo '<br><a href="' . esc_url( GetReport_Admin::url( '-settings' ) ) . '">' . esc_html__( 'Choose the post types', 'getreport' ) . '</a>';
				}
				self::retest_card( $state[ $id ] ?? array(), $fix['module'] );
				echo '</td><td class="gr-fix-action">';
				if ( $on ) {
					GetReport_Admin::form(
						'undo',
						__( 'Undo', 'getreport' ),
						array(
							'fix'    => $id,
							'screen' => 'fixes',
						)
					);
				} else {
					$extra = '';
					if ( ! empty( $fix['confirm'] ) ) {
						$extra = '<label class="gr-confirm"><input type="checkbox" name="confirm" value="1" required> ' . esc_html( $fix['confirm'] ) . '</label>';
					}
					GetReport_Admin::form(
						'fix',
						__( 'Apply', 'getreport' ),
						array(
							'fix'    => $id,
							'screen' => 'fixes',
						),
						'button button-primary',
						$extra
					);
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		$history = GetReport_Fixes::history( 30 );
		if ( $history ) {
			$all = GetReport_Fixes::all();
			echo '<div class="gr-card"><h2>' . esc_html__( 'History', 'getreport' ) . '</h2><table class="widefat striped gr-table"><thead><tr><th scope="col">' . esc_html__( 'Fix', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Applied', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'By', 'getreport' ) . '</th><th scope="col">' . esc_html__( 'Undone', 'getreport' ) . '</th></tr></thead><tbody>';
			foreach ( $history as $h ) {
				$user = get_userdata( (int) $h['applied_by'] );
				echo '<tr><td>' . esc_html( $all[ $h['fix_key'] ]['title'] ?? $h['fix_key'] ) . '</td><td>' . esc_html( get_date_from_gmt( $h['applied_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td><td>' . esc_html( $user ? $user->display_name : '-' ) . '</td><td>' . esc_html( $h['reverted_at'] ? get_date_from_gmt( $h['reverted_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '-' ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';
	}

	/**
	 * After a change: the module score before and after the re-test, or that it is running.
	 *
	 * @param array  $entry Fix state.
	 * @param string $module Module key.
	 */
	private static function retest_card( $entry, $module ) {
		if ( empty( $entry['retest'] ) ) {
			return;
		}
		$label  = GetReport_Admin::module_labels()[ $module ] ?? $module;
		$report = get_transient( 'getreport_report_' . $entry['retest'] );
		if ( false === $report ) {
			$report = GetReport_Api::report( $entry['retest'] );
			if ( ! is_wp_error( $report ) && in_array( $report['status'] ?? '', array( 'done', 'partial', 'failed' ), true ) ) {
				set_transient( 'getreport_report_' . $entry['retest'], $report, DAY_IN_SECONDS );
			}
		}
		$link = GetReport_Api::report_link( $entry['retest'] );
		echo '<br><span class="gr-retest">';
		if ( is_wp_error( $report ) || ! in_array( $report['status'] ?? '', array( 'done', 'partial' ), true ) ) {
			echo esc_html__( 'Re-test running…', 'getreport' ) . ' <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'Watch it', 'getreport' ) . '</a>';
		} else {
			$after = $report['scores'][ $module ] ?? null;
			/* translators: 1: module name, 2: score before, 3: score after. */
			echo esc_html( sprintf( __( '%1$s: %2$s → %3$s', 'getreport' ), $label, null === $entry['before'] ? '-' : $entry['before'], null === $after ? '-' : $after ) );
			echo ' <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'Report', 'getreport' ) . '</a>';
		}
		echo '</span>';
	}

	// ---- Website report (getreport.app) ----

	/** Website report: connect, scores from getreport.app, API key, weekly email. */
	public static function report() {
		if ( ! current_user_can( GetReport_Admin::CAP ) ) {
			return;
		}
		self::header( __( 'Website report', 'getreport' ) );
		echo '<p class="gr-intro">' . esc_html__( 'getreport.app checks your site from the outside: speed, SEO, security, accessibility, structured data, social previews and best practices, each finding with a plain-language fix. Free, with a permanent shareable link.', 'getreport' ) . '</p>';
		if ( ! GetReport_Plugin::connected() ) {
			echo '<div class="gr-card"><p>' . esc_html__( 'Connecting lets this plugin show your getreport.app scores and run checks from WordPress. It sends your site\'s address and nothing else. getreport.app then confirms this is your site by reading a short code the plugin publishes at /.well-known/getreport.txt, and gives the plugin a free key that can check this site only. Nothing is sent before you click Connect, and everything else in the plugin works without it.', 'getreport' ) . '</p>';
			GetReport_Admin::form( 'connect', __( 'Connect', 'getreport' ), array(), 'button button-primary' );
			echo wp_kses( ' ' . self::link_button( GetReport_Api::check_link( home_url( '/' ), true ), __( 'Or check your site on getreport.app', 'getreport' ), false, true ), GetReport_Admin::allowed_html() );
			echo '<p><a href="' . esc_url( GetReport_Api::site_url() . '/privacy' ) . '" target="_blank" rel="noopener">' . esc_html__( 'getReport privacy policy', 'getreport' ) . '</a></p></div></div>';
			return;
		}
		echo '<div class="gr-card"><h2>' . esc_html__( 'Your scores', 'getreport' ) . '</h2>';
		$latest = GetReport_Admin::latest_cached();
		if ( is_wp_error( $latest ) ) {
			echo '<p>' . esc_html( $latest->get_error_message() ) . '</p>';
		} elseif ( ! $latest ) {
			/* translators: %s: domain. */
			echo '<p>' . esc_html( sprintf( __( 'getreport.app has no finished check of %s yet. Run one with the button below; the scores appear here a few minutes after it finishes.', 'getreport' ), GetReport_Api::host() ) ) . '</p>';
		} else {
			$s = $latest['scores'];
			echo wp_kses( '<div class="gr-score">' . self::ring( isset( $s['overall'] ) ? (int) $s['overall'] : null ) . '<div><strong style="font-size:22px">' . esc_html( $s['grade'] ?? '-' ) . '</strong><br><span class="gr-muted">', GetReport_Admin::allowed_html() );
			/* translators: %s: date. */
			echo esc_html( sprintf( __( 'Checked %s', 'getreport' ), wp_date( get_option( 'date_format' ), strtotime( $latest['createdAt'] ) ) ) ) . '</span></div></div>';
			foreach ( GetReport_Admin::module_labels() as $key => $label ) {
				echo wp_kses( self::bar( $label, isset( $s[ $key ] ) ? (int) $s[ $key ] : null ), GetReport_Admin::allowed_html() );
			}
			echo wp_kses( '<p>' . self::link_button( GetReport_Admin::hub_link(), __( 'All checks of this site', 'getreport' ), false, true ) . '</p>', GetReport_Admin::allowed_html() );
		}
		if ( GetReport_Plugin::api_key() ) {
			GetReport_Admin::form( 'check', __( 'Check now', 'getreport' ), array(), 'button button-primary' );
		} else {
			echo wp_kses( '<p>' . self::link_button( GetReport_Api::check_link( home_url( '/' ), true ), __( 'Check now on getreport.app', 'getreport' ), true, true ) . '</p>', GetReport_Admin::allowed_html() );
		}
		echo '</div>';

		$key = GetReport_Plugin::api_key();
		echo '<div class="gr-card"><h2>' . esc_html__( 'Automatic checks', 'getreport' ) . '</h2>';
		if ( $key ) {
			echo '<p>' . esc_html__( 'This site has its getreport.app key: Check now, the re-test after every fix and the weekly email run from WordPress.', 'getreport' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'With this site\'s free key, WordPress can check your site itself, re-check it after every fix and send you a weekly summary. The key comes automatically when getreport.app confirms this is your site.', 'getreport' ) . '</p>';
			$err = get_transient( 'getreport_autokey_error' );
			if ( $err ) {
				/* translators: %s: the reason getreport.app gave. */
				echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Last try: %s', 'getreport' ), $err ) ) . ' ' . esc_html__( 'A security plugin, firewall or cache in front of the site can hide the code; allow /.well-known/getreport.txt and try again.', 'getreport' ) . ' <a href="' . esc_url( self::docs_url( 'troubleshooting' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'How to fix it', 'getreport' ) . '</a></p></div>';
			}
			echo '<p>';
			GetReport_Admin::form( 'autokey', __( 'Get the key automatically', 'getreport' ), array(), 'button button-primary' );
			echo '</p><details><summary>' . esc_html__( 'Or paste a key you already have', 'getreport' ) . '</summary>';
		}
		$field = '<label for="getreport-key" class="screen-reader-text">' . esc_html__( 'API key', 'getreport' ) . '</label><input id="getreport-key" name="getreport_api_key" type="password" autocomplete="off" class="regular-text" placeholder="' . esc_attr( $key ? __( 'Saved. Paste a new key to replace it.', 'getreport' ) : 'gr_…' ) . '"> ';
		GetReport_Admin::form( 'key', $key ? __( 'Replace key', 'getreport' ) : __( 'Save key', 'getreport' ), array(), 'button', $field );
		if ( ! $key ) {
			echo '</details>';
		}
		if ( $key ) {
			$on = (bool) get_option( 'getreport_weekly' );
			echo '<p>' . esc_html( $on ? __( 'The weekly email is on. It goes to the site\'s admin email.', 'getreport' ) : __( 'The weekly email is off.', 'getreport' ) ) . '</p>';
			GetReport_Admin::form( 'weekly', $on ? __( 'Turn the weekly email off', 'getreport' ) : __( 'Turn the weekly email on', 'getreport' ), array( 'on' => $on ? '0' : '1' ) );
		}
		echo '<p>';
		GetReport_Admin::form( 'disconnect', __( 'Disconnect', 'getreport' ), array(), 'button-link' );
		echo '</p></div></div>';
	}

	// ---- Settings ----

	/** Settings, in tabs. */
	public static function settings() {
		if ( ! current_user_can( GetReport_Admin::CAP ) ) {
			return;
		}
		$tabs = array(
			'general'   => __( 'General', 'getreport' ),
			'facts'     => __( 'Organisation facts', 'getreport' ),
			'crawlers'  => __( 'Crawlers', 'getreport' ),
			'referrals' => __( 'Referrals', 'getreport' ),
			'privacy'   => __( 'Privacy', 'getreport' ),
			'advanced'  => __( 'Advanced', 'getreport' ),
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'general';
		$s    = GetReport_Plugin::setting();
		self::header( __( 'Settings', 'getreport' ) );
		echo '<ul class="subsubsub gr-subtabs">';
		$links = array();
		foreach ( $tabs as $k => $label ) {
			$links[] = '<li><a href="' . esc_url( GetReport_Admin::url( '-settings', '', array( 'tab' => $k ) ) ) . '"' . ( $k === $tab ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo wp_kses( implode( ' | </li>', $links ) . '</li></ul><div class="clear"></div>', GetReport_Admin::allowed_html() );

		if ( 'advanced' === $tab ) {
			self::settings_advanced();
			echo '</div>';
			return;
		}
		echo '<div class="gr-card"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gr-form"><input type="hidden" name="action" value="getreport_settings"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'getreport_settings' );
		echo '<table class="form-table" role="presentation"><tbody>';
		if ( 'general' === $tab ) {
			$types = get_post_types( array( 'public' => true ), 'objects' );
			unset( $types['attachment'] );
			foreach (
				array(
					'post_types'   => __( 'Audit and editor panel', 'getreport' ),
					'date_types'   => __( '"Updated" date fix shows on', 'getreport' ),
					'author_types' => __( 'Author box fix and author check on', 'getreport' ),
				) as $key => $label
			) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';
				foreach ( $types as $t ) {
					echo '<label style="margin-right:16px"><input type="checkbox" name="' . esc_attr( $key ) . '[]" value="' . esc_attr( $t->name ) . '"' . checked( in_array( $t->name, (array) $s[ $key ], true ), true, false ) . '> ' . esc_html( $t->labels->name ) . '</label>';
				}
				echo '</fieldset></td></tr>';
			}
			echo '<tr><th scope="row"><label for="gr-stale">' . esc_html__( 'Content counts as stale after', 'getreport' ) . '</label></th><td><input id="gr-stale" type="number" min="3" max="60" name="stale_months" value="' . (int) $s['stale_months'] . '" class="small-text"> ' . esc_html__( 'months without an update', 'getreport' ) . '</td></tr>';
		} elseif ( 'facts' === $tab ) {
			echo '<tr><td colspan="2" style="padding-left:0"><p>' . esc_html__( 'The facts AI assistants and Google use to describe you. Keep them identical everywhere: on your about page, here, and on your profiles. They go into the Organization markup when that fix is on (and no SEO plugin already prints it).', 'getreport' ) . '</p></td></tr>';
			$f      = (array) $s['facts'];
			$fields = array(
				'name'    => array( __( 'Organisation name', 'getreport' ), 'text', get_bloginfo( 'name' ) ),
				'founded' => array( __( 'Founding year', 'getreport' ), 'text', '2011' ),
				'address' => array( __( 'Address', 'getreport' ), 'text', '' ),
				'phone'   => array( __( 'Phone', 'getreport' ), 'tel', '' ),
				'email'   => array( __( 'Email', 'getreport' ), 'email', '' ),
			);
			foreach ( $fields as $k => $d ) {
				echo '<tr><th scope="row"><label for="gr-fact-' . esc_attr( $k ) . '">' . esc_html( $d[0] ) . '</label></th><td><input id="gr-fact-' . esc_attr( $k ) . '" type="' . esc_attr( $d[1] ) . '" name="fact_' . esc_attr( $k ) . '" value="' . esc_attr( $f[ $k ] ?? '' ) . '" class="regular-text"' . ( $d[2] ? ' placeholder="' . esc_attr( $d[2] ) . '"' : '' ) . ( 'founded' === $k ? ' inputmode="numeric" pattern="\d{4}"' : '' ) . '></td></tr>';
			}
			echo '<tr><th scope="row"><label for="gr-fact-same">' . esc_html__( 'Official profiles', 'getreport' ) . '</label></th><td><textarea id="gr-fact-same" name="fact_same_as" rows="4" class="large-text code" placeholder="https://www.linkedin.com/company/…">' . esc_textarea( $f['same_as'] ?? '' ) . '</textarea><p class="description">' . esc_html__( 'One address per line: LinkedIn, Facebook, Instagram, YouTube, Wikipedia, Wikidata…', 'getreport' ) . '</p></td></tr>';
		} elseif ( 'crawlers' === $tab ) {
			echo '<tr><th scope="row">' . esc_html__( 'Count AI crawler visits', 'getreport' ) . '</th><td><label><input type="checkbox" name="capture_bots" value="1"' . checked( $s['capture_bots'], true, false ) . '> ' . esc_html__( 'On (stored on this site only; one small database write per bot visit)', 'getreport' ) . '</label></td></tr>';
			echo '<tr><th scope="row"><label for="gr-ret">' . esc_html__( 'Keep individual visits for', 'getreport' ) . '</label></th><td><input id="gr-ret" type="number" min="7" max="365" name="retention_days" value="' . (int) $s['retention_days'] . '" class="small-text"> ' . esc_html__( 'days (daily totals are kept for 24 months)', 'getreport' ) . '</td></tr>';
			echo '<tr><th scope="row"><label for="gr-proxies">' . esc_html__( 'Trusted proxies', 'getreport' ) . '</label></th><td><textarea id="gr-proxies" name="trusted_proxies" rows="3" class="large-text code" placeholder="10.0.0.5&#10;192.0.2.0/24">' . esc_textarea( $s['trusted_proxies'] ) . '</textarea><p class="description">' . esc_html__( 'Only if your site sits behind a load balancer or proxy other than Cloudflare: its IP addresses, one per line. Then the visitor address is read from X-Forwarded-For. Cloudflare is recognised automatically. Leave empty otherwise, so a forged header cannot make a fake bot look real.', 'getreport' ) . '</p></td></tr>';
			$ips = GetReport_Registry::ip_ranges();
			echo '<tr><th scope="row">' . esc_html__( 'Keep bot lists up to date', 'getreport' ) . '</th><td><label><input type="checkbox" name="ip_refresh" value="1"' . checked( $s['ip_refresh'], true, false ) . '> ' . esc_html__( 'Download the IP lists once a day from the companies that publish them', 'getreport' ) . '</label>';
			/* translators: %s: date. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Off: the lists shipped with the plugin are used (from %s). On: WordPress calls these addresses daily and sends nothing about your site:', 'getreport' ), $ips['fetched'] ?? '-' ) ) . '</p><ul class="gr-list gr-muted">';
			foreach ( (array) ( $ips['urls'] ?? array() ) as $u ) {
				echo '<li><code>' . esc_html( $u ) . '</code></li>';
			}
			echo '</ul></td></tr>';
		} elseif ( 'referrals' === $tab ) {
			echo '<tr><th scope="row">' . esc_html__( 'Track visits from AI assistants', 'getreport' ) . '</th><td><label><input type="checkbox" name="beacon" value="1"' . checked( $s['beacon'], true, false ) . '> ' . esc_html__( 'On: a script under 1 KB runs only for visitors who come from an AI assistant. No cookies, no IP address, no user id.', 'getreport' ) . '</label></td></tr>';
		} elseif ( 'privacy' === $tab ) {
			echo '<tr><th scope="row">' . esc_html__( 'What leaves your site', 'getreport' ) . '</th><td><p>' . esc_html__( 'Nothing, unless you turn it on: Connect (your site\'s address to getreport.app), Keep bot lists up to date (downloads only), and the IndexNow fix (the address of a post you publish, to api.indexnow.org). Post content never leaves your site.', 'getreport' ) . '</p></td></tr>';
			echo '<tr><th scope="row">' . esc_html__( 'When the plugin is deleted', 'getreport' ) . '</th><td><label><input type="checkbox" name="delete_on_uninstall" value="1"' . checked( $s['delete_on_uninstall'], true, false ) . '> ' . esc_html__( 'Also delete the collected data (crawler visits, referrals, audit results) and the settings', 'getreport' ) . '</label><p class="description">' . esc_html__( 'Fixes are always undone when the plugin is deleted.', 'getreport' ) . '</p></td></tr>';
		}
		echo '</tbody></table><p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'getreport' ) . '</button></p></form>';
		if ( 'crawlers' === $tab && $s['ip_refresh'] ) {
			GetReport_Admin::form( 'ips', __( 'Update the lists now', 'getreport' ) );
		}
		if ( 'privacy' === $tab ) {
			echo '<hr><p>' . esc_html__( 'Delete the collected crawler visits, referrals and audit results now. Settings and fixes stay.', 'getreport' ) . '</p>';
			GetReport_Admin::form( 'purge', __( 'Delete collected data', 'getreport' ), array(), 'button button-link-delete', '<label class="gr-confirm"><input type="checkbox" required> ' . esc_html__( 'Yes, delete it', 'getreport' ) . '</label>' );
		}
		echo '</div></div>';
	}

	/** Advanced: versions of the bundled data. */
	private static function settings_advanced() {
		global $wpdb;
		$checks = GetReport_Registry::data( 'checks-ai.json' );
		$ips    = GetReport_Registry::ip_ranges();
		$rows   = array(
			__( 'Plugin version', 'getreport' )         => GETREPORT_VERSION,
			__( 'AI check catalogue', 'getreport' )     => sprintf( 'v%s · %d checks', $checks['version'] ?? '?', count( $checks['checks'] ?? array() ) ),
			__( 'Bot list', 'getreport' )               => sprintf( '%d bots', count( GetReport_Registry::bots() ) ),
			__( 'Bot IP lists', 'getreport' )           => ( $ips['fetched'] ?? '-' ) . ( get_option( GetReport_Registry::IP_OPTION ) ? ' (' . __( 'downloaded', 'getreport' ) . ')' : ' (' . __( 'bundled', 'getreport' ) . ')' ),
			__( 'Database tables', 'getreport' )        => 'v' . (int) get_option( GetReport_Db::OPTION ) . ' · ' . $wpdb->prefix . 'gr_*',
			__( 'Page cache detected', 'getreport' )    => implode( ', ', GetReport_Bots::page_caches() ) ? implode( ', ', GetReport_Bots::page_caches() ) : '-',
			__( 'Next daily maintenance', 'getreport' ) => wp_next_scheduled( GetReport_Cron::DAILY ) ? wp_date( 'Y-m-d H:i', wp_next_scheduled( GetReport_Cron::DAILY ) ) : '-',
		);
		echo '<div class="gr-card"><table class="widefat striped gr-table"><tbody>';
		foreach ( $rows as $k => $v ) {
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . esc_html( (string) $v ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p>' . esc_html__( 'Something not working? Ask for help and include the versions above.', 'getreport' ) . ' <a href="' . esc_url( self::support_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get help', 'getreport' ) . '</a> · <a href="' . esc_url( self::docs_url( 'troubleshooting' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Troubleshooting', 'getreport' ) . '</a></p></div>';
	}

	// ---- Dashboard widget ----

	/** The dashboard widget: AI score, crawler visits, website grade. */
	public static function widget() {
		$summary = GetReport_Audit::summary();
		$totals  = GetReport_Bots::totals( 7 );
		$visits  = 0;
		foreach ( $totals as $t ) {
			$visits += $t['verified'] + $t['unverifiable'];
		}
		echo '<div class="gr-widget" style="display:flex;gap:16px;align-items:center">';
		echo wp_kses( self::ring( $summary['score'], 64 ), GetReport_Admin::allowed_html() );
		echo '<div><strong>' . esc_html__( 'AI visibility', 'getreport' ) . '</strong><br>';
		if ( $summary['posts'] ) {
			/* translators: %d: number of posts. */
			echo '<span>' . esc_html( sprintf( _n( '%d post audited', '%d posts audited', $summary['posts'], 'getreport' ), $summary['posts'] ) ) . '</span><br>';
		}
		/* translators: %s: number of visits. */
		echo '<span>' . esc_html( sprintf( __( '%s AI crawler visits this week', 'getreport' ), number_format_i18n( $visits ) ) ) . '</span>';
		$latest = GetReport_Admin::latest_cached();
		if ( is_array( $latest ) && ! empty( $latest['scores']['grade'] ) ) {
			/* translators: %s: letter grade. */
			echo '<br><span>' . esc_html( sprintf( __( 'Website report grade %s', 'getreport' ), $latest['scores']['grade'] ) ) . '</span>';
		}
		echo '</div></div><p><a class="button button-primary" href="' . esc_url( GetReport_Admin::url() ) . '">' . esc_html__( 'Open getReport', 'getreport' ) . '</a>';
		if ( ! $summary['posts'] ) {
			echo ' <a href="' . esc_url( GetReport_Admin::url( '-audit' ) ) . '">' . esc_html__( 'Run the AI audit', 'getreport' ) . '</a>';
		}
		echo '</p>';
	}
}
