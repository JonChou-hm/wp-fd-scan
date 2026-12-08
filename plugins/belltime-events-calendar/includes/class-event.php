<?php
/**
 * Begivenheden: laes/skriv meta, valider, udled.
 *
 * DATOMODELLEN ER PLANENS DYRESTE ENKELTBESLUTNING (PLAN.md §1), og den staar
 * her. Vi gemmer det, arrangoeren MENTE, ikke det, uret sagde:
 *
 *   KILDE    lokal vaegurstid + IANA-tidszonenavn + VARIGHED som tal for sig
 *   AFLEDT   start_utc, end_utc, series_end_utc  - kan altid regnes om igen
 *
 * Hvorfor det ikke er overfloedighed:
 *
 *  - Kun UTC: en aendring i tidszonedatabasen - et land der flytter sin
 *    sommertid ved lov - rykker stille begivenheden en time i forhold til det,
 *    arrangoeren skrev. Ingen fejlbesked. Folk moeder op en time forkert.
 *  - Kun lokal tid: saa kan der ikke sorteres eller filtreres paa tvaers af
 *    tidszoner uden at konvertere hver eneste raekke i PHP.
 *  - Sluttidspunkt i stedet for varighed: saa bliver en begivenhed hen over
 *    sommertidsskiftet enten en time for kort eller en time for lang.
 *
 * MINE 1: FOREKOMSTER ER ALDRIG RAEKKER. Der findes én post per begivenhed, og
 * forekomsterne beregnes ved laesning. Kun UNDTAGELSER bliver poster - og de
 * oprettes med `wp_insert_post` fra admin, aldrig herfra.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Én begivenhed.
 */
final class Belltime_Event {

	// -- KILDEN ---------------------------------------------------------
	const START     = '_belltime_start_local';
	const TIMEZONE  = '_belltime_timezone';
	const DURATION  = '_belltime_duration';
	const ALL_DAY   = '_belltime_all_day';
	const RRULE     = '_belltime_rrule';
	const EXDATE    = '_belltime_exdate';
	const RDATE     = '_belltime_rdate';
	const LOCATION  = '_belltime_location';
	const ORGANIZER = '_belltime_organizer';
	const LINK      = '_belltime_url';

	// -- AFLEDT. Maa slettes og regnes om naar som helst -----------------
	const START_UTC  = '_belltime_start_utc';
	const END_UTC    = '_belltime_end_utc';
	const SERIES_END = '_belltime_series_end_utc';
	const TZ_STAMP   = '_belltime_tz_stamp';
	const WARNING    = '_belltime_rrule_warning';

	// -- UNDTAGELSER ----------------------------------------------------
	const REC_ID     = '_belltime_recurrence_id';
	const EXC_STATUS = '_belltime_exception_status';

	/**
	 * Kortvarig UI-tilstand: "Moved" blev valgt uden en dato. C8(c).
	 *
	 * Skrives ved gemning og LAESES OG SLETTES af meta-boksen ved naeste
	 * tegning. Den staar her og ikke i en transient, fordi den hoerer til ÉN
	 * post og skal forsvinde med den - og fordi `meta_keys()` er den liste,
	 * `uninstall.php` rydder op efter.
	 */
	const MOVE_PENDING = '_belltime_move_pending';

	/**
	 * Loft paa beskrivelsen i en forekomst. D.
	 *
	 * Forekomsterne caches, og en serie paa hundredvis af forekomster med en
	 * fuld artikel i hver ville vaere en transient paa megabyte. Feedet skal
	 * sige HVAD det er, ikke gengive siden.
	 */
	const DESCRIPTION_MAX = 500;

	/** Post-ID. */
	public int $post_id = 0;

	/** Titel. */
	public string $title = '';

	/** Permalink. */
	public string $permalink = '';

	/** KILDE: lokal vaegurstid, 'Y-m-d H:i:s'. */
	public string $start_local = '';

