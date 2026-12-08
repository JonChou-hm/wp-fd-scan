<?php
/**
 * Det UDGAAENDE feed. Gratis.
 *
 * EJERENS PROEVE NR. 9: "Abonnér paa det udgaaende ICS-feed fra Google Calendar
 * eller Outlook." Det er den eneste proeve, der beviser, at vores datomodel er
 * rigtig - en anden kalender laeser den og doemmer.
 *
 * TO BESLUTNINGER, DER ER VAERD AT KENDE:
 *
 * 1 · DER SENDES UDFOLDEDE FOREKOMSTER I UTC, ikke én VEVENT med en RRULE.
 *     En RRULE i et feed skal baere sin lokale tid og et TZID, og et TZID
 *     kraever en VTIMEZONE-blok med sommertidsovergangene skrevet ud. Vi
 *     bundter ingen biblioteker (PLAN.md §6 punkt 10), og en haandskrevet
 *     VTIMEZONE, der kun daekker et par aar, er PRAECIS den slags stille fejl,
 *     mine 6 handler om. Udfoldede UTC-tidspunkter er utvetydige for enhver
 *     klient, og de kan ikke drive over et sommertidsskift.
 *     Prisen er stoerrelse: en ugentlig begivenhed fylder 52 VEVENTs paa et
 *     aars horisont. Det er faa kilobyte.
 *
 * 2 · UID ER STABIL og indeholder forekomstens RECURRENCE-ID. Saa genkender
 *     abonnentens kalender den samme forekomst ved naeste hentning - ogsaa
 *     naar den er FLYTTET, for en flytning aendrer ikke RECURRENCE-ID'et.
 *
 * PLAN.md §3 regel 3: det her er den ENE tilladte undtagelse fra "intet output".
 * Ruten er bundet til én query-var, den sender sine egne headere, og den
 * afsluttes med `exit`.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Skriver iCalendar ud.
 */
final class Belltime_ICS_Writer {

	/** Vores ene query-var. */
	const QUERY_VAR = 'belltime_ics';

	/** Ruten. */
	const ROUTE = 'belltime-calendar.ics';

	/**
	 * Omskrivningsreglen. Registrering, intet arbejde.
	 *
	 * @return void
	 */
	public static function register_route(): void {
		add_rewrite_rule(
			'^' . preg_quote( self::ROUTE, '/' ) . '/?$',
			'index.php?' . self::QUERY_VAR . '=1',
			'top'
		);
	}

