<?php
/**
 * Find begivenheder i et vindue, og lever dem som forekomster.
 *
 * MINE 2, ORDRET FRA PLANEN: nummer to haenger en indlaesningsrutine paa
 * `template_redirect` med prioritet 1 - foer alt andet, paa hver eneste side
 * paa hele sitet, ogsaa forsiden. Her sker der INTET globalt. Al forespoergsel
 * og udfoldning sker inde i blokkens render-callback og shortcoden, altsaa kun
 * paa de sider, hvor kalenderen faktisk staar.
 *
 * DEN AFLEDTE INDEKSVAERDI GOER FORESPOERGSLEN BILLIG. Fordi hver post baerer
 * baade `start_utc` og `series_end_utc`, kan databasen kaste alle serier fra,
 * der ikke kan overlappe vinduet - i SQL, foer PHP udfolder én eneste regel.
 *
 * TO VINDUER, DER IKKE MAA FORVEKSLES:
 *
 *   VISNINGSVINDUET  det her. Brugeren maa gerne bladre til marts.
 *   HENTEVINDUET     Pro's, mod et feed. Det er ALTID relativt til `now`, og
 *                    der findes ingen indstilling, der kan fryse det. Mine 4.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Forespoergsel efter forekomster.
 */
final class Belltime_Query {

	/** Laengste visningsvindue. En misdannet shortcode maa ikke bede om 200 aar. */
	const MAX_SPAN_DAYS = 400;

	/**
	 * Kornstoerrelsen paa et "fra nu"-vindue, i minutter.
	 *
	 * B4, 01-09-2026: `window()` formaterede "nu" MED SEKUNDER, og noeglen i
	 * `class-cache.php` bygges af netop de strenge. Hit-raten paa listevisningen
	 * og ICS-feedet var derfor ~0 - og hver eneste visning skrev alligevel en ny
	 * transient. Hele omhuen i cachen var virkningsloes for pluginnets mest
	 * almindelige visning. (Maanedsvisningen cachede fint: dens vindue er en
	 * kalendermaaned og indeholder ikke "nu".)
	 *
	 * Vinduet begynder nu paa det foregaaende kvarter, saa noeglen er den samme
	 * i op til 15 minutter. Praecisionen tabes ikke: `window()` giver ogsaa det
	 * SANDE "nu" tilbage, og `find()` bruger det til at kaste forekomster vaek,
	 * der allerede er slut - efter cachen, saa det ikke koster hit-raten.
	 */
	const CACHE_GRAIN_MINUTES = 15;

