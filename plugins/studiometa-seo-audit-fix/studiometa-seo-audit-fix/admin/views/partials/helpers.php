<?php
/**
 * View helpers.
 *
 * Icons are inline SVG rather than an icon font or dashicons: they inherit
 * currentColor, need no extra request, and dashicons has nothing for "answer
 * engine visibility".
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'smseo_icon' ) ) {
	/**
	 * @param string $name One of a fixed set. Unknown names render nothing.
	 * @return string Inline SVG, already safe — no caller-supplied content.
	 */
	function smseo_icon( $name ) {
		$paths = array(
			'chart'   => '<path d="M3 3v18h18"/><path d="M7 15l4-5 3 3 5-7"/>',
			'list'    => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>',
			'wand'    => '<path d="M15 4V2M15 10V8M12 6h-2M20 6h-2M17 4l-1.5 1.5M17 8l-1.5-1.5M3 21l9-9"/>',
			'sparkle' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 15l.7 2 2 .7-2 .7-.7 2-.7-2-2-.7 2-.7z"/>',
			'globe'   => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18 15 15 0 010-18"/>',
			'link'    => '<path d="M10 13a5 5 0 007 0l2-2a5 5 0 00-7-7l-1 1"/><path d="M14 11a5 5 0 00-7 0l-2 2a5 5 0 007 7l1-1"/>',
			'gear'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.6 1.6 0 00-1.8-.3 1.6 1.6 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.6 1.6 0 00-1-1.5 1.6 1.6 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.6 1.6 0 00.3-1.8 1.6 1.6 0 00-1.5-1H3a2 2 0 110-4h.1a1.6 1.6 0 001.5-1 1.6 1.6 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.6 1.6 0 001.8.3H9a1.6 1.6 0 001-1.5V3a2 2 0 114 0v.1a1.6 1.6 0 001 1.5 1.6 1.6 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.6 1.6 0 00-.3 1.8V9a1.6 1.6 0 001.5 1H21a2 2 0 110 4h-.1a1.6 1.6 0 00-1.5 1z"/>',
			'key'     => '<circle cx="7.5" cy="15.5" r="3.5"/><path d="M10 13l8-8 3 3-2 2-2-2-2 2"/>',
			'route'   => '<circle cx="5" cy="18" r="2"/><circle cx="19" cy="6" r="2"/><path d="M7 18h8a3 3 0 000-6H9a3 3 0 010-6h8"/>',
			'check'   => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 12l3 3 5-6"/>',
		);

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg class="smseo-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' .
			'stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" ' .
			'aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}
}

if ( ! function_exists( 'smseo_plan_label' ) ) {
	function smseo_plan_label( $plan ) {
		$labels = array(
			'seo_free'    => __( 'Free', 'studiometa-seo-audit-fix' ),
			'seo_starter' => __( 'Starter', 'studiometa-seo-audit-fix' ),
			'seo_pro'     => __( 'Pro', 'studiometa-seo-audit-fix' ),
			'seo_agency'  => __( 'Agency', 'studiometa-seo-audit-fix' ),
		);
		return isset( $labels[ $plan ] ) ? $labels[ $plan ] : $plan;
	}
}

if ( ! function_exists( 'smseo_score_band' ) ) {
	/** Must stay aligned with the backend's band() so both agree on colour. */
	function smseo_score_band( $score ) {
		$score = (int) $score;
		if ( $score >= 80 ) {
			return 'good';
		}
		if ( $score >= 55 ) {
			return 'fair';
		}
		return 'poor';
	}
}

