<?php
/**
 * Printable HTML view and PDF download of issued documents, for admins and
 * for the customer who owns the order (authorised by the order key).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Settings;
use BulCommerce\Support\Alerts;

final class Viewer {

	public function __construct(
		private ?DocumentRepository $repository = null,
		private ?DocumentService $service = null
	) {}

	/** Built on first use, so merely registering the module never constructs the document graph. */
	private function repository(): DocumentRepository {
		return $this->repository ??= new DocumentRepository();
	}

	private function service(): DocumentService {
		return $this->service ??= new DocumentService();
	}

	public function register(): void {
		add_action( 'admin_post_bulcom_view_document', array( $this, 'admin_view' ) );
		add_action( 'template_redirect', array( $this, 'customer_view' ) );
		// A proforma is created, so it is requested by POST with a nonce — never issued by opening a GET
		// link (which a mail scanner, a prefetch or a crawler could trip).
		add_action( 'admin_post_bulcom_proforma', array( $this, 'request_proforma' ) );
		add_action( 'admin_post_nopriv_bulcom_proforma', array( $this, 'request_proforma' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'account_links' ) );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'email_links' ), 20, 4 );
	}

	public static function admin_url( Document $document, string $format = 'html' ): string {
		$url = admin_url( 'admin-post.php?action=bulcom_view_document&id=' . $document->id . ( 'pdf' === $format ? '&format=pdf' : '' ) );
		return wp_nonce_url( $url, 'bulcom_view_document_' . $document->id );
	}

	/**
	 * Either shop's order object is accepted, because this is called from outside as well: the paid
	 * edition, a shop's own snippet, a theme. Taking only the abstraction would have broken every one
	 * of them that still hands over a WooCommerce order.
	 *
	 * @param \WC_Order|SaleOrder $order
	 */
	public static function customer_url( Document $document, $order, string $format = 'html' ): string {
		$order = SaleOrders::of( $order );
		if ( ! $order ) {
			return '';
		}
		$args = array(
			'bulcom-document' => $document->id,
			'key'          => $order->key(),
		);
		if ( 'pdf' === $format ) {
			$args['format'] = 'pdf';
		}
		$url = add_query_arg( $args, home_url( '/' ) );
		/**
		 * The customer link to a document. The paid "advanced document access" add-on rewrites it into a
		 * signed, expiring link.
		 *
		 * @param string    $url
		 * @param Document  $document
		 * @param SaleOrder $order the order, whichever shop took it
		 * @param string    $format html|pdf
		 */
		return (string) apply_filters( 'bulcommerce_document_url', $url, $document, $order, $format );
	}

	public function admin_view(): void {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'bulcom_view_document_' . $id );
		$document = $this->repository()->find( $id );
		if ( ! $document || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Document not found or access denied.', 'bulcommerce' ), 404 );
		}
		$this->deliver( $document, \BulCommerce\Orders\SaleOrders::for_document( $document ) );
	}

	public function customer_view(): void {
		if ( ! isset( $_GET['bulcom-document'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameters; access is checked separately.
			return;
		}
		$document = $this->repository()->find( absint( $_GET['bulcom-document'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameters; access is checked separately.
		// The order the document was issued for, in the shop it was issued in, and answered by that
		// shop's own secret for it - WooCommerce's order key or FluentCart's uuid. The shop is read
		// from the document rather than guessed, because an order id is each shop's own counting: one
		// shop's key must never open the other's document of the same number. SaleOrders::find() is
		// also what keeps a shop that has since dropped a cart from failing here instead of saying
		// "not found", which matters because this runs on template_redirect.
		$order = $document ? SaleOrders::for_document( $document ) : null;
		if ( ! $document || ! $order || ! $this->can_view( $order ) ) {
			// The owner of a registered order simply is not logged in yet: send them to log in and come
			// back, rather than telling a legitimate customer their own document does not exist.
			if ( $order && ! is_user_logged_in() && $order->user_id() > 0 && $this->key_matches( $order ) ) {
				// The current address as requested: add_query_arg() alone gives the full request path, so passing
				// it to home_url() on a site installed in a folder would double that folder (/shop/shop/…).
				$host = sanitize_text_field( wp_unslash( (string) ( $_SERVER['HTTP_HOST'] ?? wp_parse_url( home_url(), PHP_URL_HOST ) ) ) );
				$back = ( is_ssl() ? 'https://' : 'http://' ) . $host . add_query_arg( array() );
				wp_safe_redirect( wp_login_url( $back ) );
				exit;
			}
			// 404, not 403: do not reveal that a document exists to someone who may not see it.
			wp_die( esc_html__( 'Document not found or access denied.', 'bulcommerce' ), '', array( 'response' => 404 ) );
		}
		$this->deliver( $document, $order );
	}

	/** A customer requested a proforma: POST + nonce only, so a plain GET can never create one. */
	public function request_proforma(): void {
		$order_id = absint( $_POST['order_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked next.
		check_admin_referer( 'bulcom_proforma_' . $order_id );
		$order = \BulCommerce\Store::has_woo() ? wc_get_order( $order_id ) : null;
		$sale  = $order instanceof \WC_Order ? SaleOrders::of( $order ) : null;
		if ( ! $order instanceof \WC_Order || ! $sale || ! $this->can_view( $sale ) || ! $this->proforma_offered( $order ) ) {
			wp_die( esc_html__( 'Document not found or access denied.', 'bulcommerce' ), '', array( 'response' => 404 ) );
		}
		try {
			$document = $this->service()->issue_proforma( $order );
		} catch ( \Throwable $e ) {
			Alerts::raise( sprintf( /* translators: %s: error */ __( 'A customer requested a proforma invoice but it could not be issued: %s', 'bulcommerce' ), $e->getMessage() ), $order );
			wp_die( esc_html__( 'The proforma invoice cannot be generated right now. The store has been notified.', 'bulcommerce' ), '', array( 'response' => 503 ) );
		}
		wp_safe_redirect( self::customer_url( $document, SaleOrders::of( $order ) ) );
		exit;
	}

	private function proforma_offered( \WC_Order $order ): bool {
		$offered = Settings::documents_enabled() && ! DemoMode::on() && Settings::yes( 'customer_proforma' ) && 'off' !== Settings::get( 'customer_documents' ) && ! $order->is_paid() && $order->has_status( array( 'pending', 'on-hold' ) );
		/** Whether a customer proforma may be offered/issued. The paid "external invoicing" add-on turns it off. */
		return (bool) apply_filters( 'bulcommerce_proforma_offered', $offered, $order );
	}

	private function key_matches( SaleOrder $order ): bool {
		// Explicitly POST then GET, not $_REQUEST: depending on the host's request_order, $_REQUEST can
		// merge cookies (a cookie named "key" would override the real one) or omit POST entirely.
		// phpcs:ignore WordPress.Security.NonceVerification -- read-only view parameter; access is checked separately.
		$key = sanitize_text_field( wp_unslash( $_POST['key'] ?? $_GET['key'] ?? '' ) );
		return '' !== $key && '' !== $order->key() && hash_equals( $order->key(), $key );
	}

	/**
	 * May the current visitor open this order's customer documents? The shop admin always can. Otherwise
	 * it depends on the "Who can open a customer document link" setting: 'off' — no one; 'owner' — a
	 * registered order's own logged-in buyer (a guest order still by the order key); 'key' — anyone with
	 * the order key.
	 */
	private function can_view( SaleOrder $order ): bool {
		if ( current_user_can( 'edit_shop_orders' ) ) {
			return true;
		}
		/**
		 * The paid "advanced document access" add-on decides here (signed/expiring links, account-only).
		 * Return true/false to decide, or null to leave it to the free order-key rules below.
		 *
		 * @param bool|null $access
		 * @param SaleOrder $order the order, whichever shop took it
		 */
		$pro = apply_filters( 'bulcommerce_document_access', null, $order );
		if ( is_bool( $pro ) ) {
			return $pro;
		}
		$mode = Settings::get( 'customer_documents' );
		if ( ! Settings::documents_enabled() || 'off' === $mode || ! $this->key_matches( $order ) ) {
			return false;
		}
		if ( 'owner' === $mode && $order->user_id() > 0 ) {
			return is_user_logged_in() && get_current_user_id() === $order->user_id();
		}
		return true;
	}

	public function account_links( \WC_Order $native ): void {
		$order = SaleOrders::of( $native );
		if ( ! $order || ( ! self::links_shown( $order ) && ! current_user_can( 'edit_shop_orders' ) ) ) {
			return; // customer document links are turned off
		}
		$documents = $this->customer_documents( $order );
		$proforma  = $this->proforma_offered( $native ) && ! $this->repository()->find_by_source_key( 'proforma:' . $order->get_id() );
		if ( ! $documents && ! $proforma ) {
			return;
		}
		$annulled = $this->repository()->annulled_among( array_map( static fn( Document $d ) => $d->id, $documents ) );
		echo '<section class="bulcom-documents"><h2>' . esc_html__( 'Documents', 'bulcommerce' ) . '</h2><ul>';
		foreach ( $documents as $document ) {
			printf(
				'<li><a href="%1$s" target="_blank" rel="noopener">%2$s</a> · <a href="%3$s">PDF</a></li>',
				esc_url( self::customer_url( $document, $order ) ),
				esc_html( $this->customer_title( $document, $annulled ) ),
				esc_url( self::customer_url( $document, $order, 'pdf' ) )
			);
		}
		if ( $proforma ) {
			// A form (POST + nonce), not a link: opening a URL must never create a proforma.
			printf(
				'<li><form method="post" action="%1$s" style="display:inline">%2$s<input type="hidden" name="action" value="bulcom_proforma"><input type="hidden" name="order_id" value="%3$d"><input type="hidden" name="key" value="%4$s"><button type="submit" class="button" style="padding:0;border:0;background:none;color:inherit;text-decoration:underline;cursor:pointer">%5$s</button></form></li>',
				esc_url( admin_url( 'admin-post.php' ) ),
				wp_nonce_field( 'bulcom_proforma_' . $order->get_id(), '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress's own hidden field.
				(int) $order->get_id(),
				esc_attr( $order->key() ),
				esc_html__( 'Get a proforma invoice', 'bulcommerce' )
			);
		}
		echo '</ul></section>';
	}

	public function email_links( $order, $sent_to_admin, $plain_text, $email = null ): void {
		if ( ! $order instanceof \WC_Order || $sent_to_admin || ! Settings::yes( 'email_document_links' ) ) {
			return;
		}
		$sale = SaleOrders::of( $order );
		if ( ! $sale || ! self::links_shown( $sale ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is composed, title by title and URL by URL; escaping it again here would turn the "&" of a URL into "&amp;" in a plain-text e-mail.
		echo $this->customer_list( $sale, (bool) $plain_text );
	}

	/**
	 * The buyer's documents for one order, as a block to put in an e-mail.
	 *
	 * Both shops' e-mails say it the same way, because it is the same list of the same documents; what
	 * differs is only how each cart's e-mail is put together. Empty when there is nothing to list.
	 */
	public function customer_list( SaleOrder $order, bool $plain_text = false ): string {
		$documents = $this->customer_documents( $order );
		if ( ! $documents ) {
			return '';
		}
		$annulled = $this->repository()->annulled_among( array_map( static fn( Document $d ) => $d->id, $documents ) );
		if ( $plain_text ) {
			$out = "\n" . esc_html__( 'Documents', 'bulcommerce' ) . ":\n";
			foreach ( $documents as $document ) {
				$out .= esc_html( $this->customer_title( $document, $annulled ) ) . ': ' . esc_url_raw( self::customer_url( $document, $order ) ) . ' (PDF: ' . esc_url_raw( self::customer_url( $document, $order, 'pdf' ) ) . ")\n";
			}
			return $out;
		}
		$out = '<h2>' . esc_html__( 'Documents', 'bulcommerce' ) . '</h2><ul>';
		foreach ( $documents as $document ) {
			$out .= '<li><a href="' . esc_url( self::customer_url( $document, $order ) ) . '">' . esc_html( $this->customer_title( $document, $annulled ) ) . '</a> · <a href="' . esc_url( self::customer_url( $document, $order, 'pdf' ) ) . '">PDF</a></li>';
		}
		return $out . '</ul>';
	}

	/**
	 * Whether customer document links may be printed for this order at all (account page, e-mails).
	 * The paid "advanced document access" add-on also switches them off where they could never work,
	 * so a buyer is never sent a link that only 404s — and the order key is not mailed for nothing.
	 */
	/** @param \WC_Order|SaleOrder $order either shop's order, for the same reason customer_url() takes both */
	public static function links_shown( $order ): bool {
		$order = SaleOrders::of( $order );
		if ( ! $order ) {
			return false;
		}
		$shown = 'off' !== Settings::get( 'customer_documents' );
		/** @param bool $shown @param SaleOrder $order the order, whichever shop took it */
		return (bool) apply_filters( 'bulcommerce_document_links', $shown, $order );
	}

	/** @return Document[] */
	private function customer_documents( SaleOrder $order ): array {
		return $this->repository()->for_order( $order->get_id(), $order->shop() );
	}

	/** The document's name as the buyer sees it: an annulled one says so. */
	private function customer_title( Document $document, array $annulled ): string {
		return isset( $annulled[ $document->id ] )
			/* translators: 1: document title, 2: protocol number */
			? sprintf( __( '%1$s (annulled with protocol № %2$s)', 'bulcommerce' ), $document->title(), $annulled[ $document->id ] )
			: $document->title();
	}

	private function deliver( Document $document, ?\BulCommerce\Orders\SaleOrder $order ): void {
		if ( 'pdf' !== sanitize_key( wp_unslash( $_GET['format'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameters; access is checked separately.
			$this->render( $document, $order );
			return;
		}
		try {
			$pdf = ( new DocumentPdf() )->render( $document );
		} catch ( \Throwable $e ) {
			Alerts::raise( sprintf( /* translators: 1: document title, 2: error */ __( 'The PDF of %1$s could not be generated: %2$s', 'bulcommerce' ), $document->title(), $e->getMessage() ), $order );
			wp_die( esc_html__( 'The PDF cannot be generated right now; the printable page still works. The store has been notified.', 'bulcommerce' ), '', array( 'response' => 503 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . DocumentPdf::filename( $document ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF.
		exit;
	}

	private function render( Document $document, ?\BulCommerce\Orders\SaleOrder $order ): void {
		$native  = $order ? $order->native() : null;
		$pdf_url = is_admin() ? self::admin_url( $document, 'pdf' ) : ( $order ? self::customer_url( $document, $order, 'pdf' ) : '' );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		$payload = $document->payload;
		include BULCOMMERCE_DIR . 'templates/document.php';
		exit;
	}
}
