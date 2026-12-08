<?php
/**
 * Month view.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Render;

use GruVer\Calendar\Ics\Event;
use GruVer\Calendar\Ics\Occurrences;

/**
 * Month grid rendered on the server, paged with a query argument (works without JavaScript). The same month is also
 * rendered as a list; CSS container queries show the list instead of the grid in narrow containers.
 *
 * Paging is limited to the months the feed covers, so crawlers cannot page through empty months forever, and the
 * links are nofollow.
 */
final class MonthView {

	public const QUERY_ARG = 'gruver_month';

	/**
	 * Render a month.
	 *
	 * @param Event[]            $events    Events from the feed.
	 * @param \DateTimeImmutable $now       Current wall-clock time.
	 * @param ?string            $requested Month as Y-m from the query string.
	 */
	public static function render( array $events, \DateTimeImmutable $now, ?string $requested ): string {
		$current = $now->modify( 'first day of this month' )->setTime( 0, 0 );
		$range   = Occurrences::range( $events );
		$min     = $current;
		$max     = $current;
		if ( null !== $range ) {
			$min = min( $min, $range['first']->modify( 'first day of this month' )->setTime( 0, 0 ) );
			$max = max( $max, $range['last']->modify( '-1 second' )->modify( 'first day of this month' )->setTime( 0, 0 ) );
		}
		$month = null === $requested ? $current : new \DateTimeImmutable( $requested . '-01', new \DateTimeZone( 'UTC' ) );
		$month = min( max( $month, $min ), $max );
		$next  = $month->modify( '+1 month' );

		$offset     = ( (int) $month->format( 'w' ) - (int) get_option( 'start_of_week', 1 ) + 7 ) % 7;
		$grid_start = $month->modify( '-' . $offset . ' days' );
		$weeks      = (int) ceil( ( $offset + (int) $month->format( 't' ) ) / 7 );
		$grid_end   = $grid_start->modify( '+' . ( $weeks * 7 ) . ' days' );
		$in_grid    = Occurrences::between( $events, $grid_start, $grid_end );
		$heading_id = wp_unique_id( 'gruver-calendar-month-' );

		return self::navigation( $month, $month > $min, $month < $max, $heading_id )
			. self::grid( $in_grid, $month, $grid_start, $weeks, $now, $heading_id )
			. '<div class="gruver-calendar__month-list">'
			. ListView::render( Occurrences::between( $in_grid, $month, $next ), false, __( 'No events this month.', 'gruver-calendar' ) )
			. '</div>';
	}

	/**
	 * Heading with links to the previous and next month.
	 *
	 * @param \DateTimeImmutable $month      First day of the month.
	 * @param bool               $has_prev   Whether an earlier month may be shown.
	 * @param bool               $has_next   Whether a later month may be shown.
	 * @param string             $heading_id ID of the heading.
	 */
	private static function navigation( \DateTimeImmutable $month, bool $has_prev, bool $has_next, string $heading_id ): string {
		$prev  = $month->modify( '-1 month' );
		$next  = $month->modify( '+1 month' );
		$html  = '<div class="gruver-calendar__nav">';
		$html .= $has_prev
			? '<a class="gruver-calendar__nav-link" rel="nofollow" href="' . esc_url( add_query_arg( self::QUERY_ARG, $prev->format( 'Y-m' ) ) ) . '"><span aria-hidden="true">‹</span> '
				. '<span class="gruver-calendar__sr">' . esc_html__( 'Previous month:', 'gruver-calendar' ) . ' </span>' . esc_html( Format::date( 'F', $prev ) ) . '</a>'
			: '<span></span>';
		/* translators: month and year above the month view, see https://www.php.net/manual/datetime.format.php */
		$html .= '<span class="gruver-calendar__heading" id="' . esc_attr( $heading_id ) . '">' . esc_html( Format::date( __( 'F Y', 'gruver-calendar' ), $month ) ) . '</span>';
		$html .= $has_next
			? '<a class="gruver-calendar__nav-link" rel="nofollow" href="' . esc_url( add_query_arg( self::QUERY_ARG, $next->format( 'Y-m' ) ) ) . '">'
				. '<span class="gruver-calendar__sr">' . esc_html__( 'Next month:', 'gruver-calendar' ) . ' </span>' . esc_html( Format::date( 'F', $next ) ) . ' <span aria-hidden="true">›</span></a>'
			: '<span></span>';

		return $html . '</div>';
	}

