<?php
/**
 * Banner renderer shared by the shortcode, the block and the settings preview.
 *
 * Renders exclusively from stored options: it never calls the AstroBlob API.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the banner markup.
 */
final class Astroblob_Renderer {

	/**
	 * Stylesheet handle.
	 */
	const STYLE_HANDLE = 'astroblob-banners';

	/**
	 * Maximum lengths of the customizable texts.
	 */
	const MAX_TITLE       = 120;
	const MAX_DESCRIPTION = 280;
	const MAX_BUTTON      = 40;

	/**
	 * Register the stylesheet so it can be enqueued on demand.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style(
			self::STYLE_HANDLE,
			ASTROBLOB_BANNERS_URL . 'assets/css/banner.css',
			array(),
			ASTROBLOB_BANNERS_VERSION
		);
	}

	/**
	 * Default, translatable copy.
	 *
	 * @return array{title:string,description:string,button:string}
	 */
	public static function default_copy() {
		return array(
			'title'       => __( 'Observe the sky with remote robotic telescopes', 'astroblob-banners' ),
			'description' => __( 'Book real telescopes under dark skies, capture your own astrophotos and share the night with your astronomy association.', 'astroblob-banners' ),
			'button'      => __( 'Start observing', 'astroblob-banners' ),
		);
	}

	/**
	 * Validate raw attributes against allowlists, filling gaps from settings.
	 *
	 * @param array $atts Raw attributes (shortcode or block, already mapped to shortcode names).
	 * @return array<string,mixed> Clean attributes.
	 */
	public static function normalize_atts( $atts ) {
		$atts     = is_array( $atts ) ? $atts : array();
		$settings = Astroblob_Options::get();
		$copy     = self::default_copy();

		$format = Astroblob_Options::pick( $settings['format'], Astroblob_Options::formats(), 'horizontal' );
		$theme  = Astroblob_Options::pick( $settings['theme'], Astroblob_Options::themes(), 'dark' );

		$campaign = isset( $atts['campaign'] ) ? Astroblob_Options::sanitize_campaign( $atts['campaign'] ) : '';
		if ( '' === $campaign ) {
			$campaign = Astroblob_Options::sanitize_campaign( $settings['campaign'] );
		}
		if ( '' === $campaign ) {
			$campaign = 'banner';
		}

		$new_tab = true;
		if ( isset( $atts['new_tab'] ) ) {
			$new_tab = ! in_array( strtolower( trim( (string) $atts['new_tab'] ) ), array( 'no', 'false', '0', 'off' ), true );
		}

		return array(
			'format'      => Astroblob_Options::pick( isset( $atts['format'] ) ? $atts['format'] : '', Astroblob_Options::formats(), $format ),
			'theme'       => Astroblob_Options::pick( isset( $atts['theme'] ) ? $atts['theme'] : '', Astroblob_Options::themes(), $theme ),
			'align'       => Astroblob_Options::pick( isset( $atts['align'] ) ? $atts['align'] : '', Astroblob_Options::alignments(), 'center' ),
			'title'       => self::clean_text( isset( $atts['title'] ) ? $atts['title'] : '', self::MAX_TITLE, $copy['title'] ),
			'description' => self::clean_text( isset( $atts['description'] ) ? $atts['description'] : '', self::MAX_DESCRIPTION, $copy['description'] ),
			'button'      => self::clean_text( isset( $atts['button'] ) ? $atts['button'] : '', self::MAX_BUTTON, $copy['button'] ),
			'new_tab'     => $new_tab,
			'campaign'    => $campaign,
			'font'        => Astroblob_Options::pick( isset( $atts['font'] ) ? $atts['font'] : '', Astroblob_Options::fonts(), Astroblob_Options::pick( $settings['font'], Astroblob_Options::fonts(), 'system' ) ),
			'text_size'   => Astroblob_Options::pick( isset( $atts['text_size'] ) ? $atts['text_size'] : '', Astroblob_Options::text_sizes(), Astroblob_Options::pick( $settings['text_size'], Astroblob_Options::text_sizes(), 'normal' ) ),
		);
	}

	/**
	 * Build the destination URL: the chosen club's links.go plus UTM parameters.
	 *
	 * @param string $format   Banner format (utm_content).
	 * @param string $campaign Campaign (utm_campaign).
	 * @return string Raw URL (escape on output).
	 */
	public static function build_url( $format, $campaign ) {
		$settings = Astroblob_Options::get();
		$base     = isset( $settings['links']['go'] ) ? esc_url_raw( (string) $settings['links']['go'], array( 'https', 'http' ) ) : '';
		if ( '' === $base ) {
			$base = Astroblob_Options::FALLBACK_GO_URL;
		}

		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';

		$url = add_query_arg(
			array(
				'utm_source'   => rawurlencode( $host ),
				'utm_medium'   => rawurlencode( 'wp-plugin' ),
				'utm_campaign' => rawurlencode( $campaign ),
				'utm_content'  => rawurlencode( $format ),
			),
			$base
		);

		/**
		 * Filters the banner destination URL.
		 *
		 * @since 1.0.0
		 *
		 * @param string $url      URL including UTM parameters.
		 * @param string $format   Banner format.
		 * @param string $campaign Campaign.
		 */
		return (string) apply_filters( 'astroblob_banner_url', $url, $format, $campaign );
	}