	/**
	 * Adressen paa feedet.
	 *
	 * @param int    $event_id      Kun én begivenhed, eller 0 for hele kalenderen.
	 * @param string $recurrence_id Kun ÉN forekomst af den begivenhed (fund 10), eller tom.
	 * @return string
	 */
	public static function feed_url( int $event_id = 0, string $recurrence_id = '' ): string {
		// Uden paene permalinks findes omskrivningsreglen ikke, og
		// /belltime-calendar.ics er en 404. Query-var'en er den vej,
		// `maybe_serve()` faktisk lytter paa - saa den bruges direkte.
		if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
			$url = home_url( '/?' . self::QUERY_VAR . '=1' );
		} else {
			$url = home_url( '/' . self::ROUTE );
		}
		if ( $event_id > 0 ) {
			$url   = add_query_arg( 'event', $event_id, $url );
			$token = Belltime_Occurrence::token( $recurrence_id );
			if ( '' !== $token ) {
				$url = add_query_arg( 'occurrence', $token, $url );
			}
		}
		return $url;
	}

	/**
	 * Adressen til at ABONNERE paa feedet: `webcal://`. Fund 7.
	 *
	 * A: "Subscribe to this calendar" pegede paa `https://.../belltime-calendar.ics`,
	 * og en browser goer det, den goer med en fil - den henter den. Det er en
	 * ENGANGSKOPI: aflyses en aften i morgen, ved den besoegendes kalender det
	 * aldrig. `webcal://` er den adresse, Apple Kalender, Outlook og
	 * telefonernes kalendere tager som "abonnér", og de henter den selv over
	 * HTTP(S) igen og igen. WordPress' `esc_url()` kender protokollen.
	 *
	 * @param int $event_id Kun én begivenhed, eller 0 for hele kalenderen.
	 * @return string
	 */
	public static function subscribe_url( int $event_id = 0 ): string {
		return (string) preg_replace( '#^https?://#i', 'webcal://', self::feed_url( $event_id ) );
	}

	/**
	 * Lad feedets adresse vaere, som den er. Fund 7.
	 *
	 * A: `/belltime-calendar.ics` svarede 301 til `/belltime-calendar.ics/`,
	 * fordi WordPress' kanoniske omdirigering saetter permalink-strukturens
	 * skraastreg paa alt. En abonnent-klient, der ikke foelger en omdirigering,
	 * fik ingenting - og en fil med en skraastreg efter endelsen ligner ikke en
	 * kalender for noget program.
	 *
	 * Filteret koeres kun, naar WordPress ER ved at omdirigere, og det goer
	 * ingenting, medmindre vores egen query-var er sat.
	 *
	 * @param string|false $redirect_url Adressen, WordPress vil sende videre til.
	 * @return string|false
	 */
	public static function no_canonical_redirect( $redirect_url ) {
		if ( get_query_var( self::QUERY_VAR ) ) {
			return false;
		}
		return $redirect_url;
	}

	/**
	 * Servér feedet - hvis og kun hvis vores query-var er sat.
	 *
	 * @return void
	 */
	public static function maybe_serve(): void {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			// DEN NORMALE VEJ UD. Paa hver eneste anden sidevisning paa hele
			// sitet koster ruten det her ene opslag i en allerede parset
			// forespoergsel og ikke mere. Mine 2.
			return;
		}

		try {
			if ( ! Belltime_Plugin::setting( 'ics_enabled', 1 ) ) {
				status_header( 404 );
				nocache_headers();
				exit;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- offentligt, laesende feed uden sideeffekter; en nonce ville goere adressen uabonnerbar.
			$event_id = isset( $_GET['event'] ) ? absint( wp_unslash( $_GET['event'] ) ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- samme feed, samme grund.
			$token = isset( $_GET['occurrence'] ) ? sanitize_text_field( wp_unslash( $_GET['occurrence'] ) ) : '';
			$rid   = Belltime_Occurrence::recurrence_id_from_token( $token );

			/*
			 * FUND 10: ÉN FOREKOMST. "Download .ics" paa enkeltsiden skal
			 * give den aften, siden viser - den samme, Google- og
			 * Outlook-knapperne laegger i kalenderen - og ikke hele serien.
			 */
			if ( $event_id > 0 && '' !== $rid ) {
				$post        = get_post( $event_id );
				$occurrences = array();
				if ( $post instanceof WP_Post && BELLTIME_POST_TYPE === $post->post_type ) {
					$one = Belltime_Query::find_occurrence( Belltime_Event::from_post( $post ), $rid );
					if ( null !== $one ) {
						$occurrences[] = $one;
					}
				}
				self::send( self::build( $occurrences ) );
				return;
			}

			$days   = (int) Belltime_Plugin::setting( 'horizon_days', BELLTIME_HORIZON_DAYS );
			$window = Belltime_Query::window( $days );
			$found  = Belltime_Query::find(
				array(
					'from'              => $window['from'],
					'to'                => $window['to'],
					// Kvarteret giver feedet en cache-noegle, der kan ramme;
					// det SANDE nu holder det fri for det, der er slut. B4.
					'not_before'        => $window['now'],
					/*
					 * D: SNAEVRINGEN SKER I FORESPOERGSLEN. Foer blev alle
					 * forekomster hentet og FOERST derefter filtreret ned til
					 * den ene begivenhed - saa det globale loft kunne have
					 * kasseret netop den, der blev spurgt om, og `?event=N`
					 * svarede med et tomt feed paa en begivenhed, der fandtes.
					 */
					'event_id'          => $event_id,
					/*
					 * D: aflyste forekomster SKAL med. `STATUS:CANCELLED` er
					 * den eneste besked, der faar aftenen til at forsvinde fra
					 * en abonnents egen kalender igen.
					 */
					'include_cancelled' => true,
					'limit'             => BELLTIME_OCCURRENCE_LIMIT,
				)
			);

			self::send( self::build( $found['occurrences'], ! empty( $found['truncated'] ) ) );
		} catch ( \Throwable $e ) {
			// Feedet maa aldrig braekke sitet. Ingen kalender i dag er et svar;
			// en hvid skaerm er ikke. PLAN.md §3 regel 2.
			status_header( 500 );
			nocache_headers();
			exit;
		}
	}

	/**
	 * Send dokumentet og slut. Den ENE tilladte udskrift - PLAN.md §3 regel 3.
	 *
	 * @param string $body Dokumentet.
	 * @return void
	 */
	private static function send( string $body ): void {
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( self::ROUTE ) . '"' );
		nocache_headers();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indholdstypen er text/calendar; HTML-escaping ville oedelaegge formatet. Hver vaerdi er foert gennem self::escape_text(), som er iCalendars egen escaping.
		echo $body;
		exit;
	}

	/**
	 * Byg et VCALENDAR.
	 *
	 * @param Belltime_Occurrence[] $occurrences Forekomsterne.
	 * @param bool                  $truncated   Ramte vi et loft undervejs?
	 * @return string
	 */
	public static function build( array $occurrences, bool $truncated = false ): string {
		$name  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$stamp = gmdate( 'Ymd\THis\Z' );

		$lines   = array();
		$lines[] = 'BEGIN:VCALENDAR';
		$lines[] = 'VERSION:2.0';
		$lines[] = 'PRODID:-//Belltime Events Calendar//' . BELLTIME_VERSION . '//EN';
		$lines[] = 'CALSCALE:GREGORIAN';
		$lines[] = 'METHOD:PUBLISH';
		$lines[] = 'X-WR-CALNAME:' . self::escape_text( $name );

		/*
		 * D: TRUNKERING SIGES HOEJT. Et feed har ingen skaerm at vise en
		 * advarsel paa, men det har et hoved - og en abonnent, der undrer sig
		 * over en manglende hale, kan se linjen her i sin raa .ics.
		 * Alternativet er en stiltiende for kort kalender, og det er praecis
		 * det, MINE 6 handler om.
		 */
		if ( $truncated ) {
			$lines[] = 'X-BELLTIME-TRUNCATED:1';
		}

		foreach ( $occurrences as $occurrence ) {
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . self::escape_text( $occurrence->uid );
			$lines[] = 'DTSTAMP:' . $stamp;

			if ( $occurrence->all_day ) {
				$start   = Belltime_Timezone::from_utc_string( $occurrence->start_utc );
				$end     = Belltime_Timezone::from_utc_string( $occurrence->end_utc );
				$lines[] = 'DTSTART;VALUE=DATE:' . $start->setTimezone( Belltime_Timezone::zone( $occurrence->timezone ) )->format( 'Ymd' );
				$lines[] = 'DTEND;VALUE=DATE:' . $end->setTimezone( Belltime_Timezone::zone( $occurrence->timezone ) )->format( 'Ymd' );
			} else {
				$lines[] = 'DTSTART:' . self::stamp( $occurrence->start_utc );
				$lines[] = 'DTEND:' . self::stamp( $occurrence->end_utc );
			}

			$lines[] = 'SUMMARY:' . self::escape_text( $occurrence->title );

			$location = isset( $occurrence->meta['location'] ) ? (string) $occurrence->meta['location'] : '';
			if ( '' !== $location ) {
				$lines[] = 'LOCATION:' . self::escape_text( $location );
			}
			/*
			 * D: DESCRIPTION ER BEGIVENHEDENS TEKST.
			 *
			 * Foer stod ARRANGOEREN i DESCRIPTION, og begivenhedens egen tekst
			 * kom aldrig med overhovedet - abonnenten fik en titel, et
			 * tidspunkt og et sted, og ikke ét ord om hvad det var.
			 *
			 * ARRANGOEREN BLIVER IKKE EN `ORGANIZER`-EGENSKAB, og det er ikke
			 * en forglemmelse: RFC 5545 §3.8.4.3 kraever en CAL-ADDRESS -
			 * altsaa en mailadresse - og vi har kun et fritekstfelt med et navn
			 * i. En opdigtet `MAILTO:` ville vaere en adresse, ingen laeser, paa
			 * en post nogen kunne finde paa at svare til. Navnet staar derfor i
			 * teksten, hvor et menneske ser det, og som `X-BELLTIME-ORGANIZER`
			 * for en maskine.
			 */
			$organizer   = isset( $occurrence->meta['organizer'] ) ? (string) $occurrence->meta['organizer'] : '';
			$description = isset( $occurrence->meta['description'] ) ? (string) $occurrence->meta['description'] : '';

			$text = $description;
			if ( '' !== $organizer ) {
				if ( '' !== $text ) {
					$text .= "\n\n";
				}
				/* translators: %s: the organiser's name. */
				$text .= sprintf( __( 'Organiser: %s', 'belltime-events-calendar' ), $organizer );
			}

			/*
			 * FUND 6: LINKET - VEJEN TIL AT BOOKE - STAAR I DESCRIPTION.
			 *
			 * Feltet blev gemt og vist ingen steder. Det kunne vaere gaaet i
			 * `URL`, men dér staar siden, og det er ikke tilfaeldigt: Google
			 * Calendar og Outlook viser slet ikke `URL` for en abonneret
			 * begivenhed, mens ALLE klienter viser DESCRIPTION og goer en
			 * adresse i den klikbar. Siden beholder `URL`, fordi den er
			 * begivenhedens identitet og selv baerer linket videre.
			 *
			 * Et Pro-feed saetter linket lig med permalinket; det skrives ikke
			 * to gange.
			 */
			$link = isset( $occurrence->meta['url'] ) ? (string) $occurrence->meta['url'] : '';
			if ( '' !== $link && $link !== $occurrence->permalink ) {
				if ( '' !== $text ) {
					$text .= "\n\n";
				}
				/* translators: %s: the web address visitors can book or read more at. */
				$text .= sprintf( __( 'Tickets and information: %s', 'belltime-events-calendar' ), $link );
			}
			if ( '' !== $text ) {
				$lines[] = 'DESCRIPTION:' . self::escape_text( $text );
			}
			if ( '' !== $organizer ) {
				$lines[] = 'X-BELLTIME-ORGANIZER:' . self::escape_text( $organizer );
			}
			// Fund 10: en series forekomst har sin egen adresse paa siden.
			$page = $occurrence->url();
			if ( '' !== $page ) {
				$lines[] = 'URL:' . self::escape_text( $page );
			}
			if ( $occurrence->is_cancelled() ) {
				$lines[] = 'STATUS:CANCELLED';
			}

			// Tidszonen med som oplysning. Den er ikke en TZID-reference -
			// tidspunkterne ovenfor er i UTC - men en abonnent kan se, hvilken
			// vaegurstid arrangoeren faktisk skrev.
			$lines[] = 'X-BELLTIME-TZ:' . self::escape_text( $occurrence->timezone );
			$lines[] = 'END:VEVENT';
		}

		$lines[] = 'END:VCALENDAR';

		$out = '';
		foreach ( $lines as $line ) {
			$out .= self::fold( $line ) . "\r\n";
		}
		return $out;
	}

	/**
	 * "Foej til kalender"-links for én forekomst.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return array<string,string> Etiket => URL.
	 */
	public static function add_to_calendar_links( Belltime_Occurrence $occurrence ): array {
		$start = self::stamp( $occurrence->start_utc );
		$end   = self::stamp( $occurrence->end_utc );

		/*
		 * D: EN HELDAG ER `Ymd/Ymd` HOS GOOGLE, ikke to UTC-tidsstempler.
		 *
		 * Foer blev en heldagsbegivenhed sendt som `...T000000Z/...T000000Z`,
		 * og Google laeste den som et TIDSBESTEMT punkt kl. midnat UTC. Vest
		 * for UTC landede markedet dagen FOER, klokken to om natten. Datoerne
		 * regnes i BEGIVENHEDENS zone, og slutdatoen er eksklusiv - begge dele
		 * som Google forventer dem.
		 */
		if ( $occurrence->all_day ) {
			$zone  = Belltime_Timezone::zone( $occurrence->timezone );
			$start = Belltime_Timezone::from_utc_string( $occurrence->start_utc )->setTimezone( $zone )->format( 'Ymd' );
			$end   = Belltime_Timezone::from_utc_string( $occurrence->end_utc )->setTimezone( $zone )->format( 'Ymd' );
		}

		$location = isset( $occurrence->meta['location'] ) ? (string) $occurrence->meta['location'] : '';
		// Fund 10: begivenheden i kalenderen peger tilbage paa DEN aften.
		$page = $occurrence->url();

		$google = add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( $occurrence->title ),
				'dates'    => rawurlencode( $start . '/' . $end ),
				'location' => rawurlencode( $location ),
				'details'  => rawurlencode( $page ),
			),
			'https://calendar.google.com/calendar/render'
		);

		$outlook = add_query_arg(
			array(
				'path'     => rawurlencode( '/calendar/action/compose' ),
				'rru'      => 'addevent',
				'subject'  => rawurlencode( $occurrence->title ),
				'startdt'  => rawurlencode( gmdate( 'c', (int) Belltime_Timezone::from_utc_string( $occurrence->start_utc )->getTimestamp() ) ),
				'enddt'    => rawurlencode( gmdate( 'c', (int) Belltime_Timezone::from_utc_string( $occurrence->end_utc )->getTimestamp() ) ),
				'location' => rawurlencode( $location ),
				'body'     => rawurlencode( $page ),
			),
			'https://outlook.live.com/calendar/0/deeplink/compose'
		);

		return array(
			'google'  => $google,
			'outlook' => $outlook,
			// Fund 10: den samme aften som de to andre knapper, ikke hele serien.
			'ics'     => self::feed_url( $occurrence->event_id, $occurrence->recurrence_id ),
		);
	}

	// -----------------------------------------------------------------

	/**
	 * 'Y-m-d H:i:s' i UTC -> '20260901T170000Z'.
	 *
	 * @param string $utc Vaerdien.
	 * @return string
	 */
	private static function stamp( string $utc ): string {
		return Belltime_Timezone::from_utc_string( $utc )->format( 'Ymd\THis\Z' );
	}

	/**
	 * iCalendars egen escaping. RFC 5545 §3.3.11.
	 *
	 * @param string $text Teksten.
	 * @return string
	 */
	private static function escape_text( string $text ): string {
		// D: baade CRLF og et ENLIGT CR. Det sidste overlevede foer hele vejen
		// ud i feedet - vognreturen staar ikke i styretegns-filteret nedenfor -
		// og en raa CR midt i en egenskab braekker strenge klienter.
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = str_replace(
			array( '\\', ';', ',', "\n" ),
			array( '\\\\', '\\;', '\\,', '\\n' ),
			$text
		);
		// Styretegn hoerer ikke hjemme i et feed og braekker strenge klienter.
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text );
	}

	/**
	 * Linjeombrydning. RFC 5545 §3.1: ingen linje over 75 oktetter.
	 *
	 * Der klippes paa en UTF-8-graense og ikke midt i et tegn - ellers faar
	 * abonnenten et spoergsmaalstegn, hvor der stod et "oe".
	 *
	 * @param string $line Linjen.
	 * @return string
	 */
	private static function fold( string $line ): string {
		if ( strlen( $line ) <= 74 ) {
			return $line;
		}
		$out    = '';
		$buffer = $line;
		$first  = true;
		while ( strlen( $buffer ) > 0 ) {
			$max = $first ? 74 : 73;
			if ( strlen( $buffer ) <= $max ) {
				$out  .= ( $first ? '' : "\r\n " ) . $buffer;
				break;
			}
			$cut = $max;
			// Traed tilbage til starten af et UTF-8-tegn.
			while ( $cut > 1 && ( ord( $buffer[ $cut ] ) & 0xC0 ) === 0x80 ) {
				--$cut;
			}
			$out   .= ( $first ? '' : "\r\n " ) . substr( $buffer, 0, $cut );
			$buffer = substr( $buffer, $cut );
			$first  = false;
		}
		return $out;
	}
}
