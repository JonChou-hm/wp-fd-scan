<?php
/**
 * Gentagelsesreglen: parser og udfolder. RFC 5545.
 *
 * DEN HER FIL KALDER INGEN WORDPRESS-FUNKTIONER. PLAN.md §1.
 *
 * TO BESLUTNINGER FRA PLANEN, DER STYRER HELE FILEN:
 *
 * 1 · REGLEN GEMMES SOM ÉN STRENG I RFC 5545-FORMAT, ikke som ni kolonner.
 *     Saa er den samme vaerdi, der kommer ind fra et feed, den der ligger i
 *     basen, og den der gaar ud igen i vores eget feed. Ingen oversaettelse,
 *     ingen tabt kant. PLAN.md §1.
 *
 * 2 · DER UDFOLDES VED LAESNING, MED TRE SPAERRER (PLAN.md §1):
 *       a) et VINDUE - aldrig "alle forekomster"
 *       b) et SPRING FREM - staar reglen paa 2015 og vinduet er denne maaned,
 *          regnes markoeren frem aritmetisk i stedet for at gennemloebe 500
 *          forekomster
 *       c) et JERNLOFT paa antal gennemloeb - og vi SIGER DET HOEJT, naar det
 *          rammes, i stedet for stiltiende at levere en for kort liste
 *
 * MINE 6: `google-calendar-events` haandterer kun frekvens og interval, saa
 * "anden tirsdag i maaneden" - den mest almindelige regel et spillested har -
 * udfoldes som "samme dato hver maaned". Ingen fejl, intet varsel, bare
 * forkerte datoer. Derfor haandterer vi BYDAY med ordenstal, BYMONTHDAY,
 * BYMONTH, BYSETPOS, WKST, og vi ANVENDER EXDATE og RDATE. Og moeder vi en
 * kant, vi ikke kender, udfolder vi grundforekomsten alene og SIGER det.
 *
 * EN DTSTART, DER IKKE SELV MATCHER REGLEN, UDELADES. Skriver nogen en
 * DTSTART paa en onsdag med `FREQ=WEEKLY;BYDAY=TU`, er onsdagen IKKE en
 * forekomst her.
 *
 * Det er et VALG, ikke en mangel, og det er truffet 01-09-2026 efter
 * poleringslistens punkt om netop det. RFC 5545 §3.8.5.3 siger, at DTSTART
 * SKAL matche reglen, og lader det staa udefineret, naar den ikke goer -
 * Google og libical tager den med som foerste forekomst, andre gaar vores vej.
 * Vi udelader den, fordi den ellers ville vaere den ene dato i serien, INGEN
 * regel forklarer: en redaktoer, der retter ugedagen fra onsdag til tirsdag,
 * ville faa en enlig onsdag staaende for evigt uden at kunne se hvorfor.
 * Datoen kan altid laegges tilbage med RDATE, hvis den ER villet.
 *
 * `proev-rrule.php` gruppe 15 holder valget fast, saa det ikke kan skride
 * tavst.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parser og udfolder for RFC 5545-gentagelsesregler.
 */
final class Belltime_RRule {

