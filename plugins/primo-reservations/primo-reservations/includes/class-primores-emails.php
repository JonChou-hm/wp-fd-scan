<?php
defined( 'ABSPATH' ) || exit;

/**
 * Branded HTML emails (confirmation, cancellation, staff notice) with a plain-text twin,
 * add-to-calendar link + .ics invite, and settings under Primo Reservations → Emails.
 */
class Primores_Emails {

	/* ---------------- Settings ---------------- */

	public static function defaults() {
		return array(
			'logo_id'         => 0,
			'logo_width'      => 160,
			'header_bg'       => '#1f2421',
			'accent'          => '#2f5d50',
			'page_bg'         => '#f4f2ee',
			'from_name'       => '',
			'from_email'      => '',
			'reply_to'        => '',
			'subject_confirm' => 'You’re booked at {restaurant} – {date}',
			'heading_confirm' => 'See you soon, {first_name}!',
			'intro_confirm'   => "Your table is confirmed. We can’t wait to have you.\nIf your plans change, you can cancel with the link at the bottom of this email.",
			'subject_cancel'  => 'Your reservation at {restaurant} is cancelled',
			'heading_cancel'  => 'Reservation cancelled',
			'intro_cancel'    => 'Your reservation for {date} at {time} has been cancelled. We hope to see you another time.',
			'address'         => '',
			'website'         => home_url( '/' ),
			'instagram'       => '',
			'facebook'        => '',
			'footer'          => '',
			'calendar'        => 1,
			'ics'             => 1,
		);
	}

	public static function opts() {
		$o = get_option( 'primores_email', array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() );
	}

	public static function sanitize( $in ) {
		$d   = self::defaults();
		$out = array();
		$out['logo_id']    = ( $id = absint( $in['logo_id'] ?? 0 ) ) && wp_attachment_is_image( $id ) ? $id : 0;
		$out['logo_width'] = max( 60, min( 400, (int) ( $in['logo_width'] ?? 160 ) ) );
		foreach ( array( 'header_bg', 'accent', 'page_bg' ) as $k ) {
			$out[ $k ] = sanitize_hex_color( $in[ $k ] ?? '' ) ?: $d[ $k ];
		}
		$out['from_name']  = sanitize_text_field( $in['from_name'] ?? '' );
		$out['from_email'] = sanitize_email( $in['from_email'] ?? '' );
		$out['reply_to']   = sanitize_email( $in['reply_to'] ?? '' );
		foreach ( array( 'subject_confirm', 'heading_confirm', 'subject_cancel', 'heading_cancel', 'address' ) as $k ) {
			$out[ $k ] = mb_substr( sanitize_text_field( $in[ $k ] ?? '' ), 0, 250 );
		}
		foreach ( array( 'intro_confirm', 'intro_cancel', 'footer' ) as $k ) {
			$out[ $k ] = mb_substr( sanitize_textarea_field( $in[ $k ] ?? '' ), 0, 2000 );
		}
		foreach ( array( 'website', 'instagram', 'facebook' ) as $k ) {
			$out[ $k ] = esc_url_raw( $in[ $k ] ?? '' );
		}
		$out['calendar'] = empty( $in['calendar'] ) ? 0 : 1;
		$out['ics']      = empty( $in['ics'] ) ? 0 : 1;
		return $out;
	}

	/* ---------------- Helpers ---------------- */

	public static function nice_date( $date ) {
		return wp_date( 'l, F j, Y', ( new DateTimeImmutable( $date, wp_timezone() ) )->getTimestamp() );
	}

	public static function nice_time( $hhmm ) {
		$dt = DateTimeImmutable::createFromFormat( 'H:i', substr( (string) $hhmm, 0, 5 ), wp_timezone() );
		return $dt ? $dt->format( get_option( 'time_format', 'g:i a' ) ) : $hhmm;
	}

	public static function cancel_url( $code, $token ) {
		return add_query_arg( array( 'hl_manage' => $code, 't' => $token ), home_url( '/' ) );
	}

	/** Name of the occasion a reservation belongs to, from an add-on (empty by default). */
	private static function event_title( $r ) {
		return (string) apply_filters( 'primores_reservation_occasion', '', $r );
	}

	/** Placeholder values for subjects / headings / intros. */
	private static function vars( $r ) {
		return array(
			'{first_name}' => $r['first_name'] ?: __( 'there', 'primo-reservations' ),
			'{last_name}'  => $r['last_name'],
			'{restaurant}' => Primores_Settings::get( 'restaurant_name' ),
			'{date}'       => self::nice_date( $r['date'] ),
			'{time}'       => self::nice_time( $r['time'] ),
			'{party}'      => (string) $r['party_size'],
			'{code}'       => $r['code'],
			'{phone}'      => (string) Primores_Settings::get( 'phone' ),
			'{space}'      => (string) ( $r['space_name'] ?? '' ),
		) + (array) apply_filters( 'primores_email_vars', array(), $r );
	}

