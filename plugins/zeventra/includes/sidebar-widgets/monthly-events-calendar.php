<?php
/**
 * Sidebar widget: single-month events calendar.
 *
 * @package Zeventra
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Query;
use WP_Widget;

/**
 * Monthly events calendar widget (one month + AJAX prev/next).
 */
class Monthly_Events_Calendar extends WP_Widget {

	const DEFAULT_COLOR = '#2196f3';
	const AJAX_ACTION   = 'zozo_eb_monthly_calendar';
	const NONCE_ACTION  = 'zozo_monthly_calendar';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'zozo_monthly_events_calendar',
			esc_html__( 'Zeventra Monthly Events Calendar', 'zeventra' ),
			array(
				'description' => esc_html__(
					'Display a single-month event calendar with previous/next navigation.',
					'zeventra'
				),
				'classname'   => 'zozo-monthly-events-calendar-widget',
			)
		);

		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
	}

	/**
	 * Enqueue assets when the widget is active.
	 *
	 * @return void
	 */
	public function maybe_enqueue_assets() {
		if ( is_admin() ) {
			return;
		}

		if ( ! is_active_widget( false, false, $this->id_base, true ) ) {
			return;
		}

		self::enqueue_assets();
	}

	/**
	 * Register and enqueue widget CSS/JS.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		$ver = defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0';
		$url = defined( 'ZEVENTRA_PLUGIN_URL' ) ? ZEVENTRA_PLUGIN_URL : '';

		if ( ! $url ) {
			return;
		}

		if ( ! wp_style_is( 'zozo-monthly-calendar-widget', 'registered' ) ) {
			wp_register_style(
				'zozo-monthly-calendar-widget',
				$url . 'assets/css/monthly-calendar-widget.css',
				array(),
				$ver
			);
		}
		if ( ! wp_script_is( 'zozo-monthly-calendar-widget', 'registered' ) ) {
			wp_register_script(
				'zozo-monthly-calendar-widget',
				$url . 'assets/js/monthly-calendar-widget.js',
				array( 'jquery' ),
				$ver,
				true
			);
		}

		wp_enqueue_style( 'zozo-monthly-calendar-widget' );
		wp_enqueue_script( 'zozo-monthly-calendar-widget' );

		wp_localize_script(
			'zozo-monthly-calendar-widget',
			'zozoMonthlyCal',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
				'action'   => self::AJAX_ACTION,
				'i18n'     => array(
					'loading' => __( 'Loading…', 'zeventra' ),
					'error'   => __( 'Unable to load calendar. Please try again.', 'zeventra' ),
				),
			)
		);
	}

	/**
	 * Front-end output.
	 *
	 * @param array $args     Widget args.
	 * @param array $instance Instance settings.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		self::enqueue_assets();

		$title = isset( $instance['title'] ) ? $instance['title'] : '';
		$title = apply_filters( 'widget_title', $title, $instance, $this->id_base );

		$year  = (int) current_time( 'Y' );
		$month = (int) current_time( 'n' );
		$payload = self::build_month_payload( $year, $month );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme widget chrome.
		echo $args['before_widget'];

		if ( $title ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme title chrome.
			echo $args['before_title'] . esc_html( $title ) . $args['after_title'];
		}

		$instance_id = isset( $this->id ) ? $this->id : ( 'zozo-monthly-cal-' . wp_unique_id() );
		?>
		<div
			class="zozo-monthly-cal"
			data-instance="<?php echo esc_attr( $instance_id ); ?>"
			data-year="<?php echo esc_attr( (string) $payload['year'] ); ?>"
			data-month="<?php echo esc_attr( (string) $payload['month'] ); ?>"
		>
			<div class="zozo-monthly-cal__toolbar">
				<button
					type="button"
					class="zozo-monthly-cal__nav zozo-monthly-cal__prev"
					aria-label="<?php esc_attr_e( 'Previous month', 'zeventra' ); ?>"
				>
					<span aria-hidden="true"><i class="fa-solid fa-angle-left"></i></span>
				</button>
				<h3 class="zozo-monthly-cal__heading"><?php echo esc_html( $payload['heading'] ); ?></h3>
				<button
					type="button"
					class="zozo-monthly-cal__nav zozo-monthly-cal__next"
					aria-label="<?php esc_attr_e( 'Next month', 'zeventra' ); ?>"
				>
					<span aria-hidden="true"><i class="fa-solid fa-angle-right"></i></span>
				</button>
			</div>
			<div class="zozo-monthly-cal__body" aria-live="polite">
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping in build_month_html().
				echo $payload['html'];
				?>
			</div>
		</div>
		<?php

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme widget chrome.
		echo $args['after_widget'];
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Instance.
	 * @return void
	 */
	public function form( $instance ) {
		$title = isset( $instance['title'] ) ? $instance['title'] : __( 'Events Calendar', 'zeventra' );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">
				<?php esc_html_e( 'Title:', 'zeventra' ); ?>
			</label>
			<input
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
				type="text"
				value="<?php echo esc_attr( $title ); ?>"
			/>
		</p>
		<?php
	}

	/**
	 * Save settings.
	 *
	 * @param array $new_instance New.
	 * @param array $old_instance Old.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$instance          = array();
		$instance['title'] = isset( $new_instance['title'] )
			? sanitize_text_field( $new_instance['title'] )
			: '';
		return $instance;
	}

	/**
	 * Normalize year/month to valid calendar bounds.
	 *
	 * @param int $year  Year.
	 * @param int $month Month 1–12.
	 * @return array{year:int,month:int}|null
	 */
	public static function normalize_year_month( $year, $month ) {
		$year  = (int) $year;
		$month = (int) $month;

		if ( $year < 1970 || $year > 2100 || $month < 1 || $month > 12 ) {
			return null;
		}

		return array(
			'year'  => $year,
			'month' => $month,
		);
	}

	/**
	 * Build month payload (heading + HTML body).
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @return array{year:int,month:int,heading:string,html:string}
	 */
	public static function build_month_payload( $year, $month ) {
		$normalized = self::normalize_year_month( $year, $month );
		if ( ! $normalized ) {
			$year  = (int) current_time( 'Y' );
			$month = (int) current_time( 'n' );
		} else {
			$year  = $normalized['year'];
			$month = $normalized['month'];
		}

		$heading = wp_date( 'F Y', mktime( 0, 0, 0, $month, 1, $year ) );

		return array(
			'year'    => $year,
			'month'   => $month,
			'heading' => $heading,
			'html'    => self::build_month_html( $year, $month ),
		);
	}

	/**
	 * Collect occurrence rows for a month (same semantics as yearly AJAX).
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @return array{by_day:array<int,array>,list:array}
	 */
	public static function get_month_events( $year, $month ) {
		$month_start = sprintf( '%04d-%02d-01', $year, $month );
		$month_end   = gmdate( 'Y-m-t', strtotime( $month_start ) );

		$query_args = array(
			'post_type'              => 'zozo_event',
			'posts_per_page'         => 200,
			'post_status'            => 'publish',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);

		if ( function_exists( 'zozo_eb_apply_occurrence_date_window_query_args' ) ) {
			$query_args = zozo_eb_apply_occurrence_date_window_query_args(
				$query_args,
				$month_start,
				$month_end
			);
		}

		$month_range_start = function_exists( 'zozo_eb_parse_event_datetime' )
			? zozo_eb_parse_event_datetime( $month_start, '00:00:00', false )
			: strtotime( $month_start . ' 00:00:00' );
		$month_range_end   = function_exists( 'zozo_eb_parse_event_datetime' )
			? ( zozo_eb_parse_event_datetime( $month_end, '23:59:59', true ) + 1 )
			: ( strtotime( $month_end . ' 23:59:59' ) + 1 );

		$by_day = array();
		$list   = array();
		$query  = new WP_Query( $query_args );

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$event_id = get_the_ID();

				$occurrences = function_exists( 'zozo_eb_get_event_occurrences' )
					? zozo_eb_get_event_occurrences(
						$event_id,
						0,
						array(
							'range_start' => (int) $month_range_start,
							'range_end'   => (int) $month_range_end,
						)
					)
					: array();

				if ( empty( $occurrences ) ) {
					$fallback_start = get_post_meta( $event_id, '_zozo_start_date', true );
					if ( $fallback_start >= $month_start && $fallback_start <= $month_end ) {
						$end_meta     = get_post_meta( $event_id, '_zozo_end_date', true );
						$occurrences = array(
							array(
								'start' => (int) strtotime( $fallback_start . ' 00:00:00' ),
								'end'   => (int) strtotime( ( $end_meta ? $end_meta : $fallback_start ) . ' 23:59:59' ),
							),
						);
					}
				}

				$color = get_post_meta( $event_id, '_zozo_event_color', true );
				if ( empty( $color ) || ! is_string( $color ) ) {
					$color = self::DEFAULT_COLOR;
				}
				$title = function_exists( 'zozo_eb_get_plain_post_title' )
					? zozo_eb_get_plain_post_title( $event_id )
					: get_the_title( $event_id );
				$link  = get_permalink( $event_id );

				foreach ( $occurrences as $occurrence ) {
					$start_ts   = (int) $occurrence['start'];
					$end_ts     = (int) $occurrence['end'];
					$start_date = wp_date( 'Y-m-d', $start_ts );
					$end_date   = wp_date( 'Y-m-d', $end_ts );

					// Yearly calendar semantics: indicator on occurrence start day within month.
					if ( $start_date < $month_start || $start_date > $month_end ) {
						continue;
					}

					$day_num = (int) wp_date( 'j', $start_ts );
					$row     = array(
						'id'    => (int) $event_id,
						'title' => $title,
						'color' => $color,
						'link'  => $link,
						'start' => $start_date,
						'end'   => $end_date,
					);

					$by_day[ $day_num ][] = $row;
					$list[]               = $row;
				}
			}
			wp_reset_postdata();
		}

		// Chronological list: occurrence start → end → event ID (not query/_zozo_next_occurrence order).
		if ( function_exists( 'zozo_eb_sort_calendar_list_rows' ) ) {
			zozo_eb_sort_calendar_list_rows( $list );
			foreach ( $by_day as $day_num => $day_rows ) {
				zozo_eb_sort_calendar_list_rows( $day_rows );
				$by_day[ $day_num ] = $day_rows;
			}
			ksort( $by_day, SORT_NUMERIC );
		}

		return array(
			'by_day' => $by_day,
			'list'   => $list,
		);
	}

	/**
	 * Render month grid + event list HTML.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @return string
	 */
	public static function build_month_html( $year, $month ) {
		$events      = self::get_month_events( $year, $month );
		$by_day      = $events['by_day'];
		$list        = $events['list'];
		$month_start = sprintf( '%04d-%02d-01', $year, $month );

		try {
			$dt = new \DateTimeImmutable( $month_start, wp_timezone() );
		} catch ( \Exception $e ) {
			$dt = new \DateTimeImmutable( $month_start );
		}

		$days_in_month = (int) $dt->format( 't' );
		$first_dow     = (int) $dt->format( 'N' ); // 1=Mon … 7=Sun.
		$empty_days    = $first_dow % 7;

		$prev = $dt->modify( 'first day of previous month' );
		$days_in_prev = (int) $prev->format( 't' );

		ob_start();
		?>
		<div class="zozo-monthly-cal__grid month-grid" role="grid" aria-labelledby="">
			<div class="day-header" role="columnheader"><?php esc_html_e( 'S', 'zeventra' ); ?></div>
			<div class="day-header" role="columnheader"><?php esc_html_e( 'M', 'zeventra' ); ?></div>
			<div class="day-header" role="columnheader"><?php esc_html_e( 'T', 'zeventra' ); ?></div>
			<div class="day-header" role="columnheader"><?php esc_html_e( 'W', 'zeventra' ); ?></div>
			<div class="day-header" role="columnheader"><?php esc_html_e( 'T', 'zeventra' ); ?></div>
			<div class="day-header" role="columnheader"><?php esc_html_e( 'F', 'zeventra' ); ?></div>
			<div class="day-header" role="columnheader"><?php esc_html_e( 'S', 'zeventra' ); ?></div>
			<?php
			for ( $i = $empty_days; $i > 0; $i-- ) {
				$previous_day = $days_in_prev - $i + 1;
				echo '<div class="day previous-month" aria-hidden="true">';
				echo '<div class="day-num">' . esc_html( (string) $previous_day ) . '</div>';
				echo '</div>';
			}

			for ( $day = 1; $day <= $days_in_month; $day++ ) {
				echo '<div class="day">';
				echo '<div class="day-num">' . esc_html( (string) $day ) . '</div>';
				if ( ! empty( $by_day[ $day ] ) ) {
					echo '<div class="day-events-wrapper">';
					$shown = 0;
					foreach ( $by_day[ $day ] as $event ) {
						if ( $shown >= 4 ) {
							break;
						}
						echo '<div class="day-event" style="background-color:' . esc_attr( $event['color'] ) . ';"></div>';
						++$shown;
					}
					echo '</div>';
				}
				echo '</div>';
			}

			$total_cells = $empty_days + $days_in_month;
			$remainder   = $total_cells % 7;
			if ( $remainder > 0 ) {
				$fill = 7 - $remainder;
				for ( $n = 1; $n <= $fill; $n++ ) {
					echo '<div class="day next-month" aria-hidden="true">';
					echo '<div class="day-num">' . esc_html( (string) $n ) . '</div>';
					echo '</div>';
				}
			}
			?>
		</div>
		<div class="zozo-monthly-cal__events zozo-yearly-events">
			<?php if ( ! empty( $list ) ) : ?>
				<?php foreach ( $list as $event ) : ?>
					<div class="zozo-yearly-event">
						<div class="zozo-yearly-event-color" style="background-color:<?php echo esc_attr( $event['color'] ); ?>;"></div>
						<div class="zozo-yearly-event-title">
							<a href="<?php echo esc_url( $event['link'] ); ?>"><?php echo esc_html( $event['title'] ); ?></a>
						</div>
						<?php if ( ! empty( $event['start'] ) ) : ?>
							<div class="zozo-yearly-event-date">
								<?php
								$range_label = function_exists( 'zozo_eb_format_calendar_occurrence_range' )
									? zozo_eb_format_calendar_occurrence_range(
										$event['start'],
										! empty( $event['end'] ) ? $event['end'] : $event['start']
									)
									: '';
								if ( '' !== $range_label ) {
									echo esc_html( $range_label );
								}
								?>
							</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			<?php else : ?>
				<p><?php esc_html_e( 'No events found.', 'zeventra' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: return month HTML for navigation.
	 *
	 * @return void
	 */
	public static function ajax_get_month() {
		if (
			empty( $_POST['nonce'] ) ||
			! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['nonce'] ) ),
				self::NONCE_ACTION
			)
		) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid request.', 'zeventra' ) ),
				403
			);
		}

		$year  = isset( $_POST['year'] ) ? absint( wp_unslash( $_POST['year'] ) ) : 0;
		$month = isset( $_POST['month'] ) ? absint( wp_unslash( $_POST['month'] ) ) : 0;

		if ( ! self::normalize_year_month( $year, $month ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid month.', 'zeventra' ) ),
				400
			);
		}

		$payload = self::build_month_payload( $year, $month );

		wp_send_json_success(
			array(
				'year'    => $payload['year'],
				'month'   => $payload['month'],
				'heading' => $payload['heading'],
				'html'    => $payload['html'],
			)
		);
	}
}

add_action(
	'widgets_init',
	static function () {
		register_widget( __NAMESPACE__ . '\\Monthly_Events_Calendar' );
	}
);

add_action(
	'wp_ajax_' . Monthly_Events_Calendar::AJAX_ACTION,
	array( Monthly_Events_Calendar::class, 'ajax_get_month' )
);
add_action(
	'wp_ajax_nopriv_' . Monthly_Events_Calendar::AJAX_ACTION,
	array( Monthly_Events_Calendar::class, 'ajax_get_month' )
);
