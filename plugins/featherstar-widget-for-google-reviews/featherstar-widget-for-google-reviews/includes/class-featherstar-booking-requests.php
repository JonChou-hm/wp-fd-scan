<?php
/**
 * Google review requests after appointments booked with Amelia, Bookly or LatePoint: some days after an appointment
 * took place, one polite email asks the customer for a Google review. The site sends it through its own wp_mail, in
 * the Featherstar card design; Featherstar's servers are not involved and store nothing.
 *
 * The booking plugins share no "the appointment took place" event: Amelia has no completed status, Bookly has no
 * hooks, and LatePoint's completed status is set by hand, if at all. So once an hour the plugin looks for appointments
 * that ended the chosen number of days ago and are approved (or completed, or done) at that moment; cancelled,
 * rejected, no-show, pending and waiting-list bookings never get one. An appointment that is moved, cancelled or
 * marked as a no-show before then is simply not found. Only appointments that end after the requests were switched
 * on count, so switching them on never mails past customers.
 *
 * The rules of the requests after orders (Featherstar_Review_Requests) apply, with the same request log and
 * unsubscribe list: everyone gets the same Google link, nothing is offered in return, at most one request per address
 * in 12 months (orders and appointments together), and an unsubscribe link in every email.
 *
 * @package Featherstar
 */

defined( 'ABSPATH' ) || exit;

require_once FEATHERSTAR_DIR . 'includes/booking/class-featherstar-booking-source.php';
require_once FEATHERSTAR_DIR . 'includes/booking/class-featherstar-booking-amelia.php';
require_once FEATHERSTAR_DIR . 'includes/booking/class-featherstar-booking-bookly.php';
require_once FEATHERSTAR_DIR . 'includes/booking/class-featherstar-booking-latepoint.php';

final class Featherstar_Booking_Requests {

	const OPTION   = 'featherstar_booking_requests';       // the settings
	const DONE     = 'featherstar_booking_requests_done';  // "source:booking id" => array( time, result )
	const SWEEP    = 'featherstar_booking_requests_sweep'; // the hourly WP-Cron event
	const LOCK     = 'featherstar_booking_requests_lock';
	const TEST     = 'featherstar_booking_request_test';
	const LOOKBACK = 1209600; // 14 days: an appointment approved late, or a site whose cron did not run, still gets its request
	const KEEP     = 5184000; // 60 days in the log: by then an appointment is long past the look-back
	const BATCH    = 20;      // requests per run; the rest a few minutes later
	const SOURCES  = array( 'Featherstar_Booking_Amelia', 'Featherstar_Booking_Bookly', 'Featherstar_Booking_LatePoint' );

