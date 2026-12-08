<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads Primo's own reservations table; the widget must show live bookings.

/**
 * "Upcoming Reservations" widget on the WordPress dashboard (wp-admin home).
 * Shown to anyone who can use the host stand.
 */
class Primores_Dashboard {

	const LIST_LIMIT = 8;
	const OPEN       = array( 'booked', 'confirmed' );

	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', function ( $hook ) {
			if ( 'index.php' === $hook && current_user_can( Primores_Install::CAP_HOST ) ) {
				self::styles();
			}
		} );
	}

	public static function register() {
		if ( ! current_user_can( Primores_Install::CAP_HOST ) ) {
			return;
		}
		wp_add_dashboard_widget( 'primores_upcoming', __( 'Upcoming Reservations', 'primo-reservations' ), array( __CLASS__, 'render' ) );

		// Put it at the top of the first column the first time it appears.
		global $wp_meta_boxes;
		$normal = $wp_meta_boxes['dashboard']['normal']['core'] ?? array();
		if ( isset( $normal['primores_upcoming'] ) ) {
			$wp_meta_boxes['dashboard']['normal']['core'] = array( 'primores_upcoming' => $normal['primores_upcoming'] ) + $normal; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering dashboard widgets is done through this global.
		}
	}

	/** Upcoming open reservations from now on, soonest first. */
	private static function upcoming( $today, $now_time, $limit ) {
		global $wpdb;
		$t    = Primores_Install::table( 'reservations' );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM %i WHERE status IN ('booked','confirmed') AND ( res_date > %s OR ( res_date = %s AND res_time >= %s ) ) ORDER BY res_date ASC, res_time ASC, id ASC LIMIT %d",
			$t, $today, $today, $now_time, $limit
		) );
		return array_map( array( 'Primores_DB', 'format_reservation' ), $rows );
	}

	/** Covers and parties per day (everything still on the books or already dined). */
	private static function per_day( $from, $to ) {
		global $wpdb;
		$t    = Primores_Install::table( 'reservations' );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT res_date, COUNT(*) AS parties, SUM(party_size) AS covers FROM %i WHERE res_date BETWEEN %s AND %s AND status NOT IN ('cancelled','no_show') GROUP BY res_date",
			$t, $from, $to
		) );
		$out = array();
		foreach ( $rows as $r ) {
			$out[ $r->res_date ] = array( 'parties' => (int) $r->parties, 'covers' => (int) $r->covers );
		}
		return $out;
	}

	private static function day_label( $date, $today ) {
		$d    = new DateTimeImmutable( $date, wp_timezone() );
		$diff = (int) ( new DateTimeImmutable( $today, wp_timezone() ) )->diff( $d )->format( '%r%a' );
		if ( 0 === $diff ) {
			return __( 'Today', 'primo-reservations' );
		}
		if ( 1 === $diff ) {
			return __( 'Tomorrow', 'primo-reservations' );
		}
		return wp_date( $diff < 7 ? 'l' : 'D, M j', $d->getTimestamp() );
	}

	public static function render() {
		$now      = current_datetime();
		$today    = $now->format( 'Y-m-d' );
		$week_end = $now->modify( '+6 days' )->format( 'Y-m-d' );
		$days     = self::per_day( $today, $week_end );
		$list     = self::upcoming( $today, $now->modify( '-15 minutes' )->format( 'H:i:s' ), self::LIST_LIMIT );
		$tables   = Primores_DB::table_labels();
		$tag_colors = Primores_Tags::color_map();
		// Add-ons can label days ( 'Y-m-d' => [ 'Holiday dinner', … ] ).
		$events   = (array) apply_filters( 'primores_day_labels', array(), $today, $now->modify( '+60 days' )->format( 'Y-m-d' ) );

		$today_res = Primores_DB::reservations_for_date( $today );
		$seated    = 0;
		$to_come   = 0;
		foreach ( $today_res as $r ) {
			if ( 'seated' === $r['status'] ) {
				$seated += $r['party_size'];
			} elseif ( in_array( $r['status'], self::OPEN, true ) ) {
				$to_come += $r['party_size'];
			}
		}
		$t_covers  = $days[ $today ]['covers'] ?? 0;
		$t_parties = $days[ $today ]['parties'] ?? 0;
		$week      = array_sum( wp_list_pluck( $days, 'covers' ) );
		$max       = max( 1, max( array_merge( array( 0 ), wp_list_pluck( $days, 'covers' ) ) ) );
		$tfmt      = get_option( 'time_format', 'g:i a' );
		?>
		<div class="primores-dw">
			<div class="primores-dw-stats">
				<div><b><?php echo (int) $t_covers; ?></b><span><?php esc_html_e( 'covers today', 'primo-reservations' ); ?></span><small><?php echo esc_html( sprintf( /* translators: %d: number of parties */ _n( '%d party', '%d parties', $t_parties, 'primo-reservations' ), $t_parties ) ); ?></small></div>
				<div><b><?php echo (int) $to_come; ?></b><span><?php esc_html_e( 'still to arrive', 'primo-reservations' ); ?></span><small><?php echo esc_html( sprintf( /* translators: %d: guests seated */ __( '%d seated now', 'primo-reservations' ), $seated ) ); ?></small></div>
				<div><b><?php echo (int) $week; ?></b><span><?php esc_html_e( 'covers next 7 days', 'primo-reservations' ); ?></span><small><?php esc_html_e( 'incl. today', 'primo-reservations' ); ?></small></div>
			</div>

			<div class="primores-dw-week" role="img" aria-label="<?php esc_attr_e( 'Covers booked for each of the next 7 days', 'primo-reservations' ); ?>">
				<?php
				for ( $i = 0; $i < 7; $i++ ) :
					$d = $now->modify( "+{$i} days" );
					$k = $d->format( 'Y-m-d' );
					$c = $days[ $k ]['covers'] ?? 0;
					?>
					<div class="primores-dw-day<?php echo 0 === $i ? ' is-today' : ''; ?><?php echo isset( $events[ $k ] ) ? ' has-event' : ''; ?>" title="<?php echo esc_attr( wp_date( 'l, M j', $d->getTimestamp() ) . ( isset( $events[ $k ] ) ? ' · ' . implode( ', ', $events[ $k ] ) : '' ) ); ?>">
						<em><?php echo $c ? (int) $c : ''; ?></em>
						<i style="height:<?php echo esc_attr( (string) max( 3, round( $c / $max * 56 ) ) ); ?>px"></i>
						<span><?php echo esc_html( 0 === $i ? __( 'Today', 'primo-reservations' ) : wp_date( 'D', $d->getTimestamp() ) ); ?></span>
					</div>
				<?php endfor; ?>
			</div>

			<h3 class="primores-dw-h"><?php esc_html_e( 'Coming up', 'primo-reservations' ); ?></h3>
			<?php if ( ! $list ) : ?>
				<p class="primores-dw-empty"><?php esc_html_e( 'No upcoming reservations yet.', 'primo-reservations' ); ?></p>
			<?php else : ?>
				<ul class="primores-dw-list">
					<?php
					$last = '';
					foreach ( $list as $r ) :
						if ( $r['date'] !== $last ) :
							$last = $r['date'];
							?>
							<li class="primores-dw-date"><?php echo esc_html( self::day_label( $r['date'], $today ) ); ?>
								<?php if ( isset( $events[ $r['date'] ] ) ) : ?><span class="primores-dw-event"><?php echo esc_html( implode( ', ', $events[ $r['date'] ] ) ); ?></span><?php endif; ?>
							</li>
							<?php
						endif;
						$names = array();
						foreach ( $r['table_ids'] as $tid ) {
							if ( isset( $tables[ $tid ] ) ) {
								$names[] = $tables[ $tid ];
							}
						}
						$ts = ( new DateTimeImmutable( $r['date'] . ' ' . $r['time'], wp_timezone() ) )->getTimestamp();
						?>
						<li class="primores-dw-row">
							<span class="primores-dw-time"><?php echo esc_html( wp_date( $tfmt, $ts ) ); ?></span>
							<span class="primores-dw-name">
								<?php echo esc_html( trim( $r['first_name'] . ' ' . $r['last_name'] ) ?: __( 'Guest', 'primo-reservations' ) ); ?>
								<?php if ( $r['space'] ) : ?><span class="primores-dw-tag is-gold"><?php echo esc_html( $r['space_name'] ); ?></span><?php endif; ?>
								<?php foreach ( $r['tags'] as $tag ) : ?><span class="primores-dw-tag<?php echo ! empty( $tag_colors[ $tag ] ) ? ' is-' . esc_attr( $tag_colors[ $tag ] ) : ''; ?>"><?php echo esc_html( $tag ); ?></span><?php endforeach; ?>
								<?php if ( '' !== trim( $r['guest_notes'] ) ) : ?><span class="dashicons dashicons-format-chat" title="<?php echo esc_attr( $r['guest_notes'] ); ?>"></span><?php endif; ?>
							</span>
							<span class="primores-dw-party" title="<?php esc_attr_e( 'Party size', 'primo-reservations' ); ?>"><span class="dashicons dashicons-groups"></span><?php echo (int) $r['party_size']; ?></span>
							<span class="primores-dw-table"><?php echo $names ? esc_html( implode( '+', $names ) ) : '—'; ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<p class="primores-dw-foot">
				<a class="button button-primary" href="<?php echo esc_url( Primores_Hoststand::url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Host Stand', 'primo-reservations' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=primores' ) ); ?>"><?php esc_html_e( 'Reservations', 'primo-reservations' ); ?></a>
				<?php if ( current_user_can( Primores_Install::CAP_MANAGE ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=primores-analytics' ) ); ?>"><?php esc_html_e( 'Analytics', 'primo-reservations' ); ?> →</a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	private static function styles() {
		wp_register_style( 'primores-dashboard', false, array(), PRIMORES_VERSION );
		wp_enqueue_style( 'primores-dashboard' );
		wp_add_inline_style( 'primores-dashboard', '
.primores-dw-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:0 0 14px}
.primores-dw-stats>div{background:#f6f7f7;border-radius:6px;padding:10px 12px;display:flex;flex-direction:column}
.primores-dw-stats b{font-size:24px;line-height:1.1;font-weight:600;color:#1d2327}
.primores-dw-stats span{font-size:12px;color:#3c434a}
.primores-dw-stats small{font-size:11px;color:#787c82;margin-top:2px}
.primores-dw-week{display:grid;grid-template-columns:repeat(7,1fr);gap:6px;align-items:end;height:96px;padding:0 2px 4px;border-bottom:1px solid #dcdcde}
.primores-dw-day{display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;cursor:default}
.primores-dw-day i{display:block;width:100%;max-width:34px;background:#c3c4c7;border-radius:3px 3px 0 0}
.primores-dw-day.is-today i{background:#2271b1}
.primores-dw-day.has-event span::after{content:"";display:inline-block;width:5px;height:5px;margin-left:3px;border-radius:50%;background:#996800;vertical-align:2px}
.primores-dw-day em{font-style:normal;font-size:11px;color:#50575e;margin-bottom:2px}
.primores-dw-day span{font-size:11px;color:#50575e;margin-top:4px;position:relative;top:4px}
.primores-dw-h{margin:20px 0 6px!important;font-size:13px!important;font-weight:600!important}
.primores-dw-list{margin:0}
.primores-dw-date{margin:10px 0 2px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:#787c82}
.primores-dw-date:first-child{margin-top:0}
.primores-dw-event{margin-left:6px;text-transform:none;letter-spacing:0;font-weight:500;color:#996800}
.primores-dw-row{display:grid;grid-template-columns:62px 1fr auto 70px;gap:8px;align-items:center;padding:6px 0;border-bottom:1px solid #f0f0f1;margin:0}
.primores-dw-time{font-weight:600;color:#1d2327;font-variant-numeric:tabular-nums}
.primores-dw-name{overflow:hidden;text-overflow:ellipsis}
.primores-dw-name .dashicons{font-size:15px;width:15px;height:15px;color:#787c82;vertical-align:-3px}
.primores-dw-tag{display:inline-block;font-size:10px;line-height:16px;padding:0 5px;border-radius:8px;background:#f0f0f1;color:#50575e;margin-left:4px;vertical-align:1px}
.primores-dw-tag.is-gold{background:#fcf0c3;color:#6e4e00}
.primores-dw-tag.is-red{background:#fcf0f1;color:#8a2424}
.primores-dw-tag.is-blue{background:#e5effa;color:#1e4f7a}
.primores-dw-tag.is-gray{background:#f0f0f1;color:#50575e}
.primores-dw-party{color:#3c434a;white-space:nowrap}
.primores-dw-party .dashicons{font-size:16px;width:16px;height:16px;color:#a7aaad;vertical-align:-3px;margin-right:2px}
.primores-dw-table{text-align:right;color:#50575e;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.primores-dw-empty{color:#787c82}
.primores-dw-foot{margin:14px 0 0!important;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.primores-dw-foot>a:last-child:not(.button){margin-left:auto}
' );
	}
}
