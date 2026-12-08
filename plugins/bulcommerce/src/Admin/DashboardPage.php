<?php
/**
 * BulCommerce → Dashboard: the shop's figures for a period, and what needs attention.
 *
 * How far the setup has got is not a figure, so it lives on the Help screen beside the wizard; what
 * is still missing reaches this screen as one line in "Needs attention".
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Shipping\Checkout\CourierBrand;

final class DashboardPage {

	public const SLUG = 'bulcom-dashboard';

	/** User meta with the fingerprint of the attention list the user hid. */
	private const HIDDEN_META = 'bulcom_attention_hidden';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 59 );
		add_action( 'admin_post_bulcom_hide_attention', array( $this, 'hide_attention' ) );
		DashboardData::forget_on_settings();
	}

	/** Hides the panel until the list changes (a new problem, or more of one). */
	public function hide_attention(): void {
		check_admin_referer( 'bulcom_hide_attention' );
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		update_user_meta( get_current_user_id(), self::HIDDEN_META, self::fingerprint( ( new DashboardData() )->attention() ) );
		wp_safe_redirect( wp_get_referer() ?: AdminApp::url( self::SLUG ) );
		exit;
	}

	/** What the attention list holds right now, as one string. */
	private static function fingerprint( array $attention ): string {
		return md5( wp_json_encode( array_map( static fn( array $i ) => array( $i['key'], $i['count'] ), $attention ) ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Dashboard', 'bulcommerce' ), __( 'Dashboard', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, '' ); // the top-level menu page renders it
	}

	private static function pct( int $part, int $whole ): int {
		return $whole > 0 ? (int) round( 100 * $part / $whole ) : 0;
	}

	/**
	 * A ring of the shares, with the total in the middle and a legend beside it.
	 *
	 * Drawn as one SVG circle per share, each a dash of its own length on a circle whose
	 * circumference is exactly 100 - so a share's length is its percentage and nothing has to be
	 * worked out twice. No chart library: six numbers do not need one, and the admin pages load
	 * nothing of their own today.
	 *
	 * @param array<int,array{label:string,value:int,color:string}> $segments
	 */
	private static function donut( array $segments, string $centre_note ): void {
		$segments = array_values( array_filter( $segments, static fn( array $s ): bool => $s['value'] > 0 ) );
		$total    = array_sum( array_column( $segments, 'value' ) );
		if ( ! $total ) {
			return;
		}
		echo '<div class="bulcom-donut">';
		echo '<div class="bulcom-donut__ring"><svg viewBox="0 0 42 42" role="img" aria-hidden="true">';
		echo '<circle class="bulcom-donut__track" cx="21" cy="21" r="15.9155"></circle>';
		$offset = 0.0;
		foreach ( $segments as $segment ) {
			$share = 100 * $segment['value'] / $total;
			printf(
				'<circle cx="21" cy="21" r="15.9155" stroke="%1$s" stroke-dasharray="%2$s" stroke-dashoffset="%3$s"></circle>',
				esc_attr( $segment['color'] ),
				esc_attr( sprintf( '%.3F %.3F', $share, 100 - $share ) ),
				esc_attr( sprintf( '%.3F', -$offset ) )
			);
			$offset += $share;
		}
		echo '</svg><span class="bulcom-donut__centre"><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong><small>' . esc_html( $centre_note ) . '</small></span></div>';
		echo '<ul class="bulcom-donut__legend">';
		foreach ( $segments as $segment ) {
			printf(
				'<li><span class="bulcom-donut__dot" style="background:%1$s"></span><span class="bulcom-donut__name">%2$s</span><span class="bulcom-donut__value">%3$s</span></li>',
				esc_attr( $segment['color'] ),
				esc_html( $segment['label'] ),
				esc_html( number_format_i18n( $segment['value'] ) . ' · ' . self::pct( $segment['value'], $total ) . '%' )
			);
		}
		echo '</ul></div>';
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		// sanitize_key() would eat the colons and dashes of a period of the merchant's own, so the
		// value is cleaned as text and then checked against the two shapes the stats accept.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- view parameters, nothing is changed.
		$from  = trim( sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ) );
		$to    = trim( sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ) );
		$asked = '' !== $from && '' !== $to ? 'custom:' . $from . ':' . $to : trim( sanitize_text_field( wp_unslash( $_GET['range'] ?? '7d' ) ) );
		$range = DashboardStats::valid( $asked );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		// The date boxes always show the period on screen, so picking up where a quick range left off
		// is two clicks rather than two guesses.
		$period = DashboardStats::period( $range );
		$dates  = DashboardStats::dates( $range ) ?? array( wp_date( 'Y-m-d', $period[0] ), wp_date( 'Y-m-d', $period[1] ) );
		$refresh = isset( $_GET['refresh'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['refresh'] ) ), 'bulcom_dash_refresh' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is what is being checked.
		if ( $refresh ) {
			DashboardStats::forget();
			DashboardData::forget();
		}
		// Asked for fresh rather than relying on the clearing above: a period of the merchant's own is
		// kept under a key of its own, which forget() has no way to name.
		$s         = ( new DashboardStats() )->get( $range, $refresh );
		$data      = new DashboardData();
		$attention = $data->attention();

		$ranges = array(
			'today' => __( 'Today', 'bulcommerce' ),
			'7d'    => __( 'Last 7 days', 'bulcommerce' ),
			'30d'   => __( 'Last 30 days', 'bulcommerce' ),
		);
		$aov      = $s['orders'] ? intdiv( $s['revenue'], $s['orders'] ) : 0;
		$prev_aov = $s['prev_orders'] ? intdiv( $s['prev_revenue'], $s['prev_orders'] ) : 0;
		$change   = $s['prev_revenue'] > 0 ? round( 100 * ( $s['revenue'] - $s['prev_revenue'] ) / $s['prev_revenue'], 1 ) : null;
		$cod      = $s['cod'];
		$cod_sum  = $cod['due'] + $cod['collected'];

		AdminApp::open( self::SLUG );
		?>
		<?php if ( \BulCommerce\Documents\DemoMode::on() && \BulCommerce\Settings::documents_enabled() ) : ?>
			<p class="bulcom-alert" style="margin:0 0 12px">
				<strong><?php esc_html_e( 'The shop is in demo mode.', 'bulcommerce' ); ?></strong>
				<?php esc_html_e( 'No document is being issued and no number is being spent, on either checkout. Switch it off before the first real sale.', 'bulcommerce' ); ?>
				<a href="<?php echo esc_url( \BulCommerce\Documents\DemoMode::page_url() ); ?>"><?php esc_html_e( 'Open demo mode', 'bulcommerce' ); ?></a>
			</p>
		<?php endif; ?>
		<?php if ( ! \BulCommerce\Store::has_woo() ) : ?>
			<p class="bulcom-alert" style="margin:0 0 12px"><?php esc_html_e( 'The turnover below counts WooCommerce orders, and this shop sells through FluentCart, so it stays empty: FluentCart keeps its sales in its own reports. What comes from BulCommerce - the documents, the waybills and the cash on delivery - counts this shop\'s orders and is right here.', 'bulcommerce' ); ?></p>
		<?php endif; ?>
		<div class="bulcom-toolbar bulcom-toolbar--period">
			<div class="bulcom-seg-group">
				<?php foreach ( $ranges as $key => $label ) : ?>
					<a class="bulcom-seg<?php echo $key === $range ? ' is-active' : ''; ?>" href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'range' => $key ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>
			<form class="bulcom-period<?php echo null !== DashboardStats::dates( $range ) ? ' is-active' : ''; ?>" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<label class="screen-reader-text" for="bulcom-from"><?php esc_html_e( 'From', 'bulcommerce' ); ?></label>
				<input type="date" id="bulcom-from" name="from" value="<?php echo esc_attr( $dates[0] ); ?>">
				<span class="bulcom-period__dash" aria-hidden="true">-</span>
				<label class="screen-reader-text" for="bulcom-to"><?php esc_html_e( 'to', 'bulcommerce' ); ?></label>
				<input type="date" id="bulcom-to" name="to" value="<?php echo esc_attr( $dates[1] ); ?>">
				<button class="bulcom-btn bulcom-btn--small bulcom-btn--soft"><?php esc_html_e( 'Apply', 'bulcommerce' ); ?></button>
			</form>
			<div class="bulcom-toolbar__end">
				<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'range' => $range, 'refresh' => wp_create_nonce( 'bulcom_dash_refresh' ) ) ) ); ?>"><span style="color:#2563eb;display:inline-flex" aria-hidden="true"><?php echo Icon::svg( 'refresh', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Refresh', 'bulcommerce' ); ?></a>
			</div>
		</div>

		<?php if ( $attention && self::fingerprint( $attention ) !== (string) get_user_meta( get_current_user_id(), self::HIDDEN_META, true ) ) : ?>
			<section class="bulcom-card bulcom-attention" style="margin-top:12px">
				<div class="bulcom-attention__head">
					<span class="bulcom-attention__mark" aria-hidden="true"><?php echo Icon::svg( 'alert', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
					<div>
						<h2><?php esc_html_e( 'Needs attention', 'bulcommerce' ); ?></h2>
						<p class="bulcom-muted"><?php esc_html_e( 'Open each one to see what is waiting.', 'bulcommerce' ); ?></p>
					</div>
					<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--small bulcom-attention__hide" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_hide_attention' ), 'bulcom_hide_attention' ) ); ?>"><?php esc_html_e( 'Hide until something changes', 'bulcommerce' ); ?></a>
				</div>
				<ul class="bulcom-attention__list">
					<?php foreach ( $attention as $item ) : ?>
						<li class="bulcom-attention__item">
							<span class="bulcom-attention__count"><?php echo esc_html( (string) $item['count'] ); ?></span>
							<span class="bulcom-attention__text">
								<?php echo $item['url'] ? '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . ' →</a>' : esc_html( $item['label'] ); ?>
								<?php if ( ! empty( $item['items'] ) ) : ?>
									<span class="bulcom-muted"><?php echo esc_html( '#' . implode( ', #', array_slice( $item['items'], 0, 10 ) ) ); ?></span>
								<?php endif; ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<div class="bulcom-grid bulcom-grid--kpi">
			<div class="bulcom-kpi bulcom-kpi--primary">
				<div class="bulcom-kpi__label"><span class="bulcom-kpi__mark" aria-hidden="true"><?php echo Icon::svg( 'activity', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Revenue', 'bulcommerce' ); ?></div>
				<div class="bulcom-kpi__value"><?php echo esc_html( AdminApp::money( $s['revenue'] ) ); ?></div>
				<div class="bulcom-kpi__note">
					<?php
					/* translators: %d: number of orders */
					echo esc_html( sprintf( _n( '%d order', '%d orders', $s['orders'], 'bulcommerce' ), $s['orders'] ) );
					if ( null !== $change ) {
						echo esc_html( ' · ' . ( $change >= 0 ? '▲ ' : '▼ ' ) . number_format_i18n( abs( $change ), 1 ) . '%' );
					}
					?>
				</div>
			</div>
			<?php
			$kpis = array(
				array( __( 'Average order value', 'bulcommerce' ), AdminApp::money( $aov ), $prev_aov ? sprintf( /* translators: %s: amount */ __( 'compared with %s before', 'bulcommerce' ), AdminApp::money( $prev_aov ) ) : __( 'no orders in the previous period', 'bulcommerce' ), '', 'scale' ),
				array( __( 'Courier labels created', 'bulcommerce' ), number_format_i18n( $s['labels'] ), sprintf( /* translators: %d: orders */ __( '%d waiting', 'bulcommerce' ), $s['need_label'] ), '', 'ticket' ),
				array( __( 'Cash on delivery', 'bulcommerce' ), AdminApp::money( $s['cod_total'] ), sprintf( /* translators: %d: orders */ _n( '%d order paid on delivery', '%d orders paid on delivery', $s['cod_orders'], 'bulcommerce' ), $s['cod_orders'] ), '', 'coins' ),
				array( __( 'COD due from couriers', 'bulcommerce' ), AdminApp::money( $cod['due'] ), '<a href="' . esc_url( AdminApp::url( CodPage::SLUG, array( 'filter' => 'due' ) ) ) . '">' . esc_html__( 'Reconcile', 'bulcommerce' ) . ' →</a>', 'blue', 'clock' ),
				array( __( 'COD collected', 'bulcommerce' ), AdminApp::money( $cod['collected'] ), sprintf( /* translators: 1: percent collected, 2: percent due */ __( '%1$d%% collected · %2$d%% due', 'bulcommerce' ), self::pct( $cod['collected'], $cod_sum ), $cod_sum ? 100 - self::pct( $cod['collected'], $cod_sum ) : 0 ), '', 'cash' ),
				array( __( 'Refunded', 'bulcommerce' ), AdminApp::money( $s['refunds'] ), sprintf( /* translators: %d: orders */ _n( '%d order', '%d orders', $s['refund_count'], 'bulcommerce' ), $s['refund_count'] ), '', 'swap' ),
			);
			foreach ( $kpis as [ $label, $value, $note, $tone, $mark ] ) :
				?>
				<div class="bulcom-kpi<?php echo $tone ? ' bulcom-kpi--' . esc_attr( $tone ) : ''; ?>">
					<div class="bulcom-kpi__label"><span class="bulcom-kpi__mark" aria-hidden="true"><?php echo Icon::svg( $mark, 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php echo esc_html( $label ); ?></div>
					<div class="bulcom-kpi__value"><?php echo esc_html( $value ); ?></div>
					<div class="bulcom-kpi__note"><?php echo wp_kses( $note, array( 'a' => array( 'href' => array() ) ) ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="bulcom-grid bulcom-grid--2">
			<section class="bulcom-card">
				<h2><?php esc_html_e( 'Orders by courier', 'bulcommerce' ); ?></h2>
				<?php if ( ! $s['couriers'] ) : ?>
					<p class="bulcom-empty"><?php esc_html_e( 'No orders with delivery in this period.', 'bulcommerce' ); ?></p>
				<?php endif; ?>
				<?php
				$courier_ring = array();
				foreach ( $s['couriers'] as $id => $count ) {
					// Each courier in its own colours, the ones its logo is drawn in on the checkout.
					$courier_ring[] = array(
						'label' => DashboardStats::courier_name( (string) $id ),
						'value' => (int) $count,
						'color' => 'other' === $id ? '#94a3b8' : (string) CourierBrand::logo( (string) $id )['color'],
					);
				}
				self::donut( $courier_ring, __( 'orders', 'bulcommerce' ) );
				?>
			</section>

			<section class="bulcom-card bulcom-card--payments">
				<h2><?php esc_html_e( 'Payment split', 'bulcommerce' ); ?></h2>
				<?php
				self::donut(
					array(
						array( 'label' => __( 'Cash on delivery', 'bulcommerce' ), 'value' => (int) $s['payments']['cod'], 'color' => '#2563eb' ),
						array( 'label' => __( 'Prepaid', 'bulcommerce' ), 'value' => (int) $s['payments']['prepaid'], 'color' => '#8b5cf6' ),
					),
					__( 'orders', 'bulcommerce' )
				);
				if ( ! $s['payments']['cod'] && ! $s['payments']['prepaid'] ) {
					echo '<p class="bulcom-empty">' . esc_html__( 'No orders in this period.', 'bulcommerce' ) . '</p>';
				}
				?>
			</section>
		</div>

		<div class="bulcom-grid bulcom-grid--3">
			<section class="bulcom-card">
				<h2><?php esc_html_e( 'Label status', 'bulcommerce' ); ?></h2>
				<?php $label_total = $s['labels'] + $s['need_label']; ?>
				<div class="bulcom-bars">
					<div class="bulcom-bar-row">
						<span class="bulcom-bar-row__name"><span class="bulcom-chip-icon bulcom-chip-icon--round bulcom-chip-icon--green"><?php echo Icon::svg( 'check', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span><?php esc_html_e( 'Created', 'bulcommerce' ); ?></span></span>
						<span class="bulcom-bar bulcom-bar--green"><span style="width:<?php echo esc_attr( (string) self::pct( $s['labels'], $label_total ) ); ?>%"></span></span>
						<span class="bulcom-bar-row__value"><?php echo esc_html( number_format_i18n( $s['labels'] ) ); ?></span>
					</div>
					<div class="bulcom-bar-row">
						<span class="bulcom-bar-row__name"><span class="bulcom-chip-icon bulcom-chip-icon--round bulcom-chip-icon--amber"><?php echo Icon::svg( 'clock', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span><?php esc_html_e( 'Waiting', 'bulcommerce' ); ?></span></span>
						<span class="bulcom-bar bulcom-bar--amber"><span style="width:<?php echo esc_attr( (string) self::pct( $s['need_label'], $label_total ) ); ?>%"></span></span>
						<span class="bulcom-bar-row__value"><?php echo esc_html( number_format_i18n( $s['need_label'] ) ); ?></span>
					</div>
				</div>
			</section>


			<section class="bulcom-card">
				<h2><?php esc_html_e( 'Orders by status', 'bulcommerce' ); ?></h2>
				<div class="bulcom-pills">
					<?php if ( ! $s['statuses'] ) : ?>
						<span class="bulcom-empty"><?php esc_html_e( 'No orders in this period.', 'bulcommerce' ); ?></span>
					<?php endif; ?>
					<?php foreach ( $s['statuses'] as $label => $count ) : ?>
						<span class="bulcom-pill"><?php echo esc_html( $label . ' ' . $count ); ?></span>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="bulcom-card">
				<h2><?php esc_html_e( 'Documents issued', 'bulcommerce' ); ?></h2>
				<?php if ( ! $s['documents'] ) : ?>
					<p class="bulcom-empty"><?php esc_html_e( 'No documents issued in this period.', 'bulcommerce' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $s['documents'] as $type => $count ) : ?>
					<div class="bulcom-list-row">
						<span class="bulcom-chip-icon bulcom-chip-icon--grey"><?php echo Icon::svg( 'doc', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						<span><?php echo esc_html( DashboardStats::document_label( (string) $type ) ); ?></span>
						<span class="bulcom-list-row__value"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</section>
		</div>

		<div class="bulcom-grid bulcom-grid--4">
			<section class="bulcom-card">
				<h2><?php esc_html_e( 'Top destinations', 'bulcommerce' ); ?></h2>
				<?php if ( ! $s['destinations'] ) : ?>
					<p class="bulcom-empty"><?php esc_html_e( 'No destinations yet.', 'bulcommerce' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $s['destinations'] as $city ) : ?>
					<div class="bulcom-list-row">
						<span class="bulcom-chip-icon"><?php echo Icon::svg( 'target', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						<span><?php echo esc_html( $city['name'] ); ?></span>
						<span class="bulcom-list-row__value"><?php echo esc_html( sprintf( /* translators: %d: orders */ _n( '%d order', '%d orders', $city['orders'], 'bulcommerce' ), $city['orders'] ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</section>

			<section class="bulcom-card">
				<h2><?php esc_html_e( 'Fulfilment', 'bulcommerce' ); ?></h2>
				<div class="bulcom-list-row"><span class="bulcom-chip-icon"><?php echo Icon::svg( 'truck', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span><?php esc_html_e( 'Orders with courier delivery', 'bulcommerce' ); ?></span><span class="bulcom-list-row__value"><?php echo esc_html( number_format_i18n( $s['courier_orders'] ) ); ?></span></div>
				<div class="bulcom-list-row"><span class="bulcom-chip-icon bulcom-chip-icon--green"><?php echo Icon::svg( 'check', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span><?php esc_html_e( 'With a label', 'bulcommerce' ); ?></span><span class="bulcom-list-row__value"><?php echo esc_html( number_format_i18n( $s['labels'] ) ); ?></span></div>
				<?php
				// Where the merchant goes to send them. A shop without WooCommerce has no WooCommerce
				// order list to be sent to, so it is the screen that makes these waybills - or, where
				// there is none, no link at all rather than one that leads nowhere.
				$waiting_url = \BulCommerce\Store::has_woo()
					? AdminApp::orders_url( 'wc-processing' )
					/**
					 * Where a shop with no WooCommerce sends the merchant to make the waybills that are
					 * waiting. The paid edition has a screen for it and answers with its own address; the
					 * free edition has none, and then there is no link rather than one leading nowhere.
					 *
					 * @param string $url
					 */
					: (string) apply_filters( 'bulcommerce_waybills_screen_url', '' );
				?>
				<div class="bulcom-list-row"><span class="bulcom-chip-icon bulcom-chip-icon--amber"><?php echo Icon::svg( 'clock', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span>
					<?php if ( '' !== $waiting_url ) : ?>
						<a href="<?php echo esc_url( $waiting_url ); ?>"><?php esc_html_e( 'Label needed', 'bulcommerce' ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'Label needed', 'bulcommerce' ); ?>
					<?php endif; ?>
				</span><span class="bulcom-list-row__value"><?php echo esc_html( number_format_i18n( $s['need_label'] ) ); ?></span></div>
			</section>

			<section class="bulcom-card">
				<h2><?php esc_html_e( 'Best-selling products', 'bulcommerce' ); ?></h2>
				<?php if ( ! $s['products'] ) : ?>
					<p class="bulcom-empty"><?php esc_html_e( 'No products sold in this period.', 'bulcommerce' ); ?></p>
				<?php endif; ?>
				<?php
				// WooCommerce rounds a quantity the way the shop is set to; without it the number is
				// written plainly, with any trailing zeros dropped. Called here rather than inline: the
				// dashboard is drawn on a shop that has only FluentCart, where wc_stock_amount() is gone.
				$qty = static fn( $value ): string => function_exists( 'wc_stock_amount' )
					? (string) wc_stock_amount( $value )
					: ( rtrim( rtrim( number_format( (float) $value, 2, '.', '' ), '0' ), '.' ) ?: '0' );
				?>
				<?php foreach ( $s['products'] as $i => $product ) : ?>
					<div class="bulcom-list-row">
						<span class="bulcom-rank"><?php echo esc_html( (string) ( $i + 1 ) ); ?></span>
						<span><?php echo esc_html( $product['name'] ); ?></span>
						<span class="bulcom-list-row__value"><?php echo esc_html( sprintf( /* translators: 1: quantity, 2: amount */ __( '%1$s pcs · %2$s', 'bulcommerce' ), $qty( $product['qty'] ), AdminApp::money( $product['total'] ) ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</section>

			<section class="bulcom-card">
				<h2><?php esc_html_e( 'Customers', 'bulcommerce' ); ?></h2>
				<?php $customers = $s['customers']['new'] + $s['customers']['returning']; ?>
				<div class="bulcom-bars">
					<?php foreach ( array( 'new' => array( 'sparkle', __( 'New', 'bulcommerce' ) ), 'returning' => array( 'refresh', __( 'Returning', 'bulcommerce' ) ) ) as $key => [ $glyph, $label ] ) : ?>
						<div class="bulcom-bar-row">
							<span class="bulcom-bar-row__name"><span class="bulcom-chip-icon"><?php echo Icon::svg( $glyph, 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span><?php echo esc_html( $label ); ?></span></span>
							<span class="bulcom-bar"><span style="width:<?php echo esc_attr( (string) self::pct( $s['customers'][ $key ], $customers ) ); ?>%"></span></span>
							<span class="bulcom-bar-row__value"><?php echo esc_html( $s['customers'][ $key ] . ' · ' . self::pct( $s['customers'][ $key ], $customers ) . '%' ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
		</div>

		<p class="bulcom-footnote">
			<?php
			echo esc_html( __( 'Figures are cached for 5 minutes. Press "Refresh" for current values.', 'bulcommerce' ) );
			if ( $s['capped'] ) {
				echo ' ' . esc_html__( 'Only the newest 2000 orders of the period are counted.', 'bulcommerce' );
			}
			?>
		</p>
		<?php
		AdminApp::close();
	}
}
