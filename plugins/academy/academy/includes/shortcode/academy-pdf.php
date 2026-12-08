<?php
namespace Academy\Shortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AcademyPDF {

	public function __construct() {
		add_shortcode( 'academy_pdf', array( $this, 'render_shortcode' ) );
	}
	public function render_shortcode( $atts, $content = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- shortcode callback signature.
		$atts = shortcode_atts(
			array(
				'src'    => '',
				'width'  => '100%',
				'height' => '500px',
			),
			$atts,
			'academy_pdf'
		);

		// The document is shown in an iframe, so it must come from this site or
		// an allowed host (see Helper::video_embed_hosts()), never an arbitrary page.
		$src = \Academy\Helper::allowed_video_embed_url( esc_url_raw( $atts['src'] ) );
		if ( '' === $src ) {
			return '';
		}

		$width  = self::css_size( $atts['width'], [ 'px', '%', 'vw', 'em', 'rem' ], '100%' );
		$height = self::css_size( $atts['height'], [ 'px', 'vh', 'em', 'rem' ], '500px' );

		// The size goes in CSS: an iframe's width/height HTML attributes only
		// take a plain number, so "50vh" there renders 50px tall. The
		// attributes stay as a fallback for a plain px value.
		ob_start();
		?>
		<div class="academy-pdf-embedder">
			<iframe class="academy-pdf-embedder__iframe" style="<?php echo esc_attr( sprintf( 'width:%1$s;height:%2$s;max-width:100%%;border:0;', $width, $height ) ); ?>" src="<?php echo esc_url( $src ); ?>" width="<?php echo esc_attr( $width ); ?>" height="<?php echo esc_attr( $height ); ?>"></iframe>
		</div>
		<?php
		$output = ob_get_clean();
		return apply_filters( 'academy/templates/shortcode/pdf', $output );
	}

	/**
	 * A CSS length from a shortcode attribute: a number with one of the
	 * allowed units, or a plain number (read as px). Anything else gets the
	 * fallback, so the value is always safe to put in a style attribute.
	 *
	 * @param mixed    $value    Attribute value, e.g. "800", "800px", "50vh".
	 * @param string[] $units    Allowed units.
	 * @param string   $fallback Value used when $value is not valid.
	 * @return string
	 */
	public static function css_size( $value, array $units, $fallback ) {
		$value = strtolower( trim( (string) $value ) );
		$units = implode( '|', array_map( 'preg_quote', $units ) );
		if ( ! preg_match( '/^(\d{1,5}(?:\.\d+)?)\s*(' . $units . ')?$/', $value, $match ) || 0.0 === (float) $match[1] ) {
			return $fallback;
		}
		return $match[1] . ( ! empty( $match[2] ) ? $match[2] : 'px' );
	}
}