	/** KILDE: IANA-tidszonenavn. */
	public string $timezone = 'UTC';

	/** KILDE: varighed. MINUTTER naar `all_day` er falsk, ellers DAGE. */
	public int $duration = 60;

	/** Heldagsbegivenhed. */
	public bool $all_day = false;

	/** KILDE: gentagelsesreglen som én RFC 5545-streng. Tom = enkeltstaaende. */
	public string $rrule = '';

	/** @var string[] Udeladte lokale starttider. */
	public array $exdates = array();

	/** @var string[] Ekstra lokale starttider. */
	public array $rdates = array();

	/** Sted som fritekst. Ingen kort, ingen geokodning - PLAN.md §6 punkt 4. */
	public string $location = '';

	/** Arrangoer. */
	public string $organizer = '';

	/** Link. */
	public string $link = '';

	/**
	 * Beskrivelsen, afkortet. D, poleringslisten.
	 *
	 * Begivenhedens tekst kom ALDRIG med i det udgaaende feed - abonnenten fik
	 * en titel, et tidspunkt og et sted, og ikke ét ord om hvad det var.
	 *
	 * Den er AFKORTET, og det er med vilje: forekomsterne caches, og en serie
	 * paa 300 forekomster med en fuld artikel i hver ville vaere en transient
	 * paa flere megabyte. Uddraget er der, hvis redaktoeren har skrevet et;
	 * ellers de foerste ord af indholdet.
	 */
	public string $description = '';

	/** Kun paa en undtagelsespost: den oprindelige lokale starttid i serien. */
	public string $recurrence_id = '';

	/** Kun paa en undtagelsespost: 'cancelled' eller 'moved'. */
	public string $exception_status = '';

	/**
	 * Laes en begivenhed ud af en post.
	 *
	 * @param WP_Post $post Posten.
	 * @return Belltime_Event
	 */
	public static function from_post( WP_Post $post ): Belltime_Event {
		$meta = get_post_meta( $post->ID );
		$meta = is_array( $meta ) ? $meta : array();

		$event            = new self();
		$event->post_id   = (int) $post->ID;
		$event->title     = (string) $post->post_title;
		$event->permalink = (string) get_permalink( $post );

		$event->start_local = self::single( $meta, self::START );
		$event->timezone    = self::single( $meta, self::TIMEZONE );
		$event->all_day     = '1' === self::single( $meta, self::ALL_DAY );
		$event->rrule       = self::single( $meta, self::RRULE );
		$event->location    = self::single( $meta, self::LOCATION );
		$event->organizer   = self::single( $meta, self::ORGANIZER );
		$event->link        = self::single( $meta, self::LINK );

		$duration         = self::single( $meta, self::DURATION );
		$event->duration  = ( '' === $duration ) ? ( $event->all_day ? 1 : 60 ) : max( 0, (int) $duration );
		$event->exdates   = self::list_value( self::single( $meta, self::EXDATE ) );
		$event->rdates    = self::list_value( self::single( $meta, self::RDATE ) );

		/*
		 * `post_excerpt` foerst: har redaktoeren skrevet et uddrag, ER det
		 * den korte udgave. Ellers klippes indholdet - uden shortcodes og
		 * blokmarkup, som en kalenderklient alligevel ikke kan tegne.
		 */
		$description = trim( (string) $post->post_excerpt );
		if ( '' === $description ) {
			$description = trim( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) );
		}
		$event->description = ( strlen( $description ) > self::DESCRIPTION_MAX )
			? rtrim( substr( $description, 0, self::DESCRIPTION_MAX ) ) . '…'
			: $description;

		$event->recurrence_id    = self::single( $meta, self::REC_ID );
		$event->exception_status = self::single( $meta, self::EXC_STATUS );

