<?php
/**
 * Event list.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Render;

use GruVer\Calendar\Ics\Event;

/**
 * Upcoming events with date, time, title, location and an expandable description (details element, no JavaScript).
 * The compact variant for narrow widget areas shows date and title only.
 */
final class ListView {

	/**
	 * Render a list of occurrences.
	 *
	 * @param Event[] $events  Occurrences, sorted.
	 * @param bool    $compact Date and title only.
	 * @param string  $empty_text Text without events, default: "No upcoming events".
	 */
	public static function render( array $events, bool $compact = false, string $empty_text = '' ): string {
		if ( array() === $events ) {
			return '<p class="gruver-calendar__empty">' . esc_html( '' !== $empty_text ? $empty_text : __( 'No upcoming events.', 'gruver-calendar' ) ) . '</p>';
		}
		$html = '<ul class="gruver-calendar__list' . ( $compact ? ' gruver-calendar__list--compact' : '' ) . '">';
		foreach ( $events as $event ) {
			$html .= $compact ? self::compact_item( $event ) : self::item( $event );
		}

		return $html . '</ul>';
	}

	/**
	 * Full list entry.
	 *
	 * @param Event $event Occurrence.
	 */
	private static function item( Event $event ): string {
		$meta = array_filter( array( Format::when( $event ), $event->location ), static fn ( string $part ): bool => '' !== $part );
		$html = '<li class="gruver-calendar__item">' . self::date_badge( $event->start )
			. '<div class="gruver-calendar__body">'
			. '<p class="gruver-calendar__title">' . self::title( $event ) . '</p>'
			. '<p class="gruver-calendar__meta">' . implode( ' · ', array_map( 'esc_html', $meta ) ) . '</p>';
		if ( '' !== $event->description ) {
			$html .= '<details class="gruver-calendar__details"><summary>' . esc_html__( 'Details', 'gruver-calendar' ) . '</summary>'
				. '<div class="gruver-calendar__description">' . self::description( $event->description ) . '</div></details>';
		}

		return $html . '</div></li>';
	}

	/**
	 * Compact list entry.
	 *
	 * @param Event $event Occurrence.
	 */
	private static function compact_item( Event $event ): string {
		return '<li class="gruver-calendar__item">'
			. '<time class="gruver-calendar__when" datetime="' . esc_attr( $event->start->format( 'Y-m-d' ) ) . '">' . esc_html( Format::day( $event->start ) ) . '</time> '
			. '<span class="gruver-calendar__title">' . self::title( $event ) . '</span></li>';
	}

	/**
	 * Calendar-sheet style date.
	 *
	 * @param \DateTimeImmutable $day Start of the event.
	 */
	private static function date_badge( \DateTimeImmutable $day ): string {
		return '<time class="gruver-calendar__date" datetime="' . esc_attr( $day->format( 'Y-m-d' ) ) . '">'
			. '<span class="gruver-calendar__weekday">' . esc_html( Format::date( 'D', $day ) ) . '</span>'
			. '<span class="gruver-calendar__daynum">' . esc_html( Format::date( 'j', $day ) ) . '</span>'
			. '<span class="gruver-calendar__month">' . esc_html( Format::date( 'M', $day ) ) . '</span>'
			. '</time>';
	}

	/**
	 * Title, linked if the feed has a link.
	 *
	 * @param Event $event Occurrence.
	 */
	public static function title( Event $event ): string {
		$title = esc_html( '' !== $event->summary ? $event->summary : __( '(no title)', 'gruver-calendar' ) );

		return '' !== $event->url ? '<a href="' . esc_url( $event->url ) . '">' . $title . '</a>' : $title;
	}

	/**
	 * Plain-text description with line breaks and clickable links.
	 *
	 * @param string $text Description.
	 */
	private static function description( string $text ): string {
		return wp_kses(
			make_clickable( nl2br( esc_html( $text ), false ) ),
			array(
				'a'  => array(
					'href' => true,
					'rel'  => true,
				),
				'br' => array(),
			)
		);
	}
}
