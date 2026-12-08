<?php
/**
 * Demo mode: the shop tries everything out without spending a single document number.
 *
 * Every shop tests before it goes live - an order of its own, a courier label, an invoice - and
 * until now those test invoices were real invoices: they took numbers 1, 2, 3 of a series that by
 * law cannot be renumbered afterwards, went into the month's figures and into the audit file, and
 * had to be annulled with a protocol each. Merchants then asked how to delete them, and the honest
 * answer was that nothing can: art. 116 of the VAT Act does not allow a document to be deleted, and
 * a series that has given out a number is locked.
 *
 * So, while demo mode is on:
 *
 * - no document is issued at all. The automatic issuing says so on the order, once, and the buttons
 *   on the order screen are replaced by one that shows the paper;
 * - nothing is written anywhere: no number is taken, the series stays untouched and open, so the
 *   first real document can still start wherever the shop decides;
 * - a document can be looked at for a real order, drawn with the same template every real one goes
 *   through, with a "ДЕМО" mark across it and no number, so it can never be mistaken for one;
 * - the buyer is never offered a proforma, nothing is e-mailed and nothing is fiscalised: those all
 *   hang on a document being issued, and none is.
 *
 * It is a switch in the free edition on purpose. It protects the numbering, which is this plugin's
 * main promise, and the shop that needs it most is the one setting itself up for the first time.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Admin\AddonsPage;
use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Settings;
use BulCommerce\Store;

final class DemoMode {

	/** The switch, in Settings → Invoices and documents. */
	public const SETTING = 'demo_documents';

	/** Written once on an order whose document was not issued because of demo mode. */
	public const NOTE_META = '_bulcom_demo_note';

	public static function on(): bool {
		return Settings::yes( self::SETTING );
	}

	/** Its own screen, under the add-ons: everything about demo mode is set and read there. */
	public static function page_url(): string {
		return AddonsPage::settings_url( 'demo_mode' );
	}

	/** Why nothing was issued, for a screen or an exception. */
	public static function message(): string {
		return __( 'Demo mode is on, so no document was issued and no number was taken. Switch it off in BulCommerce → Settings → Invoices and documents before the first real sale.', 'bulcommerce' );
	}

	/** The one note an order gets when its document was not issued because of demo mode. */
	public static function order_note(): string {
		return __( '[BulCommerce] No document was issued: the shop is in demo mode. Nothing was numbered. Switch demo mode off before the first real sale and issue the document from this order.', 'bulcommerce' );
	}

	public function register(): void {
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_bulcom_demo_document', array( self::class, 'view' ) );
		add_action( 'bulcommerce_order_panel_documents', array( self::class, 'panel' ) );
	}

	/**
	 * A warning on every admin page while demo mode is on.
	 *
	 * It cannot be dismissed. A shop that forgets this switch is a shop taking real orders and
	 * documenting none of them, which is the one mistake this feature could cause.
	 */
	public static function notice(): void {
		if ( ! self::on() || ! Settings::documents_enabled() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'BulCommerce: demo mode is on - no documents are being issued.', 'bulcommerce' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Orders are taken as usual, but no invoice, sales document or credit note is issued and no number is taken. Open an order to see what its document would look like. Switch demo mode off before the first real sale.', 'bulcommerce' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Open demo mode', 'bulcommerce' ) . '</a></p></div>';
	}

	/**
	 * The link that shows what an order's document would look like.
	 *
	 * @param int|string $order_id
	 */
	public static function url( $order_id, string $type, string $shop = Store::WOO ): string {
		$url = admin_url( 'admin-post.php?action=bulcom_demo_document&order=' . (int) $order_id . '&type=' . rawurlencode( $type ) . '&shop=' . rawurlencode( $shop ) );
		// One nonce for the route rather than one per order: the order is typed in on the settings
		// screen as well (see form()), where its number is not known when the form is drawn.
		return wp_nonce_url( $url, 'bulcom_demo_document' );
	}

	/**
	 * What the order screen offers instead of the issuing buttons.
	 *
	 * @param mixed $order either shop's order object
	 */
	public static function panel( $order = null ): void {
		$sale = SaleOrders::of( $order );
		if ( ! self::on() || ! Settings::documents_enabled() || ! $sale ) {
			return;
		}
		$type = ( new DocumentService() )->sale_type_for( $sale ) ?? DocumentType::INVOICE;
		echo '<div class="bulcom-demo-document" style="margin-top:10px;padding-top:10px;border-top:1px solid #dcdcde">';
		echo '<p style="margin:0 0 6px"><strong>' . esc_html__( 'Demo mode', 'bulcommerce' ) . '</strong></p>';
		echo '<p class="description" style="margin:0 0 8px">' . esc_html__( 'No document is issued and no number is taken while demo mode is on. This opens the document this order would get, drawn with the real template and marked as a demo.', 'bulcommerce' ) . '</p>';
		printf(
			'<p><a class="button" href="%1$s" target="_blank" rel="noopener">%2$s</a></p>',
			esc_url( self::url( $sale->get_id(), $type, $sale->shop() ) ),
			esc_html__( 'See the document (demo)', 'bulcommerce' )
		);
		echo '</div>';
	}

	/**
	 * The same, from the settings screen: any order of either shop, by its number.
	 *
	 * The order screen is WooCommerce's. FluentCart's is its own application and takes nothing from a
	 * plugin, so a shop selling only through FluentCart would have had the switch and no way to see
	 * what it does. Here both shops are one field and a button.
	 */
	public static function form(): void {
		if ( ! self::on() || ! Settings::documents_enabled() ) {
			return;
		}
		?>
		<div class="bulcom-alert" style="margin:10px 0 0">
			<p style="margin:0 0 8px"><?php esc_html_e( 'See what a document would look like: enter the number of an order of yours and it is drawn with the real template, marked as a demo. Nothing is issued.', 'bulcommerce' ); ?></p>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:0">
				<input type="hidden" name="action" value="bulcom_demo_document">
				<?php wp_nonce_field( 'bulcom_demo_document' ); ?>
				<label><?php esc_html_e( 'Order №', 'bulcommerce' ); ?>
					<input type="text" name="order" style="width:140px" required>
				</label>
				<select name="type">
					<option value="<?php echo esc_attr( DocumentType::INVOICE ); ?>"><?php echo esc_html( DocumentType::title_bg( DocumentType::INVOICE ) ); ?></option>
					<option value="<?php echo esc_attr( DocumentType::RECEIPT ); ?>"><?php echo esc_html( DocumentType::title_bg( DocumentType::RECEIPT ) ); ?></option>
				</select>
				<?php if ( Store::both() ) : ?>
					<select name="shop">
						<option value="<?php echo esc_attr( Store::WOO ); ?>"><?php echo esc_html( Store::label( Store::WOO ) ); ?></option>
						<option value="<?php echo esc_attr( Store::FLUENT ); ?>"><?php echo esc_html( Store::label( Store::FLUENT ) ); ?></option>
					</select>
				<?php elseif ( ! Store::has_woo() ) : ?>
					<input type="hidden" name="shop" value="<?php echo esc_attr( Store::FLUENT ); ?>">
				<?php endif; ?>
				<button class="bulcom-btn bulcom-btn--small"><?php esc_html_e( 'See the document (demo)', 'bulcommerce' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Who may look at a demo document.
	 *
	 * Both capabilities, because they are not the same shop: 'edit_shop_orders' is WooCommerce's and
	 * nobody holds it on a shop selling only through FluentCart - where this form is the only way to
	 * see a demo document at all. 'manage_woocommerce' is what every screen of this plugin asks for,
	 * and the plugin grants it to whoever may manage a site that has no WooCommerce (see Plugin).
	 */
	public static function may_view(): bool {
		return current_user_can( 'edit_shop_orders' ) || current_user_can( \BulCommerce\Admin\AdminApp::CAPABILITY );
	}

	/** Draws the demo document of a real order. Admins only, through a nonce, and never written. */
	public static function view(): void {
		check_admin_referer( 'bulcom_demo_document' );
		$order_id = absint( $_GET['order'] ?? 0 );
		if ( ! self::may_view() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$shop  = Store::FLUENT === sanitize_key( wp_unslash( $_GET['shop'] ?? '' ) ) ? Store::FLUENT : Store::WOO;
		$asked = sanitize_key( wp_unslash( $_GET['type'] ?? '' ) );
		$typed = sanitize_text_field( wp_unslash( (string) ( $_GET['order'] ?? '' ) ) );
		$order = SaleOrders::find( $order_id, $shop );
		if ( ! $order && Store::FLUENT === $shop && '' !== $typed ) {
			// FluentCart calls an order by its own number, which is not its id: the merchant types what
			// they see on their screen, so what they see is looked up too.
			$order = self::fluent_by_number( $typed );
		}
		if ( ! self::on() || ! $order ) {
			wp_die( esc_html__( 'Order not found, or demo mode is off.', 'bulcommerce' ), '', array( 'response' => 404 ) );
		}
		$type = DocumentType::is_sale_record( $asked ) ? $asked : DocumentType::INVOICE;
		try {
			$document = ( new DocumentService() )->issue_sale_record( $order, $type );
		} catch ( \Throwable $e ) {
			// The real reasons a document would be refused - a missing seller name, an order whose lines
			// do not add up - are worth seeing here, because this is where the shop is testing.
			wp_die( esc_html( sprintf( /* translators: %s: the reason */ __( 'The document cannot be drawn for this order: %s', 'bulcommerce' ), $e->getMessage() ) ), '', array( 'response' => 409 ) );
		}
		$payload = $document->payload;
		$pdf_url = '';
		$toolbar = false;
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		include \BULCOMMERCE_DIR . 'templates/document.php';
		exit;
	}

	/** A FluentCart order by the number FluentCart shows for it. */
	private static function fluent_by_number( string $number ): ?SaleOrder {
		if ( ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return null;
		}
		$row = \FluentCart\App\Models\Order::query()->where( 'invoice_no', $number )->first();
		return is_object( $row ) ? SaleOrders::of( $row ) : null;
	}

	/**
	 * The document as it would be, never stored.
	 *
	 * Built at the one point where a real document is written (DocumentService::store), so every rule
	 * that shapes a document - the VAT notes, the EU regime, the Ordinance Н-18 block, the layout the
	 * shop has set - is the same one, and what the merchant sees here is what they would get.
	 *
	 * @param array<string,mixed> $payload
	 */
	public static function unsaved( SaleOrder $order, string $type, string $currency, int $net_minor, int $vat_minor, int $gross_minor, ?string $tax_event_date, array $payload ): Document {
		$payload['demo'] = true;
		$now             = function_exists( 'current_datetime' ) ? current_datetime()->format( 'Y-m-d H:i:s' ) : gmdate( 'Y-m-d H:i:s' );
		return Document::from_row(
			array(
				'id'             => 0,
				'doc_type'       => $type,
				'series'         => DocumentType::series( $type ),
				'number'         => 0,
				'order_id'       => $order->get_id(),
				'shop'           => $order->shop(),
				'refund_id'      => null,
				'related_id'     => null,
				'source_key'     => 'demo',
				'issued_at'      => $now,
				'tax_event_date' => $tax_event_date,
				'currency'       => $currency,
				'net_minor'      => $net_minor,
				'vat_minor'      => $vat_minor,
				'gross_minor'    => $gross_minor,
				'payload'        => (string) wp_json_encode( $payload ),
			)
		);
	}
}
