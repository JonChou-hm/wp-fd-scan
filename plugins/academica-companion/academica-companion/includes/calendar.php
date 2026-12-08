<?php
/**
 * School Kit: a month calendar of events. Used by the Calendar view of the
 * events page, the Events Calendar block and the [academica_calendar] shortcode.
 *
 * It is a plain table with links, made on the server: it works without
 * JavaScript, and a month is a page address that can be shared.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current request is the calendar view of the events page.
 *
 * @return bool
 */
function academica_school_kit_is_calendar_view() {
	return 'calendar' === get_query_var( 'event_view' );
}

/**
 * Link to the calendar view of the events page.
 *
 * @param WP_Term|null $term  Event category.
 * @param string       $month Month as Y-m, or '' for the current month.
 * @return string
 */
function academica_school_kit_calendar_url( $term = null, $month = '' ) {
	$args = array( 'event_view' => 'calendar' );
	if ( $month ) {
		$args['event_month'] = $month;
	}
	if ( $term instanceof WP_Term ) {
		return add_query_arg( $args, get_term_link( $term ) );
	}
	global $wp_rewrite;
	if ( $wp_rewrite->using_permalinks() ) {
		return home_url( user_trailingslashit( 'events/calendar' . ( $month ? '/' . $month : '' ) ) );
	}
	return add_query_arg( $args, get_post_type_archive_link( 'academica_event' ) );
}

/**
 * The first and last month that have events, as Y-m. The calendar doesn't
 * link to months outside them, so it has no endless trail of empty months.
 *
 * @return string[] First month, last month. Both the current month when there are no events.
 */
function academica_school_kit_calendar_bounds() {
	$now    = wp_date( 'Y-m' );
	$bounds = get_transient( 'academica_school_kit_calendar_bounds' );
	if ( ! is_array( $bounds ) || 2 !== count( $bounds ) ) {
		$bounds = array( '', '' );
		foreach ( array( '_academica_event_start' => 'ASC', '_academica_event_end' => 'DESC' ) as $key => $order ) {
			$ids = get_posts(
				array(
					'post_type'        => 'academica_event',
					'post_status'      => 'publish',
					'posts_per_page'   => 1,
					'fields'           => 'ids',
					'meta_key'         => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_type'        => 'DATETIME',
					'orderby'          => 'meta_value',
					'order'            => $order,
					'no_found_rows'    => true,
					'suppress_filters' => false,
				)
			);
			$bounds[ 'ASC' === $order ? 0 : 1 ] = $ids ? substr( (string) get_post_meta( $ids[0], $key, true ), 0, 7 ) : '';
		}
		set_transient( 'academica_school_kit_calendar_bounds', $bounds, DAY_IN_SECONDS );
	}
	$valid = '/^\d{4}-(0[1-9]|1[0-2])$/';
	$first = preg_match( $valid, $bounds[0] ) ? min( $bounds[0], $now ) : $now;
	$last  = preg_match( $valid, $bounds[1] ) ? max( $bounds[1], $now ) : $now;
	return array( $first, $last );
}

/**
 * Forget the first and last month when an event changes.
 */
function academica_school_kit_calendar_forget_bounds() {
	delete_transient( 'academica_school_kit_calendar_bounds' );
}
add_action( 'save_post_academica_event', 'academica_school_kit_calendar_forget_bounds', 99 );
add_action( 'rest_after_insert_academica_event', 'academica_school_kit_calendar_forget_bounds', 99 );
add_action( 'deleted_post', 'academica_school_kit_calendar_forget_bounds' );
add_action( 'trashed_post', 'academica_school_kit_calendar_forget_bounds' );
add_action( 'untrashed_post', 'academica_school_kit_calendar_forget_bounds' );

/**
 * A month as typed in an address, made safe: Y-m within the months that have
 * events, or the current month.
 *
 * @param string $month Month as typed.
 * @return string Y-m.
 */
function academica_school_kit_calendar_month( $month ) {
	$month = is_string( $month ) ? trim( $month ) : '';
	if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ) {
		return wp_date( 'Y-m' );
	}
	list( $first, $last ) = academica_school_kit_calendar_bounds();
	return max( $first, min( $last, $month ) );
}

/**
 * The events of a month, by day. An event that runs over several days is
 * listed on each of them.
 *
 * @param string $month    Month as Y-m.
 * @param string $category Event category slug, or '' for all.
 * @return array[] Y-m-d => list of array( id, event, first ).
 */