	/** Delene, vi forstaar. Alt andet er en kant, vi melder om. */
	const SUPPORTED_PARTS = array( 'FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'WKST', 'BYDAY', 'BYMONTHDAY', 'BYMONTH', 'BYSETPOS' );

	/** Frekvenserne, vi forstaar. En kalender bruger ikke HOURLY. */
	const SUPPORTED_FREQ = array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' );

	/** iCal-ugedag -> PHP's `w` (0 = soendag). */
	const DAYS = array(
		'SU' => 0,
		'MO' => 1,
		'TU' => 2,
		'WE' => 3,
		'TH' => 4,
		'FR' => 5,
		'SA' => 6,
	);

	/**
	 * Del en RRULE-streng op.
	 *
	 * @param string $rrule Fx 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU;COUNT=12'.
	 * @return array{parts:array<string,string>,unsupported:string[]}
	 */
	public static function parse( string $rrule ): array {
		$parts       = array();
		$unsupported = array();

		$rrule = trim( $rrule );
		if ( 0 === stripos( $rrule, 'RRULE:' ) ) {
			$rrule = substr( $rrule, 6 );
		}
		if ( '' === trim( $rrule ) ) {
			return array(
				'parts'       => array(),
				'unsupported' => array(),
			);
		}

		foreach ( explode( ';', $rrule ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk ) {
				continue;
			}
			$pos = strpos( $chunk, '=' );
			if ( false === $pos ) {
				$unsupported[] = $chunk;
				continue;
			}
			$key   = strtoupper( trim( substr( $chunk, 0, $pos ) ) );
			$value = trim( substr( $chunk, $pos + 1 ) );
			if ( ! in_array( $key, self::SUPPORTED_PARTS, true ) ) {
				$unsupported[] = $key;
				continue;
			}
			$parts[ $key ] = $value;
		}

		if ( isset( $parts['FREQ'] ) && ! in_array( strtoupper( $parts['FREQ'] ), self::SUPPORTED_FREQ, true ) ) {
			$unsupported[] = 'FREQ=' . strtoupper( $parts['FREQ'] );
			unset( $parts['FREQ'] );
		}

		// Kanter, der ikke ligger i ÉN del, men i SAMMENSAETNINGEN af to. De
		// meldes HER og ikke i `expand()`, saa `series_end()`, admin-advarslen
		// og udfoldningen alle ser det samme.
		foreach ( self::unsupported_combinations( $parts ) as $edge ) {
			$unsupported[] = $edge;
		}

		return array(
			'parts'       => $parts,
			'unsupported' => array_values( array_unique( $unsupported ) ),
		);
	}

	/**
	 * Udfold en serie inden for et vindue.
	 *
	 * @param DateTimeImmutable $dtstart Grundforekomsten, i begivenhedens egen tidszone.
	 * @param string            $rrule   Reglen. Tom = enkeltstaaende begivenhed.
	 * @param string[]          $exdates Udeladte lokale starttider, 'Y-m-d H:i:s'.
	 * @param string[]          $rdates  Ekstra lokale starttider, 'Y-m-d H:i:s'.
	 * @param DateTimeImmutable $from    Vinduets start.
	 * @param DateTimeImmutable $to      Vinduets slut.
	 * @param int               $limit   Jernloftet paa antal periodegennemloeb.
	 * @return array{starts:DateTimeImmutable[],truncated:bool,unsupported:string[]}
	 */
	public static function expand(
		DateTimeImmutable $dtstart,
		string $rrule,
		array $exdates,
		array $rdates,
		DateTimeImmutable $from,
		DateTimeImmutable $to,
		int $limit = 1000
	): array {
		$zone   = $dtstart->getTimezone();
		$parsed = self::parse( $rrule );
		$parts  = $parsed['parts'];

		$out       = array();
		$truncated = false;

		if ( empty( $parts['FREQ'] ) || ! empty( $parsed['unsupported'] ) ) {
			// MINE 6: vi lyver aldrig om, hvad vi kunne. Moeder vi en kant, vi
			// ikke kender, udfolder vi grundforekomsten ALENE - og kalderen
			// faar listen over det, vi ikke forstod, med tilbage.
			if ( $dtstart >= $from && $dtstart <= $to ) {
				$out[] = $dtstart;
			}
			return self::finish( $out, $exdates, $rdates, $from, $to, $zone, $truncated, $parsed['unsupported'] );
		}

		$freq     = strtoupper( $parts['FREQ'] );
		$interval = isset( $parts['INTERVAL'] ) ? max( 1, (int) $parts['INTERVAL'] ) : 1;
		$count    = isset( $parts['COUNT'] ) ? max( 0, (int) $parts['COUNT'] ) : null;
		$until    = isset( $parts['UNTIL'] ) ? self::parse_until( $parts['UNTIL'], $zone ) : null;
		$wkst     = isset( $parts['WKST'] ) ? strtoupper( $parts['WKST'] ) : 'MO';
		$wkst     = isset( self::DAYS[ $wkst ] ) ? self::DAYS[ $wkst ] : 1;

		$byday      = isset( $parts['BYDAY'] ) ? self::parse_byday( $parts['BYDAY'] ) : array();
		$bymonthday = isset( $parts['BYMONTHDAY'] ) ? self::int_list( $parts['BYMONTHDAY'] ) : array();
		$bymonth    = isset( $parts['BYMONTH'] ) ? self::int_list( $parts['BYMONTH'] ) : array();
		$bysetpos   = isset( $parts['BYSETPOS'] ) ? self::int_list( $parts['BYSETPOS'] ) : array();

		$time_of_day = $dtstart->format( 'H:i:s' );

		/*
		 * PERIODEREGNINGEN SKER I UTC, PAA RENE DATOER.
		 *
		 * Ikke fordi begivenheden er i UTC - den er den ikke - men fordi en
		 * kalendermaaned og en uge skal kunne laegges sammen uden at et
		 * sommertidsskift blander sig. Datoerne materialiseres foerst som
		 * lokale tidspunkter til allersidst.
		 */
		$anchor = self::period_start( $dtstart, $freq, $wkst );
		$period = 0;

		// SPAERRE b: springet frem. Kun naar der ikke er en COUNT - med COUNT
		// SKAL vi taelle fra begyndelsen, ellers taeller vi forkert.
		if ( null === $count ) {
			$target = new DateTimeImmutable(
				$from->setTimezone( $zone )->format( 'Y-m-d' ) . ' 00:00:00',
				new DateTimeZone( 'UTC' )
			);
			$target = $target->sub( new DateInterval( 'P2D' ) );
			if ( $target > $anchor ) {
				$skip = intdiv( self::periods_between( $anchor, $target, $freq ), $interval );
				if ( $skip > 0 ) {
					$period = $skip * $interval;
				}
			}
		}

		$cal        = self::advance( $anchor, $freq, $period );
		$seen       = 0;
		$iterations = 0;
		$stop       = false;

		// `while ( true )` og ikke `while ( ! $stop )`: hver eneste udgang af
		// loekken er et `break`, og en betingelse, der aldrig kan vaere falsk,
		// laeser som om der findes en udgang mere. Der goer der ikke.
		while ( true ) {
			// SPAERRE c: jernloftet. En misdannet regel maa ikke kunne haenge
			// en sidevisning.
			if ( $iterations >= $limit ) {
				$truncated = true;
				break;
			}
			++$iterations;

			// SPAERRE a: vinduet. Periodens kandidater ligger altid paa eller
			// efter periodens start, saa er starten forbi vinduet, er vi faerdige.
			$period_local = self::to_local( $cal->format( 'Y-m-d' ), '00:00:00', $zone );
			if ( $period_local > $to ) {
				break;
			}

			$dates = self::candidates( $cal, $freq, $dtstart, $byday, $bymonthday, $bymonth );
			if ( ! empty( $bysetpos ) ) {
				$dates = self::apply_setpos( $dates, $bysetpos );
			}

			foreach ( $dates as $ymd ) {
				$moment = self::to_local( $ymd, $time_of_day, $zone );
				if ( $moment < $dtstart ) {
					continue;
				}
				if ( null !== $until && $moment > $until ) {
					$stop = true;
					break;
				}
				++$seen;
				if ( null !== $count && $seen > $count ) {
					$stop = true;
					break;
				}
				if ( $moment >= $from && $moment <= $to ) {
					$out[] = $moment;
				}
			}

			if ( $stop ) {
				break;
			}
			$period += $interval;
			$cal     = self::advance( $anchor, $freq, $period );
		}

		return self::finish( $out, $exdates, $rdates, $from, $to, $zone, $truncated, $parsed['unsupported'] );
	}

	/**
	 * Kanter, der foerst opstaar, naar to dele staar sammen.
	 *
	 * B12, uafhaengig gennemgang 01-09-2026. `year_candidates()` haandterer
	 * BYDAY MED ordenstal ("aarets sidste soendag") og BYMONTH. UDEN BYMONTH
	 * faldt de to former herunder ned i "brug DTSTART's maaned", og det er
	 * noget helt andet, end RFC 5545 §3.3.10 siger:
	 *
	 *   FREQ=YEARLY;BYDAY=TH        gav 5 - januars torsdage - i stedet for 53
	 *   FREQ=YEARLY;BYMONTHDAY=15   gav 1 i stedet for 12
	 *
	 * ... og `unsupported` var TOM begge gange. Tavst forkerte datoer er det
	 * ene, produktet lover aldrig sker - MINE 6 staar i filens eget hoved. At
	 * formerne er sjaeldne i naturen (Google eksporterer altid BYMONTH med)
	 * aendrer ikke princippet.
	 *
	 * Vi udfolder dem derfor ikke, og vi SIGER det - samme vej som enhver anden
	 * kant. Fuld udfoldning af dem er en kür, ikke en rettelse.
	 *
	 * @param array<string,string> $parts Reglens dele.
	 * @return string[]
	 */
	private static function unsupported_combinations( array $parts ): array {
		$out = self::unreadable_values( $parts );

		if ( ! isset( $parts['FREQ'] ) || 'YEARLY' !== strtoupper( $parts['FREQ'] ) ) {
			return $out;
		}
		if ( isset( $parts['BYMONTH'] ) && '' !== trim( $parts['BYMONTH'] ) ) {
			return $out;
		}

		// BYMONTHDAY uden BYMONTH: RFC siger "den dato i HVER maaned".
		if ( isset( $parts['BYMONTHDAY'] ) && '' !== trim( $parts['BYMONTHDAY'] ) ) {
			$out[] = 'YEARLY;BYMONTHDAY without BYMONTH';
		}

		/*
		 * BYDAY UDEN ordenstal og uden BYMONTH: RFC siger "hver torsdag i
		 * aaret". MED ordenstal er den derimod haandteret - det er "aarets
		 * n'te soendag", og den grenen findes.
		 */
		if ( isset( $parts['BYDAY'] ) && '' !== trim( $parts['BYDAY'] ) ) {
			$byday = self::parse_byday( $parts['BYDAY'] );
			if ( ! empty( $byday ) && ( ! self::has_ordinal( $byday ) || isset( $parts['BYMONTHDAY'] ) ) ) {
				$out[] = 'YEARLY;BYDAY without BYMONTH';
			}
		}

		return $out;
	}

	/**
	 * Nøgler, vi KENDER, men med en vaerdi, vi ikke kan laese.
	 *
	 * D, poleringslisten: `parse()` godtog enhver vaerdi paa en kendt noegle.
	 * `UNTIL=2026-09-29` - med bindestreger, som et menneske skriver en dato -
	 * blev derfor accepteret, `parse_until()` gav `null`, og serien blev
	 * UENDELIG i stedet for at slutte. Ingen fejl, intet varsel.
	 *
	 * Det er den samme klasse af stille fejl, MINE 6 handler om, og den samme
	 * medicin: vi udfolder ikke, og vi SIGER det.
	 *
	 * @param array<string,string> $parts Reglens dele.
	 * @return string[]
	 */
	private static function unreadable_values( array $parts ): array {
		$out = array();

		if ( isset( $parts['UNTIL'] ) && null === self::parse_until( $parts['UNTIL'], new DateTimeZone( 'UTC' ) ) ) {
			$out[] = 'UNTIL=' . $parts['UNTIL'];
		}
		if ( isset( $parts['COUNT'] ) && ! preg_match( '/^\d+$/', trim( $parts['COUNT'] ) ) ) {
			$out[] = 'COUNT=' . $parts['COUNT'];
		}
		if ( isset( $parts['INTERVAL'] ) && ! preg_match( '/^\d+$/', trim( $parts['INTERVAL'] ) ) ) {
			$out[] = 'INTERVAL=' . $parts['INTERVAL'];
		}
		// En BYDAY, hvor INTET led kunne laeses, er ikke en tom BYDAY - den er
		// en, vi ikke forstod. `parse_byday()` kaster tavst ulaeselige led vaek.
		if ( isset( $parts['BYDAY'] ) && '' !== trim( $parts['BYDAY'] ) && empty( self::parse_byday( $parts['BYDAY'] ) ) ) {
			$out[] = 'BYDAY=' . $parts['BYDAY'];
		}

		return $out;
	}

	/**
	 * Hvornaar serien slutter - eller `null`, hvis den ikke goer.
	 *
	 * Bruges KUN ved gemning, til den afledte indeksvaerdi en forespoergsel
	 * filtrerer paa. Den koeres aldrig i en visningssti.
	 *
	 * @param DateTimeImmutable $dtstart Grundforekomsten.
	 * @param string            $rrule   Reglen.
	 * @param int               $limit   Jernloftet.
	 * @return DateTimeImmutable|null
	 */
	public static function series_end( DateTimeImmutable $dtstart, string $rrule, int $limit = 1000 ): ?DateTimeImmutable {
		$parsed = self::parse( $rrule );
		$parts  = $parsed['parts'];
		if ( empty( $parts['FREQ'] ) || ! empty( $parsed['unsupported'] ) ) {
			return $dtstart;
		}
		$zone = $dtstart->getTimezone();

		if ( isset( $parts['UNTIL'] ) ) {
			return self::parse_until( $parts['UNTIL'], $zone );
		}
		if ( ! isset( $parts['COUNT'] ) ) {
			return null;
		}

		/*
		 * VINDUET REGNES AF REGLEN, ikke sat til et rundt tal.
		 *
		 * D, poleringslisten: her stod `P50Y` fast. En `YEARLY;COUNT=60` naaede
		 * derfor kun 50 aar frem, den sidst fundne forekomst blev seriens
		 * "ende", og SQL-prefilteret kasserede seriens sidste ni aar. Serien
		 * fandtes, men kunne ikke ses - og `truncated` var falsk, saa vagten
		 * udloeste ikke.
		 */
		$count    = max( 1, (int) $parts['COUNT'] );
		$interval = isset( $parts['INTERVAL'] ) ? max( 1, (int) $parts['INTERVAL'] ) : 1;
		$per      = array(
			'DAILY'   => 1,
			'WEEKLY'  => 7,
			'MONTHLY' => 31,
			'YEARLY'  => 366,
		);
		$freq = strtoupper( (string) $parts['FREQ'] );
		$days = $count * $interval * ( $per[ $freq ] ?? 366 );
		// Et aars margin til skudaar og maaneder af ulige laengde, og et loft,
		// saa en absurd COUNT ikke bliver til et vindue paa tusind aar.
		$days = (int) min( $days + 366, 200 * 366 );

		$result = self::expand(
			$dtstart,
			$rrule,
			array(),
			array(),
			$dtstart,
			$dtstart->add( new DateInterval( 'P' . $days . 'D' ) ),
			$limit
		);

		/*
		 * Naaede vi ikke hele vejen - jernloftet ramte, eller vinduet var for
		 * smalt endda - saa VED vi det ikke, og saa siger vi "uden ende".
		 * `BELLTIME_FOREVER` betyder, at prefilteret beholder serien; en for
		 * tidlig ende ville kaste rigtige forekomster vaek.
		 */
		if ( $result['truncated'] || count( $result['starts'] ) < $count ) {
			return null;
		}
		return $result['starts'][ count( $result['starts'] ) - 1 ];
	}

	/**
	 * En laesbar saetning om reglen. Til meta-boksen, saa brugeren kan se,
	 * hvad han faktisk har bygget, foer han gemmer.
	 *
	 * @param string $rrule Reglen.
	 * @return string Tom, hvis reglen er tom.
	 */
	public static function summarise( string $rrule ): string {
		$parsed = self::parse( $rrule );
		$parts  = $parsed['parts'];
		if ( empty( $parts['FREQ'] ) ) {
			return '';
		}
		$interval = isset( $parts['INTERVAL'] ) ? max( 1, (int) $parts['INTERVAL'] ) : 1;
		$out      = strtolower( $parts['FREQ'] );
		if ( $interval > 1 ) {
			$out = 'every ' . $interval . ' × ' . $out;
		}
		if ( isset( $parts['BYDAY'] ) ) {
			$out .= ', on ' . $parts['BYDAY'];
		}
		if ( isset( $parts['BYMONTHDAY'] ) ) {
			$out .= ', day ' . $parts['BYMONTHDAY'];
		}
		if ( isset( $parts['BYMONTH'] ) ) {
			$out .= ', month ' . $parts['BYMONTH'];
		}
		if ( isset( $parts['BYSETPOS'] ) ) {
			$out .= ', position ' . $parts['BYSETPOS'];
		}
		if ( isset( $parts['COUNT'] ) ) {
			$out .= ', ' . (int) $parts['COUNT'] . ' times';
		} elseif ( isset( $parts['UNTIL'] ) ) {
			$out .= ', until ' . $parts['UNTIL'];
		}
		return $out;
	}

	// -----------------------------------------------------------------
	//  Indmaden
	// -----------------------------------------------------------------

	/**
	 * Traek EXDATE fra, laeg RDATE til, sorter og fjern dubletter.
	 *
	 * @param DateTimeImmutable[] $out         Udfoldede tidspunkter.
	 * @param string[]            $exdates     Lokale strenge, der skal ud.
	 * @param string[]            $rdates      Lokale strenge, der skal med.
	 * @param DateTimeImmutable   $from        Vinduets start.
	 * @param DateTimeImmutable   $to          Vinduets slut.
	 * @param DateTimeZone        $zone        Begivenhedens tidszone.
	 * @param bool                $truncated   Ramte vi jernloftet?
	 * @param string[]            $unsupported Kanter, vi ikke forstod.
	 * @return array{starts:DateTimeImmutable[],truncated:bool,unsupported:string[]}
	 */
	private static function finish(
		array $out,
		array $exdates,
		array $rdates,
		DateTimeImmutable $from,
		DateTimeImmutable $to,
		DateTimeZone $zone,
		bool $truncated,
		array $unsupported
	): array {
		foreach ( $rdates as $rdate ) {
			$rdate = trim( (string) $rdate );
			if ( '' === $rdate ) {
				continue;
			}
			/*
			 * D: 'Y-m-d H:i' er en gyldig form i naturen, og `to_local()` kan
			 * kun laese fuldt sekundformat - alt andet faldt TAVST til midnat.
			 * En ekstra dato kl. 19:00 blev altsaa til en kl. 00:00. Samme pad
			 * som EXDATE fik i B3.
			 */
			$time = substr( $rdate, 11 );
			if ( '' === $time ) {
				$time = '00:00:00';
			} elseif ( 5 === strlen( $time ) ) {
				$time .= ':00';
			}
			$moment = self::to_local( substr( $rdate, 0, 10 ), $time, $zone );
			if ( $moment >= $from && $moment <= $to ) {
				$out[] = $moment;
			}
		}

		/*
		 * EXDATE ANVENDES. `google-calendar-events` laeser den ud af feedet og
		 * bruger den derefter aldrig - saa en aflyst enkeltgang bliver ved med
		 * at staa i kalenderen. Mine 6.
		 *
		 * B3, 01-09-2026: den blev anvendt, men matchede paa den RAA streng, og
		 * saa var der to former, der aflyste INGENTING - begge tavse:
		 *
		 *  1 · EN REN DATO. RFC 5545 §3.3.4 tillader `VALUE=DATE`, og feltet i
		 *      admin hedder ordret "Skip these dates". En dato daekker doegnet.
		 *  2 · FORAARSSPRINGETS DAG. Skriver redaktoeren seriens NOMINELLE
		 *      klokkeslaet - det, der staar i "Starts" - materialiserer
		 *      udfoldningen forekomsten en time senere, fordi timen ikke findes.
		 *      Derfor faar hver aflysning ogsaa sin materialiserede form som
		 *      alias: samme vej gennem `to_local()`, som forekomsten selv tog.
		 *
		 * Aflysningen sker fortsat HER og ikke i taelleloekken. Det er fredet
		 * adfaerd: COUNT taeller kandidater, saa en serie slutter samme sted med
		 * og uden en aflysning.
		 */
		$excluded      = array();
		$excluded_days = array();
		foreach ( $exdates as $ex ) {
			$ex = trim( (string) $ex );
			if ( '' === $ex ) {
				continue;
			}
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ex ) ) {
				$excluded_days[ $ex ] = true;
				continue;
			}
			$ex = substr( $ex, 0, 19 );
			if ( 16 === strlen( $ex ) ) {
				// 'Y-m-d H:i' er en gyldig form i naturen, og som raa streng
				// matchede den aldrig et 19-tegns noeglenavn.
				$ex .= ':00';
			}
			$excluded[ $ex ] = true;

			if ( 19 === strlen( $ex ) ) {
				$excluded[ self::to_local( substr( $ex, 0, 10 ), substr( $ex, 11 ), $zone )->format( 'Y-m-d H:i:s' ) ] = true;
			}
		}

