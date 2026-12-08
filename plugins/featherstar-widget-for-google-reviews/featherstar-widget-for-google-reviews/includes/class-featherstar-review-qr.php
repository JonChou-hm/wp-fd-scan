<?php
/**
 * A QR code to the shop's Google review page on WooCommerce packing slips (and, if the shop wants, invoices), printed
 * through the free "PDF Invoices & Packing Slips for WooCommerce" plugin. Customers scan it when they unpack the order.
 * Set on Featherstar → Review requests (after orders).
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Review_QR {

	const OPTION    = 'featherstar_review_qr';
	const DOCUMENTS = array( 'packing-slip', 'invoice' );
	const ACTION    = 'featherstar_review_qr';
	const TEST      = 'featherstar_review_qr_test';

	/** @var array PNG images by link, so bulk printing encodes each link once. */
	private static $png = array();

	public static function init() {
		add_action( 'wpo_wcpdf_after_order_details', array( __CLASS__, 'print_code' ), 10, 2 );
		add_action( 'wpo_wcpdf_custom_styles', array( __CLASS__, 'styles' ), 10, 1 );
		if ( is_admin() ) {
			add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
			add_action( 'admin_post_' . self::TEST, array( __CLASS__, 'send_test' ) );
		}
	}

	/** The documents that get the code. None until the shop chooses. */
	public static function documents() {
		$s = get_option( self::OPTION, array() );
		$d = is_array( $s ) && isset( $s['documents'] ) ? (array) $s['documents'] : array();
		return array_values( array_intersect( self::DOCUMENTS, $d ) );
	}

	/** Whether "PDF Invoices & Packing Slips for WooCommerce" is there to print the code. */
	public static function pdf_plugin_active() {
		return function_exists( 'WPO_WCPDF' );
	}

	/** Whether codes are being printed: switched on, the PDF plugin active, and a review link to point to. */
	public static function active() {
		return self::documents() && self::pdf_plugin_active() && '' !== Featherstar_Review_Requests::review_url();
	}

	/** The code for a link as PNG bytes, or ''. */
	public static function png( $url ) {
		if ( ! isset( self::$png[ $url ] ) ) {
			require_once FEATHERSTAR_DIR . 'includes/class-featherstar-qr.php';
			self::$png[ $url ] = Featherstar_QR::png( $url, 10 );
		}
		return self::$png[ $url ];
	}

	/** The shop's own text next to the code, or '' for the built-in one. */
	public static function custom_text() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) && isset( $s['text'] ) && is_string( $s['text'] ) ? $s['text'] : '';
	}

	/** The text next to the code: the shop's own, or the built-in one in a language of the built-in texts. */
	public static function text( $lang ) {
		$own = self::custom_text();
		if ( '' !== $own ) {
			return $own;
		}
		$lang = Featherstar_Review_Requests::lang( $lang );
		return Featherstar_Review_Requests::TEXTS[ $lang ]['qr'];
	}

	/**
	 * The code and its text, as a small table: both PDF engines of the plugin lay tables out the same way.
	 *
	 * @param string $png  PNG bytes.
	 * @param string $text Plain text.
	 */
	private static function html( $png, $text ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a data: URI, so the PDF engine needs no file or request.
		$src = 'data:image/png;base64,' . base64_encode( $png );
		return '<table class="featherstar-review-qr"><tr>'
			. '<td class="featherstar-review-qr-code" style="padding:0;vertical-align:middle"><img src="' . esc_attr( $src ) . '" alt="" width="95" height="95"></td>'
			. '<td class="featherstar-review-qr-text" style="padding:0 0 0 4mm;vertical-align:middle">' . esc_html( $text ) . '</td>'
			. '</tr></table>';
	}

	/**
	 * Under the order details of the chosen documents.
	 *
	 * @param string             $type  Document type: 'packing-slip', 'invoice', or one of the paid extension's.
	 * @param WC_Abstract_Order  $order The order.
	 */
	public static function print_code( $type, $order = null ) {
		if ( ! in_array( (string) $type, self::documents(), true ) ) {
			return;
		}
		$url = Featherstar_Review_Requests::review_url();
		$png = '' !== $url ? self::png( $url ) : '';
		if ( '' === $png ) {
			return;
		}
		$lang = is_a( $order, 'WC_Abstract_Order' ) ? Featherstar_Review_Requests::order_lang( $order ) : Featherstar_Review_Requests::lang( get_locale() );
		/**
		 * Filters the text printed next to the Google review QR code.
		 *
		 * @param string                 $text  The shop's own text, or the built-in one in the order's language.
		 * @param string                 $type  'packing-slip' or 'invoice'.
		 * @param WC_Abstract_Order|null $order The order.
		 */
		$text = (string) apply_filters( 'featherstar_review_qr_text', self::text( $lang ), $type, $order );
		echo self::html( $png, $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in html().
	}

	/**
	 * Styles for the code, added to the document's stylesheet (the plugin strips any tags).
	 *
	 * @param string $type Document type.
	 */
	public static function styles( $type ) {
		if ( ! in_array( (string) $type, self::documents(), true ) ) {
			return;
		}
		echo '.featherstar-review-qr{margin:5mm 0 0;border-collapse:collapse;page-break-inside:avoid}'
			. '.featherstar-review-qr td{border:0}'
			. '.featherstar-review-qr-code img{width:25mm;height:25mm}'
			. '.featherstar-review-qr-text{width:70mm}';
	}

	/** Saves the choice of documents and the shop's own text. */
	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( self::ACTION );
		$posted = isset( $_POST['documents'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['documents'] ) ) : array();
		$text   = isset( $_POST['text'] ) ? sanitize_text_field( wp_unslash( $_POST['text'] ) ) : '';
		$text   = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 200 ) : substr( $text, 0, 200 );
		update_option(
			self::OPTION,
			array(
				'documents' => array_values( array_intersect( self::DOCUMENTS, $posted ) ),
				'text'      => $text,
			),
			false
		);
		wp_safe_redirect( add_query_arg( 'featherstar_qr', 'saved', admin_url( 'admin.php?page=featherstar-review-requests' ) ) . '#featherstar-qr' );
		exit;
	}

	/**
	 * "Send a test to myself" for the code: an email to the admin's own address, never a customer's, with the code and
	 * its text as they are printed, so the shop sees them (and can scan the code) without printing a document.
	 */
	public static function send_test() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( self::TEST );
		$user = wp_get_current_user();
		$link = Featherstar_Review_Requests::review_url();
		$code = '' !== $link ? self::table( $link ) : '';
		$ok   = false;
		$said = '';
		if ( '' !== $code ) {
			$catch = static function ( $error ) use ( &$said ) {
				if ( is_wp_error( $error ) ) {
					$said = $error->get_error_message();
				}
			};
			add_action( 'wp_mail_failed', $catch );
			$ok = wp_mail(
				$user->user_email,
				/* translators: %s: the site's name */
				sprintf( __( 'Test: the Google review QR code of %s', 'featherstar-widget-for-google-reviews' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				self::test_html( $link, $code ),
				array( 'Content-Type: text/html; charset=UTF-8' )
			);
			remove_action( 'wp_mail_failed', $catch );
		}
		if ( ! $ok ) {
			Featherstar_Review_Requests::keep_test_failure( '' === $link ? 'link' : ( '' === $code ? '' : 'mail' ), $said );
		}
		wp_safe_redirect( add_query_arg( 'featherstar_qr', $ok ? 'sent' : 'failed', admin_url( 'admin.php?page=featherstar-review-requests' ) ) . '#featherstar-qr' );
		exit;
	}

	/**
	 * The code drawn as a table of black and white cells, for an email: no image at all. A data: image is not shown
	 * by mail programs, and an image embedded in the message arrives as a plain attachment, with a broken picture in
	 * the text, when the site's mail service drops its Content-ID (seen on a shop on 0.7.5). Returns '' when the link
	 * cannot be encoded.
	 *
	 * @param string $link The Google review link.
	 */
	private static function table( $link ) {
		require_once FEATHERSTAR_DIR . 'includes/class-featherstar-qr.php';
		$matrix = Featherstar_QR::matrix( $link );
		if ( ! is_array( $matrix ) || ! $matrix ) {
			return '';
		}
		// About 150 px across: 4 px a module up to 41 modules, 3 px above that.
		$n    = count( $matrix );
		$px   = $n > 41 ? 3 : 4;
		$rows = '';
		foreach ( array_values( $matrix ) as $y => $row ) {
			// The first row gives every column its width; the other cells stay bare, which keeps the email small
			// (mail programs cut a long message short).
			$size  = 0 === $y ? ' width="' . $px . '"' : '';
			$rows .= '<tr height="' . $px . '" style="height:' . $px . 'px">';
			foreach ( array_values( $row ) as $x => $on ) {
				// Short lines: a mail line may not be longer than 998 characters.
				$rows .= ( 0 === $x % 12 ? "\n" : '' ) . '<td' . $size . ( $on ? ' bgcolor="#000000"' : '' ) . '></td>';
			}
			$rows .= '</tr>';
		}
		// The white frame is the quiet zone a scanner needs around the code.
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="background:#ffffff;border-collapse:separate"><tr><td style="padding:' . ( 4 * $px ) . 'px">'
			. '<table role="img" aria-label="' . esc_attr__( 'QR code', 'featherstar-widget-for-google-reviews' ) . '" cellpadding="0" cellspacing="0" border="0" width="' . ( $n * $px ) . '" bgcolor="#ffffff" style="width:' . ( $n * $px ) . 'px;border-collapse:collapse;table-layout:fixed;font-size:0;line-height:0;background:#ffffff">'
			. $rows . '</table></td></tr></table>';
	}

	/**
	 * The test email: the code and its text in a frame, where the code leads, and whether it is being printed yet.
	 *
	 * @param string $link The Google review link.
	 * @param string $code The code, from table().
	 */
	private static function test_html( $link, $code ) {
		$docs = self::documents();
		if ( ! self::pdf_plugin_active() ) {
			$state = __( 'The code is printed by the free "PDF Invoices & Packing Slips for WooCommerce" plugin, which is not active on this site.', 'featherstar-widget-for-google-reviews' );
		} elseif ( ! $docs ) {
			$state = __( 'The code is not printed yet: tick packing slips or invoices under Featherstar → Review requests and save.', 'featherstar-widget-for-google-reviews' );
		} elseif ( 2 === count( $docs ) ) {
			$state = __( 'It is printed on your packing slips and invoices.', 'featherstar-widget-for-google-reviews' );
		} elseif ( 'invoice' === $docs[0] ) {
			$state = __( 'It is printed on your invoices.', 'featherstar-widget-for-google-reviews' );
		} else {
			$state = __( 'It is printed on your packing slips.', 'featherstar-widget-for-google-reviews' );
		}
		return '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#1d2327;max-width:560px">'
			. '<p>' . esc_html__( 'This is your Google review QR code with its text, as it is printed under the order details. Scan it with your phone to try it.', 'featherstar-widget-for-google-reviews' ) . '</p>'
			. '<table role="presentation" cellpadding="0" cellspacing="0" style="border:1px dashed #c3c4c7;border-radius:8px;margin:16px 0"><tr>'
			. '<td style="padding:8px;vertical-align:middle">' . $code . '</td>'
			. '<td style="padding:16px 16px 16px 4px;vertical-align:middle">' . esc_html( self::text( get_user_locale() ) ) . '</td>'
			. '</tr></table>'
			/* translators: %s: the Google review link */
			. '<p>' . sprintf( esc_html__( 'The code opens %s', 'featherstar-widget-for-google-reviews' ), '<a href="' . esc_url( $link ) . '">' . esc_html( $link ) . '</a>' ) . '</p>'
			. '<p>' . esc_html( $state ) . '</p>'
			. '<p style="font-size:13px;color:#646970">' . esc_html__( 'A test from Featherstar → Review requests on your site. Only you got this email.', 'featherstar-widget-for-google-reviews' ) . '</p>'
			. '</div>';
	}

	/**
	 * On Featherstar → Review requests: which documents get the code, and the code itself to try with a phone.
	 *
	 * @param string $link The Google review link, or ''.
	 */
	public static function section( $link ) {
		$docs = self::documents();
		echo '<div class="fs-qr-set">';
		echo '<h2 id="featherstar-qr">' . esc_html__( 'QR code on packing slips', 'featherstar-widget-for-google-reviews' ) . '</h2>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['featherstar_qr'] ) ? sanitize_key( wp_unslash( $_GET['featherstar_qr'] ) ) : '';
		if ( 'saved' === $done ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'featherstar-widget-for-google-reviews' ) . '</p></div>';
		} elseif ( 'sent' === $done ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Test email sent to your own address.', 'featherstar-widget-for-google-reviews' ) . '</p></div>';
		} elseif ( 'failed' === $done ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( Featherstar_Review_Requests::test_failure() ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Print a QR code to your Google review page on the documents in the parcel. Customers scan it with their phone when they unpack the order.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		if ( ! self::pdf_plugin_active() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The code is printed by the free "PDF Invoices & Packing Slips for WooCommerce" plugin, which is not active on this site.', 'featherstar-widget-for-google-reviews' );
			if ( current_user_can( 'install_plugins' ) ) {
				echo ' <a href="' . esc_url( admin_url( 'plugin-install.php?s=woocommerce-pdf-invoices-packing-slips&tab=search&type=term' ) ) . '">' . esc_html__( 'Find it in Plugins → Add New', 'featherstar-widget-for-google-reviews' ) . '</a>';
			}
			echo '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		$labels = array(
			'packing-slip' => __( 'On packing slips', 'featherstar-widget-for-google-reviews' ),
			'invoice'      => __( 'On invoices', 'featherstar-widget-for-google-reviews' ),
		);
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Documents with the QR code', 'featherstar-widget-for-google-reviews' ) . '</legend>';
		foreach ( $labels as $doc => $label ) {
			echo '<label style="margin-right:1.5em;white-space:nowrap"><input type="checkbox" name="documents[]" value="' . esc_attr( $doc ) . '"' . checked( in_array( $doc, $docs, true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset>';
		$builtin = Featherstar_Review_Requests::TEXTS[ Featherstar_Review_Requests::lang( get_user_locale() ) ]['qr'];
		echo '<p class="fs-field"><label for="featherstar-qr-text"><strong>' . esc_html__( 'Text next to the code', 'featherstar-widget-for-google-reviews' ) . '</strong></label>';
		echo '<input type="text" class="large-text" id="featherstar-qr-text" name="text" maxlength="200" value="' . esc_attr( self::custom_text() ) . '" placeholder="' . esc_attr( $builtin ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'Empty uses the built-in text, in the customer\'s language. Your own text is printed as you write it, for every customer.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		echo '<div class="fs-save">';
		submit_button( __( 'Save', 'featherstar-widget-for-google-reviews' ), 'primary', 'submit', false );
		echo '<button type="submit" class="button" form="featherstar-qr-test-form">' . esc_html__( 'Send a test to myself', 'featherstar-widget-for-google-reviews' ) . '</button>';
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'The test emails you the code with its saved text, as it is printed.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		echo '</form>';
		echo '<form id="featherstar-qr-test-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" hidden><input type="hidden" name="action" value="' . esc_attr( self::TEST ) . '">';
		wp_nonce_field( self::TEST );
		echo '</form></div>';
		$png = '' !== $link ? self::png( $link ) : '';
		if ( '' !== $png ) {
			echo '<div class="fs-qr-show"><p class="fs-sub">' . esc_html__( 'As printed under the order details. Scan it with your phone to try it:', 'featherstar-widget-for-google-reviews' ) . '</p>';
			echo '<div class="fs-paper">' . self::html( $png, self::text( get_user_locale() ) ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in html().
		}
	}
}
