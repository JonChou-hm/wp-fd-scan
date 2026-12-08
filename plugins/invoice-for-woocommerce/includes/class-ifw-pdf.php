<?php
/**
 * PDF generation, storage and download.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders invoices with Dompdf in a locked-down configuration.
 */
class IFW_Pdf {

	/**
	 * Option value helper (returns a plain string).
	 *
	 * @param string $name Option name.
	 * @return string
	 */
	public static function opt( $name ) {
		$value = get_option( $name, '' );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Normalize the language key: '' for the main invoice, 'lang' for the second-language invoice (premium).
	 *
	 * @param string $lang Language key.
	 * @return string
	 */
	public static function lang( $lang ) {
		return 'lang' === $lang ? 'lang' : '';
	}

	/**
	 * Build the invoice HTML.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $lang  '' or 'lang'.
	 * @return string
	 */
	public static function html( $order, $lang = '' ) {
		$lang     = self::lang( $lang );
		$template = locate_template( array( 'invoice-for-woocommerce/invoice.php' ) );
		if ( ! $template ) {
			$template = IFW_DIR . 'templates/invoice.php';
		}
		$template = apply_filters( 'ifw_invoice_template', $template, $order, $lang );

		$suffix = 'lang' === $lang ? '_lang1' : '';

		// $opt( 'field_1' ) returns the label of the current invoice language.
		$opt = function ( $name ) use ( $suffix ) {
			if ( '' !== $suffix && 0 === strpos( $name, 'field_' ) ) {
				$name .= $suffix;
			}
			return IFW_Pdf::opt( $name );
		};

		// Amounts of the second-language invoice can be converted with an exchange rate.
		$rate  = (float) apply_filters( 'ifw_exchange_rate', 1.0, $order, $lang );
		$money = function ( $amount ) use ( $rate ) {
			if ( '' === (string) $amount ) {
				return '';
			}
			return ifw_format_amount( (float) $amount * ( $rate > 0 ? $rate : 1.0 ) );
		};

		$items    = IFW_Order::items( $order );
		$currency = $opt( 'field_52' );
		if ( '' === $currency ) {
			$currency = html_entity_decode( get_woocommerce_currency_symbol( $order->get_currency() ), ENT_QUOTES, 'UTF-8' );
		}
		$logo        = self::logo_data_uri( self::opt( 'lang' === $lang ? 'logo_invoice2' : 'logo_invoice1' ) );
		$vat_number  = IFW_Order::vat_number( $order );
		$vat_enabled = (bool) get_option( 'activate_all_VAT_fields' );
		$meta        = function ( $key ) use ( $order ) {
			$value = $order->get_meta( $key );
			return is_scalar( $value ) ? (string) $value : '';
		};
		// Footer: the main invoice keeps the text saved with the invoice data, the second language uses its own setting.
		$footer = 'lang' === $lang ? self::opt( 'field_48_lang1' ) : ( '' !== self::opt( 'field_48' ) ? $meta( 'ifv_get_footer_all_country' ) : '' );
		$footer = (string) apply_filters( 'ifw_invoice_footer', $footer, $order, $lang );

		ob_start();
		include $template;
		$html = (string) ob_get_clean();

		return (string) apply_filters( 'ifw_invoice_html', $html, $order, $lang );
	}

	/**
	 * Convert the logo URL to an embedded data URI, so Dompdf never has to fetch remote files.
	 *
	 * @param string $url Logo URL.
	 * @return string Data URI or empty string.
	 */
	public static function logo_data_uri( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		$cache_key = 'ifw_logo_' . md5( $url );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$data = '';
		$path = self::local_path_for_url( $url );
		if ( $path ) {
			$size = filesize( $path );
			if ( $size && $size <= 5 * MB_IN_BYTES ) {
				$data = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			}
		} elseif ( wp_http_validate_url( $url ) ) {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 10,
					'limit_response_size' => 5 * MB_IN_BYTES,
					'redirection'         => 2,
				)
			);
			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$data = (string) wp_remote_retrieve_body( $response );
			}
		}

		if ( '' === $data ) {
			return '';
		}
		$info    = @getimagesizefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$allowed = array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' );
		if ( ! $info || empty( $info['mime'] ) || ! in_array( $info['mime'], $allowed, true ) ) {
			return '';
		}
		$uri = 'data:' . $info['mime'] . ';base64,' . base64_encode( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		set_transient( $cache_key, $uri, DAY_IN_SECONDS );
		return $uri;
	}

	/**
	 * Map a URL from this site (uploads or wp-content) to a local file path.
	 *
	 * @param string $url URL.
	 * @return string Path or empty string.
	 */
	private static function local_path_for_url( $url ) {
		$strip  = function ( $u ) {
			return preg_replace( '#^https?://#i', '//', strtok( (string) $u, '?#' ) );
		};
		$upload = wp_upload_dir( null, false );
		$maps   = array(
			array( $upload['baseurl'], $upload['basedir'] ),
			array( content_url(), WP_CONTENT_DIR ),
		);
		$clean  = $strip( $url );
		foreach ( $maps as $map ) {
			$base_url = trailingslashit( $strip( $map[0] ) );
			if ( 0 !== strpos( $clean, $base_url ) ) {
				continue;
			}
			$relative = rawurldecode( substr( $clean, strlen( $base_url ) ) );
			$root     = realpath( $map[1] );
			$path     = realpath( trailingslashit( $map[1] ) . $relative );
			if ( $root && $path && 0 === strpos( $path, trailingslashit( $root ) ) && is_file( $path ) && is_readable( $path ) ) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * Load the bundled Dompdf.
	 *
	 * @return bool
	 */
	private static function load_dompdf() {
		$autoload = IFW_DIR . 'vendor/autoload.php';
		if ( file_exists( $autoload ) ) {
			require_once $autoload;
		}
		return class_exists( '\Dompdf\Dompdf' );
	}

	/**
	 * Render the invoice PDF.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $lang  '' or 'lang'.
	 * @return string|WP_Error PDF bytes.
	 */
	public static function render( $order, $lang = '' ) {
		if ( ! self::load_dompdf() ) {
			return new WP_Error( 'ifw_no_dompdf', __( 'The PDF library could not be loaded.', 'invoice-for-woocommerce' ) );
		}

		$font_cache = ifw_invoices_dir() . 'fonts/';
		if ( ! is_dir( $font_cache ) ) {
			wp_mkdir_p( $font_cache );
		}
		$dompdf_dir = IFW_DIR . 'vendor/dompdf/dompdf/';

		try {
			$options = new \Dompdf\Options();
			$options->set( 'isRemoteEnabled', false );
			$options->set( 'isPhpEnabled', false );
			$options->set( 'isJavascriptEnabled', false );
			$options->set( 'defaultFont', 'DejaVu Sans' );
			$options->set( 'tempDir', get_temp_dir() );
			if ( is_dir( $dompdf_dir . 'lib/fonts' ) ) {
				$options->set( 'fontDir', $dompdf_dir . 'lib/fonts' );
			}
			if ( is_dir( $font_cache ) && wp_is_writable( $font_cache ) ) {
				$options->set( 'fontCache', $font_cache );
			}
			$options->set( 'chroot', array( $dompdf_dir, $font_cache ) );
			if ( method_exists( $options, 'setAllowedProtocols' ) ) {
				$options->setAllowedProtocols( array( 'data://', 'file://' ) );
			}
			$options = apply_filters( 'ifw_dompdf_options', $options, $order );

			$dompdf = new \Dompdf\Dompdf( $options );
			$dompdf->loadHtml( self::html( $order, $lang ), 'UTF-8' );
			$dompdf->setPaper( apply_filters( 'ifw_paper_size', 'A4', $order ), 'portrait' );
			$dompdf->render();
			return (string) $dompdf->output();
		} catch ( \Throwable $e ) {
			wc_get_logger()->error( 'Invoice PDF error for order ' . $order->get_id() . ': ' . $e->getMessage(), array( 'source' => 'invoice-for-woocommerce' ) );
			return new WP_Error( 'ifw_pdf_error', __( 'The invoice PDF could not be generated. See WooCommerce > Status > Logs.', 'invoice-for-woocommerce' ) );
		}
	}

	/**
	 * Generate and store the invoice file for an activated invoice.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $lang  '' or 'lang'.
	 * @return true|WP_Error
	 */
	public static function store( $order, $lang = '' ) {
		$lang = self::lang( $lang );
		IFW_Install::protect_invoices_dir();
		$pdf = self::render( $order, $lang );
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		$path = invoice_for_woocommerce_get_invoice_path( $order, $lang );
		if ( ! $path || false === file_put_contents( $path, $pdf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'ifw_write_error', __( 'The invoice file could not be saved in wp-content/uploads/invoices.', 'invoice-for-woocommerce' ) );
		}
		do_action( 'ifw_invoice_stored', $order, $path, $lang );
		return true;
	}

	/**
	 * Delete the stored invoice file.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $lang  '' or 'lang'.
	 */
	public static function delete_file( $order, $lang = '' ) {
		$file = (string) $order->get_meta( 'lang' === $lang ? '_ifw_invoice_file_lang' : '_ifw_invoice_file' );
		if ( '' !== $file && basename( $file ) === $file && file_exists( ifw_invoices_dir() . $file ) ) {
			wp_delete_file( ifw_invoices_dir() . $file );
		}
	}

	/**
	 * Download file name, e.g. "0000000001.pdf" or "0000000001_lang.pdf".
	 *
	 * @param WC_Order $order Order.
	 * @param string   $lang  '' or 'lang'.
	 * @return string
	 */
	public static function filename( $order, $lang = '' ) {
		$number = IFW_Order::invoice_number( $order );
		$name   = sanitize_file_name( '' !== $number ? $number : 'untitled' );
		$name   = ( '' !== $name ? $name : 'invoice' ) . ( 'lang' === $lang ? '_lang' : '' );
		return apply_filters( 'ifw_invoice_filename', $name . '.pdf', $order, $lang );
	}

	/**
	 * Send the invoice to the browser and exit.
	 *
	 * @param WC_Order $order  Order.
	 * @param bool     $inline Show in the browser instead of downloading.
	 * @param string   $lang   '' or 'lang'.
	 */
	public static function stream( $order, $inline = false, $lang = '' ) {
		$lang = self::lang( $lang );
		$pdf  = self::render( $order, $lang );
		if ( is_wp_error( $pdf ) ) {
			wp_die( esc_html( $pdf->get_error_message() ), esc_html__( 'Invoice error', 'invoice-for-woocommerce' ), array( 'response' => 500 ) );
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . self::filename( $order, $lang ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF output.
		exit;
	}
}
