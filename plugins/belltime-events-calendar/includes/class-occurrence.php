<?php
/**
 * Én forekomst. UDVEKSLINGSFORMATET.
 *
 * PLAN.md §1: alt, hvad der skal vises, er en Occurrence. En haandskrevet
 * begivenhed, en udfoldet gentagelse og et importeret feed-punkt bliver alle
 * til den samme type, FOER de rammer visningen. Det er ogsaa det, Pro leverer
 * ind gennem soemmen `belltime_occurrences`.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Vaerdiobjekt for én forekomst af en begivenhed.
 */
final class Belltime_Occurrence {

	/**
	 * Adresse-parameteren, der peger paa ÉN forekomst af en serie. Fund 10.
	 *
	 * Vaerdien er RECURRENCE-ID'et i iCals kompakte form (`20260922T193000`) -
	 * ikke forekomstens nuvaerende tid. Saa beholder en forekomst sin adresse,
	 * naar den flyttes, og de andre beholder deres, praecis som meta-boksen
	 * lover ("the other occurrences keep their addresses").
	 */
	const QUERY_ARG = 'belltime_occurrence';

	/** Begivenhedens post-ID. 0 for en forekomst uden post (fx et Pro-feed). */
	public int $event_id = 0;

	/** Titel, uescaped. */
	public string $title = '';

	/** Permalink, eller tom. */
	public string $permalink = '';

	/**
	 * KILDEN: den lokale vaegurstid, arrangoeren skrev. 'Y-m-d H:i:s'.
	 *
	 * PLAN.md §1: lokal vaegurstid + IANA-tidszonenavn + varighed er kilden,
	 * og UTC er en AFLEDT indeksvaerdi, der kan regnes om igen.
	 */
	public string $start_local = '';

	/** Den lokale sluttid, udledt af start + varighed. 'Y-m-d H:i:s'. */
	public string $end_local = '';

	/** KILDEN: IANA-tidszonenavn, fx 'Europe/Copenhagen'. */
	public string $timezone = 'UTC';

	/** KILDEN: varigheden i minutter, adskilt fra sluttidspunktet. */
	public int $duration = 0;

	/** AFLEDT indeksvaerdi. 'Y-m-d H:i:s' i UTC. */
	public string $start_utc = '';

	/** AFLEDT indeksvaerdi. 'Y-m-d H:i:s' i UTC. */
	public string $end_utc = '';

	/** Heldagsbegivenhed: varigheden regnes i kalenderdage, ikke i minutter. */
	public bool $all_day = false;

	/**
	 * iCal's RECURRENCE-ID: den OPRINDELIGE lokale starttid i serien.
	 *
	 * Tom for en enkeltstaaende begivenhed. Den er noeglen, en undtagelse
	 * peger paa - og den aendrer sig ikke, naar forekomsten flyttes.
	 */
	public string $recurrence_id = '';

	/** Sand, hvis denne forekomst er overstyret af en undtagelsespost. */
	public bool $is_exception = false;

	/** 'confirmed' eller 'cancelled'. */
	public string $status = 'confirmed';

	/** Hvor forekomsten kom fra. 'post' i gratis; Pro saetter fx 'feed'. */
	public string $source = 'post';

	/** Stabil identitet paa tvaers af hentninger. Bruges i det udgaaende ICS. */
	public string $uid = '';

	/** Ekstra felter. Fyldes gennem filteret `belltime_occurrence_meta`. */
	public array $meta = array();

	/**
	 * Sorteringsnoegle: forekomstens absolutte tidspunkt.
	 *
	 * Der sorteres paa UTC og aldrig paa den lokale streng - to begivenheder i
	 * hver sin tidszone kan have samme vaegurstid og ligge timer fra hinanden.
	 *
	 * @return string 'Y-m-d H:i:s' i UTC.
	 */
	public function sort_key(): string {
		return $this->start_utc;
	}

	/**
	 * Er forekomsten aflyst?
	 *
	 * @return bool
	 */
	public function is_cancelled(): bool {
		return 'cancelled' === $this->status;
	}

	/**
	 * Er forekomsten FLYTTET - altsaa til et andet tidspunkt? Fund 11.
	 *
	 * `is_exception` betyder kun "overstyret af en undtagelsespost", og en
	 * undtagelse kan ogsaa bare give én aften sit eget navn. Foer stod der
	 * "Rescheduled" paa en omdoebt aften, der ikke var flyttet en time. Et
	 * RECURRENCE-ID er den oprindelige lokale starttid, saa sammenligningen er
	 * direkte: er starten den samme, er intet flyttet.
	 *
	 * @return bool
	 */
	public function is_rescheduled(): bool {
		return $this->is_exception
			&& '' !== $this->recurrence_id
			&& $this->start_local !== $this->recurrence_id;
	}