	private static function fill( $text, $r ) {
		return strtr( (string) $text, self::vars( $r ) );
	}

	/** Start/end of the visit as DateTimeImmutable in the site timezone. */
	private static function span( $r ) {
		$start = new DateTimeImmutable( $r['date'] . ' ' . substr( $r['time'], 0, 5 ), wp_timezone() );
		return array( $start, $start->modify( '+' . max( 30, (int) $r['duration'] ) . ' minutes' ) );
	}

	public static function google_calendar_url( $r ) {
		list( $s, $e ) = self::span( $r );
		$o    = self::opts();
		$name = Primores_Settings::get( 'restaurant_name' );
		$ev   = self::event_title( $r );
		return add_query_arg( array(
			'action'   => 'TEMPLATE',
			'text'     => rawurlencode( ( $ev ? $ev . ' – ' : '' ) . $name ),
			'dates'    => $s->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' ) . '/' . $e->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' ),
			'details'  => rawurlencode( sprintf( '%s for %d · Confirmation #%s', ! empty( $r['space_name'] ) ? $r['space_name'] : 'Table', $r['party_size'], $r['code'] ) ),
			'location' => rawurlencode( $o['address'] ?: $name ),
		), 'https://calendar.google.com/calendar/render' );
	}

	public static function ics( $r ) {
		list( $s, $e ) = self::span( $r );
		$o     = self::opts();
		$name  = Primores_Settings::get( 'restaurant_name' );
		$utc   = new DateTimeZone( 'UTC' );
		$esc   = function ( $v ) {
			return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), (string) $v );
		};
		$ev    = self::event_title( $r );
		$lines = array(
			'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Primo//Reservations//EN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
			'UID:' . $r['code'] . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . $s->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
			'DTEND:' . $e->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
			'SUMMARY:' . $esc( ( $ev ? $ev . ' – ' : '' ) . $name ),
			'DESCRIPTION:' . $esc( sprintf( '%s for %d. Confirmation #%s.', ! empty( $r['space_name'] ) ? $r['space_name'] : 'Table', $r['party_size'], $r['code'] ) ),
			'LOCATION:' . $esc( $o['address'] ?: $name ),
			'BEGIN:VALARM', 'TRIGGER:-PT2H', 'ACTION:DISPLAY', 'DESCRIPTION:' . $esc( $name ), 'END:VALARM',
			'END:VEVENT', 'END:VCALENDAR',
		);
		return implode( "\r\n", $lines ) . "\r\n";
	}

	/* ---------------- Template ---------------- */

	/**
	 * Build the HTML email. $type: confirm | cancel | staff.
	 * Table layout + inline styles so it looks right in Gmail, Outlook and Apple Mail.
	 */
	public static function render( $type, $r, $token = '', $o = null, $copy = array() ) {
		$o      = $o ?: self::opts();
		$copy   = (array) $copy;
		$name   = Primores_Settings::get( 'restaurant_name' );
		$accent = $o['accent'];
		$hbg    = $o['header_bg'];
		$pbg    = $o['page_bg'];
		$font   = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
		$serif  = "Georgia,'Times New Roman',serif";
		$logo   = $o['logo_id'] ? wp_get_attachment_image_url( $o['logo_id'], 'medium_large' ) : '';
		$ev     = self::event_title( $r );
		$phone  = (string) Primores_Settings::get( 'phone' );

		if ( 'staff' === $type ) {
			$heading = $r['status'] === 'cancelled' ? __( 'Guest cancelled online', 'primo-reservations' ) : __( 'New online reservation', 'primo-reservations' );
			$intro   = '';
		} else {
			$heading = self::fill( 'cancel' === $type ? $o['heading_cancel'] : $o['heading_confirm'], $r );
			$intro   = self::fill( 'cancel' === $type ? $o['intro_cancel'] : $o['intro_confirm'], $r );
		}
		// Private dining emails bring their own wording.
		$heading    = $copy['heading'] ?? $heading;
		$intro      = $copy['intro'] ?? $intro;
		$badge      = $copy['badge'] ?? ( 'confirm' === $type ? __( 'Reservation confirmed', 'primo-reservations' ) : '' );
		$code_label = $copy['code_label'] ?? __( 'Confirmation #', 'primo-reservations' );
		$space      = (string) ( $r['space_name'] ?? '' );
		$pkg        = (string) ( $r['package_name'] ?? '' );
		$price      = (float) ( $r['package_price'] ?? 0 );
		$pre = 'message' === $type ? (string) ( $copy['preheader'] ?? $heading ) : ( 'cancel' === $type
			? sprintf( '%s · %s', self::nice_date( $r['date'] ), self::nice_time( $r['time'] ) )
			: sprintf( '%s at %s · %d guests · #%s', self::nice_date( $r['date'] ), self::nice_time( $r['time'] ), $r['party_size'], $r['code'] ) );

		$row = function ( $label, $value, $big = false ) use ( $font ) {
			return '<tr><td style="padding:10px 0;border-bottom:1px solid #eeeae3;font:13px/1.4 ' . $font . ';color:#6b716d;text-transform:uppercase;letter-spacing:.06em;width:38%;">' . esc_html( $label ) . '</td>'
				. '<td style="padding:10px 0;border-bottom:1px solid #eeeae3;font:' . ( $big ? '600 18px/1.35' : '16px/1.4' ) . ' ' . $font . ';color:#1f2421;text-align:right;">' . esc_html( $value ) . '</td></tr>';
		};
		$button = function ( $label, $url, $primary = true ) use ( $font, $accent ) {
			$bg = $primary ? $accent : '#ffffff';
			$fg = $primary ? '#ffffff' : $accent;
			return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table;margin:6px 4px;"><tr><td style="border-radius:10px;background:' . $bg . ';border:2px solid ' . $accent . ';">'
				. '<a href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;padding:13px 22px;font:700 15px/1 ' . $font . ';color:' . $fg . ';text-decoration:none;border-radius:10px;">' . esc_html( $label ) . '</a></td></tr></table>';
		};

		ob_start();
		?><!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title><?php echo esc_html( $heading ); ?></title>
</head>
<body style="margin:0;padding:0;background:<?php echo esc_attr( $pbg ); ?>;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;"><?php echo esc_html( $pre ); ?>&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:<?php echo esc_attr( $pbg ); ?>;"><tr><td align="center" style="padding:28px 12px;">
<table role="presentation" class="hl-wrap" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 6px 24px rgba(0,0,0,.06);">
	<tr><td align="center" style="background:<?php echo esc_attr( $hbg ); ?>;padding:30px 24px;">
		<?php if ( $logo ) : ?>
			<img src="<?php echo esc_url( $logo ); ?>" width="<?php echo (int) $o['logo_width']; ?>" alt="<?php echo esc_attr( $name ); ?>" style="display:block;width:<?php echo (int) $o['logo_width']; ?>px;max-width:80%;height:auto;border:0;">
		<?php else : ?>
			<div style="font:600 26px/1.2 <?php echo esc_attr( $serif ); ?>;color:#ffffff;letter-spacing:.08em;text-transform:uppercase;"><?php echo esc_html( $name ); ?></div>
		<?php endif; ?>
	</td></tr>
	<?php if ( $badge ) : ?>
	<tr><td style="height:6px;background:<?php echo esc_attr( $accent ); ?>;line-height:6px;font-size:0;">&nbsp;</td></tr>
	<?php endif; ?>
	<?php if ( ! empty( $copy['image'] ) ) : // An optional full-width photo under the header (used by follow-up emails). ?>
	<tr><td style="padding:0;font-size:0;line-height:0;">
		<?php if ( ! empty( $copy['image_link'] ) ) : ?><a href="<?php echo esc_url( $copy['image_link'] ); ?>" target="_blank" style="display:block;"><?php endif; ?>
		<img src="<?php echo esc_url( $copy['image'] ); ?>" width="600" alt="<?php echo esc_attr( $copy['image_alt'] ?? '' ); ?>" style="display:block;width:100%;max-width:600px;height:auto;border:0;outline:none;text-decoration:none;">
		<?php if ( ! empty( $copy['image_link'] ) ) : ?></a><?php endif; ?>
	</td></tr>
	<?php endif; ?>
	<tr><td class="hl-pad" style="padding:34px 28px 8px;">
		<?php if ( $badge ) : ?>
			<div style="font:700 12px/1 <?php echo esc_attr( $font ); ?>;color:<?php echo esc_attr( $accent ); ?>;letter-spacing:.14em;text-transform:uppercase;margin-bottom:12px;"><?php echo 'confirm' === $type ? '&#10003; ' : ''; ?><?php echo esc_html( $badge ); ?></div>
		<?php endif; ?>
		<h1 class="hl-h1" style="margin:0 0 14px;font:600 28px/1.2 <?php echo esc_attr( $serif ); ?>;color:#1f2421;"><?php echo esc_html( $heading ); ?></h1>
		<?php foreach ( array_filter( explode( "\n", $intro ) ) as $p ) : ?>
			<p style="margin:0 0 12px;font:16px/1.6 <?php echo esc_attr( $font ); ?>;color:#3c433f;"><?php echo esc_html( $p ); ?></p>
		<?php endforeach; ?>
		<?php if ( ! empty( $copy['note'] ) ) : ?>
			<div style="margin:6px 0 12px;padding:14px 18px;border-left:4px solid <?php echo esc_attr( $accent ); ?>;background:#faf8f5;border-radius:8px;font:16px/1.6 <?php echo esc_attr( $font ); ?>;color:#1f2421;white-space:pre-line;"><?php echo esc_html( $copy['note'] ); ?></div>
		<?php endif; ?>
	</td></tr>

	<?php if ( 'message' !== $type ) : // A plain message (e.g. a thank-you) has no reservation details box. ?>
	<tr><td class="hl-pad" style="padding:14px 28px 6px;">
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#faf8f5;border:1px solid #eeeae3;border-radius:14px;">
			<tr><td style="padding:8px 22px 10px;">
				<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
					<?php
					if ( 'staff' === $type ) {
						echo $row( __( 'Guest', 'primo-reservations' ), trim( $r['first_name'] . ' ' . $r['last_name'] ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					}
					if ( $space ) {
						echo $row( __( 'Booking', 'primo-reservations' ), $space, 'staff' !== $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					}
					if ( $ev ) {
						echo $row( __( 'Event', 'primo-reservations' ), $ev, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					}
					echo $row( __( 'Date', 'primo-reservations' ), self::nice_date( $r['date'] ), ! $ev && ! $space && 'staff' !== $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					echo $row( __( 'Time', 'primo-reservations' ), self::nice_time( $r['time'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					echo $row( __( 'Guests', 'primo-reservations' ), (string) $r['party_size'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					if ( $pkg ) {
						/* translators: 1: package name, 2: price per person */
						echo $row( __( 'Package', 'primo-reservations' ), $price ? sprintf( __( '%1$s · %2$s per person', 'primo-reservations' ), $pkg, self::money( $price ) ) : $pkg ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
						if ( $price ) {
							echo $row( __( 'Estimate', 'primo-reservations' ), self::money( $price * (int) $r['party_size'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
						}
					}
					if ( 'staff' === $type && ! empty( $r['occasion'] ) ) {
						echo $row( __( 'Occasion', 'primo-reservations' ), $r['occasion'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					}
					if ( 'staff' === $type && ! empty( $r['company'] ) ) {
						echo $row( __( 'Company / group', 'primo-reservations' ), $r['company'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					}
					if ( 'staff' === $type ) {
						echo $row( __( 'Phone', 'primo-reservations' ), $r['phone'] ?: '—' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
						echo $row( __( 'Email', 'primo-reservations' ), $r['email'] ?: '—' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $row() escapes every value it outputs.
					}
					?>
					<tr><td style="padding:10px 0 4px;font:13px/1.4 <?php echo esc_attr( $font ); ?>;color:#6b716d;text-transform:uppercase;letter-spacing:.06em;"><?php echo esc_html( $code_label ); ?></td>
						<td style="padding:10px 0 4px;font:700 18px/1.3 'SFMono-Regular',Menlo,Consolas,monospace;color:<?php echo esc_attr( $accent ); ?>;text-align:right;letter-spacing:.12em;"><?php echo esc_html( $r['code'] ); ?></td></tr>
				</table>
			</td></tr>
		</table>
		<?php $est_note = 'cancel' !== $type ? self::estimate_note( $r ) : ''; ?>
		<?php if ( $est_note ) : ?>
			<p style="margin:10px 2px 0;font:14px/1.55 <?php echo esc_attr( $font ); ?>;color:#6b716d;white-space:pre-line;"><?php echo esc_html( $est_note ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $r['guest_notes'] ) && 'cancel' !== $type ) : ?>
			<p style="margin:14px 2px 0;font:italic 15px/1.5 <?php echo esc_attr( $font ); ?>;color:#6b716d;white-space:pre-line;"><?php echo 'staff' === $type ? esc_html__( 'Request:', 'primo-reservations' ) . ' ' : esc_html__( 'Your note:', 'primo-reservations' ) . ' '; ?>“<?php echo esc_html( $r['guest_notes'] ); ?>”</p>
		<?php endif; ?>
		<?php if ( ! empty( $copy['fine'] ) ) : ?>
			<p style="margin:16px 2px 0;font:14px/1.55 <?php echo esc_attr( $font ); ?>;color:#6b716d;white-space:pre-line;"><?php echo esc_html( $copy['fine'] ); ?></p>
		<?php endif; ?>
	</td></tr>
	<?php endif; ?>

	<?php if ( 'confirm' === $type ) : ?>
	<tr><td class="hl-pad" align="center" style="padding:22px 24px 6px;">
		<?php
		if ( $o['calendar'] ) {
			echo $button( __( 'Add to calendar', 'primo-reservations' ), self::google_calendar_url( $r ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $button() escapes every value it outputs.
		}
		if ( $o['address'] ) {
			echo $button( __( 'Get directions', 'primo-reservations' ), 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $o['address'] ), ! $o['calendar'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $button() escapes every value it outputs.
		}
		?>
		<?php
		foreach ( self::extra_links( $type, $r ) as $l ) {
			echo $button( $l[0], $l[1], false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $button() escapes every value it outputs.
		}
		?>
		<?php if ( $o['ics'] ) : ?><p style="margin:10px 0 0;font:13px/1.5 <?php echo esc_attr( $font ); ?>;color:#8a8f8b;"><?php esc_html_e( 'A calendar invite is attached to this email.', 'primo-reservations' ); ?></p><?php endif; ?>
		<?php if ( $token ) : ?><p style="margin:14px 0 0;font:13px/1.5 <?php echo esc_attr( $font ); ?>;color:#8a8f8b;"><?php esc_html_e( 'Plans changed?', 'primo-reservations' ); ?> <a href="<?php echo esc_url( self::cancel_url( $r['code'], $token ) ); ?>" style="color:#6b716d;text-decoration:underline;"><?php esc_html_e( 'Cancel your reservation', 'primo-reservations' ); ?></a></p><?php endif; ?>
	</td></tr>
	<?php elseif ( 'cancel' === $type && $o['website'] ) : ?>
	<tr><td class="hl-pad" align="center" style="padding:22px 24px 6px;"><?php echo $button( __( 'Book another time', 'primo-reservations' ), $o['website'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $button() escapes every value it outputs. ?></td></tr>
	<?php elseif ( 'message' === $type && ! empty( $copy['buttons'] ) ) : ?>
	<tr><td class="hl-pad" align="center" style="padding:18px 24px 6px;">
		<?php
		foreach ( array_values( (array) $copy['buttons'] ) as $i => $b ) {
			if ( ! empty( $b[0] ) && ! empty( $b[1] ) ) {
				echo $button( $b[0], $b[1], 0 === $i ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $button() escapes every value it outputs.
			}
		}
		?>
	</td></tr>
	<?php elseif ( 'staff' === $type ) : ?>
	<tr><td class="hl-pad" align="center" style="padding:22px 24px 6px;"><?php echo $button( $copy['button'][0] ?? __( 'Open host stand', 'primo-reservations' ), $copy['button'][1] ?? Primores_Hoststand::url() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $button() escapes every value it outputs. ?></td></tr>
	<?php endif; ?>

	<tr><td class="hl-pad" style="padding:26px 28px 34px;">
		<?php if ( $phone && ! in_array( $type, array( 'staff', 'message' ), true ) ) : ?>
			<p style="margin:0;font:15px/1.6 <?php echo esc_attr( $font ); ?>;color:#3c433f;"><?php echo 'request' === $type ? esc_html__( 'Questions about your request? Call us at', 'primo-reservations' ) : esc_html__( 'Running late or need to change something? Call us at', 'primo-reservations' ); ?> <a href="tel:<?php echo esc_attr( preg_replace( '/[^\d+]/', '', $phone ) ); ?>" style="color:<?php echo esc_attr( $accent ); ?>;font-weight:600;text-decoration:none;"><?php echo esc_html( $phone ); ?></a>.</p>
		<?php endif; ?>
	</td></tr>

	<tr><td align="center" style="background:#faf8f5;border-top:1px solid #eeeae3;padding:26px 30px 30px;">
		<div style="font:600 15px/1.4 <?php echo esc_attr( $serif ); ?>;color:#1f2421;letter-spacing:.06em;text-transform:uppercase;"><?php echo esc_html( $name ); ?></div>
		<?php if ( $o['address'] ) : ?><div style="margin-top:6px;font:13px/1.5 <?php echo esc_attr( $font ); ?>;color:#6b716d;"><?php echo esc_html( $o['address'] ); ?></div><?php endif; ?>
		<?php
		$links = array();
		if ( $o['website'] ) {
			$links[] = '<a href="' . esc_url( $o['website'] ) . '" style="color:' . esc_attr( $accent ) . ';text-decoration:none;font-weight:600;">' . esc_html( preg_replace( '#^https?://(www\.)?|/$#', '', $o['website'] ) ) . '</a>';
		}
		if ( $o['instagram'] ) {
			$links[] = '<a href="' . esc_url( $o['instagram'] ) . '" style="color:' . esc_attr( $accent ) . ';text-decoration:none;font-weight:600;">Instagram</a>';
		}
		if ( $o['facebook'] ) {
			$links[] = '<a href="' . esc_url( $o['facebook'] ) . '" style="color:' . esc_attr( $accent ) . ';text-decoration:none;font-weight:600;">Facebook</a>';
		}
		if ( $links ) {
			echo '<div style="margin-top:12px;font:13px/1.5 ' . esc_attr( $font ) . ';color:#c3c0b8;">' . implode( ' &nbsp;·&nbsp; ', $links ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each link was built above with esc_url() / esc_attr() / esc_html().
		}
		?>
		<?php if ( $o['footer'] ) : ?><div style="margin-top:12px;font:12px/1.6 <?php echo esc_attr( $font ); ?>;color:#8a8f8b;white-space:pre-line;"><?php echo esc_html( $o['footer'] ); ?></div><?php endif; ?>
		<?php if ( ! empty( $copy['unsubscribe'] ) ) : ?><div style="margin-top:12px;font:12px/1.6 <?php echo esc_attr( $font ); ?>;color:#8a8f8b;"><?php echo esc_html( $copy['unsubscribe_text'] ?? __( 'Don’t want these emails?', 'primo-reservations' ) ); ?> <a href="<?php echo esc_url( $copy['unsubscribe'] ); ?>" style="color:#8a8f8b;text-decoration:underline;"><?php esc_html_e( 'Unsubscribe', 'primo-reservations' ); ?></a></div><?php endif; ?>
	</td></tr>
</table>
</td></tr></table>
</body></html>
		<?php
		return ob_get_clean();
	}

	/** Plain-text version (shown by text-only email apps and helps deliverability). */
	public static function render_text( $type, $r, $token = '', $copy = array() ) {
		$o     = self::opts();
		$copy  = (array) $copy;
		$lines = array();
		if ( 'message' === $type ) {
			$lines[] = (string) ( $copy['heading'] ?? '' );
			$lines[] = '';
			$lines[] = (string) ( $copy['intro'] ?? '' );
			foreach ( (array) ( $copy['buttons'] ?? array() ) as $b ) {
				if ( ! empty( $b[0] ) && ! empty( $b[1] ) ) {
					$lines[] = '';
					$lines[] = $b[0] . ': ' . $b[1];
				}
			}
			$lines[] = '';
			$lines[] = '— ' . Primores_Settings::get( 'restaurant_name' ) . ( $o['address'] ? ', ' . $o['address'] : '' );
			if ( ! empty( $copy['unsubscribe'] ) ) {
				$lines[] = '';
				$lines[] = 'Unsubscribe: ' . $copy['unsubscribe'];
			}
			return implode( "\n", $lines );
		}
		if ( 'staff' === $type ) {
			$lines[] = $copy['heading'] ?? ( 'cancelled' === $r['status'] ? 'Guest cancelled online' : 'New online reservation' );
			$lines[] = '';
			$lines[] = trim( $r['first_name'] . ' ' . $r['last_name'] ) . ' — ' . $r['party_size'] . ' guests';
		} else {
			$lines[] = $copy['heading'] ?? self::fill( 'cancel' === $type ? $o['heading_cancel'] : $o['heading_confirm'], $r );
			$lines[] = '';
			$lines[] = $copy['intro'] ?? self::fill( 'cancel' === $type ? $o['intro_cancel'] : $o['intro_confirm'], $r );
		}
		if ( ! empty( $copy['note'] ) ) {
			$lines[] = '';
			$lines[] = $copy['note'];
		}
		$lines[] = '';
		if ( ! empty( $r['space_name'] ) ) {
			$lines[] = 'Booking: ' . $r['space_name'];
		}
		if ( $ev = self::event_title( $r ) ) {
			$lines[] = 'Event: ' . $ev;
		}
		$lines[] = 'Date: ' . self::nice_date( $r['date'] );
		$lines[] = 'Time: ' . self::nice_time( $r['time'] );
		$lines[] = 'Guests: ' . $r['party_size'];
		if ( ! empty( $r['package_name'] ) ) {
			$lines[] = 'Package: ' . $r['package_name'] . ( ! empty( $r['package_price'] ) ? ' · ' . self::money( $r['package_price'] ) . ' per person' : '' );
			if ( ! empty( $r['package_price'] ) ) {
				$lines[] = 'Estimate: ' . self::money( $r['package_price'] * (int) $r['party_size'] );
				$est_note = self::estimate_note( $r );
				if ( $est_note ) {
					$lines[] = $est_note;
				}
			}
		}
		$lines[] = ( $copy['code_label'] ?? 'Confirmation #' ) . ': ' . $r['code'];
		if ( 'staff' === $type ) {
			$lines[] = 'Phone: ' . $r['phone'];
			$lines[] = 'Email: ' . $r['email'];
			if ( ! empty( $r['occasion'] ) ) {
				$lines[] = 'Occasion: ' . $r['occasion'];
			}
			if ( ! empty( $r['company'] ) ) {
				$lines[] = 'Company / group: ' . $r['company'];
			}
			if ( $r['guest_notes'] ) {
				$lines[] = 'Request: ' . $r['guest_notes'];
			}
			if ( ! empty( $copy['button'] ) ) {
				$lines[] = '';
				$lines[] = $copy['button'][0] . ': ' . $copy['button'][1];
			}
		}
		if ( ! empty( $copy['fine'] ) ) {
			$lines[] = '';
			$lines[] = $copy['fine'];
		}
		if ( 'confirm' === $type ) {
			if ( $o['calendar'] ) {
				$lines[] = '';
				$lines[] = 'Add to Google Calendar: ' . self::google_calendar_url( $r );
			}
			foreach ( self::extra_links( $type, $r ) as $l ) {
				$lines[] = '';
				$lines[] = $l[0] . ': ' . $l[1];
			}
			if ( $token ) {
				$lines[] = '';
				$lines[] = 'Need to cancel? ' . self::cancel_url( $r['code'], $token );
			}
		}
		if ( Primores_Settings::get( 'phone' ) && 'staff' !== $type ) {
			$lines[] = '';
			$lines[] = 'Questions or changes? Call us at ' . Primores_Settings::get( 'phone' ) . '.';
		}
		$lines[] = '';
		$lines[] = '— ' . Primores_Settings::get( 'restaurant_name' ) . ( $o['address'] ? ', ' . $o['address'] : '' );
		return implode( "\n", $lines );
	}

	/* ---------------- Sending ---------------- */

	private static $alt = '';

	public static function html_content_type() {
		return 'text/html';
	}

	public static function set_alt_body( $phpmailer ) {
		if ( self::$alt ) {
			$phpmailer->AltBody = self::$alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property name.
		}
	}

	/** Send safely: an email problem is logged but never breaks a booking or cancellation. */
	/**
	 * Extra buttons for a guest email, e.g. a link an add-on provides.
	 *
	 * @param string $type Email type (confirm, cancel, message …).
	 * @param array  $r    The reservation.
	 * @return array List of array( label, url ).
	 */
	public static function extra_links( $type, $r ) {
		$out = array();
		foreach ( (array) apply_filters( 'primores_email_links', array(), $type, $r ) as $l ) {
			if ( is_array( $l ) && ! empty( $l[0] ) && ! empty( $l[1] ) ) {
				$out[] = array( (string) $l[0], esc_url_raw( (string) $l[1] ) );
			}
		}
		return $out;
	}

	public static function send( $to, $subject, $type, $r, $token = '', $attach_ics = false, $copy = array() ) {
		try {
			return self::do_send( $to, $subject, $type, $r, $token, $attach_ics, $copy );
		} catch ( \Throwable $e ) {
			remove_action( 'phpmailer_init', array( __CLASS__, 'set_alt_body' ) );
			self::$alt = '';
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Primo email failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only when WP_DEBUG is on.
			}
			return false;
		}
	}

	private static function do_send( $to, $subject, $type, $r, $token = '', $attach_ics = false, $copy = array() ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$o       = self::opts();
		$name    = Primores_Settings::get( 'restaurant_name' );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $o['from_email'] ) {
			$headers[] = 'From: ' . ( $o['from_name'] ?: $name ) . ' <' . $o['from_email'] . '>';
		} elseif ( $o['from_name'] ) {
			$headers[] = 'From: ' . $o['from_name'] . ' <' . get_option( 'admin_email' ) . '>';
		}
		if ( $o['reply_to'] ) {
			$headers[] = 'Reply-To: ' . $o['reply_to'];
		}
		if ( ! empty( $copy['unsubscribe'] ) ) {
			$headers[] = 'List-Unsubscribe: <' . esc_url_raw( $copy['unsubscribe'] ) . '>'; // Lets mail apps show their own unsubscribe button.
		}
		$files   = array();
		$tmp_dir = '';
		if ( $attach_ics && $o['ics'] ) {
			// Own folder per email so the guest sees a clean file name: reservation-K7Q2MX.ics
			$tmp_dir = trailingslashit( get_temp_dir() ) . 'primores-' . wp_generate_password( 12, false, false );
			if ( wp_mkdir_p( $tmp_dir ) ) {
				$ics = $tmp_dir . '/reservation-' . preg_replace( '/[^A-Z0-9]/', '', $r['code'] ) . '.ics';
				if ( Primores_Files::put( $ics, self::ics( $r ) ) ) {
					$files[] = $ics;
				}
			}
		}
		self::$alt = self::render_text( $type, $r, $token, $copy );
		add_action( 'phpmailer_init', array( __CLASS__, 'set_alt_body' ) );
		// Some mail plugins (e.g. Zoho Mail) ignore the Content-Type header and use this filter or
		// their own default, which can turn the email into plain text. Say "HTML" both ways.
		add_filter( 'wp_mail_content_type', array( __CLASS__, 'html_content_type' ), 999 );
		$ok = wp_mail( $to, $subject, self::render( $type, $r, $token, null, $copy ), $headers, $files );
		if ( ! $ok && $files ) {
			// Some mail plugins (e.g. API-based senders) reject attachments. Send it again without the
			// invite so the guest still gets their confirmation; it keeps the "Add to calendar" link.
			$no_invite        = $o;
			$no_invite['ics'] = 0;
			$ok               = wp_mail( $to, $subject, self::render( $type, $r, $token, $no_invite, $copy ), $headers );
		}
		remove_action( 'phpmailer_init', array( __CLASS__, 'set_alt_body' ) );
		remove_filter( 'wp_mail_content_type', array( __CLASS__, 'html_content_type' ), 999 );
		self::$alt = '';
		if ( $tmp_dir ) {
			Primores_Files::remove_dir( $tmp_dir ); // Removes the invite file and its temporary folder.
		}
		return $ok;
	}

	public static function guest_confirmation( $r, $token ) {
		if ( ! Primores_Settings::get( 'guest_emails' ) || ! $r['email'] ) {
			return;
		}
		self::send( $r['email'], self::fill( self::opts()['subject_confirm'], $r ), 'confirm', $r, $token, true );
	}

	public static function guest_cancelled( $r ) {
		if ( ! Primores_Settings::get( 'guest_emails' ) || ! $r['email'] ) {
			return;
		}
		self::send( $r['email'], self::fill( self::opts()['subject_cancel'], $r ), 'cancel', $r );
	}

	public static function staff_notice( $r, $what = 'new' ) {
		if ( ! Primores_Settings::get( 'staff_emails' ) ) {
			return;
		}
		$label = 'new' === $what ? __( 'New online reservation', 'primo-reservations' ) : __( 'Guest cancelled online', 'primo-reservations' );
		$subject = $label . ': ' . trim( $r['first_name'] . ' ' . $r['last_name'] ) . ' (' . $r['party_size'] . ') · ' . self::nice_date( $r['date'] ) . ' ' . self::nice_time( $r['time'] );
		// One email per address, so staff don't see each other's addresses.
		foreach ( Primores_Settings::notify_emails() as $to ) {
			self::send( $to, $subject, 'staff', $r );
		}
	}

	/* ---------------- Package helpers (used by add-ons) ---------------- */

	/** Money with the site's currency symbol (e.g. "$65", "$64.50"). */
	public static function money( $amount ) {
		$cur = (string) apply_filters( 'primores_currency', '$' );
		$num = floor( (float) $amount ) == (float) $amount ? number_format_i18n( (float) $amount ) : number_format_i18n( (float) $amount, 2 );
		return $cur . $num;
	}

	/** Optional note shown under a package estimate (filled in by add-ons). */
	public static function estimate_note( $r ) {
		if ( empty( $r['space'] ) || empty( $r['package_price'] ) ) {
			return '';
		}
		return trim( (string) apply_filters( 'primores_email_estimate_note', '', $r ) );
	}

	/* ---------------- Sample for previews / tests ---------------- */

	public static function sample() {
		$d = current_datetime()->modify( '+3 days' );
		return array(
			'id' => 0, 'code' => 'K7Q2MX', 'date' => $d->format( 'Y-m-d' ), 'time' => '19:00', 'duration' => 105, 'party_size' => 4,
			'first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com', 'phone' => '(406) 555-0199',
			'guest_notes' => 'Celebrating our anniversary — a window table would be lovely.', 'status' => 'booked', 'event_id' => 0,
		);
	}
}