if ( ! function_exists( 'smseo_score_dial' ) ) {
	/**
	 * A circular score dial.
	 *
	 * SVG rather than a canvas or a chart library: it is one element, it scales
	 * for print, and it costs no JavaScript on a server-rendered tab.
	 */
	function smseo_score_dial( $score, $label = '', $size = 120 ) {
		$score       = max( 0, min( 100, (int) $score ) );
		$band        = smseo_score_band( $score );
		$radius      = 45;
		$circumference = 2 * M_PI * $radius;
		$offset      = $circumference * ( 1 - $score / 100 );

		ob_start();
		?>
		<div class="smseo-dial smseo-dial-<?php echo esc_attr( $band ); ?>" style="width:<?php echo (int) $size; ?>px">
			<svg viewBox="0 0 100 100" role="img"
				aria-label="<?php echo esc_attr( sprintf( /* translators: %d: score out of 100 */ __( 'Score %d out of 100', 'studiometa-seo-audit-fix' ), $score ) ); ?>">
				<circle class="smseo-dial-track" cx="50" cy="50" r="<?php echo (int) $radius; ?>" />
				<circle class="smseo-dial-value" cx="50" cy="50" r="<?php echo (int) $radius; ?>"
					stroke-dasharray="<?php echo esc_attr( $circumference ); ?>"
					stroke-dashoffset="<?php echo esc_attr( $offset ); ?>" />
				<text class="smseo-dial-text" x="50" y="50" text-anchor="middle" dominant-baseline="central">
					<?php echo (int) $score; ?>
				</text>
			</svg>
			<?php if ( $label ) : ?>
				<span class="smseo-dial-label"><?php echo esc_html( $label ); ?></span>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}

if ( ! function_exists( 'smseo_pillar_labels' ) ) {
	/** The five-pillar scorecard. The competitive shape of the product. */
	function smseo_pillar_labels() {
		return array(
			'foundations'  => __( 'Foundations', 'studiometa-seo-audit-fix' ),
			'content'      => __( 'Content', 'studiometa-seo-audit-fix' ),
			'aeo'          => __( 'AI visibility', 'studiometa-seo-audit-fix' ),
			'multilingual' => __( 'Languages', 'studiometa-seo-audit-fix' ),
			'authority'    => __( 'Authority', 'studiometa-seo-audit-fix' ),
		);
	}
}

if ( ! function_exists( 'smseo_connect_notice' ) ) {
	/**
	 * Shown in place of results that the StudioMeta service produces, on a site
	 * that is not connected to it.
	 *
	 * @param string $what One or two sentences: what the service does for this screen.
	 */
	function smseo_connect_notice( $what ) {
		$url = add_query_arg( array( 'page' => SMSEO_Admin::MENU_SLUG, 'tab' => 'license' ), admin_url( 'admin.php' ) );
		?>
		<section class="smseo-card smseo-mt smseo-connect-needed">
			<h2><?php esc_html_e( 'This part uses the StudioMeta service', 'studiometa-seo-audit-fix' ); ?></h2>
			<p class="smseo-muted"><?php echo esc_html( $what ); ?></p>
			<p>
				<a class="smseo-btn smseo-btn-primary" href="<?php echo esc_url( $url ); ?>">
					<?php esc_html_e( 'Connect this site (free)', 'studiometa-seo-audit-fix' ); ?>
				</a>
			</p>
		</section>
		<?php
	}
}

if ( ! function_exists( 'smseo_override_form' ) ) {
	/**
	 * The search title and description of one page in one TranslatePress
	 * language. Stored on this site (post meta) and saved through the plugin's
	 * own REST route.
	 *
	 * @param int    $post_id The page.
	 * @param string $lang    TranslatePress's language code, e.g. fr_CA.
	 */
	function smseo_override_form( $post_id, $lang ) {
		$over = SMSEO_I18n::overrides( $post_id )[ $lang ] ?? array();
		?>
		<form class="smseo-i18n-override" data-post="<?php echo (int) $post_id; ?>" data-lang="<?php echo esc_attr( $lang ); ?>">
			<label><?php esc_html_e( 'Search title in this language', 'studiometa-seo-audit-fix' ); ?>
				<input type="text" class="smseo-input" name="title" dir="auto" value="<?php echo esc_attr( $over['title'] ?? '' ); ?>" />
			</label>
			<label><?php esc_html_e( 'Search description in this language', 'studiometa-seo-audit-fix' ); ?>
				<textarea class="smseo-input" name="meta_description" rows="2" dir="auto"><?php echo esc_textarea( $over['meta_description'] ?? '' ); ?></textarea>
			</label>
			<button type="submit" class="smseo-btn smseo-btn-sm"><?php esc_html_e( 'Save', 'studiometa-seo-audit-fix' ); ?></button>
			<span class="smseo-message" role="status"></span>
		</form>
		<?php
	}
}

if ( ! function_exists( 'smseo_empty_state' ) ) {
	function smseo_empty_state( $title, $body, $action_label = '', $action_url = '' ) {
		ob_start();
		?>
		<div class="smseo-empty">
			<h2><?php echo esc_html( $title ); ?></h2>
			<p><?php echo esc_html( $body ); ?></p>
			<?php if ( $action_label && $action_url ) : ?>
				<a class="smseo-btn smseo-btn-primary" href="<?php echo esc_url( $action_url ); ?>">
					<?php echo esc_html( $action_label ); ?>
				</a>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}

if ( ! function_exists( 'smseo_brand_logo' ) ) {
	/**
	 * The mark of the service a Connect button goes to, so the owner sees at a
	 * glance that it opens Google or Microsoft. Drawn in each company's own
	 * colours, as their sign-in buttons are.
	 *
	 * @param string $brand 'google' or 'microsoft'. Unknown names render nothing.
	 * @return string Inline SVG, already safe.
	 */
	function smseo_brand_logo( $brand, $size = 22 ) {
		$marks = array(
			'google'    => '<path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5a5.6 5.6 0 01-2.4 3.6v3h3.9c2.3-2.1 3.5-5.2 3.5-8.8z"/>' .
				'<path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-2.9l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.1 0-5.8-2.1-6.7-5H1.3v3.1A12 12 0 0012 24z"/>' .
				'<path fill="#FBBC05" d="M5.3 14.3a7.2 7.2 0 010-4.6V6.6H1.3a12 12 0 000 10.8l4-3.1z"/>' .
				'<path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4A12 12 0 001.3 6.6l4 3.1c.9-2.8 3.6-4.9 6.7-4.9z"/>',
			'microsoft' => '<path fill="#F25022" d="M1 1h10.4v10.4H1z"/><path fill="#7FBA00" d="M12.6 1H23v10.4H12.6z"/>' .
				'<path fill="#00A4EF" d="M1 12.6h10.4V23H1z"/><path fill="#FFB900" d="M12.6 12.6H23V23H12.6z"/>',
		);
		if ( ! isset( $marks[ $brand ] ) ) {
			return '';
		}
		return '<svg class="smseo-brand-logo" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $marks[ $brand ] . '</svg>';
	}
}
