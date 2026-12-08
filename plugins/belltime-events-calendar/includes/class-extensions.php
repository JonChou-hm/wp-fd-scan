<?php
/**
 * SOEMMEN. Alt, gratis udstiller, saa Pro kan haegte sig paa.
 *
 * PLAN.md §2.2. Navnene i den her fil er BINDENDE: aendres ét af dem, braekker
 * et Pro-plugin ude hos en kunde, der ikke kan opdatere, fordi hans abonnement
 * er udloebet. Gratis opdateres af wordpress.org automatisk og kan derfor loebe
 * foran - saa gratis skal aldrig bryde soemmen.
 *
 * DEN VIGTIGSTE REGEL I FILEN: gratis BRUGER hver eneste af dem selv. En krog,
 * ingen kalder, raadner uset, og saa opdages bruddet foerst hos kunden.
 *
 * FILEN ER OGSAA VAERNET. Et filter kan returnere hvad som helst - `null`, en
 * streng, et objekt af en helt anden slags - og et daarligt tillaeg maa ikke
 * kunne braekke kalenderen. Hver eneste vaerdi ud af `apply_filters` gaar
 * derfor gennem `as_array()` og bliver kontrolleret, FOER den naar en kalder.
 * Saa er der ét sted, der er mistroisk, i stedet for tyve.
 *
 * Versionskontrakten gaar den ENE vej: `BELLTIME_API_VERSION` staar i
 * hovedfilen, og Pro tjekker gratis - ikke omvendt.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Soemmen mellem gratis og et tillaeg.
 */
final class Belltime_Extensions {

