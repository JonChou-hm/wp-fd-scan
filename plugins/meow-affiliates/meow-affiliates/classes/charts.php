<?php

defined( 'ABSPATH' ) || exit;

/**
 * Commissions and visits per month, for everyone or for one affiliate. The bars are drawn by app/admin.js
 * from the numbers printed here (hand-drawn SVG, no chart library).
 */
class Meow_MWAFF_Charts {

	private $core;

	public function __construct( $core ) {
		$this->core = $core;
	}

	/** 12 months by default, 36 on request (?months=36). */
	private function span() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display choice, nothing changes.
		return isset( $_GET['months'] ) && 36 === absint( $_GET['months'] ) ? 36 : 12;
	}

	/** The last $n months, oldest first: 'Y-m' => 'Nov 26'. Empty months must show as zero, so the list comes first. */
	private function months( $n ) {
		$month = new DateTime( 'first day of this month', new DateTimeZone( 'UTC' ) );
		$month->modify( '-' . ( $n - 1 ) . ' months' );
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$out[ $month->format( 'Y-m' ) ] = date_i18n( 'M y', $month->getTimestamp() );
			$month->modify( '+1 month' );
		}
		return $out;
	}

	/** Per month: commissions (paid, unpaid), sales, visits and how many visits became a sale. */
	private function monthly( $months, $affiliate_id ) {
		global $wpdb;
		$start  = key( $months ) . '-01 00:00:00';
		$sales  = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(created, '%%Y-%%m') m, SUM(IF(status = 'paid', amount, 0)) paid, SUM(IF(status = 'unpaid', amount, 0)) unpaid, COUNT(*) sales FROM %i WHERE status IN ('paid', 'unpaid') AND created >= %s AND (%d = 0 OR affiliate_id = %d) GROUP BY m", $wpdb->mwaff_referrals, $start, $affiliate_id, $affiliate_id ), OBJECT_K );
		$visits = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(created, '%%Y-%%m') m, COUNT(*) visits, SUM(referral_id > 0) converted FROM %i WHERE created >= %s AND (%d = 0 OR affiliate_id = %d) GROUP BY m", $wpdb->mwaff_visits, $start, $affiliate_id, $affiliate_id ), OBJECT_K );
		$rows   = array();
		foreach ( $months as $m => $label ) {
			$rows[] = array(
				'label'     => $label,
				'paid'      => isset( $sales[ $m ] ) ? round( (float) $sales[ $m ]->paid, 2 ) : 0,
				'unpaid'    => isset( $sales[ $m ] ) ? round( (float) $sales[ $m ]->unpaid, 2 ) : 0,
				'sales'     => isset( $sales[ $m ] ) ? (int) $sales[ $m ]->sales : 0,
				'visits'    => isset( $visits[ $m ] ) ? (int) $visits[ $m ]->visits : 0,
				'converted' => isset( $visits[ $m ] ) ? (int) $visits[ $m ]->converted : 0,
			);
		}
		return $rows;
	}

	/** The two charts side by side, with the 12 months / 3 years switch. */
	public function render( $affiliate_id = 0 ) {
		$span = $this->span();
		$rows = $this->monthly( $this->months( $span ), (int) $affiliate_id );
		?>
		<div class="maff-toolbar maff-charts-bar">
			<h2 class="mhq-section-title"><?php esc_html_e( 'Per month', 'meow-affiliates' ); ?></h2>
			<div class="mhq-seg">
				<?php foreach ( array( 12 => __( '12 months', 'meow-affiliates' ), 36 => __( '3 years', 'meow-affiliates' ) ) as $n => $label ) : ?>
					<a class="mhq-seg-item<?php echo $n === $span ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'months', $n, remove_query_arg( 'notice' ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="maff-charts">
			<?php
			$this->chart(
				__( 'Commissions', 'meow-affiliates' ),
				__( 'What the sales earned, by the month of the sale. The current month is partial.', 'meow-affiliates' ),
				$rows,
				array( 'paid' => __( 'Paid', 'meow-affiliates' ), 'unpaid' => __( 'Not paid yet', 'meow-affiliates' ) ),
				array( 'sales' => __( 'Sales', 'meow-affiliates' ) ),
				true
			);
			$this->chart(
				__( 'Visits', 'meow-affiliates' ),
				__( 'Arrivals through an affiliate link.', 'meow-affiliates' ),
				$rows,
				array( 'visits' => __( 'Visits', 'meow-affiliates' ) ),
				array( 'converted' => __( 'Became a sale', 'meow-affiliates' ) ),
				false
			);
			?>
		</div>
		<?php
	}

	/**
	 * One chart: stacked bars, one per row.
	 *
	 * @param array $series Row key => label, stacked from the bottom up.
	 * @param array $extra  Row key => label, shown in the tooltip only.
	 * @param bool  $money  Whether the values are amounts.
	 */
	private function chart( $title, $note, $rows, $series, $extra, $money ) {
		$total = 0;
		foreach ( $rows as $row ) {
			foreach ( $series as $key => $label ) {
				$total += $row[ $key ];
			}
		}
		$data = array(
			'rows'     => $rows,
			'series'   => $series,
			'extra'    => $extra,
			'money'    => $money,
			'currency' => $this->core->currency(),
			'total'    => __( 'Total', 'meow-affiliates' ),
			'so_far'   => __( '(so far)', 'meow-affiliates' ),
		);
		?>
		<section class="mhq-panel mhq-joins maff-chart-card">
			<h3><?php echo esc_html( $title ); ?></h3>
			<p class="mhq-note"><?php echo esc_html( $note ); ?></p>
			<?php if ( ! $total ) : ?>
				<p class="mhq-empty"><?php esc_html_e( 'Nothing in this period.', 'meow-affiliates' ); ?></p>
			<?php else : ?>
			<div class="mhq-joins-card">
				<?php // Always there, even for one series: the two cards of a row stay the same height. ?>
				<div class="mhq-joins-legend">
					<?php
					$i = 0;
					foreach ( $series as $label ) {
						echo '<span><i class="mhq-joins-sw is-s' . (int) $i++ . '"></i>' . esc_html( $label ) . '</span>';
					}
					?>
				</div>
				<svg class="mhq-joins-chart maff-chart" viewBox="0 0 640 280" role="img" aria-label="<?php echo esc_attr( $title ); ?>" data-chart="<?php echo esc_attr( wp_json_encode( $data ) ); ?>"></svg>
				<div class="mhq-joins-tip"></div>
			</div>
			<?php endif; ?>
		</section>
		<?php
	}
}