function academica_school_kit_calendar_events( $month, $category = '' ) {
	$tz    = wp_timezone();
	$first = date_create_immutable( $month . '-01 00:00:00', $tz );
	if ( ! $first ) {
		return array();
	}
	$last = $first->modify( 'last day of this month' )->setTime( 23, 59, 59 );

	$args = array(
		'post_type'           => 'academica_event',
		'post_status'         => 'publish',
		'posts_per_page'      => 300,
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
		'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation'  => 'AND',
			'ask_start' => array(
				'key'     => '_academica_event_start',
				'value'   => $last->format( 'Y-m-d H:i:s' ),
				'compare' => '<=',
				'type'    => 'DATETIME',
			),
			'ask_end'   => array(
				'key'     => '_academica_event_end',
				'value'   => $first->format( 'Y-m-d H:i:s' ),
				'compare' => '>=',
				'type'    => 'DATETIME',
			),
		),
		'orderby'             => array(
			'ask_start' => 'ASC',
			'title'     => 'ASC',
		),
	);
	if ( $category ) {
		$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'taxonomy' => 'academica_event_category',
				'field'    => 'slug',
				'terms'    => sanitize_title( $category ),
			),
		);
	}

	$days  = array();
	$query = new WP_Query( $args );
	foreach ( $query->posts as $post ) {
		$event = academica_school_kit_get_event( $post->ID );
		$day   = max( $event['start']->setTime( 0, 0 ), $first );
		$until = min( $event['end'], $last );
		while ( $day <= $until ) {
			$days[ $day->format( 'Y-m-d' ) ][] = array(
				'id'    => $post->ID,
				'event' => $event,
				'first' => $day->format( 'Y-m-d' ) === $event['start']->format( 'Y-m-d' ),
			);
			$day = $day->modify( '+1 day' );
		}
	}
	return $days;
}

/**
 * Render a month calendar.
 *
 * @param array $args {
 *     month (Y-m), category (slug), heading_level (2 to 6), id (HTML id), and
 *     url: a callback that takes a month as Y-m ('' for the current month)
 *     and returns the address that shows it.
 * }
 * @return string
 */