		if ( ! Belltime_Timezone::is_valid( $event->timezone ) ) {
			$event->timezone = self::default_timezone();
		}
		if ( '' === $event->start_local ) {
			// Kun en post, der ALDRIG er gemt med boksen. Se `default_start()`.
			$event->start_local = self::default_start( $event->timezone );
		}

		return $event;
	}

	/**
	 * Starttiden, en NY begivenhed foreslaas: naeste hele time, i dens egen zone.
	 *
	 * FOERSTEGANGSGENNEMGANGEN 14-09-2026: her stod `gmdate()`, altsaa UTC-uret
	 * tolket som lokal vaegurstid. Feltet viste 11:08, klokken var 13:08 i
	 * Koebenhavn, og en arrangoer, der publicerede uden at roere datoen, fik en
	 * begivenhed to timer i FORTIDEN - den kom aldrig i listen, og ingen sagde
	 * hvorfor. Vest for UTC var den omvendt timer ude i fremtiden.
	 *
	 * NAESTE HELE TIME og ikke "nu": et forslag paa 13:08 er et klokkeslaet,
	 * ingen begivenhed har, og det ligger allerede i fortiden, naar formularen
	 * er udfyldt.
	 *
	 * Timen rundes paa ZONENS EGET ur - en halvtimes-zone som Asia/Kolkata faar
	 * 19:00 og ikke 18:30 - og de 60 minutter laegges til ABSOLUT, saa timen,
	 * der springes over om foraaret, giver det naeste klokkeslaet, der findes.
	 *
	 * Ingen gemt vaerdi roeres: forslaget laeses kun, hvor START er tom.
	 *
	 * @param string                 $timezone IANA-navn eller forskydning.
	 * @param DateTimeImmutable|null $now      Uret. Kun proeverne saetter det.
	 * @return string 'Y-m-d H:i:s'.
	 */
	public static function default_start( string $timezone, ?DateTimeImmutable $now = null ): string {
		$zone = Belltime_Timezone::zone( $timezone );
		$now  = ( null === $now ) ? new DateTimeImmutable( 'now', $zone ) : $now->setTimezone( $zone );

		$hour = $now->setTime( (int) $now->format( 'G' ), 0, 0 );
		$next = Belltime_Timezone::add_minutes( $hour, 60 );
		// Timen, der gentages om efteraaret: `setTime` kan vaelge den FOERSTE
		// 02:00, og en time senere er saa stadig ikke efter "nu".
		while ( $next <= $now ) {
			$next = Belltime_Timezone::add_minutes( $next, 60 );
		}
		return $next->format( Belltime_Timezone::FORMAT );
	}

	/**
	 * Sitets tidszone som IANA-navn - eller som forskydning, naar sitet KUN
	 * har en forskydning.
	 *
	 * En frisk WordPress har `timezone_string = ''` og `gmt_offset = 0`, og
	 * `wp_timezone_string()` giver saa "+00:00". PHP tager den streng som en
	 * gyldig zone, men den staar ikke i `DateTimeZone::listIdentifiers()`, saa
	 * tidszonevaelgeren fandt ingen option at markere og faldt paa den
	 * foerste: Africa/Abidjan (indsendelses-revisionen 03-09-2026). "+00:00"
	 * er det samme som UTC og hedder derfor UTC her. En rigtig forskydning som
	 * "+01:00" beholdes: at falde tilbage paa UTC ville flytte hver begivenhed
	 * en time, og vaelgeren tager selv hoejde for et navn uden for listen.
	 *
	 * @return string
	 */
	public static function default_timezone(): string {
		$name = wp_timezone_string();
		if ( ! Belltime_Timezone::is_valid( $name ) ) {
			return 'UTC';
		}
		if ( preg_match( '/^[+-]00:?00$/', $name ) ) {
			return 'UTC';
		}
		return $name;
	}

	/**
	 * Starten som tidspunkt, i begivenhedens egen tidszone.
	 *
	 * @return DateTimeImmutable
	 */
	public function start(): DateTimeImmutable {
		return Belltime_Timezone::local( $this->start_local, $this->timezone );
	}

	/**
	 * Slutningen - eksklusiv, som i iCal.
	 *
	 * VARIGHEDEN LAEGGES TIL ABSOLUT for en tidsbestemt begivenhed og i
	 * KALENDERDAGE for en heldagsbegivenhed. To timer er to timer; et doegn er
	 * et doegn, ogsaa det doegn der er 23 eller 25 timer langt.
	 *
	 * @param DateTimeImmutable|null $start Overstyr starten (bruges ved udfoldning).
	 * @return DateTimeImmutable
	 */
	public function end( ?DateTimeImmutable $start = null ): DateTimeImmutable {
		$start = ( null === $start ) ? $this->start() : $start;
		if ( $this->all_day ) {
			return Belltime_Timezone::add_days( $start, max( 1, $this->duration ) );
		}
		return Belltime_Timezone::add_minutes( $start, $this->duration );
	}

	/**
	 * Udfold begivenheden i et vindue.
	 *
	 * @param DateTimeImmutable $from Vinduets start.
	 * @param DateTimeImmutable $to   Vinduets slut.
	 * @return array{occurrences:Belltime_Occurrence[],truncated:bool,unsupported:string[]}
	 */
	public function occurrences( DateTimeImmutable $from, DateTimeImmutable $to ): array {
		$start = $this->start();

		/*
		 * Vinduet udvides bagud med begivenhedens egen laengde, saa en
		 * forekomst der ER I GANG - men begyndte foer vinduet - kommer med.
		 * Uden det forsvinder en tredagsfestival fra kalenderen paa dag to.
		 *
		 * HELDAGE REGNES I KALENDERDOEGN OG IKKE I 1440 MINUTTER. D,
		 * poleringslisten: paa doegnet med 25 timer var tilbageblikket en time
		 * for kort, saa en heldagsbegivenhed faldt ud af "kommende" i sin
		 * SIDSTE time - præcis den dag, hvor alt andet i produktet er bygget
		 * til at holde. Det er den samme regning, `end()` bruger, blot den
		 * anden vej.
		 */
		if ( $this->all_day ) {
			$wide = Belltime_Timezone::add_days(
				$from->setTimezone( $start->getTimezone() ),
				-1 * max( 1, $this->duration )
			);
		} else {
			$wide = Belltime_Timezone::add_minutes( $from, -1 * $this->duration );
		}

		$expanded = Belltime_RRule::expand(
			$start,
			$this->rrule,
			$this->exdates,
			$this->rdates,
			$wide->setTimezone( $start->getTimezone() ),
			$to->setTimezone( Belltime_Timezone::zone( $this->timezone ) ),
			BELLTIME_EXPAND_LIMIT
		);

		$out = array();
		foreach ( $expanded['starts'] as $moment ) {
			$occurrence = $this->to_occurrence( $moment, $moment->format( Belltime_Timezone::FORMAT ) );
			// Forekomsten er kun med, hvis den overlapper vinduet.
			if ( $occurrence->end_utc < $from->format( Belltime_Timezone::FORMAT ) ) {
				continue;
			}
			$out[] = $occurrence;
		}

		return array(
			'occurrences' => $out,
			'truncated'   => (bool) $expanded['truncated'],
			'unsupported' => $expanded['unsupported'],
		);
	}

	/**
	 * Byg ét `Belltime_Occurrence` af et tidspunkt.
	 *
	 * @param DateTimeImmutable $moment        Forekomstens start.
	 * @param string            $recurrence_id iCal's RECURRENCE-ID.
	 * @return Belltime_Occurrence
	 */
	public function to_occurrence( DateTimeImmutable $moment, string $recurrence_id ): Belltime_Occurrence {
		$end = $this->end( $moment );

		$o                = new Belltime_Occurrence();
		$o->event_id      = $this->post_id;
		$o->title         = $this->title;
		$o->permalink     = $this->permalink;
		$o->start_local   = $moment->format( Belltime_Timezone::FORMAT );
		$o->end_local     = $end->format( Belltime_Timezone::FORMAT );
		$o->timezone      = $this->timezone;
		$o->duration      = $this->all_day ? ( max( 1, $this->duration ) * 1440 ) : $this->duration;
		$o->start_utc     = Belltime_Timezone::utc_string( $moment );
		$o->end_utc       = Belltime_Timezone::utc_string( $end );
		$o->all_day       = $this->all_day;
		$o->recurrence_id = ( '' === $this->rrule ) ? '' : $recurrence_id;
		$o->status        = 'confirmed';
		$o->source        = 'post';
		$o->uid           = self::uid( $this->post_id, $o->recurrence_id );

		// Gratis bruger sin egen soem. En krog, ingen kalder, raadner uset.
		$o->meta = Belltime_Extensions::occurrence_meta(
			array(
				'location'    => $this->location,
				'organizer'   => $this->organizer,
				'url'         => $this->link,
				'description' => $this->description,
			),
			$o
		);

		return $o;
	}

	/**
	 * Stabil identitet paa tvaers af hentninger. Et kalenderprogram bruger den
	 * til at genkende den samme forekomst igen - ogsaa naar den er flyttet.
	 *
	 * @param int    $post_id       Post-ID.
	 * @param string $recurrence_id RECURRENCE-ID, eller tom.
	 * @return string
	 */
	public static function uid( int $post_id, string $recurrence_id ): string {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host = is_string( $host ) ? $host : 'localhost';
		$tail = ( '' === $recurrence_id ) ? '' : '-' . preg_replace( '/[^0-9]/', '', $recurrence_id );
		return 'belltime-' . $post_id . $tail . '@' . $host;
	}

	// -----------------------------------------------------------------
	//  Gemning og udledning
	// -----------------------------------------------------------------

	/**
	 * Skriv KILDEN ned. Kun kilden.
	 *
	 * Det afledte regnes ud ét sted og ét sted kun: `Belltime_Plugin::on_save`
	 * paa prioritet 20, altsaa efter den her. Saa koeres `recompute` én gang
	 * per gemning i stedet for én gang per kaldested, og en serie med
	 * `COUNT=500` udfoldes ikke to gange, fordi to lag hver var grundige.
	 *
	 * @param int   $post_id Post-ID.
	 * @param array $input   ALLEREDE renset input. Se `Belltime_Meta_Box`.
	 * @return void
	 */
	public static function save( int $post_id, array $input ): void {
		$timezone = isset( $input['timezone'] ) ? (string) $input['timezone'] : '';
		if ( ! Belltime_Timezone::is_valid( $timezone ) ) {
			$timezone = self::default_timezone();
		}
		$all_day = ! empty( $input['all_day'] );

		update_post_meta( $post_id, self::START, isset( $input['start_local'] ) ? (string) $input['start_local'] : '' );
		update_post_meta( $post_id, self::TIMEZONE, $timezone );
		update_post_meta( $post_id, self::ALL_DAY, $all_day ? '1' : '0' );
		update_post_meta( $post_id, self::DURATION, isset( $input['duration'] ) ? (string) max( 0, (int) $input['duration'] ) : '60' );
		update_post_meta( $post_id, self::RRULE, isset( $input['rrule'] ) ? (string) $input['rrule'] : '' );
		update_post_meta( $post_id, self::EXDATE, isset( $input['exdate'] ) ? (string) $input['exdate'] : '' );
		update_post_meta( $post_id, self::RDATE, isset( $input['rdate'] ) ? (string) $input['rdate'] : '' );
		update_post_meta( $post_id, self::LOCATION, isset( $input['location'] ) ? (string) $input['location'] : '' );
		update_post_meta( $post_id, self::ORGANIZER, isset( $input['organizer'] ) ? (string) $input['organizer'] : '' );
		update_post_meta( $post_id, self::LINK, isset( $input['link'] ) ? (string) $input['link'] : '' );
	}

	/**
	 * Regn de afledte indeksvaerdier ud igen.
	 *
	 * Kaldes ved gemning OG af ur nummer ét, naar tidszonedatabasen har
	 * skiftet version. Kilden roeres ikke - det er hele pointen.
	 *
	 * @param int $post_id Post-ID.
	 * @return void
	 */
	public static function recompute( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$event = self::from_post( $post );
		$start = $event->start();
		$end   = $event->end( $start );

		update_post_meta( $post_id, self::START_UTC, Belltime_Timezone::utc_string( $start ) );
		update_post_meta( $post_id, self::END_UTC, Belltime_Timezone::utc_string( $end ) );

		// Seriens ende som indeksvaerdi. En forespoergsel kan saa filtrere
		// gentagne begivenheder fra i SQL i stedet for at udfolde dem alle.
		$series_end = BELLTIME_FOREVER;
		if ( '' !== $event->rrule ) {
			$last = Belltime_RRule::series_end( $start, $event->rrule, BELLTIME_EXPAND_LIMIT );
			if ( $last instanceof DateTimeImmutable ) {
				$series_end = Belltime_Timezone::utc_string( $event->end( $last ) );
			}
		} else {
			$series_end = Belltime_Timezone::utc_string( $end );
		}
		update_post_meta( $post_id, self::SERIES_END, $series_end );

		// UR NUMMER ÉT: hvilken tidszonedatabase de afledte vaerdier blev
		// regnet med. Skifter den, ved vi hvilke poster der mangler.
		update_post_meta( $post_id, self::TZ_STAMP, Belltime_Timezone::tzdata_version() );

		// MINE 6: reglen maa aldrig vaere tavst forkert. Kan vi ikke udfolde
		// den, staar det paa posten og bliver vist i admin.
		$parsed = Belltime_RRule::parse( $event->rrule );
		if ( '' !== $event->rrule && ! empty( $parsed['unsupported'] ) ) {
			update_post_meta( $post_id, self::WARNING, implode( ', ', $parsed['unsupported'] ) );
		} else {
			delete_post_meta( $post_id, self::WARNING );
		}
	}

	/**
	 * Alle vores meta-noegler. Bruges af `uninstall.php`.
	 *
	 * @return string[]
	 */
	public static function meta_keys(): array {
		return array(
			self::START,
			self::TIMEZONE,
			self::DURATION,
			self::ALL_DAY,
			self::RRULE,
			self::EXDATE,
			self::RDATE,
			self::LOCATION,
			self::ORGANIZER,
			self::LINK,
			self::START_UTC,
			self::END_UTC,
			self::SERIES_END,
			self::TZ_STAMP,
			self::WARNING,
			self::REC_ID,
			self::EXC_STATUS,
			self::MOVE_PENDING,
		);
	}

	// -----------------------------------------------------------------

	/**
	 * Én meta-vaerdi ud af `get_post_meta( $id )`s raa form.
	 *
	 * @param array  $meta Alle raekker.
	 * @param string $key  Noeglen.
	 * @return string
	 */
	private static function single( array $meta, string $key ): string {
		if ( ! isset( $meta[ $key ] ) || ! is_array( $meta[ $key ] ) || ! isset( $meta[ $key ][0] ) ) {
			return '';
		}
		return (string) $meta[ $key ][0];
	}

	/**
	 * En kommasepareret liste af lokale tidspunkter.
	 *
	 * @param string $raw Vaerdien.
	 * @return string[]
	 */
	private static function list_value( string $raw ): array {
		$out = array();
		foreach ( explode( ',', $raw ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( '' !== $chunk ) {
				$out[] = $chunk;
			}
		}
		return $out;
	}
}