	/** @var Featherstar_Booking_Source[]|null The booking plugins active on this site, by id. */
	private static $sources = null;

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'load' ), 20 );
		add_action( self::SWEEP, array( __CLASS__, 'sweep' ) );
	}

	/** Once every plugin has loaded: hooks in only when a supported booking plugin is active. */
	public static function load() {
		if ( ! self::sources() ) {
			return;
		}
		Featherstar_Review_Requests::init_shared();
		$s = self::settings();
		if ( $s['enabled'] && 'checkbox' === $s['consent'] ) {
			foreach ( self::sources() as $source ) {
				$source->consent_hooks();
			}
		}
		// Orders that pay for a booking get no request after the order (the appointment may be ahead): see ticket_or_booking().
		add_filter( 'featherstar_review_request_skip_order', array( __CLASS__, 'skip_booking_order' ), 5, 2 );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
			add_action( 'admin_init', array( __CLASS__, 'keep_scheduled' ) );
			add_action( 'admin_post_' . self::TEST, array( __CLASS__, 'send_test' ) );
			add_action( 'wp_ajax_featherstar_booking_preview', array( __CLASS__, 'ajax_preview' ) );
		}
	}

	/** The supported booking plugins that are active, by id. Known for sure once every plugin has loaded. */
	public static function sources() {
		if ( null !== self::$sources ) {
			return self::$sources;
		}
		$found = array();
		foreach ( self::SOURCES as $class ) {
			$source = new $class();
			if ( $source->active() ) {
				$found[ $source->id ] = $source;
			}
		}
		if ( did_action( 'plugins_loaded' ) ) {
			self::$sources = $found;
		}
		return $found;
	}

	/**
	 * The settings, with their defaults. Off until the site turns it on.
	 *
	 * @param array|null $s Values to use instead of the saved ones (the preview of the settings page).
	 */
	public static function settings( $s = null ) {
		$s = null === $s ? get_option( self::OPTION, array() ) : $s;
		$s = is_array( $s ) ? $s : array();
		return array(
			'enabled'     => ! empty( $s['enabled'] ),
			'since'       => (int) ( $s['since'] ?? 0 ),
			'delay'       => max( 1, min( 30, (int) ( $s['delay'] ?? 1 ) ) ),
			// Who gets it: every customer by default (every email has an unsubscribe link), or only customers who tick
			// the consent box the plugin then adds to the booking form.
			'consent'     => ( isset( $s['consent'] ) && 'checkbox' === $s['consent'] ) ? 'checkbox' : 'existing_customer',
			'subject'     => trim( (string) ( $s['subject'] ?? '' ) ),
			'heading'     => trim( (string) ( $s['heading'] ?? '' ) ),
			'button_text' => trim( (string) ( $s['button_text'] ?? '' ) ),
			'logo'        => trim( (string) ( $s['logo'] ?? '' ) ),
			'accent'      => self::colour( $s['accent'] ?? '', '#b8740f' ),
			'background'  => self::colour( $s['background'] ?? '', '#f5f1ea' ),
			'stars'       => ! isset( $s['stars'] ) || ! empty( $s['stars'] ),
			'credit'      => ! empty( $s['credit'] ),
		);
	}

	/** A #rrggbb colour, or the fallback. */
	private static function colour( $c, $fallback ) {
		$c = (string) $c;
		return preg_match( '/^#[0-9a-f]{6}$/i', $c ) ? strtolower( $c ) : $fallback;
	}

	public static function register_setting() {
		register_setting(
			'featherstar_booking_requests',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = self::settings();
		$on    = ! empty( $input['enabled'] );
		return array(
			'enabled'     => $on ? 1 : 0,
			// Appointments that ended before the requests were switched on never get one.
			'since'       => $on ? ( $old['enabled'] && $old['since'] ? $old['since'] : time() ) : 0,
			'delay'       => max( 1, min( 30, absint( $input['delay'] ?? 1 ) ) ),
			'consent'     => isset( $input['consent'] ) && 'checkbox' === $input['consent'] ? 'checkbox' : 'existing_customer',
			'subject'     => sanitize_text_field( (string) ( $input['subject'] ?? '' ) ),
			'heading'     => sanitize_text_field( (string) ( $input['heading'] ?? '' ) ),
			'button_text' => sanitize_text_field( (string) ( $input['button_text'] ?? '' ) ),
			'logo'        => esc_url_raw( trim( (string) ( $input['logo'] ?? '' ) ), array( 'http', 'https' ) ),
			'accent'      => self::colour( $input['accent'] ?? '', '#b8740f' ),
			'background'  => self::colour( $input['background'] ?? '', '#f5f1ea' ),
			'stars'       => empty( $input['stars'] ) ? 0 : 1,
			'credit'      => empty( $input['credit'] ) ? 0 : 1,
		);
	}

	/** The hourly look runs while the requests are on, and stops when they are off. */
	public static function keep_scheduled() {
		$on   = self::settings()['enabled'];
		$next = wp_next_scheduled( self::SWEEP );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::SWEEP );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::SWEEP );
		}
	}

	/** Once an hour: one request for each appointment that ended the chosen number of days ago and took place. */
	public static function sweep() {
		$s = self::settings();
		if ( ! $s['enabled'] || ! self::sources() ) {
			wp_clear_scheduled_hook( self::SWEEP );
			return;
		}
		// Nothing goes out without a review link: appointments wait for one, up to the look-back.
		if ( '' === Featherstar_Review_Requests::review_url() || get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );
		$to   = time() - DAY_IN_SECONDS * $s['delay'];
		$from = max( $s['since'], $to - self::LOOKBACK );
		$left = self::BATCH;
		$done = self::done();
		foreach ( $from < $to ? self::sources() : array() as $source ) {
			foreach ( $source->due( $from, $to ) as $booking ) {
				$key = $source->id . ':' . $booking['id'];
				if ( isset( $done[ $key ] ) ) {
					continue;
				}
				if ( $left < 1 ) {
					wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::SWEEP );
					break 2;
				}
				--$left;
				// Logged before it is sent: a run that stops halfway never sends the same request twice.
				self::mark( $key, 'sending' );
				$done = self::mark( $key, self::request( $source, $booking, $s ) );
			}
		}
		delete_transient( self::LOCK );
	}

	/**
	 * One booking that took place: checks the address, then sends. Returns what happened, for the log: sent, failed,
	 * no_email, no_consent, unsubscribed, recent (a request in the last 12 months), skipped (by the filter), no_link.
	 */
	private static function request( $source, $booking, $s ) {
		$email = trim( (string) $booking['email'] );
		if ( ! is_email( $email ) ) {
			return 'no_email';
		}
		if ( 'checkbox' === $s['consent'] && empty( $booking['consent'] ) ) {
			return 'no_consent';
		}
		$blocked = Featherstar_Review_Requests::blocked( $email );
		if ( '' !== $blocked ) {
			return $blocked;
		}
		/**
		 * Filters whether a booking that took place gets no Google review request.
		 *
		 * @param bool   $skip    False.
		 * @param array  $booking id, email, first_name, locale, end (Unix time), consent, location.
		 * @param string $source  amelia, bookly or latepoint.
		 */
		if ( apply_filters( 'featherstar_review_request_skip_booking', false, $booking, $source->id ) ) {
			return 'skipped';
		}
		/**
		 * Filters the Google review link of a request after an appointment, for example to point to another location.
		 *
		 * @param string $url     The review link of the widget chosen on the Featherstar settings page.
		 * @param array  $booking id, email, first_name, locale, end (Unix time), consent, location.
		 * @param string $source  amelia, bookly or latepoint.
		 */
		$link = (string) apply_filters( 'featherstar_booking_review_request_link', Featherstar_Review_Requests::review_url(), $booking, $source->id );
		if ( 0 !== strpos( $link, 'https://' ) ) {
			return 'no_link';
		}
		if ( ! self::send( $email, (string) $booking['first_name'], (string) $booking['locale'], $link, $source->reply_to() ) ) {
			return 'failed';
		}
		Featherstar_Review_Requests::log_request( $email, true );
		return 'sent';
	}

	/** The request log: "source:booking id" => array( time, result ). */
	private static function done() {
		$done = get_option( self::DONE, array() );
		return is_array( $done ) ? $done : array();
	}

	/** Writes one entry of the request log, dropping entries older than two months. Returns the log. */
	private static function mark( $key, $result ) {
		$done         = self::done();
		$done[ $key ] = array( time(), (string) $result );
		$cut          = time() - self::KEEP;
		$done         = array_filter(
			$done,
			static function ( $entry ) use ( $cut ) {
				return is_array( $entry ) && (int) $entry[0] > $cut;
			}
		);
		update_option( self::DONE, $done, false );
		return $done;
	}

	/** Orders that pay for a booking of an active booking plugin get no request after the order. */
	public static function skip_booking_order( $skip, $order ) {
		foreach ( $skip ? array() : self::sources() as $source ) {
			if ( $source->pays_for_booking( $order ) ) {
				return true;
			}
		}
		return $skip;
	}

	/**
	 * Builds one request and sends it through the site's own wp_mail: the Featherstar card as HTML, with a plain-text
	 * version for mail apps that prefer it.
	 *
	 * @param string $to         Recipient.
	 * @param string $first_name For the greeting, or ''.
	 * @param string $locale     The customer's language ('de_DE', 'de'), or '' for the site's.
	 * @param string $link       Google review link.
	 * @param string $reply_to   The business's address for replies, or ''.
	 * @return bool Whether wp_mail accepted it.
	 */
	public static function send( $to, $first_name, $locale, $link, $reply_to = '' ) {
		$mail    = self::email( $to, $first_name, Featherstar_Review_Requests::lang( '' !== $locale ? $locale : get_locale() ), $link );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		$plain = $mail['plain'];
		$alt   = static function ( $phpmailer ) use ( $plain ) {
			$phpmailer->AltBody = $plain; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.
		};
		// WordPress's default sender name is "WordPress": the business's name reads better. Mail plugins' names stay.
		$shop = $mail['shop'];
		$name = static function ( $from ) use ( $shop ) {
			return 'WordPress' === $from && '' !== $shop ? $shop : $from;
		};
		add_action( 'phpmailer_init', $alt );
		add_filter( 'wp_mail_from_name', $name );
		$sent = wp_mail( $to, $mail['subject'], $mail['html'], $headers );
		remove_action( 'phpmailer_init', $alt );
		remove_filter( 'wp_mail_from_name', $name );
		return (bool) $sent;
	}

	/**
	 * One request's subject, HTML and plain text, in the built-in texts of a language or the site's own.
	 *
	 * @param array|null $s Settings to use instead of the saved ones (the preview).
	 * @return array subject, html, plain, shop.
	 */
	public static function email( $to, $first_name, $lang, $link, $s = null ) {
		$s        = is_array( $s ) ? $s : self::settings();
		$t        = Featherstar_Review_Requests::texts( $lang, true );
		$shop     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$vars     = array(
			'{shop_name}'   => $shop,
			'{first_name}'  => (string) $first_name,
			'{review_link}' => $link,
		);
		$greeting = '' !== trim( (string) $first_name ) && '' !== $t['named'] ? $t['named'] : $t['greeting'];
		$args     = array(
			'email_heading'      => strtr( '' !== $s['heading'] ? $s['heading'] : $t['heading'], $vars ),
			'greeting'           => strtr( $greeting, $vars ),
			'body'               => strtr( $t['body'], $vars ),
			'review_link'        => $link,
			'button'             => '' !== $s['button_text'] ? strtr( $s['button_text'], $vars ) : $t['button'],
			'footer'             => $t['footer'],
			'unsubscribe_url'    => Featherstar_Review_Requests::unsubscribe_url( $to ),
			'additional_content' => '',
			'shop_name'          => $shop,
			'logo'               => preg_match( '#^https?://#i', $s['logo'] ) ? $s['logo'] : '',
			'accent'             => $s['accent'],
			'background'         => $s['background'],
			'stars'              => $s['stars'],
			'credit'             => $s['credit'],
			'credit_ref'         => 'booking-email',
			'lang'               => Featherstar_Review_Requests::lang( $lang ),
		);
		return array(
			'subject' => strtr( '' !== $s['subject'] ? $s['subject'] : $t['subject'], $vars ),
			'html'    => self::html( $args ),
			'plain'   => self::plain( $args ),
			'shop'    => $shop,
		);
	}

	/**
	 * The Featherstar card, the same template as the WooCommerce email's. A theme can override it with
	 * yourtheme/featherstar/emails/featherstar-review-request-card.php.
	 */
	private static function html( $args ) {
		$template = locate_template( 'featherstar/emails/featherstar-review-request-card.php' );
		ob_start();
		self::card( '' !== $template ? $template : FEATHERSTAR_DIR . 'templates/emails/featherstar-review-request-card.php', $args );
		return (string) ob_get_clean();
	}

	/** Renders the card template with its variables (see the template's header). */
	private static function card( $featherstar_template, $args ) {
		$email_heading      = $args['email_heading'];
		$greeting           = $args['greeting'];
		$body               = $args['body'];
		$review_link        = $args['review_link'];
		$button             = $args['button'];
		$footer             = $args['footer'];
		$unsubscribe_url    = $args['unsubscribe_url'];
		$additional_content = $args['additional_content'];
		$shop_name          = $args['shop_name'];
		$logo               = $args['logo'];
		$accent             = $args['accent'];
		$background         = $args['background'];
		$stars              = $args['stars'];
		$credit             = $args['credit'];
		$credit_ref         = $args['credit_ref'];
		$lang               = $args['lang'];
		include $featherstar_template;
	}

	/** The plain-text version, laid out like the WooCommerce email's. */
	private static function plain( $args ) {
		return '= ' . $args['email_heading'] . " =\n\n"
			. $args['greeting'] . "\n\n"
			. $args['body'] . "\n\n"
			. "----------------------------------------\n\n"
			. sprintf( $args['footer'], $args['unsubscribe_url'] ) . "\n";
	}

	/** The business's address for replies, from the first booking plugin that has one. */
	private static function reply_to() {
		foreach ( self::sources() as $source ) {
			if ( '' !== $source->reply_to() ) {
				return $source->reply_to();
			}
		}
		return '';
	}

	/** "Send a test to myself": the admin's own address, never a customer. */
	public static function send_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( self::TEST );
		$user = wp_get_current_user();
		$link = Featherstar_Review_Requests::review_url();
		$ok   = '' !== $link && self::send( $user->user_email, (string) $user->first_name, get_user_locale(), $link, self::reply_to() );
		// Shown once on the next load of the page; not a URL parameter, which saving the settings would carry along.
		set_transient( self::TEST . '_' . get_current_user_id(), $ok ? 'sent' : 'failed', MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/** Featherstar → Review requests → After appointments (before 0.7.0: Settings → Featherstar → Review requests). */
	public static function page_url() {
		return Featherstar_Admin::url( Featherstar_Admin::REQUESTS, Featherstar_Admin::APPOINTMENTS );
	}

	/** What each result in the request log means, for the settings page. */
	private static function result_text( $result ) {
		switch ( $result ) {
			case 'sent':
				return __( 'Sent', 'featherstar-widget-for-google-reviews' );
			case 'failed':
				return __( 'Not sent: the site could not send the email', 'featherstar-widget-for-google-reviews' );
			case 'no_email':
				return __( 'Not sent: no valid email address', 'featherstar-widget-for-google-reviews' );
			case 'no_consent':
				return __( 'Not sent: the consent box was not ticked', 'featherstar-widget-for-google-reviews' );
			case 'unsubscribed':
				return __( 'Not sent: unsubscribed', 'featherstar-widget-for-google-reviews' );
			case 'recent':
				return __( 'Not sent: got a request in the last 12 months', 'featherstar-widget-for-google-reviews' );
			case 'skipped':
				return __( 'Not sent: left out by a filter', 'featherstar-widget-for-google-reviews' );
			case 'no_link':
				return __( 'Not sent: no Google review link', 'featherstar-widget-for-google-reviews' );
			default:
				return __( 'Sending', 'featherstar-widget-for-google-reviews' );
		}
	}

	/**
	 * The preview of Featherstar → Review requests → After appointments: the email with the form's settings, not
	 * saved (assets/requests.js). The values are checked as on saving.
	 */
	public static function ajax_preview() {
		check_ajax_referer( 'featherstar_booking_requests-options' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize() checks every value.
		$input = isset( $_POST[ self::OPTION ] ) && is_array( $_POST[ self::OPTION ] ) ? wp_unslash( $_POST[ self::OPTION ] ) : array();
		$user  = wp_get_current_user();
		$link  = Featherstar_Review_Requests::review_url();
		// A name for the sample: the admin's first name, or the name WordPress shows for them.
		$first = '' !== trim( (string) $user->first_name ) ? (string) $user->first_name : (string) $user->display_name;
		$mail  = self::email( $user->user_email, $first, Featherstar_Review_Requests::lang( get_user_locale() ), '' !== $link ? $link : home_url( '/' ), self::settings( self::sanitize( $input ) ) );
		wp_send_json_success(
			array(
				'subject' => $mail['subject'],
				'html'    => $mail['html'],
			)
		);
	}

	/**
	 * Featherstar → Review requests, after appointments: the email's settings with a preview of the email beside
	 * them, the test email and the request log. The form saves the same option as before, through options.php.
	 * Featherstar_Admin::requests_page() prints the heading, and the tabs when the site also has WooCommerce.
	 */
	public static function page() {
		$s     = self::settings();
		$link  = Featherstar_Review_Requests::review_url();
		$stats = Featherstar_Review_Requests::stats();
		$test  = get_transient( self::TEST . '_' . get_current_user_id() );
		$name  = self::OPTION;
		$texts = Featherstar_Review_Requests::texts( get_user_locale(), true );
		if ( false !== $test ) {
			delete_transient( self::TEST . '_' . get_current_user_id() );
			if ( 'sent' === $test ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Test email sent to your own address.', 'featherstar-widget-for-google-reviews' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The test email could not be sent. Check that a widget is chosen under Featherstar → Reviews widget, and your site\'s email setup.', 'featherstar-widget-for-google-reviews' ) . '</p></div>';
			}
		}
		Featherstar_Review_Requests::link_notice( $link );
		$field = static function ( $key, $label, $placeholder = '', $wide = false ) use ( $name, $s ) {
			$id = 'featherstar-booking-' . $key;
			echo '<p class="fs-f' . ( $wide ? ' fs-f-wide' : '' ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( $s[ $key ] ) . '" placeholder="' . esc_attr( $placeholder ) . '"></p>';
		};
		$colour = static function ( $key, $label ) use ( $name, $s ) {
			$id = 'featherstar-booking-' . $key;
			echo '<p class="fs-f"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input type="color" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( $s[ $key ] ) . '"></p>';
		};
		$tick   = static function ( $key, $label ) use ( $name, $s ) {
			echo '<label class="fs-tick"><input type="checkbox" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="1"' . checked( $s[ $key ], true, false ) . '> ' . esc_html( $label ) . '</label>';
		};

		echo '<div class="fs-grid fs-has-side fs-even fs-builder"><div class="fs-main"><div class="fs-card">';
		echo '<form method="post" id="featherstar-email-form" action="options.php" data-preview="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-preview-action="featherstar_booking_preview">';
		settings_fields( 'featherstar_booking_requests' );

		// On or off, and when.
		echo '<div class="fs-row"><h2>' . esc_html__( 'Email after an appointment', 'featherstar-widget-for-google-reviews' ) . '</h2>';
		if ( '' === $link ) {
			// Locked and shown off. What was saved stays (a hidden field), so the email is on again once the widget is chosen.
			if ( $s['enabled'] ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '[enabled]" value="1">';
			}
			echo '<label class="fs-switch fs-switch-locked" title="' . esc_attr__( 'Needs your Google review link first', 'featherstar-widget-for-google-reviews' ) . '"><input type="checkbox" disabled aria-label="' . esc_attr__( 'Email after an appointment', 'featherstar-widget-for-google-reviews' ) . '"><span class="fs-switch-knob" aria-hidden="true"></span><span>' . esc_html__( 'Off', 'featherstar-widget-for-google-reviews' ) . '</span></label></div>';
		} else {
			echo '<label class="fs-switch"><input type="checkbox" name="' . esc_attr( $name ) . '[enabled]" value="1"' . checked( $s['enabled'], true, false ) . '><span class="fs-switch-knob" aria-hidden="true"></span><span class="fs-switch-text" data-on="' . esc_attr__( 'On', 'featherstar-widget-for-google-reviews' ) . '" data-off="' . esc_attr__( 'Off', 'featherstar-widget-for-google-reviews' ) . '">' . ( $s['enabled'] ? esc_html__( 'On', 'featherstar-widget-for-google-reviews' ) : esc_html__( 'Off', 'featherstar-widget-for-google-reviews' ) ) . '</span></label></div>';
		}
		echo '<p class="fs-sub">' . esc_html__( 'Your site emails each customer once after their appointment, asking for an honest Google review. Cancelled, rejected, no-show and pending appointments never get one.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		$days = '<input type="number" class="small-text" min="1" max="30" step="1" name="' . esc_attr( $name ) . '[delay]" value="' . esc_attr( (string) $s['delay'] ) . '" aria-label="' . esc_attr__( 'Days after the appointment', 'featherstar-widget-for-google-reviews' ) . '">';
		/* translators: %s: a number field (1 to 30) */
		echo '<p class="fs-when">' . sprintf( esc_html__( 'Send it %s days after the appointment ends.', 'featherstar-widget-for-google-reviews' ), $days ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $days is built above with esc_attr().
		echo '<p class="fs-hint">' . esc_html__( 'Only appointments that end after you switch this on get one, so past customers are never emailed.', 'featherstar-widget-for-google-reviews' ) . '</p>';

		// Look.
		echo '<h3 class="fs-step">' . esc_html__( 'Design', 'featherstar-widget-for-google-reviews' ) . '</h3><div class="fs-fields">';
		$field( 'logo', __( 'Logo', 'featherstar-widget-for-google-reviews' ), __( 'https://… (empty: your site\'s name)', 'featherstar-widget-for-google-reviews' ), true );
		$colour( 'accent', __( 'Button and stars', 'featherstar-widget-for-google-reviews' ) );
		$colour( 'background', __( 'Background', 'featherstar-widget-for-google-reviews' ) );
		echo '<p class="fs-f fs-f-wide fs-ticks">';
		$tick( 'stars', __( 'Five stars above the button', 'featherstar-widget-for-google-reviews' ) );
		$tick( 'credit', __( '“Sent with Featherstar” at the bottom', 'featherstar-widget-for-google-reviews' ) );
		echo '</p></div>';

		// Text.
		echo '<h3 class="fs-step">' . esc_html__( 'Text', 'featherstar-widget-for-google-reviews' ) . '</h3><div class="fs-fields">';
		$field( 'subject', __( 'Subject', 'featherstar-widget-for-google-reviews' ), $texts['subject'], true );
		$field( 'heading', __( 'Heading', 'featherstar-widget-for-google-reviews' ), $texts['heading'] );
		$field( 'button_text', __( 'Button', 'featherstar-widget-for-google-reviews' ), $texts['button'] );
		echo '</div>';
		echo '<p class="fs-hint">' . esc_html__( 'An empty field uses the built-in text, in the customer\'s language. You can write {first_name} and {shop_name}.', 'featherstar-widget-for-google-reviews' ) . '</p>';

		// The rest, folded away.
		echo '<details class="fs-more"><summary>' . esc_html__( 'More options', 'featherstar-widget-for-google-reviews' ) . '</summary><div class="fs-fields">';
		echo '<p class="fs-f fs-f-wide"><label for="featherstar-booking-consent">' . esc_html__( 'Who gets it', 'featherstar-widget-for-google-reviews' ) . '</label><select id="featherstar-booking-consent" name="' . esc_attr( $name ) . '[consent]">';
		echo '<option value="existing_customer"' . selected( $s['consent'], 'existing_customer', false ) . '>' . esc_html__( 'All customers, with an unsubscribe link', 'featherstar-widget-for-google-reviews' ) . '</option>';
		echo '<option value="checkbox"' . selected( $s['consent'], 'checkbox', false ) . '>' . esc_html__( 'Only customers who tick a consent box when booking', 'featherstar-widget-for-google-reviews' ) . '</option>';
		echo '</select><span class="fs-hint">' . esc_html__( 'Every email has an unsubscribe link. Where review requests need consent (in Germany, for example), choose the consent box: an optional, unticked box in the booking form.', 'featherstar-widget-for-google-reviews' ) . '</span>';
		foreach ( self::sources() as $source ) {
			$note = $source->consent_note();
			if ( '' !== $note ) {
				echo '<span class="fs-hint"><strong>' . esc_html( $source->name ) . ':</strong> ' . esc_html( $note ) . '</span>';
			}
		}
		echo '</p></div>';
		echo '<p class="fs-hint"><strong>' . esc_html__( 'Which appointments get one', 'featherstar-widget-for-google-reviews' ) . '</strong></p><ul class="ul-disc fs-hint">';
		foreach ( self::sources() as $source ) {
			echo '<li><strong>' . esc_html( $source->name ) . ':</strong> ' . esc_html( $source->statuses() ) . '</li>';
		}
		echo '</ul></details>';
		echo '<div class="fs-save">';
		submit_button( __( 'Save Changes', 'featherstar-widget-for-google-reviews' ) );
		// The same test as under the preview, here where the settings are saved: it belongs to the form below.
		echo '<button type="submit" class="button" form="featherstar-test-form">' . esc_html__( 'Send a test to myself', 'featherstar-widget-for-google-reviews' ) . '</button>';
		echo '<span class="fs-hint" id="featherstar-email-unsaved" hidden>' . esc_html__( 'Not saved yet.', 'featherstar-widget-for-google-reviews' ) . '</span></div>';
		echo '</form></div></div>';

		// The email itself.
		echo '<div class="fs-side"><div class="fs-card"><h2>' . esc_html__( 'Preview', 'featherstar-widget-for-google-reviews' ) . '</h2>';
		echo '<p class="fs-sub">' . esc_html__( 'The email as your customer gets it. It follows your changes before you save them.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		echo '<div class="fs-mail"><p class="fs-mail-subject"><span>' . esc_html__( 'Subject', 'featherstar-widget-for-google-reviews' ) . '</span> <strong id="featherstar-email-subject"></strong></p>';
		echo '<iframe id="featherstar-email-preview" title="' . esc_attr__( 'Email preview', 'featherstar-widget-for-google-reviews' ) . '" sandbox="allow-same-origin" tabindex="-1"></iframe></div>';
		echo '<form class="fs-actions" id="featherstar-test-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::TEST ) . '">';
		wp_nonce_field( self::TEST );
		submit_button( __( 'Send a test to myself', 'featherstar-widget-for-google-reviews' ), 'secondary', 'submit', false );
		echo '<span class="fs-hint">' . esc_html(
			sprintf(
				/* translators: %d: number of requests sent */
				_n( 'Sends the saved version. %d request sent after appointments so far.', 'Sends the saved version. %d requests sent after appointments so far.', $stats['bookings'], 'featherstar-widget-for-google-reviews' ),
				$stats['bookings']
			)
		) . '</span></form>';
		echo '</div></div></div>';

		echo '<div class="fs-card fs-below"><h2>' . esc_html__( 'Log', 'featherstar-widget-for-google-reviews' ) . '</h2>';
		echo '<p class="fs-sub">' . esc_html__( 'The latest appointments and what happened to their request. No addresses are kept, only the booking number.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		self::log_table();
		echo '</div>';
	}

	/**
	 * The latest entries of the request log, newest first: time, booking ("Amelia #12") and result. No addresses are
	 * kept, only the booking plugin's own booking number.
	 *
	 * @param int $count How many.
	 * @return array[] time, booking, result.
	 */
	public static function latest( $count ) {
		$done = self::done();
		uasort(
			$done,
			static function ( $a, $b ) {
				return (int) $b[0] <=> (int) $a[0];
			}
		);
		$names  = wp_list_pluck( self::sources(), 'name' );
		$latest = array();
		foreach ( array_slice( $done, 0, $count, true ) as $key => $entry ) {
			list( $source, $id ) = array_pad( explode( ':', (string) $key, 2 ), 2, '' );
			$latest[]            = array(
				'time'    => (int) $entry[0],
				'booking' => ( $names[ $source ] ?? $source ) . ' #' . $id,
				'result'  => (string) $entry[1],
			);
		}
		return $latest;
	}

	/** For the abilities: the settings, the count and the latest results. */
	public static function status() {
		$s = self::settings();
		return array(
			'enabled'                => $s['enabled'],
			'booking_plugins'        => array_values( wp_list_pluck( self::sources(), 'name' ) ),
			'days_after_appointment' => $s['delay'],
			'permission'             => $s['consent'],
			'review_link'            => Featherstar_Review_Requests::review_url(),
			'requests_sent'          => Featherstar_Review_Requests::stats()['bookings'],
			'latest'                 => array_map(
				static function ( $e ) {
					return array(
						'time'    => gmdate( 'c', $e['time'] ),
						'booking' => $e['booking'],
						'result'  => $e['result'],
					);
				},
				self::latest( 10 )
			),
		);
	}

	/** The request log on the settings page. */
	private static function log_table() {
		$latest = self::latest( 20 );
		if ( ! $latest ) {
			echo '<p>' . esc_html__( 'No appointments handled yet. Appointments show up here once they are due for a request.', 'featherstar-widget-for-google-reviews' ) . '</p>';
			return;
		}
		$fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		echo '<table class="widefat striped fs-log"><thead><tr><th>' . esc_html__( 'When', 'featherstar-widget-for-google-reviews' ) . '</th><th>' . esc_html__( 'Booking', 'featherstar-widget-for-google-reviews' ) . '</th><th>' . esc_html__( 'Result', 'featherstar-widget-for-google-reviews' ) . '</th></tr></thead><tbody>';
		foreach ( $latest as $e ) {
			echo '<tr><td>' . esc_html( wp_date( $fmt, $e['time'] ) ) . '</td><td>' . esc_html( $e['booking'] ) . '</td><td>' . esc_html( self::result_text( $e['result'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