	/**
	 * Render a banner.
	 *
	 * @param array $atts Raw attributes using shortcode names.
	 * @return string HTML.
	 */
	public static function render( $atts = array() ) {
		$a        = self::normalize_atts( $atts );
		$settings = Astroblob_Options::get();
		$url      = self::build_url( $a['format'], $a['campaign'] );

		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::STYLE_HANDLE );

		$club_name = '';
		if ( Astroblob_Options::DEFAULT_CLUB !== $settings['club'] && '' !== $settings['club_name'] ) {
			$club_name = (string) $settings['club_name'];
		}

		$classes = array(
			'astroblob-banner',
			'astroblob-banner--' . $a['format'],
			'astroblob-banner--theme-' . $a['theme'],
			'astroblob-banner--align-' . $a['align'],
			'astroblob-banner--font-' . $a['font'],
			'astroblob-banner--size-' . $a['text_size'],
		);

		$logo_on_dark  = ASTROBLOB_BANNERS_URL . 'assets/images/astroblob-mascot-on-dark.svg';
		$logo_on_light = ASTROBLOB_BANNERS_URL . 'assets/images/astroblob-mascot-on-light.svg';

		ob_start();
		?>
<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
	<a class="astroblob-banner__link" href="<?php echo esc_url( $url ); ?>"
		<?php if ( $a['new_tab'] ) : ?>
			target="_blank" rel="noopener"
		<?php endif; ?>
	>
		<span class="astroblob-banner__sky" aria-hidden="true"></span>
		<span class="astroblob-banner__horizon" aria-hidden="true"></span>
		<span class="astroblob-banner__logo">
			<?php if ( 'auto' === $a['theme'] ) : ?>
				<picture>
					<source srcset="<?php echo esc_url( $logo_on_dark ); ?>" media="(prefers-color-scheme: dark)" />
					<img class="astroblob-banner__logo-img" src="<?php echo esc_url( $logo_on_light ); ?>" alt="<?php esc_attr_e( 'AstroBlob logo', 'astroblob-banners' ); ?>" width="80" height="100" decoding="async" />
				</picture>
			<?php else : ?>
				<img class="astroblob-banner__logo-img" src="<?php echo esc_url( 'light' === $a['theme'] ? $logo_on_light : $logo_on_dark ); ?>" alt="<?php esc_attr_e( 'AstroBlob logo', 'astroblob-banners' ); ?>" width="80" height="100" decoding="async" />
			<?php endif; ?>
		</span>
		<span class="astroblob-banner__body">
			<span class="astroblob-banner__eyebrow">
				<span class="astroblob-banner__brand">AstroBlob</span>
				<?php if ( '' !== $club_name ) : ?>
					<span class="astroblob-banner__club"><?php echo esc_html( $club_name ); ?></span>
				<?php endif; ?>
			</span>
			<span class="astroblob-banner__title"><?php echo esc_html( $a['title'] ); ?></span>
			<span class="astroblob-banner__description"><?php echo esc_html( $a['description'] ); ?></span>
		</span>
		<span class="astroblob-banner__cta">
			<span class="astroblob-banner__cta-text"><?php echo esc_html( $a['button'] ); ?></span>
			<svg class="astroblob-banner__arrow" aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24"><path d="M5 12h13m-5-6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
		</span>
		<?php if ( $a['new_tab'] ) : ?>
			<span class="astroblob-banner__sr"><?php esc_html_e( '(opens in a new tab)', 'astroblob-banners' ); ?></span>
		<?php endif; ?>
	</a>
</div>
		<?php
		// Collapse whitespace between tags so wpautop() or widget filters cannot inject <br>/<p>.
		$html = (string) preg_replace( '/\s+/', ' ', (string) ob_get_clean() );
		$html = trim( (string) preg_replace( '/>\s+</', '><', $html ) );
		$html = str_replace( '" >', '">', $html );

		/**
		 * Filters the final banner HTML.
		 *
		 * @since 1.0.0
		 *
		 * @param string $html Banner markup.
		 * @param array  $a    Normalised attributes.
		 * @param string $url  Destination URL.
		 */
		return (string) apply_filters( 'astroblob_banner_html', $html, $a, $url );
	}

	/**
	 * Sanitize a text attribute and cap its length.
	 *
	 * @param mixed  $value    Raw value.
	 * @param int    $max      Maximum characters.
	 * @param string $fallback Default text when empty.
	 * @return string
	 */
	private static function clean_text( $value, $max, $fallback ) {
		$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		if ( '' === $value ) {
			return $fallback;
		}
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max );
		}

		return substr( $value, 0, $max );
	}
}