	/**
	 * The month grid as a table.
	 *
	 * @param Event[]            $events     Occurrences within the grid.
	 * @param \DateTimeImmutable $month      First day of the month.
	 * @param \DateTimeImmutable $grid_start First day of the grid.
	 * @param int                $weeks      Number of rows.
	 * @param \DateTimeImmutable $now        Current wall-clock time.
	 * @param string             $heading_id ID of the heading.
	 */
	private static function grid( array $events, \DateTimeImmutable $month, \DateTimeImmutable $grid_start, int $weeks, \DateTimeImmutable $now, string $heading_id ): string {
		$html = '<table class="gruver-calendar__grid" aria-labelledby="' . esc_attr( $heading_id ) . '"><thead><tr>';
		for ( $i = 0; $i < 7; $i++ ) {
			$day   = $grid_start->modify( '+' . $i . ' days' );
			$html .= '<th scope="col"><abbr title="' . esc_attr( Format::date( 'l', $day ) ) . '">' . esc_html( Format::date( 'D', $day ) ) . '</abbr></th>';
		}
		$html .= '</tr></thead><tbody>';
		$today = $now->format( 'Y-m-d' );
		for ( $week = 0; $week < $weeks; $week++ ) {
			$html .= '<tr>';
			for ( $i = 0; $i < 7; $i++ ) {
				$day   = $grid_start->modify( '+' . ( $week * 7 + $i ) . ' days' );
				$html .= self::cell( $events, $day, $day->format( 'm' ) === $month->format( 'm' ), $day->format( 'Y-m-d' ) === $today );
			}
			$html .= '</tr>';
		}

		return $html . '</tbody></table>';
	}

	/**
	 * One day of the grid.
	 *
	 * @param Event[]            $events   Occurrences within the grid.
	 * @param \DateTimeImmutable $day      The day, 00:00.
	 * @param bool               $in_month Whether the day belongs to the shown month.
	 * @param bool               $is_today Whether the day is today.
	 */
	private static function cell( array $events, \DateTimeImmutable $day, bool $in_month, bool $is_today ): string {
		$classes = array( 'gruver-calendar__cell' );
		if ( ! $in_month ) {
			$classes[] = 'is-outside';
		}
		if ( $is_today ) {
			$classes[] = 'is-today';
		}
		$html  = '<td class="' . esc_attr( implode( ' ', $classes ) ) . '"' . ( $is_today ? ' aria-current="date"' : '' ) . '>';
		$html .= '<span class="gruver-calendar__cell-day">' . esc_html( Format::date( 'j', $day ) ) . '</span>';
		$end   = $day->modify( '+1 day' );
		$items = '';
		foreach ( $events as $event ) {
			if ( $event->end <= $day || $event->start >= $end ) {
				continue;
			}
			$starts = $event->start >= $day;
			$time   = ! $event->all_day && $starts ? '<span class="gruver-calendar__cell-time">' . esc_html( Format::time( $event->start ) ) . '</span> ' : '';
			$items .= '<li class="gruver-calendar__cell-event' . ( $starts ? '' : ' is-continued' ) . '">' . $time . ListView::title( $event ) . '</li>';
		}
		if ( '' !== $items ) {
			$html .= '<ul class="gruver-calendar__cell-events">' . $items . '</ul>';
		}

		return $html . '</td>';
	}
}
