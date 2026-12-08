<?php
/**
 * Output of a calendar for block, widget and shortcode.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Render;

use GruVer\Calendar\Admin\SettingsPage;
use GruVer\Calendar\Feeds\Cache;
use GruVer\Calendar\Feeds\Settings;
use GruVer\Calendar\Ics\Event;
use GruVer\Calendar\Ics\Occurrences;

/**
 * Reads only the stored copy of the calendar, never GruVer itself.
 */
final class View {

	public const STYLE = 'gruver-calendar';

	/**
	 * GruVer marks birthdays with this UID prefix.
	 */
	private const BIRTHDAY_UID = 'app.gruver.de-birthday-';

	/**
	 * Render a calendar.
	 *
	 * @param array{feed?: string, view?: string, count?: int, compact?: bool} $args Feed key, view (list/month, empty
	 *                                                                             for the default), number of events
	 *                                                                             in the list, compact list.
	 */
	public static function render( array $args ): string {
		$feed = Settings::feed( (string) ( $args['feed'] ?? '' ) );
		if ( null === $feed ) {
			return self::admin_hint( __( 'GruVer Calendar: no calendar has been set up yet.', 'gruver-calendar' ) );
		}
		wp_enqueue_style( self::STYLE );

		$options = Settings::options();
		$view    = (string) ( $args['view'] ?? '' );
		$view    = in_array( $view, Settings::VIEWS, true ) ? $view : $options['view'];
		$state   = Cache::get( $feed->key );
		$events  = $feed->birthdays ? $state['events'] : array_values(
			array_filter( $state['events'], static fn ( Event $event ): bool => ! str_starts_with( $event->uid, self::BIRTHDAY_UID ) )
		);
		$hint    = null === $state['fetched_at'] ? self::admin_hint( __( 'GruVer Calendar: the calendar has not been loaded yet. Check the status in the settings.', 'gruver-calendar' ) ) : '';

		$html = 'month' === $view
			? MonthView::render( $events, Format::now(), self::requested_month() )
			: ListView::render( Occurrences::upcoming( $events, Format::now(), max( 1, min( 100, (int) ( $args['count'] ?? 5 ) ) ) ), ! empty( $args['compact'] ) );

		if ( $options['credit'] ) {
			$html .= '<p class="gruver-calendar__credit">' . sprintf(
				/* translators: %s: link to GruVer */
				esc_html__( 'Calendar provided by %s', 'gruver-calendar' ),
				'<a href="https://www.gruver.de">GruVer</a>'
			) . '</p>';
		}

		return $hint . '<div class="gruver-calendar gruver-calendar--' . esc_attr( $view ) . '">' . $html . '</div>';
	}

	/**
	 * Month from the query string (gruver_month=2026-10), if valid.
	 */
	private static function requested_month(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation between months.
		$month = isset( $_GET[ MonthView::QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ MonthView::QUERY_ARG ] ) ) : '';

		return preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ? $month : null;
	}

	/**
	 * A hint for administrators; visitors see nothing.
	 *
	 * @param string $message Message.
	 */
	private static function admin_hint( string $message ): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}

		return '<p class="gruver-calendar__admin-hint">' . esc_html( $message ) . ' <a href="' . esc_url( SettingsPage::url() ) . '">'
			. esc_html__( 'Open settings', 'gruver-calendar' ) . '</a></p>';
	}
}
