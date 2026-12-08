<?php
/**
 * Tiden. Lokal vaegurstid <-> UTC, og varighed der ikke hopper.
 *
 * DEN HER FIL KALDER INGEN WORDPRESS-FUNKTIONER. PLAN.md §1.
 *
 * PLAN.md §1, datomodellen: vi gemmer det, arrangoeren MENTE, ikke det, uret
 * sagde. Lokal vaegurstid + IANA-tidszonenavn + varighed er kilden; UTC er en
 * afledt indeksvaerdi. Det er den eneste opstilling, hvor ur nummer ét -
 * tidszonedatabasen - kan rettes uden datatab.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Omregning mellem lokal vaegurstid og UTC.
 */
final class Belltime_Timezone {

	/** Formatet, alt gemmes i. */
	const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Cache paa tidszoneobjekter. `new DateTimeZone` er ikke gratis, og en
	 * maanedsvisning laver hundredvis af omregninger.
	 *
	 * @var array<string,DateTimeZone>
	 */
	private static array $zones = array();

	/**
	 * Tidszoneobjekt for et navn. Ukendt navn giver UTC - aldrig en fatal.
	 *
	 * @param string $name IANA-navn eller fast forskydning, fx '+02:00'.
	 * @return DateTimeZone
	 */
	public static function zone( string $name ): DateTimeZone {
		if ( '' === $name ) {
			$name = 'UTC';
		}
		if ( isset( self::$zones[ $name ] ) ) {
			return self::$zones[ $name ];
		}
		try {
			$zone = new DateTimeZone( $name );
		} catch ( \Exception $e ) {
			$zone = new DateTimeZone( 'UTC' );
		}
		self::$zones[ $name ] = $zone;
		return $zone;
	}

