<?php
/**
 * Turns widget settings into the markup BooknTalk's widget.js reads.
 *
 * The shortcode and the block both end here, so they always write the same thing. The plugin draws nothing
 * itself: it writes a `data-bookntalk` element (or a link carrying `data-bookntalk-popup`) and enqueues
 * widget.js from bookntalk.com once per page, which mounts every widget it finds.
 *
 * @package BooknTalk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Widget rendering.
 */
class BooknTalk_Widget {

	const SCRIPT_HANDLE = 'bookntalk-widget';

	const TYPES = array( 'inline', 'floating', 'popup' );

	const DEFAULT_COLOR = '#2c3930';

	/**
	 * The BooknTalk origin. Filterable so a staging server can be tried without editing the plugin.
	 *
	 * @return string Origin without a trailing slash.
	 */
	public static function origin() {
		$origin = apply_filters( 'bookntalk_origin', 'https://bookntalk.com' );
		return untrailingslashit( esc_url_raw( $origin ) );
	}

	/**
	 * Registers widget.js; it is only enqueued on pages that carry a widget.
	 */
	public static function register_script() {
		wp_register_script(
			self::SCRIPT_HANDLE,
			self::origin() . '/content/widget.js',
			array(),
			BOOKNTALK_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * `[bookntalk event="..."]`.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Markup.
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'event'    => '',
				'tenant'   => '',
				'type'     => 'inline',
				'size'     => 'standard',
				'label'    => '',
				'color'    => '',
				'branding' => '',
			),
			$atts,
			'bookntalk'
		);
		return self::render( $atts );
	}

	/**
	 * Renders one widget.
	 *
	 * @param array $atts event, tenant, type, size, label, color, branding.
	 * @return string Markup, or a note for editors when the widget cannot be drawn.
	 */
	public static function render( $atts ) {
		$target = self::resolve_event( (string) ( $atts['event'] ?? '' ), (string) ( $atts['tenant'] ?? '' ) );
		if ( null === $target ) {
			return self::editor_note( __( 'BooknTalk: choose an event. Paste its link, or set your BooknTalk username under Settings › BooknTalk and use the event’s short name.', 'bookntalk-booking-widget' ) );
		}

		$type     = in_array( $atts['type'] ?? '', self::TYPES, true ) ? $atts['type'] : 'inline';
		$branding = self::branding( (string) ( $atts['branding'] ?? '' ) );
		$label    = trim( (string) ( $atts['label'] ?? '' ) );
		$label    = '' !== $label ? $label : __( 'Book a call', 'bookntalk-booking-widget' );

		self::enqueue();

		$common = sprintf(
			'data-tenant="%s" data-event="%s"%s',
			esc_attr( $target['tenant'] ),
			esc_attr( $target['event'] ),
			$branding ? '' : ' data-branding="off"'
		);

		if ( 'popup' === $type ) {
			// A real link to the booking page: it still books with scripts off, and widget.js turns it into the popup.
			return sprintf(
				'<a class="bookntalk-popup-link wp-element-button" href="%s" data-bookntalk-popup %s>%s</a>',
				esc_url( self::event_url( $target ) ),
				$common,
				esc_html( $label )
			);
		}

		if ( 'floating' === $type ) {
			$color = sanitize_hex_color( (string) ( $atts['color'] ?? '' ) );
			return sprintf(
				'<div class="bookntalk-widget" data-bookntalk="floating" %s data-label="%s" data-color="%s"></div>',
				$common,
				esc_attr( $label ),
				esc_attr( $color ? $color : self::DEFAULT_COLOR )
			);
		}

		return sprintf(
			'<div class="bookntalk-widget" data-bookntalk="inline" %s%s><noscript><a href="%s">%s</a></noscript></div>',
			$common,
			'compact' === ( $atts['size'] ?? '' ) ? ' data-size="compact"' : '',
			esc_url( self::event_url( $target ) ),
			esc_html__( 'Book an appointment', 'bookntalk-booking-widget' )
		);
	}

	/**
	 * Works out which event to show from what the site owner typed: a full event link
	 * (https://bookntalk.com/{username}/e/{event}), or the event's short name with a username from the
	 * attribute or the settings page.
	 *
	 * @param string $event  Event link or short name.
	 * @param string $tenant Username, optional.
	 * @return array{tenant:string,event:string}|null
	 */
	public static function resolve_event( $event, $tenant ) {
		$event = trim( $event );
		if ( '' === $event ) {
			return null;
		}

		if ( preg_match( '#^https?://[^/]+/([^/?\#]+)/e/([^/?\#]+)/?(?:[?\#].*)?$#i', $event, $m ) ) {
			return self::clean( $m[1], $m[2] );
		}

		$tenant = trim( $tenant );
		if ( '' === $tenant ) {
			$tenant = (string) get_option( BooknTalk_Settings::OPTION_USERNAME, '' );
		}
		return self::clean( $tenant, $event );
	}

	/**
	 * Keeps only what a BooknTalk username or event short name can contain.
	 *
	 * @param string $tenant Username.
	 * @param string $event  Event short name.
	 * @return array{tenant:string,event:string}|null
	 */
	private static function clean( $tenant, $event ) {
		$tenant = sanitize_title( $tenant );
		$event  = sanitize_title( $event );
		if ( '' === $tenant || '' === $event ) {
			return null;
		}
		return array(
			'tenant' => $tenant,
			'event'  => $event,
		);
	}

	/**
	 * The event's public booking page.
	 *
	 * @param array{tenant:string,event:string} $target Event.
	 * @return string URL.
	 */
	public static function event_url( $target ) {
		return self::origin() . '/' . rawurlencode( $target['tenant'] ) . '/e/' . rawurlencode( $target['event'] );
	}

	/**
	 * Whether the "Booking by BooknTalk" line shows: the widget's own choice, else the site-wide default.
	 *
	 * @param string $value 'on', 'off' or '' for the default.
	 * @return bool
	 */
	private static function branding( $value ) {
		if ( 'off' === $value || 'false' === $value || '0' === $value ) {
			return false;
		}
		if ( 'on' === $value || 'true' === $value || '1' === $value ) {
			return true;
		}
		return '1' === (string) get_option( BooknTalk_Settings::OPTION_BRANDING, '1' );
	}

	/**
	 * Enqueues widget.js once, whatever the number of widgets on the page.
	 */
	private static function enqueue() {
		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			self::register_script();
		}
		wp_enqueue_script( self::SCRIPT_HANDLE );
	}

	/**
	 * A hint only people who can edit the page see; visitors get nothing rather than a broken box.
	 *
	 * @param string $message Hint.
	 * @return string Markup.
	 */
	private static function editor_note( $message ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<p class="bookntalk-notice">' . esc_html( $message ) . '</p>';
	}
}
