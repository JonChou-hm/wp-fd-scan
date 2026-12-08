<?php
/**
 * Admin: small rendering helpers (status badges, gauges, charts, colours) shared by the admin pages.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Admin_Widgets {

	/**
	 * Render a valid/invalid/neutral badge.
	 *
	 * @param bool|null $ok true = valid, false = invalid, null = neutral (not enabled).
	 */
	public static function status_badge( $ok ) {
		if ( null === $ok ) {
			return '<span style="color:#787c82;font-weight:600">' . esc_html__( 'Not enabled', 'focusweb-ai-visibility' ) . '</span>';
		}
		return $ok
			? '<span style="color:#1a7f37;font-weight:600">&#10003; ' . esc_html__( 'Valid', 'focusweb-ai-visibility' ) . '</span>'
			: '<span style="color:#b32d2e;font-weight:600">&#10007; ' . esc_html__( 'Invalid', 'focusweb-ai-visibility' ) . '</span>';
	}

	/**
	 * Badge for a status array from FOCUAIVI_Admin_Status: "Paused" while the
	 * check is switched off by Monitor only mode, otherwise the usual badge.
	 *
	 * @param array $status Status array with 'ok' and optionally 'paused'.
	 */
	public static function status_badge_for( $status ) {
		if ( ! empty( $status['paused'] ) ) {
			return '<span style="color:#b45309;font-weight:600">' . esc_html__( 'Paused', 'focusweb-ai-visibility' ) . '</span>';
		}
		return self::status_badge( $status['ok'] );
	}

	/* ------------------------------------------------------------------ */
	/* Shared helpers                                                      */
	/* ------------------------------------------------------------------ */

	public static function bot_label( $bot, $bots ) {
		if ( isset( $bots[ $bot ] ) ) {
			return $bots[ $bot ];
		}
		if ( 'other' === $bot ) {
			return __( 'Other / unidentified agent', 'focusweb-ai-visibility' );
		}
		return $bot;
	}

	/**
	 * Inline SVG radial gauge for the Dashboard's "AI Visibility Score":
	 * 40 points for a reachable/well-formed llms.txt, 30 for schema output
	 * with no invalid custom overrides, 30 for any recorded AI agent
	 * activity (visits, llms.txt reads, or referral events).
	 *
	 * @param int $score 0-100.
	 * @return string SVG markup.
	 */
	public static function render_score_gauge( $score ) {
		$score  = max( 0, min( 100, (int) $score ) );
		$size   = 140;
		$stroke = 12;
		$r      = ( $size - $stroke ) / 2;
		$c      = $size / 2;
		$circumference = 2 * M_PI * $r;
		$offset        = $circumference * ( 1 - $score / 100 );
		$color         = $score >= 70 ? '#1a7f37' : ( $score >= 40 ? '#b45309' : '#b32d2e' );
		$font          = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif";

		/* translators: %d: AI Visibility Score out of 100 */
		$label = sprintf( __( 'AI Visibility Score: %d out of 100', 'focusweb-ai-visibility' ), $score );

		$svg  = '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . esc_attr( $label ) . '" font-family="' . esc_attr( $font ) . '">';
		$svg .= '<circle cx="' . $c . '" cy="' . $c . '" r="' . $r . '" fill="none" stroke="#eee" stroke-width="' . $stroke . '" />';
		$svg .= '<circle cx="' . $c . '" cy="' . $c . '" r="' . $r . '" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="' . $stroke . '" stroke-linecap="round" stroke-dasharray="' . $circumference . '" stroke-dashoffset="' . $offset . '" transform="rotate(-90 ' . $c . ' ' . $c . ')" />';
		$svg .= '<text x="' . $c . '" y="' . ( $c - 2 ) . '" text-anchor="middle" font-size="30" font-weight="700" fill="#1d2327">' . (int) $score . '</text>';
		$svg .= '<text x="' . $c . '" y="' . ( $c + 18 ) . '" text-anchor="middle" font-size="11" fill="#787c82">/ 100</text>';
		$svg .= '</svg>';

		return $svg;
	}

	/**
	 * Small inline SVG radial gauge for a 0-100 percentage stat — same
	 * visual language as render_score_gauge() above, just smaller and
	 * reusable for multiple stats side by side (Schema Browser: valid
	 * schema %, rich-result ready %, AI bot fetch coverage %). The caption
	 * is rendered separately in HTML by the caller.
	 *
	 * @param int $percent 0-100.
	 * @param int $size    Pixel width/height.
	 * @return string SVG markup.
	 */
	public static function render_mini_gauge( $percent, $size = 90 ) {
		$percent = max( 0, min( 100, (int) $percent ) );
		$stroke  = 9;
		$r       = ( $size - $stroke ) / 2;
		$c       = $size / 2;
		$circumference = 2 * M_PI * $r;
		$offset        = $circumference * ( 1 - $percent / 100 );
		$color         = $percent >= 70 ? '#1a7f37' : ( $percent >= 40 ? '#b45309' : '#b32d2e' );
		$font          = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif";

		$svg  = '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . esc_attr( $percent . '%' ) . '" font-family="' . esc_attr( $font ) . '">';
		$svg .= '<circle cx="' . $c . '" cy="' . $c . '" r="' . $r . '" fill="none" stroke="#eee" stroke-width="' . $stroke . '" />';
		$svg .= '<circle cx="' . $c . '" cy="' . $c . '" r="' . $r . '" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="' . $stroke . '" stroke-linecap="round" stroke-dasharray="' . $circumference . '" stroke-dashoffset="' . $offset . '" transform="rotate(-90 ' . $c . ' ' . $c . ')" />';
		$svg .= '<text x="' . $c . '" y="' . ( $c + 5 ) . '" text-anchor="middle" font-size="20" font-weight="700" fill="#1d2327">' . (int) $percent . '%</text>';
		$svg .= '</svg>';

		return $svg;
	}

	/**
	 * Shared chart palette, extended for more distinct sources/agents.
	 *
	 * @return string[]
	 */
	public static function palette() {
		return array( '#2E86AB', '#F18F01', '#C73E1D', '#3B7A57', '#7D5BA6', '#1F4E79', '#D4A017', '#5C946E', '#B56576', '#6C757D', '#0891B2', '#DB2777', '#65A30D', '#EA580C', '#4338CA' );
	}

	/**
	 * Deterministic bot/source => color map. Sorts alphabetically first so
	 * two independent callers (e.g. a chart and a text breakdown) working
	 * from the same underlying event data always agree on colors, even
	 * though each computes its own bot list in a different order.
	 *
	 * @param string[] $bot_names Distinct bot/source tokens.
	 * @return array<string,string>
	 */
	public static function assign_colors( array $bot_names ) {
		$sorted  = $bot_names;
		sort( $sorted );
		$palette = self::palette();
		$colors  = array();
		foreach ( $sorted as $i => $bot ) {
			$colors[ $bot ] = $palette[ $i % count( $palette ) ];
		}
		return $colors;
	}

	/**
	 * Inline SVG stacked bar chart: daily events, one color per bot.
	 * No JS dependencies — renders server-side.
	 *
	 * @param int      $days      Days back.
	 * @param string[] $events    Event types to chart.
	 * @param string   $empty_msg Message when there is no data yet.
	 */
	public static function render_chart( $days, $events, $empty_msg ) {
		$rows = FOCUAIVI_Agent_Log::daily( $days, $events );
		$bots = FOCUAIVI_Agent_Log::bots();

		// Build day list (oldest → newest) and per-day/per-bot matrix.
		$day_keys = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day_keys[] = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
		}

		$matrix    = array();
		$bot_names = array();
		$max_total = 1;
		foreach ( $rows as $row ) {
			$matrix[ $row['day'] ][ $row['bot'] ] = (int) $row['visits'];
			$bot_names[ $row['bot'] ]             = true;
		}
		foreach ( $day_keys as $day ) {
			$total = isset( $matrix[ $day ] ) ? array_sum( $matrix[ $day ] ) : 0;
			if ( $total > $max_total ) {
				$max_total = $total;
			}
		}
		$bot_names = array_keys( $bot_names );

		if ( empty( $bot_names ) ) {
			echo '<p>' . esc_html( $empty_msg ) . '</p>';
			return;
		}

		$colors = self::assign_colors( $bot_names );

		$w          = 760;
		$h          = 240;
		$pad_bottom = 28;
		$pad_top    = 22;
		$pad_left   = 34;
		$plot_h     = $h - $pad_bottom - $pad_top;
		$plot_w     = $w - $pad_left;
		$col_w      = (int) floor( $plot_w / max( 1, count( $day_keys ) ) );
		$bar_w      = (int) max( 10, $col_w * 0.55 );
		$font       = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif";
		$base_y     = $h - $pad_bottom;

		$svg  = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" xmlns="http://www.w3.org/2000/svg" role="img" font-family="' . esc_attr( $font ) . '" style="max-width:100%;height:auto;background:#fff;border:1px solid #dcdcde;border-radius:4px">';
		$svg .= '<text x="6" y="' . ( $pad_top + 4 ) . '" font-size="10" fill="#8c8f94">' . (int) $max_total . '</text>';

		// Light horizontal gridlines at 25/50/75% for scale reference.
		foreach ( array( 0.25, 0.5, 0.75 ) as $frac ) {
			$gy   = $pad_top + $plot_h * ( 1 - $frac );
			$svg .= '<line x1="' . $pad_left . '" y1="' . $gy . '" x2="' . $w . '" y2="' . $gy . '" stroke="#eee" stroke-width="1" stroke-dasharray="3,3"/>';
		}

		foreach ( $day_keys as $di => $day ) {
			$x = (int) ( $pad_left + $di * $col_w + ( $col_w - $bar_w ) / 2 );
			$y = $base_y;

			foreach ( $bot_names as $bot ) {
				$v = isset( $matrix[ $day ][ $bot ] ) ? $matrix[ $day ][ $bot ] : 0;
				if ( $v <= 0 ) {
					continue;
				}
				$bh   = (int) max( 2, round( $plot_h * $v / $max_total ) );
				$y   -= $bh;
				$svg .= '<rect x="' . $x . '" y="' . $y . '" width="' . $bar_w . '" height="' . $bh . '" rx="2" fill="' . esc_attr( $colors[ $bot ] ) . '"><title>' . esc_attr( $day . ' — ' . self::bot_label( $bot, $bots ) . ': ' . $v ) . '</title></rect>';
			}

			$total = isset( $matrix[ $day ] ) ? array_sum( $matrix[ $day ] ) : 0;
			if ( $total > 0 ) {
				$svg .= '<text x="' . ( $x + $bar_w / 2 ) . '" y="' . max( 12, $y - 6 ) . '" text-anchor="middle" font-size="11" font-weight="600" fill="#1d2327">' . (int) $total . '</text>';
			} else {
				$svg .= '<rect x="' . $x . '" y="' . ( $base_y - 2 ) . '" width="' . $bar_w . '" height="2" rx="1" fill="#f0f0f1"/>';
			}

			$label = gmdate( 'd/m', strtotime( $day ) );
			$svg  .= '<text x="' . ( $x + $bar_w / 2 ) . '" y="' . ( $h - 8 ) . '" text-anchor="middle" font-size="11" fill="#50575e">' . esc_html( $label ) . '</text>';
		}

		$svg .= '<line x1="' . $pad_left . '" y1="' . $base_y . '" x2="' . $w . '" y2="' . $base_y . '" stroke="#dcdcde" stroke-width="1"/>';
		$svg .= '</svg>';

		echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with escaping.

		// Legend.
		echo '<p style="margin-top:8px">';
		foreach ( $bot_names as $bot ) {
			echo '<span style="display:inline-block;margin-inline-end:16px;white-space:nowrap"><span style="display:inline-block;width:12px;height:12px;border-radius:2px;background:' . esc_attr( $colors[ $bot ] ) . ';margin-inline-end:5px;vertical-align:middle"></span>' . esc_html( self::bot_label( $bot, $bots ) ) . '</span>';
		}
		echo '</p>';
	}
}
