<?php
/**
 * The report as HTML (preview) and as a PDF (Dompdf, bundled under the RecapKit\Vendor namespace).
 *
 * Dompdf never fetches anything over the network: images are read from this site's uploads folder on disk, and
 * anything else is left out.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * PDF output.
 */
final class RecapKit_PDF {

	/** Printable width of A4 at 96 dpi with 18 mm side margins, and the tallest an image may be (~110 mm). */
	const CONTENT_W = 656;
	const IMAGE_H   = 420;

	/**
	 * What PDF export needs that this server lacks; [] when it can run.
	 *
	 * @return string[]
	 */
	public static function missing() {
		$missing = array();
		if ( ! file_exists( RECAPKIT_PATH . 'vendor-prefixed/autoload.php' ) ) {
			$missing[] = __( 'the bundled PDF library', 'recapkit' );
		}
		if ( ! function_exists( 'mb_convert_encoding' ) ) {
			$missing[] = __( 'the PHP mbstring extension', 'recapkit' );
		}
		if ( ! class_exists( 'DOMDocument' ) ) {
			$missing[] = __( 'the PHP dom extension', 'recapkit' );
		}
		if ( ! function_exists( 'imagecreatefrompng' ) ) {
			$missing[] = __( 'the PHP gd extension', 'recapkit' );
		}
		return $missing;
	}