function academica_school_kit_render_calendar( $args = array() ) {
	global $wp_locale;

	$args = wp_parse_args(
		$args,
		array(
			'month'         => '',
			'category'      => '',
			'heading_level' => 2,
			'id'            => '',
			'url'           => null,
		)
	);

	$tz       = wp_timezone();
	$month    = academica_school_kit_calendar_month( $args['month'] );
	$first    = date_create_immutable( $month . '-01 00:00:00', $tz );
	$now      = wp_date( 'Y-m' );
	$today    = wp_date( 'Y-m-d' );
	$level    = max( 2, min( 6, (int) $args['heading_level'] ) );
	$id       = $args['id'] ? $args['id'] : wp_unique_id( 'ask-calendar-' );
	$url      = is_callable( $args['url'] ) ? $args['url'] : 'academica_school_kit_calendar_block_url';
	$days     = academica_school_kit_calendar_events( $month, $args['category'] );
	$title    = wp_date( 'F Y', $first->getTimestamp() );
	$time     = get_option( 'time_format', 'g:i a' );
	$week     = (int) get_option( 'start_of_week', 1 );
	$in_month = (int) $first->format( 't' );
	$lead     = ( (int) $first->format( 'w' ) - $week + 7 ) % 7;

	list( $min, $max ) = academica_school_kit_calendar_bounds();
	$prev              = $first->modify( '-1 month' );
	$next              = $first->modify( '+1 month' );

	ob_start();
	?>
	<div class="ask-cal" id="<?php echo esc_attr( $id ); ?>">
		<div class="ask-cal__bar">
			<?php printf( '<h%1$d class="ask-cal__title">%2$s</h%1$d>', $level, esc_html( $title ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an integer and escaped text. ?>
			<nav class="ask-cal__nav" aria-label="<?php esc_attr_e( 'Calendar months', 'academica-companion' ); ?>">
				<ul>
					<?php if ( $prev->format( 'Y-m' ) >= $min ) : ?>
						<li><a rel="prev" href="<?php echo esc_url( call_user_func( $url, $prev->format( 'Y-m' ) ) . '#' . $id ); ?>"><span aria-hidden="true">&larr;</span> <?php echo esc_html( wp_date( 'F Y', $prev->getTimestamp() ) ); ?></a></li>
					<?php endif; ?>
					<?php if ( $month !== $now ) : ?>
						<li><a href="<?php echo esc_url( call_user_func( $url, '' ) . '#' . $id ); ?>"><?php esc_html_e( 'This month', 'academica-companion' ); ?></a></li>
					<?php endif; ?>
					<?php if ( $next->format( 'Y-m' ) <= $max ) : ?>
						<li><a rel="next" href="<?php echo esc_url( call_user_func( $url, $next->format( 'Y-m' ) ) . '#' . $id ); ?>"><?php echo esc_html( wp_date( 'F Y', $next->getTimestamp() ) ); ?> <span aria-hidden="true">&rarr;</span></a></li>
					<?php endif; ?>
				</ul>
			</nav>
		</div>

		<?php if ( ! $days ) : ?>
			<p class="ask-cal__empty">
				<?php
				/* translators: %s: month and year. */
				printf( esc_html__( 'There are no events in %s.', 'academica-companion' ), esc_html( $title ) );
				?>
			</p>
		<?php endif; ?>

		<table class="ask-cal__table<?php echo $days ? '' : ' is-empty'; ?>">
			<caption class="screen-reader-text">
				<?php
				/* translators: %s: month and year. */
				printf( esc_html__( 'Events in %s', 'academica-companion' ), esc_html( $title ) );
				?>
			</caption>
			<thead>
				<tr>
					<?php for ( $i = 0; $i < 7; $i++ ) : ?>
						<?php $weekday = $wp_locale->get_weekday( ( $week + $i ) % 7 ); ?>
						<th scope="col"><span aria-hidden="true"><?php echo esc_html( $wp_locale->get_weekday_abbrev( $weekday ) ); ?></span><span class="screen-reader-text"><?php echo esc_html( $weekday ); ?></span></th>
					<?php endfor; ?>
				</tr>
			</thead>
			<tbody>
				<?php
				$cells = (int) ( ceil( ( $lead + $in_month ) / 7 ) * 7 );
				for ( $cell = 0; $cell < $cells; $cell++ ) {
					if ( 0 === $cell % 7 ) {
						echo '<tr>';
					}
					$number = $cell - $lead + 1;
					if ( $number < 1 || $number > $in_month ) {
						echo '<td class="ask-cal__cell is-outside"></td>';
					} else {
						$date    = $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $number );
						$key     = $date->format( 'Y-m-d' );
						$events  = isset( $days[ $key ] ) ? $days[ $key ] : array();
						$classes = 'ask-cal__cell' . ( $events ? ' has-events' : '' ) . ( $key === $today ? ' is-today' : '' );
						echo '<td class="' . esc_attr( $classes ) . '">';
						echo '<span class="ask-cal__date"><span class="ask-cal__num" aria-hidden="true">' . esc_html( (string) $number ) . '</span>';
						/* translators: date format for a calendar day, e.g. Thursday 3 December. See https://www.php.net/manual/datetime.format.php */
						echo '<span class="ask-cal__full">' . esc_html( wp_date( _x( 'l j F', 'calendar day', 'academica-companion' ), $date->getTimestamp() ) ) . '</span>';
						if ( $key === $today ) {
							echo ' <span class="ask-cal__today">' . esc_html__( 'Today', 'academica-companion' ) . '</span>';
						}
						echo '</span>';
						if ( $events ) {
							echo '<ul class="ask-cal__events">';
							foreach ( $events as $item ) {
								$event = $item['event'];
								$label = '';
								if ( ! $item['first'] ) {
									$label = __( 'Continues', 'academica-companion' );
								} elseif ( ! $event['all_day'] ) {
									$label = wp_date( $time, $event['start']->getTimestamp() );
								}
								echo '<li><a href="' . esc_url( get_permalink( $item['id'] ) ) . '">';
								if ( $label ) {
									echo '<span class="ask-cal__time">' . esc_html( $label ) . '</span> ';
								}
								echo '<span class="ask-cal__name">' . esc_html( get_the_title( $item['id'] ) ) . '</span></a></li>';
							}
							echo '</ul>';
						}
						echo '</td>';
					}
					if ( 6 === $cell % 7 ) {
						echo '</tr>';
					}
				}
				?>
			</tbody>
		</table>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * The address that shows a month, for a calendar in a page: the current
 * address with ask_month in it.
 *
 * @param string $month Month as Y-m, or '' for the current month.
 * @return string
 */
function academica_school_kit_calendar_block_url( $month ) {
	return $month ? add_query_arg( 'ask_month', $month ) : remove_query_arg( 'ask_month' );
}

/**
 * Server render: Events Calendar block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function academica_school_kit_render_events_calendar_block( $attributes ) {
	$month = isset( $_GET['ask_month'] ) ? sanitize_text_field( wp_unslash( $_GET['ask_month'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which month to show.
	return '<div ' . get_block_wrapper_attributes( array( 'class' => 'ask-events-calendar' ) ) . '>' . academica_school_kit_render_calendar(
		array(
			'month'         => $month,
			'category'      => isset( $attributes['category'] ) ? sanitize_title( $attributes['category'] ) : '',
			'heading_level' => isset( $attributes['headingLevel'] ) ? (int) $attributes['headingLevel'] : 2,
		)
	) . '</div>';
}
