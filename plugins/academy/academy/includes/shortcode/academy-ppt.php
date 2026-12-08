<?php
namespace Academy\Shortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [academy_ppt src="https://example.com/slides.pptx" width="100%" height="500px"]
 *
 * Browsers can't render PowerPoint files, so the presentation is shown through
 * Microsoft's Office Online viewer. The viewer downloads the file itself, so the
 * file must be reachable from the public internet (it will not load on a local
 * or password-protected site).
 */
class AcademyPPT {

	const VIEWER_URL = 'https://view.officeapps.live.com/op/embed.aspx?src=';

	public function __construct() {
		add_shortcode( 'academy_ppt', array( $this, 'render_shortcode' ) );
	}

	public function render_shortcode( $atts, $content = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- shortcode callback signature.
		$atts = shortcode_atts(
			array(
				'src'    => '',
				'width'  => '100%',
				'height' => '500px',
			),
			$atts,
			'academy_ppt'
		);

		$src = esc_url_raw( $atts['src'], array( 'http', 'https' ) );
		if ( '' === $src ) {
			return '';
		}

		/**
		 * Filters the viewer URL for a presentation, e.g. to use another viewer.
		 *
		 * @param string $viewer_url Full iframe URL.
		 * @param string $src        The presentation file URL.
		 */
		$viewer_url = apply_filters( 'academy/shortcode/ppt/viewer_url', self::VIEWER_URL . rawurlencode( $src ), $src );

		// Same size rules as [academy_pdf]: in CSS, so vh / em / rem work.
		$width  = AcademyPDF::css_size( $atts['width'], [ 'px', '%', 'vw', 'em', 'rem' ], '100%' );
		$height = AcademyPDF::css_size( $atts['height'], [ 'px', 'vh', 'em', 'rem' ], '500px' );

		ob_start();
		?>
		<div class="academy-ppt-embedder">
			<iframe class="academy-ppt-embedder__iframe" style="<?php echo esc_attr( sprintf( 'width:%1$s;height:%2$s;max-width:100%%;border:0;', $width, $height ) ); ?>" src="<?php echo esc_url( $viewer_url ); ?>" width="<?php echo esc_attr( $width ); ?>" height="<?php echo esc_attr( $height ); ?>" title="<?php esc_attr_e( 'PowerPoint presentation', 'academy' ); ?>" allowfullscreen></iframe>
		</div>
		<?php
		$output = ob_get_clean();
		return apply_filters( 'academy/templates/shortcode/ppt', $output );
	}
}
