<?php
/**
 * Shared HTML rendering for the dashboard widget and settings page — score ring,
 * category breakdown, issues list, and calls to action. Centralised here so both
 * screens stay visually identical and only need updating in one place.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Qalyze_Render {

	/**
	 * Category key => [ label, dashicon ]. Mirrors the Category enum used by the
	 * Qalyze scan engine (worker/src/types.ts) so every category the API can return
	 * has a friendly label here.
	 *
	 * @var array<string, array{0:string,1:string}>
	 */
	public static function categories() {
		return array(
			'SECURITY'          => array( __( 'Security', 'qalyze-website-scanner' ), 'dashicons-shield' ),
			'LEGAL'             => array( __( 'GDPR & Legal', 'qalyze-website-scanner' ), 'dashicons-hammer' ),
			'PERFORMANCE'       => array( __( 'Performance', 'qalyze-website-scanner' ), 'dashicons-performance' ),
			'SEO'               => array( __( 'SEO', 'qalyze-website-scanner' ), 'dashicons-search' ),
			'UX_ACCESSIBILITY'  => array( __( 'UX & Accessibility', 'qalyze-website-scanner' ), 'dashicons-universal-access-alt' ),
			'MOBILE'            => array( __( 'Mobile', 'qalyze-website-scanner' ), 'dashicons-smartphone' ),
			'INFRASTRUCTURE'    => array( __( 'Infrastructure', 'qalyze-website-scanner' ), 'dashicons-admin-site-alt3' ),
			'CONTENT_TRUST'     => array( __( 'Content & Trust', 'qalyze-website-scanner' ), 'dashicons-megaphone' ),
			'ANALYTICS'         => array( __( 'Analytics', 'qalyze-website-scanner' ), 'dashicons-chart-bar' ),
			'FRONTEND'          => array( __( 'Frontend & Code', 'qalyze-website-scanner' ), 'dashicons-editor-code' ),
			'VIBE_CODE'         => array( __( 'Vibe Code Check', 'qalyze-website-scanner' ), 'dashicons-art' ),
			'OUTDATED_DESIGN'   => array( __( 'Outdated Design', 'qalyze-website-scanner' ), 'dashicons-admin-appearance' ),
			'AEO'               => array( __( 'AI Visibility', 'qalyze-website-scanner' ), 'dashicons-visibility' ),
			'SUSTAINABILITY'    => array( __( 'Sustainability', 'qalyze-website-scanner' ), 'dashicons-palmtree' ),
		);
	}

	/**
	 * The friendly label for a category key, falling back to the raw key for any
	 * value the API might return that isn't in the map above.
	 *
	 * @param string $key Category key, e.g. "SECURITY".
	 * @return string
	 */
	public static function category_label( $key ) {
		$categories = self::categories();
		return isset( $categories[ $key ] ) ? $categories[ $key ][0] : $key;
	}

	/**
	 * Brand colour for a 0-100 score, matching the thresholds used on qalyze.de.
	 *
	 * @param int $score Score 0-100.
	 * @return string Hex colour.
	 */
	public static function score_color( $score ) {
		if ( $score >= 90 ) {
			return '#6B8C6B'; // success
		}
		if ( $score >= 80 ) {
			return '#C8862A'; // warning
		}
		if ( $score >= 75 ) {
			return '#D4692A'; // orange
		}
		return '#B13B3B'; // critical / clay-500
	}

	/**
	 * Registers and enqueues the plugin's brand stylesheet, once per request.
	 * Scoped under .qalyze-ui so it never leaks into the rest of wp-admin. Must be
	 * called from an admin_enqueue_scripts callback (see Qalyze_Admin::enqueue_assets()),
	 * not from within the page/widget render callback, since WordPress prints
	 * enqueued styles in <head>, before the body render callback ever runs.
	 *
	 * @return void
	 */
	public static function enqueue_styles() {
		if ( wp_style_is( 'qalyze-ui', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style(
			'qalyze-ui',
			QALYZE_SCANNER_PLUGIN_URL . 'assets/qalyze-admin.css',
			array(),
			QALYZE_SCANNER_VERSION
		);
		self::branding_override_styles();
	}

	/**
	 * Registers (but does not enqueue) a script handle with no source file, used
	 * purely as a carrier for wp_add_inline_script() calls elsewhere in this class
	 * (e.g. scan_pending()'s auto-refresh timer). Registered with in_footer=true,
	 * which is what makes it safe to call wp_enqueue_script()/wp_add_inline_script()
	 * for this handle later, from inside a page/widget render callback rather than
	 * from an admin_enqueue_scripts callback: footer scripts print during
	 * admin_print_footer_scripts, which runs after the body render callback, unlike
	 * enqueue_styles() above which must run before <head> is printed.
	 *
	 * @return void
	 */
	public static function enqueue_scripts() {
		if ( wp_script_is( 'qalyze-admin', 'registered' ) ) {
			return;
		}
		wp_register_script( 'qalyze-admin', '', array(), QALYZE_SCANNER_VERSION, true );
	}

	/**
	 * When the configured API key belongs to a white-labeled agency with a brand
	 * colour on file, overrides the accent colour variables so buttons/badges use
	 * the agency's colour instead of Qalyze red.
	 *
	 * @return void
	 */
	private static function branding_override_styles() {
		if ( ! class_exists( 'Qalyze_Branding' ) ) {
			return;
		}
		$branding = Qalyze_Branding::get();
		if ( ! $branding || empty( $branding['color'] ) ) {
			return;
		}
		$color = $branding['color'];
		$css   = '.qalyze-ui { --qz-clay: ' . esc_html( $color ) . '; --qz-clay-dark: ' . esc_html( self::shade( $color, -20 ) ) . '; --qz-clay-light: ' . esc_html( self::shade( $color, 88 ) ) . '; }';
		wp_add_inline_style( 'qalyze-ui', $css );
	}

	/**
	 * Lightens (positive percent) or darkens (negative percent) a hex colour by
	 * blending it toward white or black. Simple RGB blend — no colour-space library
	 * available in a WordPress plugin context.
	 *
	 * @param string $hex     Colour like "#B13B3B".
	 * @param int    $percent -100..100.
	 * @return string Resulting hex colour.
	 */
	private static function shade( $hex, $percent ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return '#B13B3B';
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );

		$target = $percent >= 0 ? 255 : 0;
		$ratio  = abs( $percent ) / 100;

		$r = (int) round( $r + ( $target - $r ) * $ratio );
		$g = (int) round( $g + ( $target - $g ) * $ratio );
		$b = (int) round( $b + ( $target - $b ) * $ratio );

		return sprintf( '#%02X%02X%02X', max( 0, min( 255, $r ) ), max( 0, min( 255, $g ) ), max( 0, min( 255, $b ) ) );
	}

	/**
	 * Renders a circular score indicator using a CSS conic-gradient.
	 *
	 * @param int $score Score 0-100.
	 * @param int $size  Diameter in pixels.
	 * @return string HTML.
	 */
	public static function score_ring( $score, $size = 96 ) {
		$color = self::score_color( $score );
		$inner = (int) round( $size * 0.8 );
		$pct   = max( 0, min( 100, (int) $score ) );
		return sprintf(
			'<div class="qz-ring" style="width:%1$dpx;height:%1$dpx;background:conic-gradient(%2$s %3$d%%, %4$s 0)"><div class="qz-ring-inner" style="width:%5$dpx;height:%5$dpx;color:%2$s"><b>%6$d</b><span>%7$s</span></div></div>',
			(int) $size,
			esc_attr( $color ),
			$pct,
			'#F0EEE9',
			$inner,
			(int) $score,
			esc_html__( '/ 100', 'qalyze-website-scanner' )
		);
	}

	/**
	 * Renders the score + domain header row shared by the widget and settings page.
	 *
	 * @param int      $score Overall score.
	 * @param string   $host  Hostname being scanned.
	 * @param int      $size  Ring diameter.
	 * @param int|null $delta Difference from the previous distinct scan's score, or
	 *                        null when there isn't a previous scan to compare to yet.
	 * @return void
	 */
	public static function score_header( $score, $host, $size = 96, $delta = null ) {
		// score_ring() is built entirely from hardcoded markup plus esc_attr()/esc_html()'d
		// or (int)-cast values — nothing user-controllable flows into it — so it's echoed
		// directly rather than through wp_kses(), whose style-attribute sanitizer doesn't
		// reliably allow-list a CSS function like conic-gradient() and would silently
		// strip the score ring's colour.
		echo '<div class="qz-score-row">' . self::score_ring( $score, $size );
		echo '<div class="qz-site-meta"><strong>' . esc_html__( 'Overall score', 'qalyze-website-scanner' ) . '</strong><span>' . esc_html( $host ) . '</span>';
		if ( null !== $delta && 0 !== $delta ) {
			$up    = $delta > 0;
			$class = $up ? 'qz-trend-up' : 'qz-trend-down';
			$arrow = $up ? '&#9650;' : '&#9660;';
			echo '<span class="qz-trend ' . esc_attr( $class ) . '">' . $arrow . ' ' . esc_html( ( $up ? '+' : '' ) . $delta ) . ' ' . esc_html__( 'since last scan', 'qalyze-website-scanner' ) . '</span>';
		} elseif ( null !== $delta ) {
			echo '<span class="qz-trend qz-trend-flat">' . esc_html__( 'No change since last scan', 'qalyze-website-scanner' ) . '</span>';
		}
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Renders the per-category score breakdown grid.
	 *
	 * @param array<string,float>|null $category_scores Category => score map from the API.
	 * @return void
	 */
	public static function category_grid( $category_scores ) {
		if ( empty( $category_scores ) || ! is_array( $category_scores ) ) {
			return;
		}
		$labels = self::categories();
		echo '<div class="qz-cat-grid">';
		foreach ( $labels as $key => $meta ) {
			if ( ! array_key_exists( $key, $category_scores ) ) {
				continue;
			}
			$score = (int) round( (float) $category_scores[ $key ] );
			$color = self::score_color( $score );
			echo '<div class="qz-cat">';
			echo '<span class="dashicons ' . esc_attr( $meta[1] ) . '"></span>';
			echo '<span class="qz-cat-label">' . esc_html( $meta[0] ) . '</span>';
			echo '<span class="qz-cat-bar"><i style="width:' . esc_attr( max( 4, $score ) ) . '%;background:' . esc_attr( $color ) . '"></i></span>';
			echo '<span class="qz-cat-score" style="color:' . esc_attr( $color ) . '">' . esc_html( $score ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Renders the list of found issues.
	 *
	 * @param array $issues List of issue arrays (checkId/category/severity/title).
	 * @param int   $limit  Max issues to display, 0 for no limit.
	 * @return void
	 */
	public static function issues_list( $issues, $limit = 0 ) {
		if ( empty( $issues ) ) {
			return;
		}
		$shown = $limit > 0 ? array_slice( $issues, 0, $limit ) : $issues;
		echo '<ul class="qz-issues">';
		foreach ( $shown as $issue ) {
			$severity = isset( $issue['severity'] ) ? $issue['severity'] : '';
			$sev_class = 'CRITICAL' === $severity ? 'qz-sev-critical' : ( 'MAJOR' === $severity ? 'qz-sev-major' : 'qz-sev-minor' );
			$title = isset( $issue['title'] ) ? $issue['title'] : '';
			echo '<li><span class="qz-sev ' . esc_attr( $sev_class ) . '">' . esc_html( $severity ) . '</span><span>' . esc_html( $title ) . '</span></li>';
		}
		echo '</ul>';
	}

	/**
	 * Renders the "Fix it for me" call to action — a pre-filled mailto to Qalyze's
	 * support address carrying the site's URL, score, and top issues, so the visitor
	 * doesn't have to retype any of it. No new backend endpoint required.
	 *
	 * @param string $site_url   The scanned site's URL.
	 * @param int    $score      Overall score.
	 * @param array  $top_issues Up to a few issue arrays to summarise in the email body.
	 * @return void
	 */
	public static function fix_it_cta( $site_url, $score, $top_issues ) {
		$subject = sprintf(
			/* translators: %s: website hostname */
			__( 'Fix my website: %s', 'qalyze-website-scanner' ),
			wp_parse_url( $site_url, PHP_URL_HOST )
		);

		$lines   = array();
		$lines[] = sprintf(
			/* translators: 1: site URL, 2: score out of 100 */
			__( "Hi Qalyze team,\n\nI'd like help fixing the issues found on %1\$s (current score: %2\$d/100).", 'qalyze-website-scanner' ),
			$site_url,
			(int) $score
		);
		if ( ! empty( $top_issues ) ) {
			$lines[] = "\n" . __( 'Top issues:', 'qalyze-website-scanner' );
			foreach ( array_slice( $top_issues, 0, 5 ) as $issue ) {
				$lines[] = '- ' . ( isset( $issue['title'] ) ? $issue['title'] : '' );
			}
		}
		$lines[] = "\n" . __( 'Please get in touch.', 'qalyze-website-scanner' );
		$body    = implode( "\n", $lines );

		$mailto = 'mailto:qalyze@qavlar.tech?subject=' . rawurlencode( $subject ) . '&body=' . rawurlencode( $body );

		echo '<div class="qz-fixit">';
		echo '<span class="dashicons dashicons-hammer" style="font-size:28px;width:28px;height:28px;color:var(--qz-clay);flex-shrink:0;"></span>';
		echo '<div class="qz-fixit-text"><strong>' . esc_html__( "Don't want to fix this yourself?", 'qalyze-website-scanner' ) . '</strong>';
		echo '<span>' . esc_html__( 'Our team can fix every issue found for you, with transparent, fair pricing.', 'qalyze-website-scanner' ) . '</span></div>';
		echo '<a class="qz-btn" href="' . esc_url( $mailto ) . '">' . esc_html__( 'Fix it for me', 'qalyze-website-scanner' ) . '</a>';
		echo '</div>';
	}

	/**
	 * Renders the "scan in progress" state shared by the widget and settings page:
	 * a spinner, a clear wait message, and an inline auto-refresh so the user never
	 * has to guess what to do or manually reload, since the page keeps polling itself
	 * until the render call above it takes the COMPLETED branch instead.
	 *
	 * @return void
	 */
	public static function scan_pending() {
		echo '<div class="qz-pending"><div class="qz-spinner"></div><div class="qz-pending-text">';
		echo '<strong>' . esc_html__( 'Your scan is running…', 'qalyze-website-scanner' ) . '</strong>';
		echo '<span>' . esc_html__( 'This usually takes 1-2 minutes. This page will refresh automatically when it\'s done.', 'qalyze-website-scanner' ) . '</span>';
		echo '</div></div>';
		// Plain reload, not AJAX, since the plugin has no existing admin JS/build pipeline,
		// and a full reload is enough since the PHP above already re-fetches scan
		// status on every request. Runs once per page load, so it can't stack timers.
		wp_enqueue_script( 'qalyze-admin' );
		wp_add_inline_script( 'qalyze-admin', 'setTimeout(function(){window.location.reload();},8000);' );
	}

	/**
	 * Renders the "Scan now" button, shared by every screen.
	 *
	 * @return void
	 */
	public static function scan_now_button() {
		echo '<a class="qz-btn qz-btn-outline" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=qalyze_manual_scan' ), 'qalyze_manual_scan' ) ) . '">' . esc_html__( 'Scan now', 'qalyze-website-scanner' ) . '</a>';
	}

	/**
	 * Renders the upgrade nudge shown when issues are locked behind the paid tier.
	 *
	 * @param int $locked Number of additional issues hidden behind the upgrade.
	 * @return void
	 */
	public static function upgrade_cta( $locked ) {
		if ( $locked <= 0 ) {
			return;
		}
		echo '<div class="qz-upgrade">';
		echo esc_html(
			sprintf(
				/* translators: %d: number of additional issues hidden behind the upgrade */
				_n( '+%d more issue found.', '+%d more issues found.', $locked, 'qalyze-website-scanner' ),
				$locked
			)
		);
		echo ' <a href="https://qalyze.de/pricing#monitoring" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View plans', 'qalyze-website-scanner' ) . '</a>';
		echo '</div>';
	}
}
