<?php
/**
 * BulCommerce → Fiscal receipts: the FluentCart sales and the receipt each one has, or has not.
 *
 * On the WooCommerce side the fiscal box sits on the order screen, where the merchant already is.
 * FluentCart's order screen is its own application and takes nothing from a plugin, so the same box
 * is offered here, one per sale - which is also what makes printing from the shop's own computer
 * possible at all, because in that mode the browser is what talks to the printer.
 *
 * Nothing about receipts is decided here. Each box is the plugin's own fiscal box and each button
 * goes to the same REST route the WooCommerce order screen uses, with the shop named in the request.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart\Admin;

use BulCommerce\Admin\AdminApp;
use BulCommerce\Fiscal\FiscalModule;
use BulCommerce\Fiscal\FiscalService;
use BulCommerce\Fiscal\FiscalSettings;
use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Nra\AuditSettings;
use BulCommerce\Orders\SaleOrder;
use BulCommerce\Store;
use BulCommerce\Vat\Money;

final class ReceiptsPage {

	public const SLUG = 'bulcom-fc-receipts';

	/** Sales on the screen, newest first, and how far back it looks. */
	private const ROWS = 50;
	private const DAYS = 60;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Fiscal receipts', 'bulcommerce' ), __( 'Fiscal receipts', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	public static function url(): string {
		return AdminApp::url( self::SLUG );
	}

	/** Whether this screen has anything to serve. */
	public static function available(): bool {
		return Store::has_fluent() && class_exists( '\FluentCart\App\Models\Order' );
	}

	/**
	 * The fiscal script, which is what sends a receipt to a printer on this computer.
	 *
	 * The module itself loads it on the WooCommerce order screen and on the settings screen; this
	 * screen needs the same script with the same words, so it asks the module for it.
	 *
	 * @param string $hook
	 */
	public function assets( $hook = '' ): void {
		if ( ! FiscalSettings::enabled() || ! str_contains( (string) $hook, self::SLUG ) ) {
			return;
		}
		( new FiscalModule() )->assets( 'bulcom-settings' );
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$orders = self::orders();
		AdminApp::open( self::SLUG );
		?>
		<div class="bulcom-card bulcom-card--flush" style="margin-top:0">
			<div class="bulcom-table-head">
				<div>
					<h2><?php esc_html_e( 'Fiscal receipts', 'bulcommerce' ); ?></h2>
					<?php if ( ! FiscalSettings::enabled() ) : ?>
						<p class="bulcom-alert" style="margin-top:6px"><?php esc_html_e( 'Fiscal receipts are switched off, so nothing is printed. Switch them on and name the device in the fiscal settings.', 'bulcommerce' ); ?></p>
					<?php else : ?>
						<p class="bulcom-muted" style="margin-top:3px"><?php echo esc_html( sprintf( /* translators: %d: days */ __( 'FluentCart sales of the last %d days whose payment you record with a fiscal receipt, and every sale that already has one. The buttons are the same as on a WooCommerce order: with printing from this computer, it is this computer that sends the receipt to the printer.', 'bulcommerce' ), self::DAYS ) ); ?></p>
					<?php endif; ?>
				</div>
				<div class="bulcom-toolbar__end">
					<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( \BulCommerce\Admin\SettingsPage::section_url( 'fiscal' ) ); ?>"><?php esc_html_e( 'Fiscal settings', 'bulcommerce' ); ?></a>
				</div>
			</div>
			<div class="bulcom-table-wrap">
				<table class="bulcom-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Order', 'bulcommerce' ); ?></th>
							<th><?php esc_html_e( 'Customer', 'bulcommerce' ); ?></th>
							<th><?php esc_html_e( 'Payment', 'bulcommerce' ); ?></th>
							<th class="num"><?php esc_html_e( 'Total', 'bulcommerce' ); ?></th>
							<th style="min-width:320px"><?php esc_html_e( 'Fiscal receipt', 'bulcommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $orders ) : ?>
							<tr><td colspan="5" class="bulcom-empty" style="text-align:center;padding:28px"><?php esc_html_e( 'No sale here needs a fiscal receipt.', 'bulcommerce' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $orders as $order ) : ?>
							<tr>
								<td>
									<?php if ( '' !== $order->edit_url() ) : ?>
										<a href="<?php echo esc_url( $order->edit_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
									<?php else : ?>
										#<?php echo esc_html( $order->get_order_number() ); ?>
									<?php endif; ?>
									<div class="bulcom-muted"><?php echo esc_html( $order->created_date() ); ?></div>
								</td>
								<td><?php echo esc_html( (string) ( $order->buyer_address()['name'] ?? '' ) ); ?></td>
								<td style="color:#475569"><?php echo esc_html( $order->get_payment_method_title() ); ?></td>
								<td class="num"><?php echo esc_html( Store::money( Money::to_minor( $order->get_total() ), $order->get_currency() ) ); ?></td>
								<td><?php FiscalModule::panel( $order ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="bulcom-table-foot">
				<span><?php echo esc_html( sprintf( /* translators: %d: sales */ _n( '%d sale', '%d sales', count( $orders ), 'bulcommerce' ), count( $orders ) ) ); ?></span>
			</div>
		</div>
		<?php
		AdminApp::close();
	}

	/**
	 * The sales worth showing: the ones whose payment the shop records with a fiscal receipt, and any
	 * that already have a receipt of their own, whatever they were paid with.
	 *
	 * @return SaleOrder[]
	 */
	public static function orders(): array {
		if ( ! self::available() ) {
			return array();
		}
		$rows = \FluentCart\App\Models\Order::query()
			->with( array( 'order_items', 'customer', 'billing_address', 'shipping_address' ) )
			->where( 'created_at', '>', gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS ) )
			->whereNotIn( 'status', array( 'draft' ) )
			->orderBy( 'created_at', 'desc' )
			->limit( self::ROWS * 2 )
			->get();
		$orders = array();
		foreach ( $rows as $row ) {
			$orders[] = new FluentOrder( $row );
		}
		// Everything the rows below read off each order, in one query: FluentCart answers getMeta()
		// with a query of its own every time, and this screen asks six questions per sale.
		FluentOrder::prime_many(
			$orders,
			array(
				FiscalService::RECEIPT_META,
				FiscalService::REVERSAL_META,
				FiscalService::PARTIAL_META,
				FiscalService::PENDING_META,
				FiscalService::UNRECORDED_META,
				\BulCommerce\Shipping\Delivery::ORDER_META,
			)
		);
		$out = array();
		foreach ( $orders as $order ) {
			if ( ! self::listed( $order ) ) {
				continue;
			}
			$out[] = $order;
			if ( count( $out ) >= self::ROWS ) {
				break;
			}
		}
		return $out;
	}

	/** Whether this sale belongs on the screen. */
	private static function listed( SaleOrder $order ): bool {
		if ( FiscalService::receipt( $order ) || FiscalService::pending( $order ) ) {
			return true; // it has a receipt, or one is waiting for its result: always shown
		}
		if ( ! $order->is_paid() && ! $order->has_status( 'completed' ) ) {
			return false; // nothing has been taken yet, so there is nothing to record
		}
		$codes = AuditSettings::for_order( $order );
		return (bool) $codes && 6 === (int) $codes['paym'];
	}
}