	/**
	 * Find forekomster.
	 *
	 * @param array $args {
	 *     @type string $from     'Y-m-d H:i:s' i UTC.
	 *     @type string $to       'Y-m-d H:i:s' i UTC.
	 *     @type int    $limit    Maks antal forekomster ud.
	 *     @type string $category Term-slug i kategoritaksonomien, eller ''.
	 *     @type string $not_before 'Y-m-d H:i:s' i UTC. Forekomster, der er
	 *                  SLUT foer det, kastes vaek - efter cachen, saa den
	 *                  praecision ikke koster hit-rate. Se `window()`.
	 *     @type int    $event_id Kun ÉN begivenheds forekomster. Snaevres i
	 *                  FORESPOERGSLEN, saa en enkeltvisning ikke henter 300
	 *                  poster for at bruge én af dem.
	 *     @type bool   $include_cancelled Tag aflyste forekomster MED. Kun
	 *                  ICS-feedet goer det: en abonnents kalender skal have
	 *                  `STATUS:CANCELLED` for at fjerne aftenen igen.
	 *     @type bool   $mark_cancelled Tag aflyste forekomster med, saa en
	 *                  VISNING kan vise dem som aflyste - uden at de optager en
	 *                  af `limit`s pladser. Fund 9.
	 * }
	 * @return array{occurrences:Belltime_Occurrence[],truncated:bool,expansion_limit:bool,unsupported:string[]}
	 */
	public static function find( array $args = array() ): array {
		$defaults          = self::window( BELLTIME_HORIZON_DAYS );
		$from              = isset( $args['from'] ) ? (string) $args['from'] : $defaults['from'];
		$to                = isset( $args['to'] ) ? (string) $args['to'] : $defaults['to'];
		$limit             = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 100;
		$category          = isset( $args['category'] ) ? (string) $args['category'] : '';
		$not_before        = isset( $args['not_before'] ) ? (string) $args['not_before'] : '';
		$event_id          = isset( $args['event_id'] ) ? max( 0, (int) $args['event_id'] ) : 0;
		$mark_cancelled    = ! empty( $args['mark_cancelled'] );
		$include_cancelled = $mark_cancelled || ! empty( $args['include_cancelled'] );

		$window = self::clamp( array(
			'from' => $from,
			'to'   => $to,
		) );

		// SOEMMEN: et tillaeg kan udvide horisonten, foer der forespoerges.
		$window = Belltime_Extensions::window( $window );
		$window = self::clamp( $window );

		$core = self::core( $window, $category, $event_id );

		/*
		 * FUND 4: HVAD DER BLEV SPURGT OM, STAAR NU OGSAA I DET, TILLAEGGET FAAR.
		 *
		 * Filteret fik kun vinduet at vide. Et tillaeg kunne derfor ikke vide,
		 * at der blev spurgt om ÉN begivenhed eller én kategori - og Pro lagde
		 * hele feedet i. De to noegler er tilfoejet, ingen er fjernet, saa et
		 * tillaeg, der kun laeser 'from'/'to', virker som foer. Men det er IKKE
		 * dem, der beskytter visningen: det goer snaevringen nedenfor.
		 */
		$context = $window + array(
			'event_id' => $event_id,
			'category' => $category,
		);

		// Identiteten paa vores egne forekomster, FOER tillaeggene har rørt listen.
		$own = array();
		foreach ( $core['occurrences'] as $mine ) {
			$own[ spl_object_id( $mine ) ] = true;
		}

		/*
		 * SOEMMEN, hovedkrogen. Den koeres EFTER cachen med vilje: gratis
		 * cacher kun sine egne poster, saa et tillaegs feed-data ikke ligger
		 * fanget bag vores epoke, som tillaegget ikke styrer.
		 */
		$occurrences = Belltime_Extensions::occurrences( $core['occurrences'], $context );

		// Der er ikke et `instanceof`-tjek her: `Belltime_Extensions::occurrences`
		// har allerede kastet alt vaek, der ikke er en forekomst. Ét mistroisk
		// sted, ikke tyve.
		$out = array();
		foreach ( $occurrences as $occurrence ) {
			if ( ! self::belongs( $occurrence, $event_id, $category, isset( $own[ spl_object_id( $occurrence ) ] ) ) ) {
				continue;
			}

			/*
			 * D: EN AFLYST FOREKOMST ER IKKE INTET.
			 *
			 * Et abonneret feed skal have den MED som `STATUS:CANCELLED` - det
			 * er den eneste besked, der faar aftenen til at forsvinde fra en
			 * abonnents egen kalender. Og siden fund 9 viser listen, gitteret og
			 * enkeltsiden den ogsaa - som aflyst - naar de beder om det med
			 * `mark_cancelled`. Uden flag kastes den vaek som foer.
			 */
			if ( $occurrence->is_cancelled() && ! $include_cancelled ) {
				continue;
			}
			// Kornet i `window()` lader vinduet begynde op til et kvarter for
			// tidligt. Her - EFTER cachen - kastes det, der allerede er slut.
			if ( '' !== $not_before && $occurrence->end_utc < $not_before ) {
				continue;
			}
			$out[] = $occurrence;
		}

		usort(
			$out,
			static function ( Belltime_Occurrence $a, Belltime_Occurrence $b ) {
				return strcmp( $a->sort_key(), $b->sort_key() );
			}
		);

		/*
		 * LOFTET. En aflyst forekomst, en visning har bedt om at se, optager
		 * ikke en plads: "de ti naeste" er ti aftener, der BLIVER til noget, og
		 * en aflysning imellem dem vises, hvor den hoerer til. Efter den sidste
		 * plads er fyldt, tages kun flere med, hvis der ikke kommer flere.
		 */
		$kept  = array();
		$taken = 0;
		$more  = false;
		foreach ( $out as $occurrence ) {
			$free = $mark_cancelled && $occurrence->is_cancelled();
			if ( $taken >= $limit ) {
				if ( ! $free ) {
					$more = true;
					break;
				}
				continue;
			}
			$kept[] = $occurrence;
			if ( ! $free ) {
				++$taken;
			}
		}

		return array(
			'occurrences'     => $kept,
			// D: er listen kortere end virkeligheden, siges det. `truncated`
			// betyder praecis det - ogsaa naar det bare er kalderens `limit`.
			'truncated'       => (bool) $core['truncated'] || $more,

			/*
			 * FUND 8: `truncated` er IKKE en advarsel.
			 *
			 * Visningen advarede redaktoeren om et "expansion limit", saa snart
			 * der var elleve kommende aftener og listen viste ti - altsaa hver
			 * dag paa ethvert levende spillested. Det rigtige loft er to ting:
			 * udfoldningens jernloft, og at forekomst-loftet selv er det, der
			 * klipper. At vise de ti, der blev bedt om, er ikke et af dem.
			 */
			'expansion_limit' => (bool) $core['truncated'] || ( $more && $limit >= BELLTIME_OCCURRENCE_LIMIT ),
			'unsupported'     => $core['unsupported'],
		);
	}

