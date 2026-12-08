<?php
/**
 * Automatic placement of ad units.
 *
 * Content placements run on singular posts/pages of the selected post types.
 * Header and footer placements are site-wide (header is intended for AdSense
 * Auto Ads). Manual placement is handled by the shortcode and widget.
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TLAds_Placement {

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'the_content', array( $this, 'insert_content' ), 20 );
		add_action( 'wp_head', array( $this, 'insert_head' ), 20 );
		add_action( 'wp_footer', array( $this, 'insert_footer' ), 20 );
	}

	/**
	 * Master switch.
	 *
	 * @return bool
	 */
	protected function enabled() {
		return (bool) TLAds_Settings::global_get( 'insertion_enabled', 1 );
	}

	/* --------------------------------------------------------------------- */
	/* Content                                                                */
	/* --------------------------------------------------------------------- */

	/**
	 * Insert content-placed units.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function insert_content( $content ) {
		if ( is_admin() || is_feed() || ! $this->enabled() ) {
			return $content;
		}
		if ( ! in_the_loop() || ! is_main_query() || ! is_singular() ) {
			return $content;
		}

		$post_type = get_post_type();
		$before    = '';
		$after     = '';

		foreach ( TLAds_Settings::units() as $u ) {
			if ( empty( $u['enabled'] ) || ! TLAds_Networks::is_configured( $u ) ) {
				continue;
			}
			if ( ! in_array( $u['placement'], array( 'before_content', 'after_content', 'both_content', 'after_paragraph' ), true ) ) {
				continue;
			}
			if ( ! in_array( $post_type, $u['post_types'], true ) ) {
				continue;
			}

			$ad = TLAds_Render::render( $u );
			if ( '' === $ad ) {
				continue;
			}

			switch ( $u['placement'] ) {
				case 'before_content':
					$before .= $ad;
					break;
				case 'after_content':
					$after .= $ad;
					break;
				case 'both_content':
					$before .= $ad;
					$after  .= $ad;
					break;
				case 'after_paragraph':
					$content = $this->after_paragraph( $content, $ad, (int) $u['paragraph'] );
					break;
			}
		}

		return $before . $content . $after;
	}

	/**
	 * Insert markup after the Nth paragraph (falls back to the end).
	 *
	 * @param string $content Content.
	 * @param string $html    Markup to insert.
	 * @param int    $n       Paragraph number.
	 * @return string
	 */
	protected function after_paragraph( $content, $html, $n ) {
		if ( $n < 1 ) {
			$n = 1;
		}
		$parts    = preg_split( '/(<\/p>)/i', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		$count    = 0;
		$out      = '';
		$inserted = false;

		foreach ( $parts as $part ) {
			$out .= $part;
			if ( '</p>' === strtolower( $part ) ) {
				$count++;
				if ( $count === $n && ! $inserted ) {
					$out     .= $html;
					$inserted = true;
				}
			}
		}

		if ( ! $inserted ) {
			$out .= $html;
		}
		return $out;
	}

	/* --------------------------------------------------------------------- */
	/* Head (Auto Ads) + Footer                                               */
	/* --------------------------------------------------------------------- */

	/**
	 * Output header-placed units (site-wide). Raw, no wrapper.
	 *
	 * @return void
	 */
	public function insert_head() {
		if ( is_admin() || is_feed() || ! $this->enabled() ) {
			return;
		}
		foreach ( TLAds_Settings::units() as $u ) {
			if ( empty( $u['enabled'] ) || ! TLAds_Networks::is_configured( $u ) ) {
				continue;
			}
			if ( 'header' !== $u['placement'] && ! TLAds_Networks::is_head_network( $u ) ) {
				continue;
			}
			echo TLAds_Render::render_raw( $u ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed template, identifiers validated/escaped in TLAds_Networks.
		}
	}

	/**
	 * Output footer-placed units (site-wide).
	 *
	 * @return void
	 */
	public function insert_footer() {
		if ( is_admin() || is_feed() || ! $this->enabled() ) {
			return;
		}
		foreach ( TLAds_Settings::units() as $u ) {
			if ( empty( $u['enabled'] ) || ! TLAds_Networks::is_configured( $u ) ) {
				continue;
			}
			if ( 'footer' !== $u['placement'] ) {
				continue;
			}
			echo TLAds_Render::render( $u ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed template, identifiers validated/escaped in TLAds_Networks.
		}
	}
}