	/**
	 * Er navnet noget, PHP kan regne med?
	 *
	 * @param string $name Navnet.
	 * @return bool
	 */
	public static function is_valid( string $name ): bool {
		if ( '' === $name ) {
			return false;
		}
		try {
			new DateTimeZone( $name );
			return true;
		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Alle IANA-navne, grupperet efter verdensdel. Til en <select>.
	 *
	 * @return array<string,string[]>
	 */
	public static function grouped_identifiers(): array {
		$out = array();
		foreach ( DateTimeZone::listIdentifiers() as $id ) {
			$pos               = strpos( $id, '/' );
			$group             = ( false === $pos ) ? 'UTC' : substr( $id, 0, $pos );
			$out[ $group ][]   = $id;
		}
		ksort( $out );
		return $out;
	}

	/**
	 * En lokal vaegurstid som tidspunkt.
	 *
	 * TO KANTER, DER IKKE KAN VAEK. MAALT 31-08-2026 PAA PHP 8.1.34, ikke gaettet:
	 *
	 *  - Findes klokkeslaettet IKKE (natten uret springer FREM): 29-03-2026
	 *    02:30 i Europe/Copenhagen giver `03:30 CEST`. PHP rykker det frem
	 *    forbi springet. Det er den mindst overraskende opfoersel - begivenheden
	 *    holdes, den flytter sig ikke til dagen foer.
	 *  - Findes klokkeslaettet TO GANGE (natten uret springer TILBAGE):
	 *    25-10-2026 02:30 giver `CET`, altsaa den ANDEN af de to - standardtiden.
	 *    Baade `new DateTimeImmutable` og `createFromFormat` vaelger ens.
	 *
	 * Den anden er vaerd at kende, fordi den er modsat af, hvad man gaetter.
	 * Den goer heller ingen skade her: varigheden laegges til ABSOLUT (se
	 * `add_minutes`), saa begivenheden varer det, der er skrevet, uanset
	 * hvilken af de to PHP vaelger.
	 *
	 * @param string $wall Vaegurstid, 'Y-m-d H:i:s'.
	 * @param string $tz   IANA-navn.
	 * @return DateTimeImmutable
	 */
	public static function local( string $wall, string $tz ): DateTimeImmutable {
		$zone = self::zone( $tz );
		$dt   = DateTimeImmutable::createFromFormat( self::FORMAT, $wall, $zone );
		if ( false === $dt ) {
			// Ulaeselig vaerdi. Vi kaster ikke - vi giver et tidspunkt, der er
			// aabenlyst forkert i visningen frem for en hvid skaerm.
			$dt = new DateTimeImmutable( 'now', $zone );
		}
		return $dt;
	}

	/**
	 * Samme oejeblik, set i UTC.
	 *
	 * @param DateTimeImmutable $dt Tidspunktet.
	 * @return DateTimeImmutable
	 */
	public static function as_utc( DateTimeImmutable $dt ): DateTimeImmutable {
		return $dt->setTimezone( self::zone( 'UTC' ) );
	}

	/**
	 * Den afledte indeksvaerdi som streng.
	 *
	 * @param DateTimeImmutable $dt Tidspunktet.
	 * @return string 'Y-m-d H:i:s' i UTC.
	 */
	public static function utc_string( DateTimeImmutable $dt ): string {
		return self::as_utc( $dt )->format( self::FORMAT );
	}

	/**
	 * Et UTC-tidspunkt fra en gemt UTC-streng.
	 *
	 * @param string $utc 'Y-m-d H:i:s' i UTC.
	 * @return DateTimeImmutable
	 */
	public static function from_utc_string( string $utc ): DateTimeImmutable {
		$dt = DateTimeImmutable::createFromFormat( self::FORMAT, $utc, self::zone( 'UTC' ) );
		if ( false === $dt ) {
			$dt = new DateTimeImmutable( 'now', self::zone( 'UTC' ) );
		}
		return $dt;
	}

	/**
	 * VARIGHED, IKKE VAEGURSTID. Den her metode er hele grunden til, at
	 * varigheden gemmes som et tal for sig.
	 *
	 * Der laegges ABSOLUT tid til: vi gaar via UTC, laegger minutterne til dér
	 * og gaar tilbage. En begivenhed paa to timer varer to timer - ogsaa natten
	 * hvor sommertiden slutter.
	 *
	 * Laegger man i stedet minutterne til vaegurstiden, bliver den samme
	 * begivenhed tre timer lang den nat, uden at nogen har skrevet det.
	 * Det er ejerens proeve nr. 3.
	 *
	 * @param DateTimeImmutable $start   Starten, i sin egen tidszone.
	 * @param int               $minutes Varigheden i minutter. Maa vaere 0.
	 * @return DateTimeImmutable Slutningen, i samme tidszone som starten.
	 */
	public static function add_minutes( DateTimeImmutable $start, int $minutes ): DateTimeImmutable {
		if ( 0 === $minutes ) {
			return $start;
		}
		$zone     = $start->getTimezone();
		$in_utc   = $start->setTimezone( self::zone( 'UTC' ) );
		$interval = new DateInterval( 'PT' . abs( $minutes ) . 'M' );
		$moved    = ( $minutes > 0 ) ? $in_utc->add( $interval ) : $in_utc->sub( $interval );
		return $moved->setTimezone( $zone );
	}

	/**
	 * KALENDERDAGE, ikke absolut tid. En heldagsbegivenhed varer et doegn -
	 * ogsaa det doegn, der er 23 eller 25 timer langt.
	 *
	 * @param DateTimeImmutable $start Starten.
	 * @param int               $days  Antal dage.
	 * @return DateTimeImmutable
	 */
	public static function add_days( DateTimeImmutable $start, int $days ): DateTimeImmutable {
		if ( 0 === $days ) {
			return $start;
		}
		$interval = new DateInterval( 'P' . abs( $days ) . 'D' );
		return ( $days > 0 ) ? $start->add( $interval ) : $start->sub( $interval );
	}

	/**
	 * Tidszonedatabasens version, fx '2026.1'. UR NUMMER ÉT.
	 *
	 * Skifter den, har et land flyttet sin sommertid ved lov, og de afledte
	 * UTC-vaerdier skal regnes om. Kilden - den lokale vaegurstid - roeres
	 * aldrig, og det er hele pointen med datomodellen.
	 *
	 * @return string
	 */
	public static function tzdata_version(): string {
		$reported = function_exists( 'timezone_version_get' ) ? (string) timezone_version_get() : '';
		if ( self::usable_version( $reported ) ) {
			return $reported;
		}

		/*
		 * D: UR NUMMER ÉT STOD STILLE PAA HALVDELEN AF VERDENS SERVERE.
		 *
		 * Debian, Ubuntu, RHEL og de fleste andre distributioner oversaetter
		 * PHP med `--with-system-tzdata`: tidszonerne laeses fra styresystemets
		 * egen database i stedet for den, PHP har med. Det er det rigtige valg
		 * for dem - opdateringen kommer med systemets pakker, ikke med PHP's.
		 *
		 * Men saa svarer `timezone_version_get()` `0.system`, og den streng
		 * aendrer sig ALDRIG. Vagten, der skal opdage, at et land har flyttet
		 * sin sommertid ved lov, sammenlignede altsaa "0.system" med
		 * "0.system" og saa aldrig noget - paa netop de servere, hvor
		 * databasen faktisk bliver opdateret bag om PHP.
		 *
		 * Kan versionen ikke bruges, spoerger vi databasen SELV: hvad er
		 * forskydningen i en haandfuld zoner paa en haandfuld datoer? Det er
		 * praecis de tal, en tzdata-udgivelse aendrer, og et fingeraftryk af
		 * dem skifter naar - og kun naar - noget reelt har flyttet sig.
		 */
		return 'fp-' . self::tzdata_fingerprint();
	}

	/**
	 * Kan den version, PHP oplyser, overhovedet bruges til at se en aendring?
	 *
	 * En rigtig tzdata-udgivelse hedder aarstal plus bogstav - `2026a` - og
	 * PHP skriver den som `2026.1`. `0.system`, `0` og en tom streng betyder
	 * alle "jeg ved det ikke", og de aendrer sig aldrig.
	 *
	 * @param string $reported Det, PHP svarede.
	 * @return bool
	 */
	private static function usable_version( string $reported ): bool {
		return 1 === preg_match( '/^(19|20)\d{2}[a-z0-9.]*$/i', $reported );
	}

	/**
	 * Et fingeraftryk af selve tidszonedatabasen. D.
	 *
	 * ZONERNE ER VALGT, FORDI DE FLYTTER SIG. Iran afskaffede sommertiden i
	 * 2022, Chile og Gaza har flyttet deres datoer flere gange i det seneste
	 * aarti, Lord Howe springer en halv time, og Chatham tre kvarter. En
	 * tzdata-udgivelse, der ikke roerer nogen af dem, roerer sjaeldent noget,
	 * der betyder noget for en kalender.
	 *
	 * DATOERNE LIGGER I FREMTIDEN, og det er ikke tilfaeldigt: en lovaendring
	 * kommer altid, foer den traeder i kraft, og det er netop de KOMMENDE
	 * forekomster, der skal regnes om. Fortiden aendrer sig naesten aldrig.
	 *
	 * @param string[] $zones  Zonerne. Tom = listen herunder.
	 * @param string[] $stamps Datoerne, 'Y-m-d H:i:s' i UTC. Tom = listen herunder.
	 * @return string Tolv hex-tegn.
	 */
	private static function tzdata_fingerprint( array $zones = array(), array $stamps = array() ): string {
		if ( empty( $zones ) ) {
			$zones = array(
				'Europe/Copenhagen',
				'Europe/Dublin',
				'America/New_York',
				'America/Santiago',
				'Asia/Tehran',
				'Asia/Gaza',
				'Australia/Lord_Howe',
				'Pacific/Chatham',
			);
		}
		if ( empty( $stamps ) ) {
			$year   = (int) gmdate( 'Y' ) + 1;
			$stamps = array(
				$year . '-01-20 12:00:00',
				$year . '-04-20 12:00:00',
				$year . '-07-20 12:00:00',
				$year . '-10-20 12:00:00',
			);
		}

		$utc   = new DateTimeZone( 'UTC' );
		$parts = array();
		foreach ( $zones as $name ) {
			try {
				$zone = new DateTimeZone( $name );
			} catch ( \Exception $e ) {
				// En zone, serveren slet ikke kender, er i sig selv et
				// kendetegn ved dens database.
				$parts[] = $name . '=?';
				continue;
			}
			foreach ( $stamps as $stamp ) {
				$moment  = new DateTime( $stamp, $utc );
				$parts[] = $name . '=' . $zone->getOffset( $moment );
			}
		}

		return substr( md5( implode( '|', $parts ) ), 0, 12 );
	}
}