	/**
	 * Hoerer forekomsten til det, der blev spurgt om? Fund 4.
	 *
	 * C: "Download .ics" paa én begivenhed gav 35 VEVENT - alle Pro-feedets.
	 * `core()` snaevrer i forespoergslen, men et tillaeg laegger sine
	 * forekomster i BAGEFTER, og det er ikke til at vide, hvad et tillaeg
	 * goer. Derfor snaevres der her igen, i kernen, saa intet tillaeg kan
	 * braekke det:
	 *
	 *   event_id  kun forekomster med PRAECIS den post. Et feed har ingen post,
	 *             saa det er aldrig med paa én begivenheds side eller feed.
	 *   category  vores egne er allerede fundet i kategorien. En forekomst, et
	 *             tillaeg har lagt i, er kun med, hvis den selv SIGER, den
	 *             hoerer til: `meta['category']` (streng eller liste) - eller
	 *             `meta['feed_category']`, som Pro 0.1.0 allerede saetter, og
	 *             som en kunde med et udloebet abonnement ikke kan opdatere vaek.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @param int                 $event_id   Den begivenhed, der blev spurgt om, eller 0.
	 * @param string              $category   Den kategori, der blev spurgt om, eller ''.
	 * @param bool                $own        Kom den fra `core()` selv?
	 * @return bool
	 */
	private static function belongs( Belltime_Occurrence $occurrence, int $event_id, string $category, bool $own ): bool {
		if ( $event_id > 0 && $occurrence->event_id !== $event_id ) {
			return false;
		}
		if ( '' === $category || $own ) {
			return true;
		}
		foreach ( array( 'category', 'feed_category' ) as $key ) {
			if ( ! isset( $occurrence->meta[ $key ] ) ) {
				continue;
			}
			if ( in_array( $category, array_map( 'strval', (array) $occurrence->meta[ $key ] ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Én bestemt forekomst af en serie - dér, hvor den er NU. Fund 10.
	 *
	 * Adressen baerer RECURRENCE-ID'et, altsaa den OPRINDELIGE tid. Er
	 * forekomsten flyttet, ligger den et andet sted, saa der spoerges foerst
	 * omkring den oprindelige tid og - hvis den ikke er dér - omkring den tid,
	 * undtagelsen har flyttet den til. Begge veje gaar gennem `find()`, saa
	 * undtagelser, aflysninger og snaevringen gaelder praecis som alle andre
	 * steder, ogsaa for en forekomst i fortiden.
	 *
	 * @param Belltime_Event $event         Serien.
	 * @param string         $recurrence_id 'Y-m-d H:i:s', lokal tid i seriens zone.
	 * @return Belltime_Occurrence|null Null, hvis serien ikke har den forekomst.
	 */
	public static function find_occurrence( Belltime_Event $event, string $recurrence_id ): ?Belltime_Occurrence {
		if ( '' === $event->rrule || 19 !== strlen( $recurrence_id ) ) {
			return null;
		}

		$starts = array( $recurrence_id );
		$mine   = self::exceptions( array( $event->post_id ) );
		if ( isset( $mine[ $event->post_id ][ $recurrence_id ] ) ) {
			$starts[] = $mine[ $event->post_id ][ $recurrence_id ]->start_local;
		}

		foreach ( array_unique( $starts ) as $local ) {
			$moment = Belltime_Timezone::local( $local, $event->timezone );
			$found  = self::find(
				array(
					'from'              => Belltime_Timezone::utc_string( $moment ),
					'to'                => Belltime_Timezone::utc_string( $moment->add( new DateInterval( 'P1D' ) ) ),
					'event_id'          => $event->post_id,
					'include_cancelled' => true,
					'limit'             => BELLTIME_OCCURRENCE_LIMIT,
				)
			);
			foreach ( $found['occurrences'] as $occurrence ) {
				if ( $occurrence->recurrence_id === $recurrence_id ) {
					return $occurrence;
				}
			}
		}
		return null;
	}

	/**
	 * Frembringer reglen faktisk den her forekomst? Fund 1.
	 *
	 * Samme spoergsmaal og samme svar som `Belltime_Meta_Box::series_generates()`
	 * i admin, og det er med vilje: boksen siger om en undtagelse, reglen ikke
	 * laengere frembringer, at den "is doing nothing". Den saetning er kun
	 * sand, hvis visningen spoerger PRAECIS som boksen. Metoden bor her, fordi
	 * frontenden ikke indlaeser admin-filerne.
	 *
	 * EXDATE og RDATE udelades - som i boksen: spoergsmaalet er, om SERIEN har
	 * datoen, ikke om den ogsaa er trukket fra bagefter.
	 *
	 * @param Belltime_Event $event Serien.
	 * @param string         $rid   RECURRENCE-ID, 'Y-m-d H:i:s'.
	 * @return bool
	 */
	public static function series_generates( Belltime_Event $event, string $rid ): bool {
		if ( '' === $event->rrule || 19 !== strlen( $rid ) ) {
			return false;
		}
		$moment = Belltime_Timezone::local( $rid, $event->timezone );
		if ( $moment->format( Belltime_Timezone::FORMAT ) !== $rid ) {
			// Et klokkeslaet, der ikke findes i zonen - timen, der springes
			// over om foraaret. Saa kan noeglen aldrig matche.
			return false;
		}

		$expanded = Belltime_RRule::expand(
			$event->start(),
			$event->rrule,
			array(),
			array(),
			$moment,
			$moment,
			BELLTIME_EXPAND_LIMIT
		);
		foreach ( $expanded['starts'] as $one ) {
			if ( $one->format( Belltime_Timezone::FORMAT ) === $rid ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Et vindue paa N dage, relativt til `now`.
	 *
	 * @param int                    $days   Antal dage frem.
	 * @param DateTimeImmutable|null $anchor Startpunkt. `null` = nu.
	 * @return array{from:string,to:string,now:string}
	 */
	public static function window( int $days, ?DateTimeImmutable $anchor = null ): array {
		$now  = ( null === $anchor ) ? new DateTimeImmutable( 'now', Belltime_Timezone::zone( 'UTC' ) ) : $anchor;
		$days = max( 1, min( $days, self::MAX_SPAN_DAYS ) );

		// Kornet. Se `CACHE_GRAIN_MINUTES`: uden det er noeglen ny hvert sekund.
		$minute = (int) $now->format( 'i' );
		$from   = $now->setTime(
			(int) $now->format( 'H' ),
			intdiv( $minute, self::CACHE_GRAIN_MINUTES ) * self::CACHE_GRAIN_MINUTES,
			0
		);

		return array(
			'from' => $from->format( Belltime_Timezone::FORMAT ),
			'to'   => $from->add( new DateInterval( 'P' . $days . 'D' ) )->format( Belltime_Timezone::FORMAT ),
			// Det SANDE nu. Indgaar aldrig i en noegle - kun i `not_before`.
			'now'  => $now->format( Belltime_Timezone::FORMAT ),
		);
	}

	/**
	 * Vinduet for én kalendermaaned, i sitets tidszone, som UTC.
	 *
	 * @param string $month 'YYYY-MM'.
	 * @return array{from:string,to:string}
	 */
	public static function month_window( string $month ): array {
		$zone = Belltime_Timezone::zone( Belltime_Event::default_timezone() );
		$first = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $month . '-01 00:00:00', $zone );
		if ( false === $first ) {
			$first = new DateTimeImmutable( 'first day of this month 00:00:00', $zone );
		}
		// Gitteret viser dagene fra nabomaanederne med, saa vinduet er bredere
		// end maaneden. En uge til hver side daekker rigeligt.
		return array(
			'from' => Belltime_Timezone::utc_string( $first->sub( new DateInterval( 'P7D' ) ) ),
			'to'   => Belltime_Timezone::utc_string( $first->add( new DateInterval( 'P1M' ) )->add( new DateInterval( 'P7D' ) ) ),
		);
	}

	// -----------------------------------------------------------------

	/**
	 * Vores egne poster, udfoldet. Det er den del, der caches.
	 *
	 * @param array  $window   'from'/'to'.
	 * @param string $category Term-slug eller ''.
	 * @param int    $event_id Kun én begivenhed, eller 0 for alle.
	 * @return array{occurrences:Belltime_Occurrence[],truncated:bool,unsupported:string[]}
	 */
	private static function core( array $window, string $category, int $event_id = 0 ): array {
		$key    = Belltime_Cache::key( 'occ', array( $window['from'], $window['to'], $category, $event_id ) );
		$cached = Belltime_Cache::get( $key );
		if ( is_array( $cached ) && isset( $cached['occurrences'] ) && is_array( $cached['occurrences'] ) ) {
			$rows = array();
			foreach ( $cached['occurrences'] as $row ) {
				if ( is_array( $row ) ) {
					$rows[] = Belltime_Occurrence::from_array( $row );
				}
			}
			return array(
				'occurrences' => $rows,
				'truncated'   => ! empty( $cached['truncated'] ),
				'unsupported' => isset( $cached['unsupported'] ) && is_array( $cached['unsupported'] ) ? $cached['unsupported'] : array(),
			);
		}

		$from = Belltime_Timezone::from_utc_string( $window['from'] );
		$to   = Belltime_Timezone::from_utc_string( $window['to'] );

		$query_args = array(
			'post_type'              => BELLTIME_POST_TYPE,
			'post_status'            => 'publish',
			/*
			 * ADGANGSKODEBESKYTTEDE BEGIVENHEDER TAGES UD I FORESPOERGSLEN -
			 * ikke i loekken bagefter.
			 *
			 * Her stod foer et `post_password_required()`-tjek nede i loekken
			 * (se noten dér). Det var rigtigt tænkt og forkert placeret:
			 * `core()`s resultat skrives som en SITE-GLOBAL transient, og
			 * noeglen ovenfor er bygget af vinduet, kategorien og event_id -
			 * den ved intet om den besoegende eller hans `wp-postpass_`-cookie.
			 *
			 * Konsekvensen gik begge veje. Primede en besoegende MED koden
			 * cachen, stod den beskyttede begivenheds titel, sted og arrangoer
			 * i listen, i gitteret og i det offentlige ICS-feed for ALLE i op
			 * til et kvarter. Primede en anonym den foerst, kunne den, der HAVDE
			 * koden, ikke se sin egen begivenhed.
			 *
			 * `has_password => false` loeser begge dele ét sted: posten naar
			 * aldrig ind i det, der caches. Prisen er, at den, der kender
			 * koden, heller ikke ser begivenheden i kalenderen - kun paa dens
			 * egen side. Det er den rigtige pris: en kode paa en begivenhed
			 * betyder som regel, at det er HVOR og HVORNAAR, der ikke maa staa
			 * offentligt, og et tjek, der afhaenger af den enkelte besoegende,
			 * maa aldrig ligge inde i noget, der deles af alle.
			 */
			'has_password'           => false,
			'posts_per_page'         => BELLTIME_QUERY_LIMIT,
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- to indekserede meta-noegler er hele grunden til, at de her findes; alternativet er at udfolde hver serie i PHP.
				'relation'     => 'AND',
				'start_clause' => array(
					'key'     => Belltime_Event::START_UTC,
					'value'   => $window['to'],
					'compare' => '<=',
					'type'    => 'DATETIME',
				),
				'end_clause'   => array(
					'key'     => Belltime_Event::SERIES_END,
					'value'   => $window['from'],
					'compare' => '>=',
					'type'    => 'DATETIME',
				),
			),
			'orderby'                => array( 'start_clause' => 'ASC' ),
		);

		if ( $event_id > 0 ) {
			// Enkeltvisningen og `?event=N`-feedet vil have ÉN begivenhed.
			// Snaevringen hoerer til her og ikke i en `array_filter` bagefter:
			// ellers hentes 300 poster for at bruge én af dem, og loftet kan
			// have kasseret netop den, der blev spurgt om.
			$query_args['p'] = $event_id;
		}

		if ( '' !== $category ) {
			$query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- ét taksonomiopslag paa en registreret taksonomi.
				array(
					'taxonomy' => BELLTIME_TAX_CATEGORY,
					'field'    => 'slug',
					'terms'    => array( $category ),
				),
			);
		}

		$query       = new WP_Query( $query_args );
		$occurrences = array();
		$truncated   = false;
		$unsupported = array();
		$parents     = array();
		$events      = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			/*
			 * D, poleringslisten: EN ADGANGSKODEBESKYTTET BEGIVENHED LAEKKEDE
			 * SIN TITEL OG SIT STED.
			 *
			 * Posten er `publish`, saa den kom med i forespoergslen - og
			 * derfra gik dens SUMMARY og LOCATION lige ud i ICS-feedet og stod
			 * paa listen og i gitteret. Selve indholdet var beskyttet;
			 * overskriften og adressen var ikke. Det er ikke en teoretisk
			 * kant: en kode paa en begivenhed betyder som regel, at det er
			 * HVOR og HVORNAAR, der ikke maa staa offentligt.
			 *
			 * ★ SPAERREN ER FLYTTET OP I FORESPOERGSLEN (`has_password`), fordi
			 * den her loekkes resultat caches i en site-global transient - se
			 * noten ved `$query_args`. Baeltet bliver staaende: en post uden
			 * adgangskode koster ét felt-opslag, og skulle et filter en dag
			 * lade en beskyttet post slippe forbi forespoergslen, stopper den
			 * stadig her i stedet for at gaa i cachen.
			 */
			if ( post_password_required( $post ) ) {
				continue;
			}
			$event                     = Belltime_Event::from_post( $post );
			$events[ $event->post_id ] = $event;
			if ( '' !== $event->rrule ) {
				$parents[] = $event->post_id;
			}
		}

		$exceptions = self::exceptions( $parents );

		foreach ( $events as $event ) {
			$expanded  = $event->occurrences( $from, $to );
			$truncated = $truncated || $expanded['truncated'];
			foreach ( $expanded['unsupported'] as $part ) {
				$unsupported[ $part ] = true;
			}

			$mine      = isset( $exceptions[ $event->post_id ] ) ? $exceptions[ $event->post_id ] : array();
			$generated = array();

			foreach ( $expanded['occurrences'] as $occurrence ) {
				$generated[ $occurrence->recurrence_id ] = true;
				if ( '' !== $occurrence->recurrence_id && isset( $mine[ $occurrence->recurrence_id ] ) ) {
					/*
					 * MINE 1's modstykke: undtagelsen er den ENESTE ting, der
					 * er en post. Her erstatter den forekomsten - serien roeres
					 * ikke. En flytning emitteres nedenfor, paa sin EGEN tid.
					 *
					 * En AFLYSNING emitteres her, paa sin oprindelige tid, med
					 * `status = cancelled`. Visningerne kaster den vaek i
					 * `find()`; feedet beder om den. Se `include_cancelled`.
					 */
					if ( 'cancelled' === $mine[ $occurrence->recurrence_id ]->exception_status ) {
						$occurrence->status = 'cancelled';
						$occurrences[]      = $occurrence;
					}
					continue;
				}
				$occurrences[] = $occurrence;
			}

			/*
			 * FLYTNINGERNE, PAA DERES EGEN TID - OG UAFHAENGIGT AF, HVAD
			 * UDFOLDNINGEN NAAEDE AT GENERERE.
			 *
			 * B2, 01-09-2026: foer stod anvendelsen inde i loekken ovenfor, som
			 * et opslag paa de forekomster, vinduet havde frembragt. En flytning
			 * kunne derfor kun ses i et vindue, der rummede dens GAMLE tid.
			 * Flyttes en aften fra 31. marts til 10. april, genererer
			 * april-vinduet ikke originalen - saa flytningen blev aldrig
			 * anvendt, og aftenen var usynlig i april. Marts-visningen anvendte
			 * den og spandt den paa en april-dato uden for gitteret: usynlig dér
			 * ogsaa. I listen og ICS-feedet, hvor vinduet gaar fra "nu",
			 * forsvandt den helt, saa snart originalen var passeret.
			 *
			 * Undtagelsesposterne er allerede hentet - `exceptions()` henter dem
			 * paa FORAELDEREN og ikke paa vinduet - saa det koster ingen ny
			 * forespoergsel at gaa dem igennem her.
			 */
			foreach ( $mine as $rid => $override ) {
				if ( 'cancelled' === $override->exception_status ) {
					continue;
				}

				/*
				 * FUND 1: EN FORAELDRELOES UNDTAGELSE ER INGENTING.
				 *
				 * B: salsaholdet gik fra tir+tor til man+ons. Admin-boksen
				 * sagde om den gamle fredagsflytning og den omdoebte torsdag
				 * "They are doing nothing" - og listen, gitteret og feedet viste
				 * dem stadig, fordi flytningerne emitteres uafhaengigt af
				 * udfoldningen (B2 ovenfor). Nu spoerges reglen foerst, med
				 * boksens eget spoergsmaal. En aflysning har aldrig haft
				 * problemet: den virker kun paa en forekomst, reglen frembragte.
				 *
				 * Den billige vej foerst: stod forekomsten i vinduets egen
				 * udfoldning, frembringer reglen den. En RDATE taeller ikke med,
				 * fordi boksen heller ikke lader den goere det.
				 */
				$rid  = (string) $rid;
				$fast = isset( $generated[ $rid ] ) && ! in_array( $rid, $event->rdates, true );
				if ( ! $fast && ! self::series_generates( $event, $rid ) ) {
					continue;
				}

				$moved = $override->to_occurrence( $override->start(), $rid );

				// Samme overlapstest, som udfoldningen bruger: en forekomst,
				// der ER I GANG, er med; en, der ligger helt uden for, er ikke.
				if ( $moved->end_utc < $window['from'] || $moved->start_utc > $window['to'] ) {
					continue;
				}

				$moved->event_id  = $event->post_id;
				$moved->permalink = $event->permalink;
				$moved->title     = ( '' !== $override->title ) ? $override->title : $event->title;

				/*
				 * EN FLYTNING AENDRER TIDEN, IKKE BEGIVENHEDEN.
				 *
				 * De fire linjer her er ikke pynt. Undtagelsesposten baerer kun
				 * det, der er FORSKELLIGT - tidspunkt, varighed, titel - saa
				 * uden dem ville en flyttet forekomst tabe baade sit sted, sin
				 * arrangoer og sit link, og den ville miste sit RECURRENCE-ID,
				 * fordi barneposten selv ingen gentagelsesregel har.
				 *
				 * RECURRENCE-ID'et er identiteten: det peger paa den
				 * OPRINDELIGE starttid og aendrer sig ALDRIG, naar forekomsten
				 * flyttes. Det er den, en abonnents kalender genkender igen - og
				 * derfor dannes UID'et af SERIENS post og det oprindelige id,
				 * ikke af barneposten, der hverken har regel eller id.
				 */
				$moved->recurrence_id = (string) $rid;
				$moved->uid           = Belltime_Event::uid( $event->post_id, (string) $rid );
				$moved->meta          = Belltime_Extensions::occurrence_meta(
					array(
						'location'  => $event->location,
						'organizer' => $event->organizer,
						'url'       => $event->link,
					),
					$moved
				);

				$moved->is_exception = true;
				$occurrences[]       = $moved;
			}
		}

		$payload = array(
			'occurrences' => array_map(
				static function ( Belltime_Occurrence $o ) {
					return $o->to_array();
				},
				$occurrences
			),
			'truncated'   => $truncated,
			'unsupported' => array_keys( $unsupported ),
		);
		Belltime_Cache::set( $key, $payload );

		return array(
			'occurrences' => $occurrences,
			'truncated'   => $truncated,
			'unsupported' => array_keys( $unsupported ),
		);
	}

	/**
	 * Undtagelsesposterne for en raekke serier.
	 *
	 * @param int[] $parents Post-ID'er paa serierne.
	 * @return array<int,array<string,Belltime_Event>>
	 */
	public static function exceptions( array $parents ): array {
		if ( empty( $parents ) ) {
			return array();
		}
		$query = new WP_Query(
			array(
				'post_type'              => BELLTIME_POST_TYPE,
				'post_status'            => BELLTIME_EXCEPTION_STATUS,
				'post_parent__in'        => array_map( 'intval', $parents ),
				'posts_per_page'         => BELLTIME_QUERY_LIMIT,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
			)
		);

		$out = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$exception = Belltime_Event::from_post( $post );
			if ( '' === $exception->recurrence_id ) {
				continue;
			}
			$out[ (int) $post->post_parent ][ $exception->recurrence_id ] = $exception;
		}
		return $out;
	}

	/**
	 * Hold vinduet inden for noget, en database kan svare paa.
	 *
	 * @param array $window 'from'/'to'.
	 * @return array{from:string,to:string}
	 */
	private static function clamp( array $window ): array {
		$from = isset( $window['from'] ) ? (string) $window['from'] : '';
		$to   = isset( $window['to'] ) ? (string) $window['to'] : '';

		$start = Belltime_Timezone::from_utc_string( $from );
		$end   = Belltime_Timezone::from_utc_string( $to );
		if ( $end <= $start ) {
			$end = $start->add( new DateInterval( 'P1D' ) );
		}
		$max = $start->add( new DateInterval( 'P' . self::MAX_SPAN_DAYS . 'D' ) );
		if ( $end > $max ) {
			$end = $max;
		}
		return array(
			'from' => $start->format( Belltime_Timezone::FORMAT ),
			'to'   => $end->format( Belltime_Timezone::FORMAT ),
		);
	}
}