	/**
	 * HOVEDSOEMMEN. Gratis udfolder sine egne poster og sender listen igennem.
	 * Pro laegger feed-forekomster i og sorteres med.
	 *
	 * Kalderen sorterer EFTER filteret, saa et tillaeg ikke behoever at goere det.
	 *
	 * Alt, der ikke er en `Belltime_Occurrence`, kastes vaek her. Saa kan en
	 * visning regne med, hvad den faar - og et tillaeg med en fejl i sin
	 * kortlaegning giver en manglende begivenhed, ikke en hvid skaerm.
	 *
	 * FUND 4: vinduet baerer ogsaa `event_id` og `category` - det, der blev
	 * spurgt om - saa et tillaeg kan lade vaere med at hente et helt feed til
	 * én begivenheds side. Noeglerne er LAGT TIL; 'from'/'to' er uaendrede. Og
	 * kalderen snaevrer bagefter under alle omstaendigheder
	 * (`Belltime_Query::belongs()`), saa et tillaeg, der ignorerer dem, kan ikke
	 * laengere faa fremmede forekomster ind paa en side.
	 *
	 * @param Belltime_Occurrence[] $occurrences Forekomsterne.
	 * @param array                 $window      'from'/'to' som UTC-strenge, 'event_id' og 'category'.
	 * @return Belltime_Occurrence[]
	 */
	public static function occurrences( array $occurrences, array $window ): array {
		/**
		 * Filtrer listen af forekomster i et vindue.
		 *
		 * @since 0.1.0
		 *
		 * @param Belltime_Occurrence[] $occurrences Forekomsterne, usorteret.
		 * @param array                 $window      'from' og 'to' som 'Y-m-d H:i:s' i UTC; 'event_id' (0 = alle) og
		 *                                           'category' ('' = alle). En forekomst, et tillaeg laegger i, er
		 *                                           kun med i en kategori, hvis dens `meta['category']` siger det.
		 */
		$filtered = self::as_array(
			apply_filters( 'belltime_occurrences', $occurrences, $window ),
			$occurrences
		);

		$out = array();
		foreach ( $filtered as $item ) {
			if ( $item instanceof Belltime_Occurrence ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Vinduet, FOER forespoergslen. Pro kan udvide horisonten.
	 *
	 * MINE 4: vinduet er altid relativt til `now`. Der findes ingen indstilling,
	 * der kan saette et fast startpunkt - det er praecis det, der fryser
	 * `google-calendar-events`' kalender paa en fremtidig dato.
	 *
	 * @param array $window 'from' og 'to' som 'Y-m-d H:i:s' i UTC.
	 * @return array
	 */
	public static function window( array $window ): array {
		/**
		 * Filtrer forespoergselsvinduet.
		 *
		 * @since 0.1.0
		 *
		 * @param array $window 'from' og 'to' som 'Y-m-d H:i:s' i UTC.
		 */
		$filtered = self::as_array( apply_filters( 'belltime_query_window', $window ), $window );
		if ( empty( $filtered['from'] ) || empty( $filtered['to'] ) ) {
			return $window;
		}
		return $filtered;
	}

	/**
	 * Faneregisteret paa indstillingssiden. Pro registrerer sine egne faner her.
	 *
	 * Det er ogsaa grunden til, at Pro ikke laver sin egen menu: ejerens
	 * proeve nr. 13 er, at Pro's faner dukker op INDE i gratis' egen side.
	 *
	 * @param array<string,string> $tabs Slug => etiket.
	 * @return array
	 */
	public static function settings_tabs( array $tabs ): array {
		/**
		 * Filtrer fanerne paa indstillingssiden.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string,string> $tabs Slug => etiket.
		 */
		return self::as_array( apply_filters( 'belltime_settings_tabs', $tabs ), $tabs );
	}

	/**
	 * Tegn indholdet i en fane, et tillaeg har registreret.
	 *
	 * DEN HER ER TILFOEJET AF BYGGEREN, og den staar ikke i PLAN.md §2.2.
	 * Grunden er, at `belltime_settings_tabs` ellers ikke kan bruges til noget:
	 * et tillaeg kan registrere navnet paa en fane, men ikke faa lov at tegne
	 * den. De to hoerer sammen som ét udvidelsespunkt, og navnet er derfor
	 * lige saa bindende som de syv andre. Se BUILD-NOTES.md.
	 *
	 * @param string $tab Fanens slug.
	 * @return void
	 */
	public static function render_settings_tab( string $tab ): void {
		/**
		 * Tegn en fane, der ikke er gratis-pluginnets egen.
		 *
		 * @since 0.1.0
		 *
		 * @param string $tab Fanens slug.
		 */
		do_action( 'belltime_render_settings_tab', $tab );
	}

	/**
	 * Visningsregisteret. Pro kan laegge nye visninger ind.
	 *
	 * @param array<string,string> $views Slug => etiket.
	 * @return array
	 */
	public static function views( array $views ): array {
		/**
		 * Filtrer de tilgaengelige visninger.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string,string> $views Slug => etiket.
		 */
		return self::as_array( apply_filters( 'belltime_event_views', $views ), $views );
	}

	/**
	 * Beskedkoeen. Pro laegger sine driftsbeskeder i SAMME koe, saa de ser ens ud.
	 *
	 * @param array $notices Hver med 'level', 'text' og 'id'.
	 * @return array
	 */
	public static function notices( array $notices ): array {
		/**
		 * Filtrer koeen af admin-beskeder.
		 *
		 * @since 0.1.0
		 *
		 * @param array $notices Hver med 'level' (error|warning|info|success), 'text' og 'id'.
		 */
		return self::as_array( apply_filters( 'belltime_admin_notices', $notices ), $notices );
	}

	/**
	 * Ekstra felter paa én forekomst - fx feed-oprindelse.
	 *
	 * @param array               $meta       Feltene.
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return array
	 */
	public static function occurrence_meta( array $meta, Belltime_Occurrence $occurrence ): array {
		/**
		 * Filtrer ekstrafelter paa en forekomst.
		 *
		 * @since 0.1.0
		 *
		 * @param array               $meta       Feltene.
		 * @param Belltime_Occurrence $occurrence Forekomsten.
		 */
		return self::as_array( apply_filters( 'belltime_occurrence_meta', $meta, $occurrence ), $meta );
	}

	/**
	 * Fyres efter en gemt begivenhed - EFTER epoken er talt op.
	 *
	 * Raekkefoelgen er med vilje: et tillaeg, der laeser i sin lytter, skal se
	 * en tom cache og ikke den gamle.
	 *
	 * @param int $post_id Begivenhedens post-ID.
	 * @return void
	 */
	public static function after_event_save( int $post_id ): void {
		/**
		 * Fyres efter en begivenhed er gemt og cachen er ugyldiggjort.
		 *
		 * @since 0.1.0
		 *
		 * @param int $post_id Begivenhedens post-ID.
		 */
		do_action( 'belltime_after_event_save', $post_id );
	}

	/**
	 * VAERNET. Ét sted, der er mistroisk over for et filters svar.
	 *
	 * @param mixed $value    Hvad filteret gav.
	 * @param array $fallback Hvad vi sendte ind.
	 * @return array
	 */
	private static function as_array( $value, array $fallback ): array {
		return is_array( $value ) ? $value : $fallback;
	}
}
