<?php
/**
 * The e-mail that tells the buyer their parcel is on its way, with the link that follows it.
 *
 * Until now the waybill number and the tracking link travelled only inside the e-mails the shop
 * platform happens to send, so a buyer learned the parcel had left only if an order e-mail went out
 * after the waybill was made. This is a letter of its own, sent at the moment the parcel is handed
 * over, carrying the link to the shop's own tracking page (and the courier's own page where the
 * shop has no page of its own).
 *
 * It is off until the shop switches it on: a plugin does not start writing to a shop's customers
 * by itself. It is sent once per waybill - the state it was sent for is written on the order, so a
 * courier that reports the same thing twice, or an hourly check that runs again, writes nothing.
 *
 * The free edition sends the one letter, when the parcel is handed over or when the courier first
 * says it has moved. The paid edition adds the later moments (waiting at the office, delivered, a
 * reminder before the parcel goes back) and a design of the shop's own; both read these settings,
 * so there is one place where the shop writes what its buyers are told.
 *
 * Neither shop's own mailer is used: BulCommerce runs on WooCommerce and on FluentCart, and on a
 * shop that has only FluentCart a WooCommerce mail class does not exist.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Tracking;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\Waybill;

final class TrackingMail {

	public const OPTION = 'bulcom_tracking_mail';

	/** The state this order was last written to the buyer about, so nothing is said twice. */
	public const SENT_META = '_bulcom_tracking_mail_sent';

	/** The moment the free edition can send at: the parcel was handed over, or the courier moved it. */
	public const ON_WAYBILL    = 'waybill';
	public const ON_IN_TRANSIT = 'in_transit';

	/**
	 * Every moment a letter can go out at, with the words it starts from.
	 *
	 * One list, and the screen, the saving and the sending all read it: a moment the paid edition adds
	 * through the filter gets its own block on the screen, its own words and its own switch without a
	 * line of screen code of its own.
	 *
	 * @return array<string,array{tab?:string,label:string,subject:string,heading:string,body:string}>
	 */
	public static function moments(): array {
		$free = array(
			self::ON_WAYBILL    => array(
				// Short, for the tab; the sentence below is what the tab then explains.
				'tab'     => __( 'Handed over', 'bulcommerce' ),
				'label'   => __( 'The parcel was handed over to the courier', 'bulcommerce' ),
				'subject' => __( 'Your order {order} is on its way', 'bulcommerce' ),
				'heading' => __( 'Your parcel is on its way', 'bulcommerce' ),
				'body'    => __( "Hello {customer},\n\nYour order {order} was handed over to {courier}.\n\nWaybill: {waybill}\nFollow it here: {tracking}\n\nThank you for shopping with {shop}.", 'bulcommerce' ),
			),
			self::ON_IN_TRANSIT => array(
				'tab'     => __( 'On the move', 'bulcommerce' ),
				'label'   => __( 'The courier first says the parcel has moved', 'bulcommerce' ),
				'subject' => __( 'Your order {order} has left for you', 'bulcommerce' ),
				'heading' => __( 'The parcel is travelling', 'bulcommerce' ),
				'body'    => __( "Hello {customer},\n\n{courier} has your parcel from order {order} and it is on its way.\n\nWaybill: {waybill}\nFollow it here: {tracking}", 'bulcommerce' ),
			),
		);
		/**
		 * The moments a tracking e-mail can go out at, each with the words it starts from. The paid
		 * edition adds the later ones (waiting at the office, delivered, about to be sent back).
		 *
		 * @param array<string,array{label:string,subject:string,heading:string,body:string}> $free
		 */
		$all = function_exists( 'apply_filters' ) ? (array) apply_filters( 'bulcommerce_tracking_mail_moments', $free ) : $free;
		// A moment without its own words would be a letter with none: only complete ones are kept.
		return array_filter(
			$all,
			static fn( $spec ) => is_array( $spec ) && isset( $spec['label'], $spec['subject'], $spec['heading'], $spec['body'] )
		);
	}

	/**
	 * The letters as the shop has them: the words of every moment, each with its own switch.
	 *
	 * @return array<string,array{on:string,subject:string,heading:string,body:string}>
	 */
	public static function letters(): array {
		$stored = self::all()['letters'] ?? array();
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();
		foreach ( self::moments() as $moment => $spec ) {
			$kept            = is_array( $stored[ $moment ] ?? null ) ? $stored[ $moment ] : array();
			$out[ $moment ] = array(
				// The handover is the letter a shop that switches this on means to send; the rest are
				// chosen one by one, so nothing starts going out that the shop did not ask for.
				'on'      => isset( $kept['on'] ) ? ( 'yes' === $kept['on'] ? 'yes' : 'no' ) : ( self::ON_WAYBILL === $moment ? 'yes' : 'no' ),
				'subject' => '' !== trim( (string) ( $kept['subject'] ?? '' ) ) ? (string) $kept['subject'] : $spec['subject'],
				'heading' => '' !== trim( (string) ( $kept['heading'] ?? '' ) ) ? (string) $kept['heading'] : $spec['heading'],
				'body'    => '' !== trim( (string) ( $kept['body'] ?? '' ) ) ? (string) $kept['body'] : $spec['body'],
			);
		}
		return $out;
	}

	/** @return array{on:string,subject:string,heading:string,body:string}|null */
	public static function letter( string $moment ): ?array {
		return self::letters()[ $moment ] ?? null;
	}

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			// Nothing is written to a shop's buyers until the shop says so.
			'enabled' => 'no',
			// A copy to the shop, for a merchant who wants to see what the buyer was sent.
			'copy_to' => '',
			// Who the letter comes from. Empty means what this site already sends everything as:
			// WordPress's own "WordPress <wordpress@yourdomain>", or whatever an SMTP plugin sets.
			'from_name'  => '',
			'from_email' => '',
			// The words of each moment; what is not stored here comes from moments().
			'letters' => array(),
		);
	}

	/** @return array<string,mixed> */
	public static function all(): array {
		$stored = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	public static function get( string $key ): string {
		$value = self::all()[ $key ] ?? '';
		return is_scalar( $value ) ? (string) $value : '';
	}

	public static function enabled(): bool {
		return 'yes' === self::get( 'enabled' );
	}

	public static function set_enabled( bool $on ): void {
		update_option( self::OPTION, array_merge( self::all(), array( 'enabled' => $on ? 'yes' : 'no' ) ) );
	}

	/**
	 * Keeps only what the screen knows, each value in the shape it is read in: the switch, the copy,
	 * and the words of every moment there is.
	 *
	 * @param array<string,mixed> $input
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $input ): array {
		$copy   = is_scalar( $input['copy_to'] ?? null ) ? trim( (string) $input['copy_to'] ) : '';
		$sender = is_scalar( $input['from_email'] ?? null ) ? trim( (string) $input['from_email'] ) : '';
		$out    = array(
			'enabled'    => \BulCommerce\Settings::ticked( $input['enabled'] ?? '' ) ? 'yes' : 'no',
			'copy_to'    => is_email( $copy ) ? sanitize_email( $copy ) : '',
			'from_name'  => sanitize_text_field( is_scalar( $input['from_name'] ?? null ) ? trim( (string) $input['from_name'] ) : '' ),
			'from_email' => is_email( $sender ) ? sanitize_email( $sender ) : '',
			'letters'    => array(),
		);
		$posted = is_array( $input['letters'] ?? null ) ? $input['letters'] : array();
		foreach ( self::moments() as $moment => $spec ) {
			$kept  = is_array( $posted[ $moment ] ?? null ) ? $posted[ $moment ] : array();
			$text  = static function ( string $key, bool $lines = false ) use ( $kept, $spec ) {
				$value = is_scalar( $kept[ $key ] ?? null ) ? trim( (string) $kept[ $key ] ) : '';
				// An empty field keeps the words it came with: no letter ever goes out blank.
				return '' === $value ? $spec[ $key ] : ( $lines ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ) );
			};
			$out['letters'][ $moment ] = array(
				'on'      => \BulCommerce\Settings::ticked( $kept['on'] ?? '' ) ? 'yes' : 'no',
				'subject' => $text( 'subject' ),
				'heading' => $text( 'heading' ),
				'body'    => $text( 'body', true ),
			);
		}
		// What this edition does not know about is kept as it was. A shop whose licence has lapsed sees
		// only the free moments and no design fields, and a save from that screen used to drop the words
		// of the paid letters and the shop's own design out of the option for good - silently, because
		// the screen cannot show what it does not know it had.
		$before = self::all();
		$stored = is_array( $before['letters'] ?? null ) ? $before['letters'] : array();
		foreach ( $stored as $moment => $kept ) {
			if ( is_array( $kept ) && ! isset( $out['letters'][ $moment ] ) ) {
				$out['letters'][ (string) $moment ] = $kept;
			}
		}
		// The same for any value beside the letters: the paid edition's design fields live here too,
		// and its own filter below writes them again when it is running.
		$out += array_diff_key( $before, self::defaults() );
		/**
		 * The settings of the tracking e-mail as they are about to be stored. The paid edition keeps
		 * the design fields it adds to the screen here.
		 *
		 * @param array<string,mixed> $out   what will be stored
		 * @param array<string,mixed> $input what the form posted
		 */
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'bulcommerce_tracking_mail_sanitize', $out, $input ) : $out;
	}

	/* ------------------------------------------------------------------ what the shop can write */

	/**
	 * The marks a shop may put in the subject and the text, and what each one is replaced with.
	 *
	 * @return array<string,string> mark => what it stands for, for the screen
	 */
	public static function tokens(): array {
		return array(
			'{customer}' => __( 'the buyer\'s name', 'bulcommerce' ),
			'{order}'    => __( 'the order number', 'bulcommerce' ),
			'{courier}'  => __( 'the courier', 'bulcommerce' ),
			'{waybill}'  => __( 'the waybill number', 'bulcommerce' ),
			'{tracking}' => __( 'the link that follows the parcel', 'bulcommerce' ),
			'{shop}'     => __( 'the name of the shop', 'bulcommerce' ),
			'{date}'     => __( 'the expected delivery date, when the courier gives one', 'bulcommerce' ),
		);
	}

	/**
	 * The values of the marks for one order and its waybill.
	 *
	 * @return array<string,string>
	 */
	public static function values( SaleOrder $order, Waybill $waybill ): array {
		$profile  = CourierProfiles::all()[ $waybill->courier ] ?? null;
		$buyer    = $order->buyer_address();
		$own      = TrackingPage::url( $order );
		$tracking = '' !== $own ? $own : ( $profile ? $profile->tracking_url( $waybill->number ) : '' );
		return array(
			'{customer}' => trim( (string) ( $buyer['name'] ?? '' ) ),
			'{order}'    => $order->get_order_number(),
			'{courier}'  => $profile ? $profile->display_name() : $waybill->courier,
			'{waybill}'  => $waybill->number,
			'{tracking}' => $tracking,
			'{shop}'     => (string) get_bloginfo( 'name' ),
			'{date}'     => (string) $waybill->expected_delivery,
		);
	}

	/**
	 * One written text with its marks filled in.
	 *
	 * A mark that stands for nothing takes its whole line with it when $lines is on: a courier with
	 * no tracking page of its own would otherwise leave "Follow it here:" with nothing after it. The
	 * subject is a single line and is never dropped - there an empty mark simply leaves a gap.
	 *
	 * @param array<string,string> $values
	 * @param bool                 $lines  whether a line whose mark is empty is dropped
	 */
	public static function fill( string $text, array $values, bool $lines = false ): string {
		$empty = array_keys( array_filter( $values, static fn( $value ) => '' === trim( (string) $value ) ) );
		if ( $lines && $empty ) {
			$kept = array();
			foreach ( preg_split( '/\R/', $text ) ?: array() as $line ) {
				$drop = false;
				foreach ( $empty as $mark ) {
					$drop = $drop || str_contains( $line, $mark );
				}
				if ( ! $drop ) {
					$kept[] = $line;
				}
			}
			$text = implode( "\n", $kept );
		}
		return str_replace( array_keys( $values ), array_values( $values ), $text );
	}

	/* ------------------------------------------------------------------ who it comes from */

	/**
	 * The sender of the letter, as the shop set it.
	 *
	 * Left empty, nothing is touched: the letter goes out as everything else on this site does, which
	 * is WordPress's own "WordPress <wordpress@yourdomain>" unless an SMTP plugin says otherwise. That
	 * name beside a letter about somebody's parcel reads like a mistake, and a filter that forced our
	 * own on every shop would quietly undo whatever their mail plugin was set up to send.
	 *
	 * @return array{name:string,email:string}
	 */
	public static function sender(): array {
		return array(
			'name'  => trim( self::get( 'from_name' ) ),
			'email' => trim( self::get( 'from_email' ) ),
		);
	}

	/**
	 * What the shop would be sending if it filled nothing in: its own name, and an address on its own
	 * domain. Offered on the screen as the placeholder, so adopting it is one keystroke, and used by
	 * nothing until the shop types it.
	 *
	 * An address on the shop's own domain is the one that passes SPF and DKIM; a Gmail or Abv address
	 * in the From line is the commonest reason a shop's letters land in spam.
	 *
	 * @return array{name:string,email:string}
	 */
	public static function suggested_sender(): array {
		$host = (string) wp_parse_url( function_exists( 'home_url' ) ? home_url() : '', PHP_URL_HOST );
		$host = preg_replace( '/^www\./i', '', strtolower( $host ) ) ?? '';
		$admin = function_exists( 'get_option' ) ? (string) get_option( 'admin_email', '' ) : '';
		// The site's own admin address, but only when it is on the site's own domain.
		$same  = '' !== $host && '' !== $admin && str_ends_with( strtolower( $admin ), '@' . $host );
		return array(
			'name'  => (string) get_bloginfo( 'name' ),
			'email' => $same ? $admin : ( '' === $host ? '' : 'shop@' . $host ),
		);
	}

	/**
	 * The From header for a name and an address.
	 *
	 * A display name with a comma in it splits the address list and one with a quote breaks out of it,
	 * so the name is quoted; a newline in it would add a header of somebody else's choosing, so the
	 * line breaks go first. The name comes from a settings field an administrator typed, but a header
	 * is the wrong place to trust anybody.
	 */
	public static function header_from( string $name, string $email ): string {
		$name = trim( preg_replace( '/[\r\n]+/', ' ', $name ) ?? '' );
		$mail = trim( preg_replace( '/[\r\n]+/', '', $email ) ?? '' );
		return '' === $name
			? 'From: ' . $mail
			: sprintf( 'From: %s <%s>', '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $name ) . '"', $mail );
	}

	/** Whether the address the shop typed is on some other domain than the shop's own. */
	public static function sender_is_foreign(): bool {
		$mail = self::sender()['email'];
		$host = (string) wp_parse_url( function_exists( 'home_url' ) ? home_url() : '', PHP_URL_HOST );
		$host = preg_replace( '/^www\./i', '', strtolower( $host ) ) ?? '';
		return '' !== $mail && '' !== $host && ! str_ends_with( strtolower( $mail ), '@' . $host );
	}

	/* ------------------------------------------------------------------ sending */

	/**
	 * Sends the letter for this order, unless it has already been sent for this moment.
	 *
	 * @param string $moment one of moments(); the state the order is written about.
	 * @return bool whether a letter went out
	 */
	public static function send( SaleOrder $order, Waybill $waybill, string $moment ): bool {
		$letter = self::letter( $moment );
		if ( ! self::enabled() || ! $letter || 'yes' !== $letter['on'] ) {
			return false;
		}
		// Said once per parcel: what has been written about is kept on the order as the moment and the
		// waybill it was about, so a courier that reports the same thing twice, or an hourly check that
		// runs again, writes nothing - while a parcel that was cancelled and made again has a number of
		// its own and gets its own letter, instead of leaving the buyer with a number that no longer exists.
		$said = array_filter( array_map( 'strval', (array) ( $order->get_meta( self::SENT_META ) ?: array() ) ) );
		$mark = $moment . '@' . $waybill->number;
		if ( in_array( $mark, $said, true ) ) {
			return false;
		}
		$values = self::values( $order, $waybill );
		$to     = trim( (string) ( $order->buyer_address()['email'] ?? '' ) );
		if ( '' === $to || ! is_email( $to ) ) {
			// Nowhere to send it, and the shop is told so instead of the letter going quiet. A missing
			// tracking link, on the other hand, is not a reason to stay silent: three of the seven couriers
			// publish no page for a single parcel, and on a shop without a tracking page of its own that
			// would have meant no letter at all - while the screen promised one. The parcel is on its way
			// and the waybill number is in the letter; only the button goes.
			\BulCommerce\Support\Alerts::raise_about_order(
				'tracking_mail_no_address',
				__( 'The tracking e-mail was not sent: the order has no e-mail address on it.', 'bulcommerce' ),
				$order
			);
			return false;
		}

		$subject = self::fill( $letter['subject'], $values );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$copy    = self::get( 'copy_to' );
		if ( '' !== $copy ) {
			$headers[] = 'Bcc: ' . $copy;
		}
		// Who it comes from, when the shop has said. With an address of its own it is a From header; with
		// a name alone there is nothing to put an address in, so the name is filtered onto this one send
		// and taken off again straight after - an SMTP plugin's own address is left exactly as it was.
		$sender = self::sender();
		$named  = null;
		if ( '' !== $sender['email'] ) {
			$headers[] = self::header_from( $sender['name'], $sender['email'] );
		} elseif ( '' !== $sender['name'] ) {
			$named = static fn() => $sender['name'];
			add_filter( 'wp_mail_from_name', $named, 99 );
		}
		$html = self::html( self::fill( $letter['heading'], $values ), self::fill( $letter['body'], $values, true ), $values );
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * The letter as it will be sent. The paid edition draws the shop's own design here.
			 *
			 * @param string                $html    the plain letter the free edition builds
			 * @param array<string,string>  $values  the marks and what they stand for
			 * @param string                $moment  which letter this is
			 * @param array<string,string>  $letter  its words as the shop wrote them
			 */
			$html = (string) apply_filters( 'bulcommerce_tracking_mail_html', $html, $values, $moment, $letter );
		}

		$sent = wp_mail( $to, $subject, $html, $headers );
		if ( null !== $named ) {
			remove_filter( 'wp_mail_from_name', $named, 99 );
		}
		if ( ! $sent ) {
			// A shop whose mail is broken learned nothing: the letter simply did not arrive and the order
			// carried no sign of it. One alert, naming the orders it happened to, the way every other
			// e-mail of ours reports a failure.
			\BulCommerce\Support\Alerts::raise_about_order(
				'tracking_mail_failed',
				sprintf(
					/* translators: %s: the buyer's e-mail address */
					__( 'WordPress could not send the tracking e-mail to %s. Check how this site sends mail.', 'bulcommerce' ),
					$to
				),
				$order
			);
			return false;
		}
		$said[] = $mark;
		$order->update_meta_data( self::SENT_META, array_values( array_unique( $said ) ) );
		$order->save();
		$order->add_order_note(
			sprintf(
				/* translators: %s: the buyer's e-mail address */
				__( '[BulCommerce] The tracking e-mail was sent to %s.', 'bulcommerce' ),
				$to
			)
		);
		return true;
	}

	/**
	 * The letter itself: the shop's text as it was written, with the link as a button under it.
	 *
	 * Plain and self-contained on purpose - an e-mail client is not a browser, and the paid edition
	 * is where a shop that wants its own design gets one.
	 *
	 * @param array<string,string> $values
	 */
	private static function html( string $heading, string $body, array $values ): string {
		$lines = '';
		foreach ( preg_split( '/\R/', $body ) ?: array() as $line ) {
			$lines .= '' === trim( $line )
				? '<div style="height:10px"></div>'
				: '<p style="margin:0 0 10px;line-height:1.6">' . esc_html( $line ) . '</p>';
		}
		$button = '' === $values['{tracking}'] ? '' : sprintf(
			'<p style="margin:18px 0"><a href="%1$s" style="background:#2563eb;color:#fff;text-decoration:none;border-radius:8px;padding:11px 18px;display:inline-block;font-weight:600">%2$s</a></p>',
			esc_url( $values['{tracking}'] ),
			esc_html__( 'Follow the parcel', 'bulcommerce' )
		);
		// The two parts the settings screen rewrites while the shop types are named, so the preview is
		// the letter itself and not a second drawing of it that drifts from this one.
		return '<div style="font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:14px;color:#111827;max-width:560px;margin:0 auto;padding:24px">'
			. '<h2 data-bulcom-mail="heading" style="font-size:19px;margin:0 0 14px' . ( '' === trim( $heading ) ? ';display:none' : '' ) . '">' . esc_html( $heading ) . '</h2>'
			. '<div data-bulcom-mail="body">' . $lines . '</div>' . $button
			. '</div>';
	}

	/**
	 * Stand-in values for the preview: a letter nobody has sent yet still has to read like one.
	 *
	 * @return array<string,string>
	 */
	public static function sample(): array {
		$page = TrackingPage::enabled() && TrackingPage::page_id() > 0 ? (string) get_permalink( TrackingPage::page_id() ) : '';
		if ( '' === $page ) {
			// No page of our own: the button is the courier's, and three of the seven couriers publish no
			// page for a single parcel. The preview used to fall back to the shop's front page, so a shop
			// running only Speedy was shown a button its buyers would never get.
			foreach ( CourierProfiles::all() as $profile ) {
				$url = $profile->enabled() ? $profile->tracking_url( '1053123456' ) : '';
				if ( '' !== $url ) {
					$page = $url;
					break;
				}
			}
		}
		return array(
			'{customer}' => __( 'Ivan Petrov', 'bulcommerce' ),
			'{order}'    => '4567',
			'{courier}'  => __( 'Econt', 'bulcommerce' ),
			'{waybill}'  => '1053123456',
			// Where the buyer would really be sent, or nothing - and then the letter is drawn without a
			// button, exactly as it will go out.
			'{tracking}' => $page,
			'{shop}'     => (string) get_bloginfo( 'name' ),
			'{date}'     => wp_date( 'd.m.Y', time() + DAY_IN_SECONDS ) ?: '',
		);
	}

	/**
	 * One letter drawn as it will be sent, for the settings screen. The same renderer and the same
	 * filter as a real letter, so what the shop sees is what its buyer gets.
	 */
	public static function preview( string $moment ): string {
		$letter = self::letter( $moment );
		if ( ! $letter ) {
			return '';
		}
		$values = self::sample();
		$html   = self::html( self::fill( $letter['heading'], $values ), self::fill( $letter['body'], $values, true ), $values );
		return function_exists( 'apply_filters' )
			? (string) apply_filters( 'bulcommerce_tracking_mail_html', $html, $values, $moment, $letter )
			: $html;
	}

	/* ------------------------------------------------------------------ when it goes out */

	public function register(): void {
		add_action( 'bulcommerce_waybill_created', array( $this, 'on_waybill' ), 10, 2 );
		add_action( 'bulcommerce_waybill_status_changed', array( $this, 'on_status' ), 10, 4 );
	}

	/**
	 * The parcel was handed over.
	 *
	 * @param mixed $order
	 * @param mixed $waybill
	 */
	public function on_waybill( $order, $waybill ): void {
		$this->deliver( $order, $waybill, self::ON_WAYBILL );
	}

	/**
	 * The courier said something new about the parcel. Every later moment is one of the shipment's
	 * own states, so the state's name is the name of the letter; a state nobody wrote a letter for
	 * is simply not one of the moments and nothing goes out.
	 *
	 * @param mixed  $order
	 * @param mixed  $waybill
	 * @param mixed  $status
	 * @param string $previous
	 */
	public function on_status( $order, $waybill, $status, $previous = '' ): void {
		$state = $status instanceof TrackingStatus ? $status->state : '';
		if ( '' !== $state ) {
			$this->deliver( $order, $waybill, $state );
		}
	}

	/**
	 * @param mixed $order
	 * @param mixed $waybill
	 */
	private function deliver( $order, $waybill, string $moment ): void {
		$sale = SaleOrders::of( $order );
		if ( $sale && $waybill instanceof Waybill ) {
			self::send( $sale, $waybill, $moment );
		}
	}
}