		$unique = array();
		foreach ( $out as $moment ) {
			$key = $moment->format( 'Y-m-d H:i:s' );
			if ( isset( $excluded[ $key ] ) || isset( $excluded_days[ substr( $key, 0, 10 ) ] ) ) {
				continue;
			}
			$unique[ $key ] = $moment;
		}
		ksort( $unique );

		return array(
			'starts'      => array_values( $unique ),
			'truncated'   => $truncated,
			'unsupported' => $unsupported,
		);
	}

	/**
	 * Periodens start som ren dato i UTC.
	 *
	 * @param DateTimeImmutable $dtstart Grundforekomsten.
	 * @param string            $freq    Frekvensen.
	 * @param int               $wkst    Ugens foerste dag som PHP's `w`.
	 * @return DateTimeImmutable
	 */
	private static function period_start( DateTimeImmutable $dtstart, string $freq, int $wkst ): DateTimeImmutable {
		$utc  = new DateTimeZone( 'UTC' );
		$ymd  = $dtstart->format( 'Y-m-d' );
		$date = new DateTimeImmutable( $ymd . ' 00:00:00', $utc );

		if ( 'WEEKLY' === $freq ) {
			$dow  = (int) $date->format( 'w' );
			$back = ( $dow - $wkst + 7 ) % 7;
			return $date->sub( new DateInterval( 'P' . $back . 'D' ) );
		}
		if ( 'MONTHLY' === $freq ) {
			return new DateTimeImmutable( $dtstart->format( 'Y-m' ) . '-01 00:00:00', $utc );
		}
		if ( 'YEARLY' === $freq ) {
			return new DateTimeImmutable( $dtstart->format( 'Y' ) . '-01-01 00:00:00', $utc );
		}
		return $date;
	}

	/**
	 * Ryk periodemarkoeren N perioder frem fra ankeret.
	 *
	 * Der regnes ALTID fra ankeret og aldrig fra den forrige markoer: en
	 * maaned lagt til tolv gange i traek driver, mens tolv maaneder lagt til
	 * ankeret ikke goer.
	 *
	 * @param DateTimeImmutable $anchor Foerste periodes start.
	 * @param string            $freq   Frekvensen.
	 * @param int               $n      Antal perioder.
	 * @return DateTimeImmutable
	 */
	private static function advance( DateTimeImmutable $anchor, string $freq, int $n ): DateTimeImmutable {
		if ( $n <= 0 ) {
			return $anchor;
		}
		if ( 'DAILY' === $freq ) {
			return $anchor->add( new DateInterval( 'P' . $n . 'D' ) );
		}
		if ( 'WEEKLY' === $freq ) {
			return $anchor->add( new DateInterval( 'P' . ( $n * 7 ) . 'D' ) );
		}
		if ( 'MONTHLY' === $freq ) {
			// Ankeret er altid den 1. i maaneden, saa `P1M` kan ikke skride.
			return $anchor->add( new DateInterval( 'P' . $n . 'M' ) );
		}
		return $anchor->add( new DateInterval( 'P' . $n . 'Y' ) );
	}

	/**
	 * Hvor mange hele perioder ligger der mellem to datoer?
	 *
	 * @param DateTimeImmutable $from Fra.
	 * @param DateTimeImmutable $to   Til.
	 * @param string            $freq Frekvensen.
	 * @return int
	 */
	private static function periods_between( DateTimeImmutable $from, DateTimeImmutable $to, string $freq ): int {
		if ( $to <= $from ) {
			return 0;
		}
		if ( 'YEARLY' === $freq ) {
			return (int) $to->format( 'Y' ) - (int) $from->format( 'Y' );
		}
		if ( 'MONTHLY' === $freq ) {
			return ( ( (int) $to->format( 'Y' ) - (int) $from->format( 'Y' ) ) * 12 )
				+ ( (int) $to->format( 'n' ) - (int) $from->format( 'n' ) );
		}
		$diff = $from->diff( $to );
		$days = (int) $diff->days;
		return ( 'WEEKLY' === $freq ) ? intdiv( $days, 7 ) : $days;
	}

	/**
	 * Kandidatdatoer i én periode, som 'Y-m-d'-strenge.
	 *
	 * @param DateTimeImmutable                        $cal        Periodens start (UTC-dato).
	 * @param string                                   $freq       Frekvensen.
	 * @param DateTimeImmutable                        $dtstart    Grundforekomsten.
	 * @param array<int,array{ord:int|null,day:int}>   $byday      BYDAY.
	 * @param int[]                                    $bymonthday BYMONTHDAY.
	 * @param int[]                                    $bymonth    BYMONTH.
	 * @return string[]
	 */
	private static function candidates(
		DateTimeImmutable $cal,
		string $freq,
		DateTimeImmutable $dtstart,
		array $byday,
		array $bymonthday,
		array $bymonth
	): array {
		if ( 'DAILY' === $freq ) {
			$dates = array( $cal->format( 'Y-m-d' ) );
		} elseif ( 'WEEKLY' === $freq ) {
			$wanted = array();
			foreach ( $byday as $entry ) {
				$wanted[ $entry['day'] ] = true;
			}
			if ( empty( $wanted ) ) {
				$wanted[ (int) $dtstart->format( 'w' ) ] = true;
			}
			$dates = array();
			for ( $i = 0; $i < 7; $i++ ) {
				$day = $cal->add( new DateInterval( 'P' . $i . 'D' ) );
				if ( isset( $wanted[ (int) $day->format( 'w' ) ] ) ) {
					$dates[] = $day->format( 'Y-m-d' );
				}
			}
		} elseif ( 'MONTHLY' === $freq ) {
			$dates = self::month_candidates( (int) $cal->format( 'Y' ), (int) $cal->format( 'n' ), $dtstart, $byday, $bymonthday );
		} else {
			$dates = self::year_candidates( (int) $cal->format( 'Y' ), $dtstart, $byday, $bymonthday, $bymonth );
		}

		return self::limit_by( $dates, $freq, $byday, $bymonthday, $bymonth );
	}

	/**
	 * Kandidater inden for én maaned.
	 *
	 * @param int                                    $year       Aar.
	 * @param int                                    $month      Maaned 1-12.
	 * @param DateTimeImmutable                      $dtstart    Grundforekomsten.
	 * @param array<int,array{ord:int|null,day:int}> $byday      BYDAY.
	 * @param int[]                                  $bymonthday BYMONTHDAY.
	 * @return string[]
	 */
	private static function month_candidates( int $year, int $month, DateTimeImmutable $dtstart, array $byday, array $bymonthday ): array {
		$days_in = (int) gmdate( 't', (int) gmmktime( 0, 0, 0, $month, 1, $year ) );
		$dates   = array();

		if ( ! empty( $bymonthday ) ) {
			foreach ( $bymonthday as $md ) {
				$day = ( $md < 0 ) ? ( $days_in + $md + 1 ) : $md;
				if ( $day >= 1 && $day <= $days_in ) {
					$dates[] = sprintf( '%04d-%02d-%02d', $year, $month, $day );
				}
			}
			return $dates;
		}

		if ( ! empty( $byday ) ) {
			foreach ( $byday as $entry ) {
				$matching = self::weekdays_in_month( $year, $month, $entry['day'] );
				if ( null === $entry['ord'] ) {
					foreach ( $matching as $d ) {
						$dates[] = $d;
					}
					continue;
				}
				// ORDENSTALLET. "2TU" og "-1FR". Det er den regel, mine 6
				// handler om: den mest almindelige regel et spillested har.
				$index = ( $entry['ord'] > 0 ) ? ( $entry['ord'] - 1 ) : ( count( $matching ) + $entry['ord'] );
				if ( isset( $matching[ $index ] ) ) {
					$dates[] = $matching[ $index ];
				}
			}
			return $dates;
		}

		$day = (int) $dtstart->format( 'j' );
		if ( $day <= $days_in ) {
			// RFC 5545: en dato, der ikke findes i maaneden, springes over.
			// Den 31. hver maaned giver syv forekomster om aaret, ikke tolv.
			$dates[] = sprintf( '%04d-%02d-%02d', $year, $month, $day );
		}
		return $dates;
	}

	/**
	 * Kandidater inden for ét aar.
	 *
	 * @param int                                    $year       Aar.
	 * @param DateTimeImmutable                      $dtstart    Grundforekomsten.
	 * @param array<int,array{ord:int|null,day:int}> $byday      BYDAY.
	 * @param int[]                                  $bymonthday BYMONTHDAY.
	 * @param int[]                                  $bymonth    BYMONTH.
	 * @return string[]
	 */
	private static function year_candidates( int $year, DateTimeImmutable $dtstart, array $byday, array $bymonthday, array $bymonth ): array {
		// BYDAY med ordenstal og UDEN BYMONTH taeller i hele aaret: "-1SU" er
		// aarets sidste soendag, ikke december's.
		if ( empty( $bymonth ) && ! empty( $byday ) && self::has_ordinal( $byday ) && empty( $bymonthday ) ) {
			$dates = array();
			foreach ( $byday as $entry ) {
				$matching = self::weekdays_in_year( $year, $entry['day'] );
				if ( null === $entry['ord'] ) {
					foreach ( $matching as $d ) {
						$dates[] = $d;
					}
					continue;
				}
				$index = ( $entry['ord'] > 0 ) ? ( $entry['ord'] - 1 ) : ( count( $matching ) + $entry['ord'] );
				if ( isset( $matching[ $index ] ) ) {
					$dates[] = $matching[ $index ];
				}
			}
			return $dates;
		}

		$months = ! empty( $bymonth ) ? $bymonth : array( (int) $dtstart->format( 'n' ) );
		$dates  = array();
		foreach ( $months as $month ) {
			if ( $month < 1 || $month > 12 ) {
				continue;
			}
			foreach ( self::month_candidates( $year, $month, $dtstart, $byday, $bymonthday ) as $d ) {
				$dates[] = $d;
			}
		}
		return $dates;
	}

	/**
	 * BY*-dele, der BEGRAENSER frem for at udvide. RFC 5545 §3.3.10.
	 *
	 * @param string[]                               $dates      Kandidater.
	 * @param string                                 $freq       Frekvensen.
	 * @param array<int,array{ord:int|null,day:int}> $byday      BYDAY.
	 * @param int[]                                  $bymonthday BYMONTHDAY.
	 * @param int[]                                  $bymonth    BYMONTH.
	 * @return string[] Sorteret og uden dubletter.
	 */
	private static function limit_by( array $dates, string $freq, array $byday, array $bymonthday, array $bymonth ): array {
		$out = array();
		foreach ( $dates as $ymd ) {
			$ts    = (int) strtotime( $ymd . ' 00:00:00 UTC' );
			$month = (int) gmdate( 'n', $ts );
			$dom   = (int) gmdate( 'j', $ts );
			$dow   = (int) gmdate( 'w', $ts );
			$last  = (int) gmdate( 't', $ts );

			if ( ! empty( $bymonth ) && ! in_array( $month, $bymonth, true ) ) {
				continue;
			}

			// I DAILY og WEEKLY begraenser BYMONTHDAY; i MONTHLY og YEARLY har
			// den allerede udvidet, saa den maa ikke ogsaa filtrere.
			if ( ! empty( $bymonthday ) && in_array( $freq, array( 'DAILY', 'WEEKLY' ), true ) ) {
				$ok = false;
				foreach ( $bymonthday as $md ) {
					$day = ( $md < 0 ) ? ( $last + $md + 1 ) : $md;
					if ( $day === $dom ) {
						$ok = true;
						break;
					}
				}
				if ( ! $ok ) {
					continue;
				}
			}

			if ( ! empty( $byday ) && 'DAILY' === $freq ) {
				$ok = false;
				foreach ( $byday as $entry ) {
					if ( $entry['day'] === $dow ) {
						$ok = true;
						break;
					}
				}
				if ( ! $ok ) {
					continue;
				}
			}

			// MONTHLY/YEARLY med BAADE BYMONTHDAY og BYDAY: BYDAY begraenser.
			if ( ! empty( $byday ) && ! empty( $bymonthday ) && in_array( $freq, array( 'MONTHLY', 'YEARLY' ), true ) ) {
				$ok = false;
				foreach ( $byday as $entry ) {
					if ( $entry['day'] === $dow ) {
						$ok = true;
						break;
					}
				}
				if ( ! $ok ) {
					continue;
				}
			}

			$out[ $ymd ] = true;
		}
		$out = array_keys( $out );
		sort( $out );
		return $out;
	}

	/**
	 * BYSETPOS: vaelg den n'te i periodens kandidatsaet. 1-baseret, negativ
	 * taeller bagfra. Det er den del, "sidste fredag i kvartalet" hviler paa.
	 *
	 * @param string[] $dates    Kandidater, sorteret.
	 * @param int[]    $bysetpos Positionerne.
	 * @return string[]
	 */
	private static function apply_setpos( array $dates, array $bysetpos ): array {
		$total = count( $dates );
		$out   = array();
		foreach ( $bysetpos as $pos ) {
			$index = ( $pos > 0 ) ? ( $pos - 1 ) : ( $total + $pos );
			if ( $index >= 0 && $index < $total ) {
				$out[ $dates[ $index ] ] = true;
			}
		}
		$out = array_keys( $out );
		sort( $out );
		return $out;
	}

	/**
	 * Alle datoer i en maaned, der falder paa en bestemt ugedag.
	 *
	 * @param int $year  Aar.
	 * @param int $month Maaned.
	 * @param int $dow   PHP's `w`.
	 * @return string[]
	 */
	private static function weekdays_in_month( int $year, int $month, int $dow ): array {
		$first   = (int) gmmktime( 0, 0, 0, $month, 1, $year );
		$days_in = (int) gmdate( 't', $first );
		$start   = (int) gmdate( 'w', $first );
		$offset  = ( $dow - $start + 7 ) % 7;
		$out     = array();
		for ( $day = 1 + $offset; $day <= $days_in; $day += 7 ) {
			$out[] = sprintf( '%04d-%02d-%02d', $year, $month, $day );
		}
		return $out;
	}

	/**
	 * Alle datoer i et aar, der falder paa en bestemt ugedag.
	 *
	 * @param int $year Aar.
	 * @param int $dow  PHP's `w`.
	 * @return string[]
	 */
	private static function weekdays_in_year( int $year, int $dow ): array {
		$out = array();
		for ( $month = 1; $month <= 12; $month++ ) {
			foreach ( self::weekdays_in_month( $year, $month, $dow ) as $d ) {
				$out[] = $d;
			}
		}
		return $out;
	}

	/**
	 * Har mindst ét BYDAY-led et ordenstal?
	 *
	 * @param array<int,array{ord:int|null,day:int}> $byday BYDAY.
	 * @return bool
	 */
	private static function has_ordinal( array $byday ): bool {
		foreach ( $byday as $entry ) {
			if ( null !== $entry['ord'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Byg et lokalt tidspunkt af en ren dato og et klokkeslaet.
	 *
	 * @param string       $ymd  'Y-m-d'.
	 * @param string       $time 'H:i:s'.
	 * @param DateTimeZone $zone Tidszonen.
	 * @return DateTimeImmutable
	 */
	private static function to_local( string $ymd, string $time, DateTimeZone $zone ): DateTimeImmutable {
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $ymd . ' ' . $time, $zone );
		if ( false === $dt ) {
			return new DateTimeImmutable( $ymd . ' 00:00:00', $zone );
		}
		return $dt;
	}

	/**
	 * UNTIL. Baade '20261231T235959Z' og '20261231'.
	 *
	 * @param string       $raw  Vaerdien.
	 * @param DateTimeZone $zone Begivenhedens tidszone.
	 * @return DateTimeImmutable|null
	 */
	private static function parse_until( string $raw, DateTimeZone $zone ): ?DateTimeImmutable {
		$raw = trim( $raw );
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})Z$/', $raw, $m ) ) {
			$utc = new DateTimeImmutable(
				sprintf( '%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6] ),
				new DateTimeZone( 'UTC' )
			);
			return $utc->setTimezone( $zone );
		}
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})$/', $raw, $m ) ) {
			return new DateTimeImmutable(
				sprintf( '%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6] ),
				$zone
			);
		}
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $raw, $m ) ) {
			return new DateTimeImmutable( sprintf( '%s-%s-%s 23:59:59', $m[1], $m[2], $m[3] ), $zone );
		}
		return null;
	}

	/**
	 * 'TU,2WE,-1FR' -> liste af ordenstal og ugedag.
	 *
	 * @param string $raw Vaerdien.
	 * @return array<int,array{ord:int|null,day:int}>
	 */
	private static function parse_byday( string $raw ): array {
		$out = array();
		foreach ( explode( ',', strtoupper( $raw ) ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( ! preg_match( '/^([+-]?\d{1,2})?(SU|MO|TU|WE|TH|FR|SA)$/', $chunk, $m ) ) {
				continue;
			}
			$out[] = array(
				'ord' => ( '' !== $m[1] ) ? (int) $m[1] : null,
				'day' => self::DAYS[ $m[2] ],
			);
		}
		return $out;
	}

	/**
	 * '1,-1,15' -> [1, -1, 15].
	 *
	 * @param string $raw Vaerdien.
	 * @return int[]
	 */
	private static function int_list( string $raw ): array {
		$out = array();
		foreach ( explode( ',', $raw ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( '' !== $chunk && preg_match( '/^[+-]?\d+$/', $chunk ) ) {
				$out[] = (int) $chunk;
			}
		}
		return $out;
	}
}