	/**
	 * Adressen paa DEN HER forekomst. Fund 10.
	 *
	 * Foer pegede alle en series chips paa samme permalink, og enkeltsiden
	 * viste seriens naeste dato stort og lagde den i Google-knappen - uanset
	 * hvilken tirsdag der var klikket paa. En enkeltstaaende begivenhed og en
	 * forekomst uden egen post (et Pro-feed) har kun deres permalink.
	 *
	 * @return string Tom, hvis forekomsten ingen permalink har.
	 */
	public function url(): string {
		if ( '' === $this->permalink || $this->event_id <= 0 || '' === $this->recurrence_id || 'post' !== $this->source ) {
			return $this->permalink;
		}
		$token = self::token( $this->recurrence_id );
		if ( '' === $token ) {
			return $this->permalink;
		}
		return add_query_arg( self::QUERY_ARG, $token, $this->permalink );
	}

	/**
	 * '2026-09-22 19:30:00' -> '20260922T193000'.
	 *
	 * @param string $recurrence_id Lokal tid, 'Y-m-d H:i:s'.
	 * @return string Tom, hvis vaerdien ikke har den form.
	 */
	public static function token( string $recurrence_id ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $recurrence_id, $m ) ) {
			return '';
		}
		return $m[1] . $m[2] . $m[3] . 'T' . $m[4] . $m[5] . $m[6];
	}

	/**
	 * '20260922T193000' -> '2026-09-22 19:30:00'. Vejen tilbage fra en adresse.
	 *
	 * Den er MISTROISK: vaerdien kommer fra en adresse, alle kan skrive. Kun
	 * praecis den form slipper igennem, og en dato, der ikke findes (30.
	 * februar), afvises i stedet for at blive rullet videre til marts.
	 *
	 * @param string $token Vaerdien fra adressen.
	 * @return string Tom, hvis den ikke er gyldig.
	 */
	public static function recurrence_id_from_token( string $token ): string {
		if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})$/', $token, $m ) ) {
			return '';
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59 ) {
			return '';
		}
		return $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4] . ':' . $m[5] . ':' . $m[6];
	}

	/**
	 * Til cache. Et vaerdiobjekt gemmes som array, saa en klasse, der aendrer
	 * form mellem to udgivelser, ikke kan give en ulaeselig transient.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'event_id'      => $this->event_id,
			'title'         => $this->title,
			'permalink'     => $this->permalink,
			'start_local'   => $this->start_local,
			'end_local'     => $this->end_local,
			'timezone'      => $this->timezone,
			'duration'      => $this->duration,
			'start_utc'     => $this->start_utc,
			'end_utc'       => $this->end_utc,
			'all_day'       => $this->all_day,
			'recurrence_id' => $this->recurrence_id,
			'is_exception'  => $this->is_exception,
			'status'        => $this->status,
			'source'        => $this->source,
			'uid'           => $this->uid,
			'meta'          => $this->meta,
		);
	}

	/**
	 * Fra cache.
	 *
	 * @param array<string,mixed> $row Raekken.
	 * @return Belltime_Occurrence
	 */
	public static function from_array( array $row ): Belltime_Occurrence {
		$o                = new self();
		$o->event_id      = isset( $row['event_id'] ) ? (int) $row['event_id'] : 0;
		$o->title         = isset( $row['title'] ) ? (string) $row['title'] : '';
		$o->permalink     = isset( $row['permalink'] ) ? (string) $row['permalink'] : '';
		$o->start_local   = isset( $row['start_local'] ) ? (string) $row['start_local'] : '';
		$o->end_local     = isset( $row['end_local'] ) ? (string) $row['end_local'] : '';
		$o->timezone      = isset( $row['timezone'] ) ? (string) $row['timezone'] : 'UTC';
		$o->duration      = isset( $row['duration'] ) ? (int) $row['duration'] : 0;
		$o->start_utc     = isset( $row['start_utc'] ) ? (string) $row['start_utc'] : '';
		$o->end_utc       = isset( $row['end_utc'] ) ? (string) $row['end_utc'] : '';
		$o->all_day       = ! empty( $row['all_day'] );
		$o->recurrence_id = isset( $row['recurrence_id'] ) ? (string) $row['recurrence_id'] : '';
		$o->is_exception  = ! empty( $row['is_exception'] );
		$o->status        = isset( $row['status'] ) ? (string) $row['status'] : 'confirmed';
		$o->source        = isset( $row['source'] ) ? (string) $row['source'] : 'post';
		$o->uid           = isset( $row['uid'] ) ? (string) $row['uid'] : '';
		$o->meta          = ( isset( $row['meta'] ) && is_array( $row['meta'] ) ) ? $row['meta'] : array();
		return $o;
	}
}
