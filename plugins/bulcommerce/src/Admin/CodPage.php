<?php
/**
 * BulCommerce → Cash on delivery: what the couriers owe, what was received,
 * parcels with a problem; mark amounts as received and export to CSV. Below it, what
 * the shop paid the couriers in a month for deliveries at its expense.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Shipping\CodLedger;
use BulCommerce\Shipping\ShippingCosts;
use BulCommerce\Store;

final class CodPage {

	public const SLUG = 'bulcom-cod';

	private const PER_PAGE = 25;

	public function __construct( private ?CodLedger $ledger = null ) {}

	/** Built on first use, so constructing the page (on every admin screen) never builds the ledger. */
	private function ledger(): CodLedger {
		return $this->ledger ??= new CodLedger();
	}

	private ?\BulCommerce\FluentCart\Cod $fluent = null;

	/**
	 * The same report for the FluentCart orders, on a shop that has FluentCart.
	 *
	 * A shop without it never builds this and never asks it anything: the screen is the WooCommerce
	 * report it has always been, down to the last query.
	 */
	private function fluent(): ?\BulCommerce\FluentCart\Cod {
		if ( ! Store::has_fluent() ) {
			return null;
		}
		return $this->fluent ??= new \BulCommerce\FluentCart\Cod();
	}

	/**
	 * The rows of both shops, newest first.
	 *
	 * @param \WC_Order[]|null               $orders      already loaded WooCommerce orders
	 * @param array<int,array<string,mixed>>|null $fluent_rows already read FluentCart rows, unfiltered
	 * @return array<int,array<string,mixed>>
	 */
	private function all_rows( string $filter, string $search, ?array $orders = null, ?array $fluent_rows = null ): array {
		$rows   = $this->ledger()->rows( $filter, $search, $orders );
		$fluent = $this->fluent();
		if ( ! $fluent ) {
			return $rows;
		}
		$rows = array_merge( $rows, null === $fluent_rows ? $fluent->rows( $filter, $search ) : \BulCommerce\FluentCart\Cod::filter( $fluent_rows, $filter, $search ) );
		usort( $rows, static fn( array $a, array $b ): int => ( $b['ts'] ?? 0 ) <=> ( $a['ts'] ?? 0 ) );
		return $rows;
	}

	/**
	 * Two shops' figures as one.
	 *
	 * The sums add up; the average time to payout is worked out again over both shops' payouts
	 * together, because the average of two averages is a different number.
	 *
	 * @param array<string,mixed> $a
	 * @param array<string,mixed> $b
	 * @return array<string,mixed>
	 */
	public static function merge_summary( array $a, array $b ): array {
		foreach ( array( 'due', 'due_orders', 'collected_month', 'collected_month_orders', 'problems', 'transit', 'collected', 'other_currency' ) as $key ) {
			$a[ $key ] = (int) ( $a[ $key ] ?? 0 ) + (int) ( $b[ $key ] ?? 0 );
		}
		$days           = array_merge( (array) ( $a['payout_days'] ?? array() ), (array) ( $b['payout_days'] ?? array() ) );
		$a['payout_days'] = $days;
		$a['avg_days']    = $days ? round( array_sum( $days ) / count( $days ), 1 ) : null;
		return $a;
	}

	/**
	 * The orders of a bulk action, told apart by the shop each belongs to.
	 *
	 * An order id is a shop's own counting and the same number exists in both, so a FluentCart row
	 * carries its shop in the value of its own checkbox. A WooCommerce row is a bare number, exactly
	 * as it was before there was a second shop.
	 *
	 * @param array<int|string,mixed> $posted
	 * @return array{woo:int[],fluent:int[]}
	 */
	public static function split_ids( array $posted ): array {
		$out = array( 'woo' => array(), 'fluent' => array() );
		foreach ( $posted as $value ) {
			$value = trim( (string) ( is_scalar( $value ) ? $value : '' ) );
			$where = str_starts_with( $value, Store::FLUENT . ':' ) ? 'fluent' : 'woo';
			$id    = absint( 'fluent' === $where ? substr( $value, strlen( Store::FLUENT ) + 1 ) : $value );
			if ( $id > 0 ) {
				$out[ $where ][] = $id;
			}
		}
		return $out;
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_bulcom_cod_settle', array( $this, 'settle' ) );
		add_action( 'admin_post_bulcom_cod_export', array( $this, 'export' ) );
		add_action( 'admin_post_bulcom_shipping_costs_export', array( $this, 'export_costs' ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Cash on delivery', 'bulcommerce' ), __( 'Cash on delivery', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/** @return array<string,string> */
	private static function filters(): array {
		return array(
			'all'                  => __( 'All', 'bulcommerce' ),
			CodLedger::DUE        => __( 'Due', 'bulcommerce' ),
			CodLedger::COLLECTED  => __( 'Collected', 'bulcommerce' ),
			CodLedger::IN_TRANSIT => __( 'In transit', 'bulcommerce' ),
			CodLedger::PROBLEM    => __( 'Problems', 'bulcommerce' ),
		);
	}

	private static function filter_from( array $source ): string {
		$filter = sanitize_key( (string) ( $source['filter'] ?? 'all' ) );
		return array_key_exists( $filter, self::filters() ) ? $filter : 'all';
	}

	public function settle(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_cod_settle' );
		$ids     = self::split_ids( (array) wp_unslash( $_POST['orders'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is read as an id and a shop in split_ids().
		$settled = 'undo' !== sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		if ( ! $ids['woo'] && ! $ids['fluent'] ) {
			AdminApp::notice( 'error', __( 'Select at least one order.', 'bulcommerce' ) );
		} else {
			$changed = $ids['woo'] ? $this->ledger()->settle( $ids['woo'], $settled ) : 0;
			if ( $ids['fluent'] && $this->fluent() ) {
				$changed += $this->fluent()->settle( $ids['fluent'], $settled );
			}
			AdminApp::notice(
				'success',
				$settled
					/* translators: %d: orders */
					? sprintf( _n( '%d order marked as received from the courier.', '%d orders marked as received from the courier.', $changed, 'bulcommerce' ), $changed )
					/* translators: %d: orders */
					: sprintf( _n( '%d order marked as not yet received.', '%d orders marked as not yet received.', $changed, 'bulcommerce' ), $changed )
			);
		}
		wp_safe_redirect(
			AdminApp::url(
				self::SLUG,
				array_filter(
					array(
						'filter' => self::filter_from( wp_unslash( $_POST ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in filter_from().
						's'      => sanitize_text_field( wp_unslash( $_POST['s'] ?? '' ) ),
					)
				)
			)
		);
		exit;
	}

	/** CSV of the report (UTF-8 with BOM, ";" separated, for Excel). */
	public function export(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_cod_export' );
		$rows = $this->all_rows( self::filter_from( wp_unslash( $_GET ) ), sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in filter_from().
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nalozhen-platezh-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$csv = "\xEF\xBB\xBF" . self::csv_line( array( __( 'Order', 'bulcommerce' ), __( 'Date', 'bulcommerce' ), __( 'Customer', 'bulcommerce' ), __( 'Courier', 'bulcommerce' ), __( 'Waybill', 'bulcommerce' ), __( 'COD amount', 'bulcommerce' ), __( 'Currency', 'bulcommerce' ), __( 'Status', 'bulcommerce' ) ) );
		foreach ( $rows as $row ) {
			$csv .= self::csv_line( array( $row['number'], $row['created'], $row['client'], $row['courier'], $row['waybill'], number_format( $row['amount'] / 100, 2, ',', '' ), $row['currency'] ?? \BulCommerce\Store::currency(), CodLedger::status_label( $row['status'] ) ) );
		}
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
		exit;
	}

	/** The month asked for ("2026-09"), or the current one. @return array{int,int} */
	private static function month_from( array $source ): array {
		$value = sanitize_text_field( (string) ( $source['month'] ?? '' ) );
		if ( preg_match( '/^(\d{4})-(\d{2})$/', $value, $m ) && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
			return array( (int) $m[1], (int) $m[2] );
		}
		return array( (int) wp_date( 'Y' ), (int) wp_date( 'n' ) );
	}

	/** CSV of the month's deliveries at the shop's expense. */
	public function export_costs(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_shipping_costs_export' );
		[ $year, $month ] = self::month_from( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in month_from().
		$report           = ( new ShippingCosts() )->month( $year, $month );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="dostavki-za-nasha-smetka-' . sprintf( '%04d-%02d', $year, $month ) . '.csv"' );
		$money = static fn( ?int $minor ): string => null === $minor ? '' : number_format( $minor / 100, 2, ',', '' );
		$csv   = "\xEF\xBB\xBF" . self::csv_line( array( __( 'Order', 'bulcommerce' ), __( 'Waybill date', 'bulcommerce' ), __( 'Courier', 'bulcommerce' ), __( 'Waybill', 'bulcommerce' ), __( 'Courier price', 'bulcommerce' ), __( 'Charged to the buyer', 'bulcommerce' ), __( 'Free delivery', 'bulcommerce' ), __( 'Currency', 'bulcommerce' ) ) );
		foreach ( $report['rows'] as $row ) {
			$csv .= self::csv_line( array( $row['number'], $row['date'], $row['courier'], $row['waybill'], $money( $row['cost'] ), $money( $row['charged'] ), $row['free'] ? __( 'yes', 'bulcommerce' ) : __( 'no', 'bulcommerce' ), \BulCommerce\Store::currency() ) );
		}
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
		exit;
	}

	/** Deliveries the shop paid the couriers for in a month. */
	private function render_costs(): void {
		[ $year, $month ] = self::month_from( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- view parameter, sanitised in month_from().
		$report           = ( new ShippingCosts() )->month( $year, $month );
		$totals           = $report['totals'];
		$current          = new \DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ), wp_timezone() );
		// The month arrows stay on this report: without the view the next month would answer on the
		// other one, and the anchor is gone now that the two do not share a page.
		$link             = static fn( \DateTimeImmutable $when ): string => AdminApp::url( self::SLUG, array( 'view' => 'costs', 'month' => $when->format( 'Y-m' ) ) );
		$is_now           = $current->format( 'Y-m' ) === wp_date( 'Y-m' );
		?>
		<section class="bulcom-card bulcom-card--flush" style="margin-top:0" id="bulcom-costs">
			<div class="bulcom-table-head">
				<div>
					<h2><?php esc_html_e( 'Deliveries at our expense', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted" style="margin-top:3px"><?php esc_html_e( 'Waybills of the month whose courier fee the shop pays: free deliveries and deliveries charged in the order. The courier price is the one the courier gave when the waybill was made.', 'bulcommerce' ); ?></p>
				</div>
				<div class="bulcom-seg-group">
					<a class="bulcom-seg" href="<?php echo esc_url( $link( $current->modify( '-1 month' ) ) ); ?>" aria-label="<?php esc_attr_e( 'Previous month', 'bulcommerce' ); ?>">←</a>
					<span class="bulcom-seg is-active"><?php echo esc_html( wp_date( 'F Y', $current->getTimestamp() ) ); ?></span>
					<?php if ( ! $is_now ) : ?>
						<a class="bulcom-seg" href="<?php echo esc_url( $link( $current->modify( '+1 month' ) ) ); ?>" aria-label="<?php esc_attr_e( 'Next month', 'bulcommerce' ); ?>">→</a>
					<?php endif; ?>
				</div>
				<div class="bulcom-toolbar__end">
					<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'bulcom_shipping_costs_export', 'month' => $current->format( 'Y-m' ) ), admin_url( 'admin-post.php' ) ), 'bulcom_shipping_costs_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'bulcommerce' ); ?></a>
				</div>
			</div>
			<div class="bulcom-grid bulcom-grid--kpi" style="margin:0;padding:12px 16px">
				<div class="bulcom-kpi bulcom-kpi--blue">
					<div class="bulcom-kpi__label"><?php esc_html_e( 'Paid to the couriers', 'bulcommerce' ); ?></div>
					<div class="bulcom-kpi__value"><?php echo esc_html( AdminApp::money( $totals['cost'] ) ); ?></div>
					<div class="bulcom-kpi__note"><?php echo esc_html( sprintf( /* translators: %d: waybills */ _n( '%d waybill', '%d waybills', $totals['count'], 'bulcommerce' ), $totals['count'] ) ); ?></div>
				</div>
				<div class="bulcom-kpi">
					<div class="bulcom-kpi__label"><?php esc_html_e( 'Of which free deliveries', 'bulcommerce' ); ?></div>
					<div class="bulcom-kpi__value"><?php echo esc_html( AdminApp::money( $totals['free_cost'] ) ); ?></div>
					<div class="bulcom-kpi__note"><?php echo esc_html( sprintf( /* translators: %d: orders */ _n( '%d order', '%d orders', $totals['free_count'], 'bulcommerce' ), $totals['free_count'] ) ); ?></div>
				</div>
				<div class="bulcom-kpi">
					<div class="bulcom-kpi__label"><?php esc_html_e( 'Charged to buyers for delivery', 'bulcommerce' ); ?></div>
					<div class="bulcom-kpi__value"><?php echo esc_html( AdminApp::money( $totals['charged'] ) ); ?></div>
					<div class="bulcom-kpi__note"><?php esc_html_e( 'in the same orders', 'bulcommerce' ); ?></div>
				</div>
				<div class="bulcom-kpi<?php echo $totals['difference'] < 0 ? ' bulcom-kpi--red' : ''; ?>">
					<div class="bulcom-kpi__label"><?php esc_html_e( 'Difference', 'bulcommerce' ); ?></div>
					<div class="bulcom-kpi__value"><?php echo esc_html( ( $totals['difference'] < 0 ? '-' : '' ) . AdminApp::money( abs( $totals['difference'] ) ) ); ?></div>
					<div class="bulcom-kpi__note"><?php esc_html_e( 'charged less paid; below zero is the cost to the shop', 'bulcommerce' ); ?></div>
				</div>
			</div>
			<?php if ( $totals['truncated'] ) : ?>
				<p class="bulcom-muted" style="margin:0 16px 10px;color:#b32d2e"><?php esc_html_e( 'The month has more orders with waybills than the report reads at once: the oldest are not included.', 'bulcommerce' ); ?></p>
			<?php endif; ?>
			<?php if ( $totals['other_currency'] ) : ?>
				<p class="bulcom-muted" style="margin:0 16px 10px"><?php echo esc_html( sprintf( /* translators: %d: waybills */ _n( '%d waybill is in another currency than the store\'s (e.g. in leva before the euro) and is not in the sums.', '%d waybills are in another currency than the store\'s (e.g. in leva before the euro) and are not in the sums.', $totals['other_currency'], 'bulcommerce' ), $totals['other_currency'] ) ); ?></p>
			<?php endif; ?>
			<?php if ( $totals['unpriced'] ) : ?>
				<p class="bulcom-muted" style="margin:0 16px 10px"><?php echo esc_html( sprintf( /* translators: %d: waybills */ _n( '%d waybill has no courier price (added by its number, made in the courier\'s system): it is not in the sums.', '%d waybills have no courier price (added by their number, made in the courier\'s system): they are not in the sums.', $totals['unpriced'], 'bulcommerce' ), $totals['unpriced'] ) ); ?></p>
			<?php endif; ?>
			<div class="bulcom-table-wrap">
				<table class="bulcom-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Order', 'bulcommerce' ); ?></th>
							<th><?php esc_html_e( 'Courier', 'bulcommerce' ); ?></th>
							<th><?php esc_html_e( 'Waybill', 'bulcommerce' ); ?></th>
							<th class="num"><?php esc_html_e( 'Courier price', 'bulcommerce' ); ?></th>
							<th class="num"><?php esc_html_e( 'Charged to the buyer', 'bulcommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $report['rows'] ) : ?>
							<tr><td colspan="5" class="bulcom-empty" style="text-align:center;padding:28px"><?php esc_html_e( 'No waybills at the shop\'s expense this month.', 'bulcommerce' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $report['rows'] as $row ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( $row['url'] ); ?>">#<?php echo esc_html( $row['number'] ); ?></a><div class="bulcom-muted"><?php echo esc_html( Store::both() ? $row['date'] . ' · ' . Store::label( (string) ( $row['shop'] ?? Store::WOO ) ) : $row['date'] ); ?></div></td>
								<td style="color:#475569"><?php echo esc_html( $row['courier'] ); ?></td>
								<td class="bulcom-muted"><?php echo esc_html( $row['waybill'] ); ?></td>
								<td class="num"><?php echo esc_html( null === $row['cost'] ? '-' : AdminApp::money( $row['cost'] ) ); ?></td>
								<td class="num"><?php echo $row['free'] ? '<span class="bulcom-status bulcom-status--collected">' . esc_html__( 'free', 'bulcommerce' ) . '</span>' : esc_html( AdminApp::money( $row['charged'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/** @param array<int,string> $fields */
	public static function csv_line( array $fields ): string {
		return implode(
			';',
			array_map(
				static function ( $field ): string {
					$field = (string) $field;
					// A formula is kept from running; a negative amount ("-6,00") stays a number.
					if ( preg_match( '/^[=+\-@\t\r]/', $field ) && ! preg_match( '/^-\d+(,\d+)?$/', $field ) ) {
						$field = "'" . $field; // spreadsheet formula injection
					}
					return '"' . str_replace( '"', '""', $field ) . '"';
				},
				$fields
			)
		) . "\r\n";
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		// Two reports live on this screen, and the second one used to begin under a table of 25 rows
		// and its pager: merchants wrote in saying they had not known it was there. One at a time
		// now, with both named at the top.
		$view    = 'costs' === sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ) ? 'costs' : 'cod'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter.
		$filter  = self::filter_from( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- view parameters, sanitised in filter_from().
		$search  = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter.
		$paged   = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter.
		// The figures over every cash-on-delivery order: the amount due is on the switch at the top,
		// so it is worked out whichever report is open.
		$orders      = $this->ledger()->orders();
		$summary     = $this->ledger()->summary( null, $orders );
		$fluent      = $this->fluent();
		$fluent_rows = $fluent ? $fluent->rows() : null;
		if ( $fluent ) {
			$summary = self::merge_summary( $summary, $fluent->summary( null, $fluent_rows ) );
		}

		AdminApp::open( self::SLUG );
		?>
		<div class="bulcom-toolbar" style="margin-bottom:12px">
			<div class="bulcom-seg-group">
				<a class="bulcom-seg<?php echo 'cod' === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( AdminApp::url( self::SLUG ) ); ?>">
					<?php esc_html_e( 'Cash on delivery', 'bulcommerce' ); ?>
					<small><?php echo esc_html( AdminApp::money( $summary['due'] ) ); ?></small>
				</a>
				<a class="bulcom-seg<?php echo 'costs' === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'view' => 'costs' ) ) ); ?>">
					<?php esc_html_e( 'Deliveries at our expense', 'bulcommerce' ); ?>
				</a>
			</div>
		</div>
		<?php
		if ( 'costs' === $view ) {
			$this->render_costs();
			AdminApp::close();
			return;
		}
		// Only now, for the report that is actually drawn: the rows of a year of orders are not built
		// for a screen that shows the other report.
		$rows    = $this->all_rows( $filter, $search, $orders, $fluent_rows );
		$pages   = max( 1, (int) ceil( count( $rows ) / self::PER_PAGE ) );
		$paged   = min( $paged, $pages );
		$shown   = array_slice( $rows, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );
		// Summed in the store's currency: leva of orders before the euro at the fixed rate. Each row
		// carries that figure already, from the shop that built it.
		$due_sum = array_sum( array_map( static fn( $r ) => CodLedger::DUE === $r['status'] ? (int) ( $r['sum'] ?? 0 ) : 0, $rows ) );
		// Which shop a row is in is worth saying only on a shop that has both.
		$both    = Store::both();
		?>
		<div class="bulcom-grid bulcom-grid--kpi" style="margin-top:0">
			<div class="bulcom-kpi bulcom-kpi--blue">
				<div class="bulcom-kpi__label"><?php esc_html_e( 'Due from couriers', 'bulcommerce' ); ?></div>
				<div class="bulcom-kpi__value"><?php echo esc_html( AdminApp::money( $summary['due'] ) ); ?></div>
				<div class="bulcom-kpi__note"><?php echo esc_html( sprintf( /* translators: %d: orders */ _n( '%d order', '%d orders', $summary['due_orders'], 'bulcommerce' ), $summary['due_orders'] ) ); ?></div>
			</div>
			<div class="bulcom-kpi">
				<div class="bulcom-kpi__label"><?php esc_html_e( 'Received this month', 'bulcommerce' ); ?></div>
				<div class="bulcom-kpi__value"><?php echo esc_html( AdminApp::money( $summary['collected_month'] ) ); ?></div>
				<div class="bulcom-kpi__note"><?php echo esc_html( sprintf( /* translators: %d: orders */ _n( '%d order', '%d orders', $summary['collected_month_orders'], 'bulcommerce' ), $summary['collected_month_orders'] ) ); ?></div>
			</div>
			<div class="bulcom-kpi<?php echo $summary['problems'] ? ' bulcom-kpi--red' : ''; ?>">
				<div class="bulcom-kpi__label"><?php esc_html_e( 'With a problem', 'bulcommerce' ); ?></div>
				<div class="bulcom-kpi__value"><?php echo esc_html( number_format_i18n( $summary['problems'] ) ); ?></div>
				<div class="bulcom-kpi__note"><?php esc_html_e( 'returned or lost parcels', 'bulcommerce' ); ?></div>
			</div>
			<div class="bulcom-kpi">
				<div class="bulcom-kpi__label"><?php esc_html_e( 'Average time to payout', 'bulcommerce' ); ?></div>
				<div class="bulcom-kpi__value"><?php echo esc_html( null === $summary['avg_days'] ? '-' : sprintf( /* translators: %s: days */ __( '%s days', 'bulcommerce' ), number_format_i18n( $summary['avg_days'], 1 ) ) ); ?></div>
				<div class="bulcom-kpi__note"><?php esc_html_e( 'from waybill to payout, last 30 days', 'bulcommerce' ); ?></div>
			</div>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-card bulcom-card--flush" style="margin-top:12px" data-bulcom-bulk>
			<?php wp_nonce_field( 'bulcom_cod_settle' ); ?>
			<input type="hidden" name="action" value="bulcom_cod_settle">
			<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
			<input type="hidden" name="s" value="<?php echo esc_attr( $search ); ?>">
			<div class="bulcom-table-head">
				<div>
					<h2><?php esc_html_e( 'Cash on delivery report', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted" style="margin-top:3px"><?php echo esc_html( sprintf( /* translators: %d: days */ __( 'Orders paid on delivery and sent with a waybill in the last %d days. Mark an amount as received once the courier has paid it out.', 'bulcommerce' ), CodLedger::DAYS ) ); ?></p>
					<?php if ( $this->ledger()->truncated || ( $fluent && $fluent->truncated ) ) : ?>
						<p class="bulcom-alert" style="margin-top:6px"><?php esc_html_e( 'Only the newest orders are listed: older cash-on-delivery orders are not in this report.', 'bulcommerce' ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $summary['other_currency'] ) ) : ?>
						<p class="bulcom-muted" style="margin-top:6px"><?php echo esc_html( sprintf( /* translators: %d: orders */ _n( '%d order in another currency is listed but not added to the sums.', '%d orders in another currency are listed but not added to the sums.', $summary['other_currency'], 'bulcommerce' ), $summary['other_currency'] ) ); ?></p>
					<?php endif; ?>
				</div>
				<div class="bulcom-seg-group">
					<?php foreach ( self::filters() as $key => $label ) : ?>
						<a class="bulcom-seg<?php echo $key === $filter ? ' is-active' : ''; ?>" href="<?php echo esc_url( AdminApp::url( self::SLUG, array_filter( array( 'filter' => 'all' === $key ? '' : $key, 's' => $search ) ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
				<div class="bulcom-toolbar__end">
					<input type="search" name="s_view" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by order or waybill', 'bulcommerce' ); ?>" style="width:240px" data-bulcom-search="<?php echo esc_url( AdminApp::url( self::SLUG, array_filter( array( 'filter' => 'all' === $filter ? '' : $filter ) ) ) ); ?>">
					<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_filter( array( 'action' => 'bulcom_cod_export', 'filter' => $filter, 's' => $search ) ), admin_url( 'admin-post.php' ) ), 'bulcom_cod_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'bulcommerce' ); ?></a>
				</div>
			</div>
			<div class="bulcom-bulkbar" data-bulcom-bulkbar hidden>
				<span data-bulcom-selected-label data-template="<?php /* translators: %d: selected orders */ esc_attr_e( '%d selected', 'bulcommerce' ); ?>"></span>
				<button class="bulcom-btn bulcom-btn--white bulcom-btn--small" name="do" value="settle"><?php esc_html_e( 'Mark as received', 'bulcommerce' ); ?></button>
				<button class="bulcom-btn bulcom-btn--white bulcom-btn--small" name="do" value="undo"><?php esc_html_e( 'Mark as not received', 'bulcommerce' ); ?></button>
				<button type="button" class="bulcom-link-btn" style="margin-left:auto" data-bulcom-clear><?php esc_html_e( 'Clear selection', 'bulcommerce' ); ?></button>
			</div>
			<div class="bulcom-table-wrap">
				<table class="bulcom-table">
					<thead>
						<tr>
							<th style="width:42px"><input type="checkbox" data-bulcom-all aria-label="<?php esc_attr_e( 'Select all', 'bulcommerce' ); ?>"></th>
							<th><?php esc_html_e( 'Order', 'bulcommerce' ); ?></th>
							<th><?php esc_html_e( 'Customer', 'bulcommerce' ); ?></th>
							<th><?php esc_html_e( 'Courier', 'bulcommerce' ); ?></th>
							<th><?php esc_html_e( 'Waybill', 'bulcommerce' ); ?></th>
							<th class="num"><?php esc_html_e( 'COD amount', 'bulcommerce' ); ?></th>
							<th><?php esc_html_e( 'Payout', 'bulcommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $shown ) : ?>
							<tr><td colspan="7" class="bulcom-empty" style="text-align:center;padding:28px"><?php esc_html_e( 'No cash-on-delivery orders sent with a waybill match.', 'bulcommerce' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $shown as $row ) : ?>
							<tr>
								<td><input type="checkbox" name="orders[]" value="<?php echo esc_attr( Store::FLUENT === ( $row['shop'] ?? Store::WOO ) ? Store::FLUENT . ':' . $row['id'] : (string) $row['id'] ); ?>" aria-label="<?php echo esc_attr( '#' . $row['number'] ); ?>"></td>
								<td><a href="<?php echo esc_url( $row['url'] ); ?>">#<?php echo esc_html( $row['number'] ); ?></a><div class="bulcom-muted"><?php echo esc_html( $both ? $row['created'] . ' · ' . Store::label( (string) ( $row['shop'] ?? Store::WOO ) ) : $row['created'] ); ?></div></td>
								<td><?php echo esc_html( $row['client'] ); ?></td>
								<td style="color:#475569"><?php echo esc_html( $row['courier'] ); ?></td>
								<td class="bulcom-muted"><?php echo esc_html( $row['waybill'] ); ?></td>
								<td class="num"><?php echo esc_html( AdminApp::money( $row['amount'], (string) ( $row['currency'] ?? '' ) ) ); ?></td>
								<td><span class="bulcom-status bulcom-status--<?php echo esc_attr( $row['status'] ); ?>"><?php echo esc_html( CodLedger::status_label( $row['status'] ) ); ?></span></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="bulcom-table-foot">
				<span><?php echo esc_html( sprintf( /* translators: 1: shown, 2: total */ __( 'Showing %1$d of %2$d orders paid on delivery', 'bulcommerce' ), count( $shown ), count( $rows ) ) ); ?></span>
				<?php if ( $pages > 1 ) : ?>
					<span class="bulcom-seg-group">
						<?php for ( $p = 1; $p <= $pages; $p++ ) : ?>
							<a class="bulcom-seg<?php echo $p === $paged ? ' is-active' : ''; ?>" href="<?php echo esc_url( AdminApp::url( self::SLUG, array_filter( array( 'filter' => 'all' === $filter ? '' : $filter, 's' => $search, 'paged' => $p > 1 ? $p : '' ) ) ) ); ?>"><?php echo esc_html( (string) $p ); ?></a>
						<?php endfor; ?>
					</span>
				<?php endif; ?>
				<strong><?php echo esc_html( sprintf( /* translators: %s: amount */ __( 'Total due: %s', 'bulcommerce' ), AdminApp::money( $due_sum ) ) ); ?></strong>
			</div>
		</form>
		<?php
		AdminApp::close();
	}
}