	/**
	 * Streams the PDF as a download, or shows the browser preview with a note when it can't be made. Never returns.
	 *
	 * @param array $data Report data (RecapKit_Render::data()).
	 */
	public static function download( array $data ) {
		$missing = self::missing();
		if ( $missing ) {
			/* translators: %s: what the server is missing, e.g. "the PHP gd extension" */
			self::fallback( $data, sprintf( __( 'This server can\'t make PDFs (it needs %s). Use your browser\'s Print › Save as PDF instead.', 'recapkit' ), implode( ', ', $missing ) ) );
		}
		try {
			$dompdf = self::build( $data );
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'RecapKit: PDF failed for report ' . (int) $data['post_id'] . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG: why the PDF fell back to the print view
			}
			self::fallback( $data, __( 'The PDF couldn\'t be made. Use your browser\'s Print › Save as PDF instead.', 'recapkit' ) );
		}
		nocache_headers();
		$dompdf->stream( self::filename( $data ), array( 'Attachment' => true ) );
		exit;
	}

	/** The browser preview with a notice on top, for when no PDF can be made. */
	private static function fallback( array $data, $message ) {
		nocache_headers();
		$html = self::render_html( $data, true );
		$note = '<div style="font:14px/1.5 sans-serif;background:#fff8e5;border-bottom:1px solid #f0c33c;padding:12px 18px">' . esc_html( $message ) . '</div>';
		echo preg_replace( '/<body([^>]*)>/', '<body$1>' . $note, $html, 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes every value; the note is escaped above
		exit;
	}

	/**
	 * The report rendered by Dompdf (also used by the tests).
	 *
	 * @param array $data Report data.
	 * @return \RecapKit\Vendor\Dompdf\Dompdf
	 */
	public static function build( array $data ) {
		require_once RECAPKIT_PATH . 'vendor-prefixed/autoload.php';
		wp_raise_memory_limit( 'admin' );
		$uploads = wp_get_upload_dir();
		$fonts   = self::font_dir();

		$options = new \RecapKit\Vendor\Dompdf\Options();
		$options->set( 'defaultFont', 'DejaVu Sans' );
		$options->set( 'isHtml5ParserEnabled', true );
		$options->set( 'isFontSubsettingEnabled', true );
		$options->set( 'isPhpEnabled', false );
		$options->set( 'isJavascriptEnabled', false );
		$options->set( 'isRemoteEnabled', false );
		$options->set( 'chroot', array_values( array_filter( array( RECAPKIT_PATH, $uploads['basedir'] ?? '' ) ) ) );
		$options->set( 'tempDir', get_temp_dir() );
		$options->set( 'fontDir', $fonts );
		$options->set( 'fontCache', $fonts );
		$options->set( 'dpi', 96 );

		$dompdf = new \RecapKit\Vendor\Dompdf\Dompdf( $options );
		$dompdf->loadHtml( self::render_html( $data ), 'UTF-8' );
		$dompdf->setPaper( 'A4', 'portrait' );
		$dompdf->addInfo( 'Title', '' !== $data['title'] ? $data['title'] : $data['cover'] );
		$dompdf->addInfo( 'Author', $data['brand']['company'] );
		$dompdf->addInfo( 'Creator', 'RecapKit' );
		$dompdf->render();
		self::running_header_footer( $dompdf, $data );
		return $dompdf;
	}

	/** Header and footer on every page but the cover, and the draft watermark on every page. */
	private static function running_header_footer( $dompdf, array $data ) {
		$canvas  = $dompdf->getCanvas();
		$metrics = $dompdf->getFontMetrics();
		$regular = $metrics->getFont( 'Roboto' );
		$regular = $regular ? $regular : $metrics->getFont( 'DejaVu Sans' );
		$bold    = $metrics->getFont( 'Roboto', 'bold' );
		$bold    = $bold ? $bold : $metrics->getFont( 'DejaVu Sans', 'bold' );
		$w       = $canvas->get_width();
		$h       = $canvas->get_height();
		$x0      = 18 * 72 / 25.4;
		$x1      = $w - $x0;
		$grey    = array( 0.42, 0.45, 0.50 );
		$rule    = array( 0.88, 0.89, 0.91 );
		$accent  = array_map(
			static function ( $c ) {
				return $c / 255;
			},
			RecapKit_Render::rgb( $data['brand']['accent'] )
		);
		$left    = $data['cover'];
		$right   = '' !== $data['details']['client'] ? $data['details']['client'] : $data['details']['host'];
		$footer  = $data['brand']['footer'];
		$draft   = $data['draft'];
		$mark    = '' !== $data['mark'] ? $data['mark'] : __( 'DRAFT', 'recapkit' );
		/* translators: 1: page number, 2: number of pages */
		$page_of = __( '%1$d / %2$d', 'recapkit' );

		$canvas->page_script(
			static function ( $page, $count, $c ) use ( $metrics, $regular, $bold, $w, $h, $x0, $x1, $grey, $rule, $accent, $left, $right, $footer, $draft, $mark, $page_of ) {
				if ( $draft ) {
					$angle = deg2rad( 32 );
					$size  = min( 96, 0.75 * $w / cos( $angle ) / max( 1, $metrics->getTextWidth( $mark, $bold, 96 ) ) * 96 );
					$half  = $metrics->getTextWidth( $mark, $bold, $size ) / 2;
					$c->set_opacity( 0.08 );
					$c->text( $w / 2 - $half * cos( $angle ) + $size * 0.3 * sin( $angle ), $h / 2 + $half * sin( $angle ) - $size * 0.7 * cos( $angle ), $mark, $bold, $size, array( 0.75, 0.1, 0.1 ), 0, 2, -32 );
					$c->set_opacity( 1 );
				}
				if ( 1 === $page ) {
					return;
				}
				$fit = static function ( $text, $font, $size, $max ) use ( $metrics ) {
					while ( '' !== $text && $metrics->getTextWidth( $text, $font, $size ) > $max && mb_strlen( $text ) > 2 ) {
						$text = rtrim( mb_substr( $text, 0, -2 ) ) . '…';
					}
					return $text;
				};
				$c->filled_rectangle( $x0, 30, 14, 2.2, $accent );
				$c->text( $x0 + 20, 26.5, $fit( $left, $bold, 7, ( $x1 - $x0 ) * 0.5 ), $bold, 7, array( 0.07, 0.09, 0.15 ) );
				$r = $fit( $right, $regular, 7, ( $x1 - $x0 ) * 0.45 );
				$c->text( $x1 - $metrics->getTextWidth( $r, $regular, 7 ), 26.5, $r, $regular, 7, $grey );
				$y = $h - 36;
				$c->line( $x0, $y - 7, $x1, $y - 7, $rule, 0.6 );
				$c->text( $x0, $y, $fit( $footer, $regular, 6.8, ( $x1 - $x0 ) * 0.7 ), $regular, 6.8, $grey );
				$pg = sprintf( $page_of, $page, $count );
				$c->text( $x1 - $metrics->getTextWidth( $pg, $regular, 6.8 ), $y, $pg, $regular, 6.8, $grey );
			}
		);
	}

	/**
	 * The report's HTML.
	 *
	 * @param array $data Report data.
	 * @param bool  $web  For the browser: fonts and images by URL, pages drawn as sheets.
	 * @return string
	 */
	public static function render_html( array $data, $web = false ) {
		$images = array();
		foreach ( $data['images'] as $id ) {
			$box = self::image_box( $id, self::CONTENT_W, self::IMAGE_H, $web );
			if ( $box ) {
				$images[ $id ] = $box;
			}
		}
		$logo = $data['brand']['logo'] ? self::image_box( $data['brand']['logo'], 220, 64, $web, 'full' ) : null;
		ob_start();
		include RECAPKIT_PATH . 'templates/report.php';
		return (string) ob_get_clean();
	}

	/**
	 * An image attachment as [ src, w, h ], scaled down to fit; null when it can't be used.
	 *
	 * @param int    $id    Attachment ID.
	 * @param int    $max_w Largest width in px.
	 * @param int    $max_h Largest height in px.
	 * @param bool   $web   Use the URL instead of the file.
	 * @param string $size  Image size to use (large keeps PDFs small; the logo uses the original).
	 * @return array|null
	 */
	public static function image_box( $id, $max_w, $max_h, $web = false, $size = 'large' ) {
		$id = (int) $id;
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $id, $size );
		if ( ! $src || empty( $src[1] ) || empty( $src[2] ) ) {
			return null;
		}
		if ( $web ) {
			$file = $src[0];
		} else {
			$file = self::local_file( $id, $src[0] );
			if ( ! $file ) {
				return null;
			}
		}
		$scale = min( 1, $max_w / $src[1], $max_h / $src[2] );
		return array(
			'src' => $file,
			'w'   => (int) round( $src[1] * $scale ),
			'h'   => (int) round( $src[2] * $scale ),
		);
	}

	/** The file on disk for an attachment size's URL, inside uploads; null otherwise. */
	private static function local_file( $id, $url ) {
		$uploads = wp_get_upload_dir();
		$base    = wp_normalize_path( (string) realpath( $uploads['basedir'] ) );
		$file    = get_attached_file( $id );
		if ( $file && wp_basename( $file ) !== wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			$file = dirname( $file ) . '/' . wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ); // the intermediate size sits next to the original
		}
		$real = $file ? wp_normalize_path( (string) realpath( $file ) ) : '';
		return $real && $base && 0 === strpos( $real, $base . '/' ) && is_file( $real ) ? $real : null;
	}

	/** Where Dompdf keeps prepared fonts: uploads/recapkit-cache/fonts, or the temp folder. */
	private static function font_dir() {
		$uploads = wp_get_upload_dir();
		foreach ( array( ( $uploads['basedir'] ?? '' ) ? $uploads['basedir'] . '/recapkit-cache/fonts' : '', get_temp_dir() . 'recapkit-fonts' ) as $dir ) {
			if ( $dir && wp_mkdir_p( $dir ) && wp_is_writable( $dir ) ) {
				return wp_normalize_path( $dir );
			}
		}
		return wp_normalize_path( get_temp_dir() );
	}

	/** Download name: client-or-site-template-date.pdf, plain ASCII. */
	public static function filename( array $data ) {
		$parts = array( '' !== $data['details']['client'] ? $data['details']['client'] : $data['details']['host'], $data['template'] );
		$slug  = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( implode( ' ', array_filter( $parts ) ) ) ) ), '-' );
		$slug  = substr( '' !== $slug ? $slug : 'report-' . (int) $data['post_id'], 0, 80 );
		return $slug . '-' . ( $data['details']['date_raw'] ? $data['details']['date_raw'] : wp_date( 'Y-m-d' ) ) . '.pdf';
	}
}
