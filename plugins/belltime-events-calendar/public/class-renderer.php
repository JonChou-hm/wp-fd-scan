<?php
/**
 * Liste- og maanedsvisning.
 *
 * PLAN.md §3 regel 3: ALT HTML DANNES HER OG RETURNERES SOM STRENG. Blokke og
 * shortcodes returnerer, de skriver ikke ud. Der er ikke ét `echo` i filen.
 *
 * PLAN.md §3 regel 2, sidste punkt: en render-callback, der kaster, skal vise
 * en TOM blok - aldrig braekke siden. Beskeden gaar til admin, ikke til den
 * besoegende. `try` ligger i `render()`.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Visningen.
 */
final class Belltime_Renderer {

	/**
	 * Hvor mange kommende datoer enkeltvisningen viser af en serie. C5.
	 *
	 * Tallet er ogsaa antallet af Events i sidens JSON-LD (C1). Én dato er
	 * for lidt til at planlaegge efter, og tredive er en liste, ingen laeser.
	 */
	const SERIES_DATES = 6;

	/**
	 * Loft paa, hvor mange dage én forekomst maa spaende over i gitteret. C4.
	 *
	 * Gitteret viser ~42 dage, saa alt derover er celler, ingen laeser - og
	 * loftet er der for at en misdannet varighed ikke kan fylde spand-arrayet
	 * med aartier.
	 */
	const SPAN_DAYS_MAX = 400;

	/**
	 * Standardattributter. Delt af blokken og shortcoden, saa de to ikke kan
	 * komme til at opfoere sig forskelligt.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'view'     => (string) Belltime_Plugin::setting( 'default_view', 'list' ),
			'limit'    => (int) Belltime_Plugin::setting( 'list_limit', 10 ),
			'days'     => (int) Belltime_Plugin::setting( 'horizon_days', BELLTIME_HORIZON_DAYS ),
			'category' => '',
			'month'    => '',
		);
	}

	/**
	 * Tegn kalenderen.
	 *
	 * @param array<string,mixed> $atts Attributter.
	 * @return string HTML.
	 */
	public static function render( array $atts ): string {
		try {
			$atts = array_merge( self::defaults(), $atts );
			wp_enqueue_style( 'belltime-events' );

			$views = Belltime_Extensions::views(
				array(
					'list'  => __( 'List', 'belltime-events-calendar' ),
					'month' => __( 'Month', 'belltime-events-calendar' ),
				)
			);
			$view = (string) $atts['view'];
			if ( ! isset( $views[ $view ] ) ) {
				$view = 'list';
			}

			if ( 'month' === $view ) {
				return self::month( $atts );
			}
			return self::listing( $atts );
		} catch ( \Throwable $e ) {
			// En tom blok. Aldrig en braekket side.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- kun under WP_DEBUG.
				error_log( 'Belltime Events Calendar (render): ' . $e->getMessage() );
			}
			return '';
		}
	}

	/**
	 * Listevisning.
	 *
	 * @param array<string,mixed> $atts Attributter.
	 * @return string
	 */
	private static function listing( array $atts ): string {
		$window = Belltime_Query::window( (int) $atts['days'] );
		$found  = Belltime_Query::find(
			array(
				'from'           => $window['from'],
				'to'             => $window['to'],
				// Vinduet begynder paa kvarteret, saa cache-noeglen kan ramme;
				// det SANDE nu holder listen fri for det, der lige er slut. B4.
				'not_before'     => $window['now'],
				'limit'          => (int) $atts['limit'],
				'category'       => (string) $atts['category'],
				// Fund 9: en aflyst aften vises som aflyst og tager ingen plads.
				'mark_cancelled' => true,
			)
		);

		$html = '<div class="belltime-calendar belltime-view-list">';

		if ( empty( $found['occurrences'] ) ) {
			$html .= '<p class="belltime-empty">' . esc_html__( 'No upcoming events.', 'belltime-events-calendar' ) . '</p>';
			$html .= self::diagnostics( $found );
			return $html . '</div>';
		}

		$html .= '<ul class="belltime-list">';
		foreach ( $found['occurrences'] as $occurrence ) {
			$html .= self::item( $occurrence );
		}
		$html .= '</ul>';
		$html .= self::subscribe_link();
		$html .= self::diagnostics( $found );

		return $html . '</div>';
	}

	/**
	 * Maanedsgitter.
	 *
	 * @param array<string,mixed> $atts Attributter.
	 * @return string
	 */
	private static function month( array $atts ): string {
		$month = self::requested_month( (string) $atts['month'] );
		$zone  = Belltime_Timezone::zone( Belltime_Event::default_timezone() );

		$first = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $month . '-01 00:00:00', $zone );
		if ( false === $first ) {
			$first = new DateTimeImmutable( 'first day of this month 00:00:00', $zone );
			$month = $first->format( 'Y-m' );
		}

		$window = Belltime_Query::month_window( $month );
		$found  = Belltime_Query::find(
			array(
				'from'           => $window['from'],
				'to'             => $window['to'],
				'limit'          => BELLTIME_OCCURRENCE_LIMIT,
				'category'       => (string) $atts['category'],
				'mark_cancelled' => true,
			)
		);

		/*
		 * FOREKOMSTERNE LAEGGES I SPANDE PER BEGIVENHEDENS EGEN LOKALE DATO,
		 * saa gitteret kun skal slaa op og ikke lede.
		 *
		 * B10, 01-09-2026: spanden blev valgt efter starten i SITETS tidszone,
		 * mens chippen viste vaegurstiden i BEGIVENHEDENS. Parret var ikke
		 * sandt i nogen referenceramme: et site i Koebenhavn og en begivenhed i
		 * New York den 1. september kl. 20:00 stod paa den 2. september med
		 * teksten "20:00". Det rammer netop dem, per-begivenhed-tidszoner er
		 * bygget til.
		 *
		 * Listevisningen er facit - den viser dato OG klokkeslaet i
		 * begivenhedens egen zone og saetter zonens navn paa, naar den ikke er
		 * sitets (`range()`). Gitteret goer nu det samme.
		 */
		$buckets  = array();
		$in_month = false;
		foreach ( $found['occurrences'] as $occurrence ) {
			/*
			 * C4: EN FLERDAGES BEGIVENHED STAAR PAA ALLE SINE DAGE.
			 *
			 * Foer blev der kun spandet paa STARTDATOEN, saa en tredages
			 * konference var usynlig paa dag to og tre - og "conference
			 * organisers" er en navngiven maalgruppe i readme'en. Fra dag to
			 * er chippen en FORTSAETTELSE: den gentager ikke et starttidspunkt,
			 * der ikke gaelder den dag.
			 */
			foreach ( self::local_dates( $occurrence ) as $index => $ymd ) {
				$buckets[ $ymd ][] = array( $occurrence, $index > 0 );
				$in_month          = $in_month || ( substr( $ymd, 0, 7 ) === $month );
			}
		}

		$start_of_week = (int) get_option( 'start_of_week', 1 );
		$lead          = ( (int) $first->format( 'w' ) - $start_of_week + 7 ) % 7;
		$cursor        = $first->sub( new DateInterval( 'P' . $lead . 'D' ) );
		$today         = ( new DateTimeImmutable( 'now', $zone ) )->format( 'Y-m-d' );

		$html  = '<div class="belltime-calendar belltime-view-month">';
		$html .= self::month_nav( $month, $first );
		/*
		 * D: TABELLEN HAVDE INTET NAVN.
		 *
		 * Et maanedsgitter ER en datatabel, og en skaermlaeser laeser
		 * tabellers navne op, naar brugeren springer mellem dem. Vores hed
		 * ingenting - maaneden stod kun i navigationen ovenfor, som en
		 * `<span>` uden nogen forbindelse til gitteret.
		 *
		 * `<caption>` er HTML's eget svar paa det. Den skjules for oejet,
		 * fordi maaneden allerede staar synligt i navigationen; at skrive den
		 * to gange ville vaere stoej for alle andre end skaermlaeseren.
		 */
		$html .= '<div class="belltime-scroll"><table class="belltime-month">'
			. '<caption class="belltime-visually-hidden">' . esc_html( self::month_label( $first ) ) . '</caption>'
			. '<thead><tr>';

		for ( $i = 0; $i < 7; $i++ ) {
			$day   = ( $start_of_week + $i ) % 7;
			$html .= '<th scope="col"><abbr title="' . esc_attr( self::weekday_name( $day, false ) ) . '">'
				. esc_html( self::weekday_name( $day, true ) ) . '</abbr></th>';
		}
		$html .= '</tr></thead><tbody>';

		for ( $week = 0; $week < 6; $week++ ) {
			$html .= '<tr>';
			for ( $i = 0; $i < 7; $i++ ) {
				$ymd     = $cursor->format( 'Y-m-d' );
				$outside = $cursor->format( 'Y-m' ) !== $month;
				$classes = 'belltime-day';
				if ( $outside ) {
					$classes .= ' belltime-day-outside';
				}
				if ( $ymd === $today ) {
					/*
					 * D: "I DAG" ER SERVERENS DAG, DA SIDEN BLEV BYGGET.
					 *
					 * Bag en fuld sidecache serveres den samme HTML til alle,
					 * til den udloeber - saa en side bygget i gaar markerer
					 * gaarsdagen. Det er en BESLUTNING at lade den staa saadan,
					 * ikke et overset tilfaelde:
					 *
					 * Frontenden har NUL JavaScript, og det er netop derfor,
					 * kalenderen virker inde i caches, i AMP-agtig udskrift og
					 * under en stram CSP uden saerregler. En markering af én
					 * celle er ikke den pris vaerd.
					 *
					 * Alt andet i visningen er egenskaber ved begivenhederne
					 * selv - datoer, klokkeslaet, raekkefoelge - og de er
					 * rigtige uanset hvornaar siden blev bygget. Kun det her
					 * ene afhaenger af det, og det staar i readme'ens FAQ, saa
					 * den, der ser det, kan finde ud af hvorfor.
					 */
					$classes .= ' belltime-day-today';
				}
				if ( ! empty( $buckets[ $ymd ] ) ) {
					// Fund 3: listeformen viser kun de dage, der har noget.
					$classes .= ' belltime-day-events';
				}

				$html .= '<td class="' . esc_attr( $classes ) . '">';
				$html .= '<span class="belltime-daynum">' . esc_html( $cursor->format( 'j' ) ) . '</span>';

				/*
				 * FUND 3: DAGENS NAVN, TIL DEN SMALLE FORM.
				 *
				 * I gitteret siger kolonnen ugedagen og cellen tallet. Naar
				 * maaneden er for smal til syv kolonner og bliver en liste
				 * over dage med begivenheder (stilarkets container query), er
				 * der ingen kolonne - saa staar "Friday 18 September" her.
				 * Stilarket skjuler den i gitteret og tallet i listen, saa en
				 * skaermlaeser aldrig faar begge.
				 */
				$html .= '<span class="belltime-daylabel">' . esc_html(
					(string) wp_date(
						/* translators: Date format for a day heading when the month view is shown as a list on a narrow screen. See https://www.php.net/manual/datetime.format.php */
						__( 'l j F', 'belltime-events-calendar' ),
						(int) $cursor->getTimestamp(),
						$zone
					)
				) . '</span>';
				if ( ! empty( $buckets[ $ymd ] ) ) {
					$html .= '<ul class="belltime-daylist">';
					foreach ( $buckets[ $ymd ] as $entry ) {
						$html .= '<li>' . self::chip( $entry[0], $entry[1] ) . '</li>';
					}
					$html .= '</ul>';
				}
				$html .= '</td>';

				$cursor = $cursor->add( new DateInterval( 'P1D' ) );
			}
			$html .= '</tr>';
			if ( $cursor->format( 'Y-m' ) !== $month && $cursor > $first ) {
				break;
			}
		}

		$html .= '</tbody></table></div>';
		if ( ! $in_month ) {
			// Fund 3: i gitteret siger de tomme celler det selv. I listeformen
			// ville der ellers staa ingenting under maanedens navn.
			$html .= '<p class="belltime-month-empty">' . esc_html__( 'No events this month.', 'belltime-events-calendar' ) . '</p>';
		}
		$html .= self::subscribe_link();
		$html .= self::diagnostics( $found );

		return $html . '</div>';
	}

	/**
	 * ARKIVET: kommende foerst, afholdte vaek. C3.
	 *
	 * Rettelsen bruger IKKE en meta-sortering, og det er med vilje. De afledte
	 * vaerdier er `start_utc` (seriens FOERSTE forekomst) og `series_end_utc` -
	 * ingen af dem er "naeste forekomst". En ugentlig serie fra 2020 ville med
	 * en `start_utc`-sortering staa oeverst i morgen ogsaa.
	 *
	 * I stedet spoerges der gennem `Belltime_Query::find()`, som allerede
	 * udfolder, anvender undtagelser og sorterer paa det FAKTISKE tidspunkt -
	 * og resultatet bliver til et `post__in` i den raekkefoelge. Saa er
	 * arkivets orden den samme som listevisningens, undtagelserne gaelder
	 * ogsaa her, og pagineringen virker, fordi det stadig er WordPress' egen
	 * forespoergsel, der koerer.
	 *
	 * @param mixed $query Forespoergslen, som WordPress leverer den - tjekkes nedenfor.
	 * @return void
	 */
	public static function archive_query( $query ): void {
		if ( is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}
		if ( ! $query->is_post_type_archive( BELLTIME_POST_TYPE ) ) {
			return;
		}

		try {
			$window = Belltime_Query::window( (int) Belltime_Plugin::setting( 'horizon_days', BELLTIME_HORIZON_DAYS ) );
			$found  = Belltime_Query::find(
				array(
					'from'       => $window['from'],
					'to'         => $window['to'],
					'not_before' => $window['now'],
					'limit'      => BELLTIME_OCCURRENCE_LIMIT,
				)
			);

			// Én begivenhed kan have mange forekomster i vinduet; arkivet
			// lister BEGIVENHEDER. Foerste forekomst bestemmer pladsen.
			$ids = array();
			foreach ( $found['occurrences'] as $occurrence ) {
				if ( $occurrence->event_id > 0 && ! isset( $ids[ $occurrence->event_id ] ) ) {
					$ids[ $occurrence->event_id ] = true;
				}
			}
			$ids = array_keys( $ids );

			/*
			 * Et TOMT `post__in` ignoreres af WP_Query, og saa ville arkivet
			 * vise alt - altsaa praecis den fejl, rettelsen handler om, kun
			 * vaerre. `array( 0 )` er den eneste form, der betyder "ingenting".
			 */
			$query->set( 'post__in', ! empty( $ids ) ? $ids : array( 0 ) );
			$query->set( 'orderby', 'post__in' );
			$query->set( 'ignore_sticky_posts', true );
		} catch ( \Throwable $e ) {
			// Et arkiv i forkert raekkefoelge er bedre end et braekket site.
			// PLAN.md §3 regel 2.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- kun under WP_DEBUG.
				error_log( 'Belltime Events Calendar (archive): ' . $e->getMessage() );
			}
		}
	}

	/**
	 * ARKIVET: hvornaar begivenheden er. C3.
	 *
	 * Kortene var tomme for tid - et arkiv over begivenheder uden datoer er en
	 * liste af titler. Linjen er den SAMME, listevisningen og enkeltvisningen
	 * bruger (`range()`), saa de tre ikke kan komme til at sige hver sit.
	 *
	 * @param string $excerpt Uddraget.
	 * @return string
	 */
	public static function archive_excerpt( string $excerpt ): string {
		// Ikke `in_the_loop()`: bloktemaernes Post Template-blok koerer sin
		// egen WP_Query, saa den globale loekke-markoer saettes aldrig dér.
		// Posttypen tjekkes i stedet lige nedenfor - det er den, der taeller.
		if ( is_admin() || ! is_post_type_archive( BELLTIME_POST_TYPE ) ) {
			return $excerpt;
		}
		try {
			$post = get_post();
			if ( ! $post instanceof WP_Post || BELLTIME_POST_TYPE !== $post->post_type ) {
				return $excerpt;
			}
			wp_enqueue_style( 'belltime-events' );

			return self::archive_card( $post ) . $excerpt;
		} catch ( \Throwable $e ) {
			return $excerpt;
		}
	}

	/**
	 * ARKIVKORTETS tid og sted, som HTML. Delt af uddraget og indholdet.
	 *
	 * @param WP_Post $post Begivenheden.
	 * @return string
	 */
	private static function archive_card( WP_Post $post ): string {
		$event = Belltime_Event::from_post( $post );
		$next  = self::next_occurrence( self::upcoming_occurrences( $event, 1 ) );

		$html = '<p class="belltime-archive-when">' . self::when_html( $next, 'belltime-archive-time' ) . '</p>';

		$location = isset( $next->meta['location'] ) ? (string) $next->meta['location'] : '';
		if ( '' !== $location ) {
			$html .= '<p class="belltime-archive-where">' . esc_html( $location ) . '</p>';
		}
		return $html;
	}

	/**
	 * ARKIVET I ET BLOKTEMA: tid og sted over INDHOLDET. Fund 2.
	 *
	 * A, B og C: Twenty Twenty-Five's arkiv er `core/post-content` +
	 * `core/post-date`. Uddraget bliver aldrig bedt om, saa `archive_excerpt()`
	 * koerte aldrig, og kortet stod uden tid og sted - med udgivelsesdatoen
	 * nedenunder, som om den var begivenhedens.
	 *
	 * IKKE MENS UDDRAGET DANNES. `wp_trim_excerpt()` laaner `the_content` for
	 * at lave et automatisk uddrag, og et tema, der viser uddraget, faar det
	 * fra `archive_excerpt()`. Uden vagten stod tiden der to gange - én gang
	 * som ren tekst inde i uddraget.
	 *
	 * @param string $content Indholdet.
	 * @return string
	 */
	private static function archive_content( string $content ): string {
		if ( is_admin() || doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}
		try {
			$post = get_post();
			if ( ! $post instanceof WP_Post || BELLTIME_POST_TYPE !== $post->post_type ) {
				return $content;
			}
			wp_enqueue_style( 'belltime-events' );
			return self::archive_card( $post ) . $content;
		} catch ( \Throwable $e ) {
			return $content;
		}
	}

	/**
	 * `get_the_date` for en begivenhed: BEGIVENHEDENS dato. Fund 2.
	 *
	 * HVORFOR FILTERET OG IKKE `render_block_core/post-date`. Temaets dato er
	 * udgivelsesdatoen, og den stod under en koncert, som om det var dens dato
	 * - i Twenty Twenty-Five's arkiv, paa enkeltsiden og i "More posts". Et
	 * blokfilter ville kun rette bloktemaer; et klassisk tema kalder
	 * `the_date()` og `get_the_date()` direkte. Begge veje ender i det her
	 * filter - ogsaa post-date-blokken, der siden WordPress 6.9 laeser datoen
	 * gennem `core/post-data`-bindingen, som kalder `get_the_date( 'c' )`.
	 *
	 * AFGRAENSNINGEN. Kun vores indholdstype, kun paa frontenden: ikke i admin
	 * (listen over begivenheder skal vise, hvornaar de blev udgivet), ikke i et
	 * feed og ikke i REST. RSS, Atom og sitemaps laeser alligevel
	 * `get_post_time()`/`post_modified_gmt` og ikke det her filter. Kan
	 * begivenheden ikke laeses, staar WordPress' egen dato - aldrig en tom.
	 *
	 * @param mixed        $the_date Datoen, som WordPress formaterede den.
	 * @param string       $format   Formatet, temaet bad om ('' = sitets).
	 * @param WP_Post|null $post     Posten.
	 * @return mixed
	 */
	public static function event_date( $the_date, $format = '', $post = null ) {
		return self::event_moment( $the_date, (string) $format, $post, 'date_format' );
	}

	/**
	 * `get_the_time` for en begivenhed: BEGIVENHEDENS klokkeslaet. Fund 2.
	 *
	 * @param mixed        $the_time Tiden, som WordPress formaterede den.
	 * @param string       $format   Formatet ('' = sitets).
	 * @param WP_Post|null $post     Posten.
	 * @return mixed
	 */
	public static function event_time( $the_time, $format = '', $post = null ) {
		return self::event_moment( $the_time, (string) $format, $post, 'time_format' );
	}

	/**
	 * Faelles for de to. Se `event_date()`.
	 *
	 * @param mixed        $fallback WordPress' egen vaerdi.
	 * @param string       $format   Formatet.
	 * @param WP_Post|null $post     Posten.
	 * @param string       $option   'date_format' eller 'time_format'.
	 * @return mixed
	 */
	private static function event_moment( $fallback, string $format, $post, string $option ) {
		// FOERSTE LINJE: alt andet end en begivenhed gaar lige igennem.
		if ( ! $post instanceof WP_Post || BELLTIME_POST_TYPE !== $post->post_type ) {
			return $fallback;
		}
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $fallback;
		}
		try {
			static $seen = array();

			$id = (int) $post->ID;
			if ( ! isset( $seen[ $id ] ) ) {
				// Ét opslag per begivenhed per sidevisning: et tema beder ofte
				// om datoen to gange ('c' til attributten, sitets til teksten).
				$seen[ $id ] = self::next_occurrence( self::upcoming_occurrences( Belltime_Event::from_post( $post ), 1 ) );
			}
			$next = $seen[ $id ];

			$format = ( '' !== $format ) ? $format : (string) get_option( $option, 'date_format' === $option ? 'j F Y' : 'H:i' );
			$stamp  = (int) Belltime_Timezone::from_utc_string( $next->start_utc )->getTimestamp();
			// `get_post_time()` laeser 'U' og 'G' som et Unix-tidsstempel.
			if ( 'U' === $format || 'G' === $format ) {
				return (string) $stamp;
			}
			return (string) wp_date( $format, $stamp, Belltime_Timezone::zone( $next->timezone ) );
		} catch ( \Throwable $e ) {
			return $fallback;
		}
	}

	/**
	 * Enkeltvisningen: tid, sted og arrangoer over indholdet.
	 *
	 * @param string $content Indholdet.
	 * @return string
	 */
	public static function single_event_content( string $content ): string {
		// Fund 2: samme filter tegner arkivkortets tid i et bloktema.
		if ( is_post_type_archive( BELLTIME_POST_TYPE ) ) {
			return self::archive_content( $content );
		}
		if ( ! is_singular( BELLTIME_POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		try {
			$post = get_post();
			if ( ! $post instanceof WP_Post ) {
				return $content;
			}
			wp_enqueue_style( 'belltime-events' );

			$event    = Belltime_Event::from_post( $post );
			$upcoming = self::upcoming_occurrences( $event, self::SERIES_DATES );

			/*
			 * FUND 10: DEN FOREKOMST, DER BLEV KLIKKET PAA.
			 *
			 * C: alle Blues Jam-chips pegede paa samme side, og siden viste
			 * "15 September" stort og lagde den 15. i Google-knappen - ogsaa
			 * for den, der klikkede paa den 29. Adressen baerer nu forekomstens
			 * RECURRENCE-ID, og findes den forekomst i serien, er DEN sidens
			 * overskrift og den, knapperne laegger i kalenderen. Ellers den
			 * naeste, som foer.
			 */
			$selected = self::requested_occurrence( $event );
			$next     = ( null !== $selected ) ? $selected : self::next_occurrence( $upcoming );

			$html  = '<div class="belltime-single">';
			$html .= '<p class="belltime-single-when' . ( $next->is_cancelled() ? ' belltime-is-cancelled' : '' ) . '">' . self::when_html( $next, 'belltime-single-time' );
			$html .= self::status_label( $next ) . '</p>';

			// En forekomst med sit eget navn ("Salsa: guest teacher") siger det.
			if ( '' !== $next->title && $next->title !== $event->title ) {
				$html .= '<p class="belltime-single-title">' . esc_html( $next->title ) . '</p>';
			}

			$location = isset( $next->meta['location'] ) ? (string) $next->meta['location'] : '';
			if ( '' !== $location ) {
				$html .= '<p class="belltime-single-where">' . esc_html( $location ) . '</p>';
			}
			$organizer = isset( $next->meta['organizer'] ) ? (string) $next->meta['organizer'] : '';
			if ( '' !== $organizer ) {
				$html .= '<p class="belltime-single-who">' . esc_html( $organizer ) . '</p>';
			}
			// En aflyst aften har intet at booke og intet at laegge i en kalender.
			if ( ! $next->is_cancelled() ) {
				$button = self::link_button( $next );
				if ( '' !== $button ) {
					$html .= '<p class="belltime-single-link">' . $button . '</p>';
				}
				$html .= self::add_to_calendar( $next );
			}
			$html .= self::series_dates( $upcoming, $next );

			/*
			 * "Download .ics" giver nu DEN aften, siden viser (fund 10). Hele
			 * serien - som den knap gav foer - findes stadig, og nu som et
			 * abonnement, der foelger med, naar en aften aflyses (fund 7).
			 */
			if ( '' !== $event->rrule && Belltime_Plugin::setting( 'ics_enabled', 1 ) ) {
				$html .= '<p class="belltime-subscribe belltime-series-subscribe"><a class="belltime-subscribe-webcal" href="' . esc_url( Belltime_ICS_Writer::subscribe_url( $event->post_id ) ) . '">'
					. esc_html__( 'Subscribe to all dates', 'belltime-events-calendar' ) . '</a></p>';
			}
			$html .= '</div>';

			/*
			 * Strukturerede data for de kommende - og den valgte, hvis den ikke
			 * er blandt dem. `SERIES_DATES` er stadig antallet af Events (C1):
			 * en aflyst aften i raekken er ét af dem og siger `EventCancelled`
			 * (fund 9), saa en soegemaskine fjerner den i stedet for at vise den.
			 */
			$ld = array_slice( $upcoming, 0, self::SERIES_DATES );
			if ( null !== $selected && ! self::contains( $upcoming, $selected ) ) {
				array_unshift( $ld, $selected );
			}

			return $html . self::json_ld( $ld ) . $content;
		} catch ( \Throwable $e ) {
			return $content;
		}
	}

	/**
	 * Den forekomst, adressen peger paa - eller null. Fund 10.
	 *
	 * @param Belltime_Event $event Serien.
	 * @return Belltime_Occurrence|null
	 */
	private static function requested_occurrence( Belltime_Event $event ): ?Belltime_Occurrence {
		if ( '' === $event->rrule ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- rent visningsvalg uden sideeffekter, som maanedsnavigationen; en nonce ville goere adressen ulinkbar og ucachebar.
		$token = isset( $_GET[ Belltime_Occurrence::QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ Belltime_Occurrence::QUERY_ARG ] ) ) : '';
		$rid   = Belltime_Occurrence::recurrence_id_from_token( $token );
		if ( '' === $rid ) {
			return null;
		}
		return Belltime_Query::find_occurrence( $event, $rid );
	}

	/**
	 * Den foerste forekomst, der BLIVER til noget - ellers den foerste.
	 *
	 * Fund 9: listen rummer nu ogsaa aflyste aftener. Er den naeste aflyst,
	 * er det ikke den, en side skal saette som "naeste gang" i overskriften.
	 *
	 * @param Belltime_Occurrence[] $occurrences Mindst én.
	 * @return Belltime_Occurrence
	 */
	private static function next_occurrence( array $occurrences ): Belltime_Occurrence {
		foreach ( $occurrences as $occurrence ) {
			if ( ! $occurrence->is_cancelled() ) {
				return $occurrence;
			}
		}
		return $occurrences[0];
	}

	/**
	 * Staar forekomsten i listen? Samme serie, samme oprindelige og nuvaerende tid.
	 *
	 * @param Belltime_Occurrence[] $haystack   Listen.
	 * @param Belltime_Occurrence   $occurrence Forekomsten.
	 * @return bool
	 */
	private static function contains( array $haystack, Belltime_Occurrence $occurrence ): bool {
		foreach ( $haystack as $one ) {
			if ( self::same( $one, $occurrence ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Er to forekomster den samme?
	 *
	 * @param Belltime_Occurrence $a Den ene.
	 * @param Belltime_Occurrence $b Den anden.
	 * @return bool
	 */
	private static function same( Belltime_Occurrence $a, Belltime_Occurrence $b ): bool {
		return $a->uid === $b->uid && $a->start_utc === $b->start_utc;
	}

	// -----------------------------------------------------------------

	/**
	 * De naeste N kommende forekomster af én begivenhed - ellers den sidste,
	 * der var.
	 *
	 * C5, 01-09-2026: siden for "quizaften hver anden tirsdag" - den side, en
	 * stamgaest googler sig til - viste kun NAESTE dato. Motoren kunne allerede
	 * resten, og admin-boksen tegnede allerede listen; enkeltvisningen var det
	 * ene sted, den ikke stod.
	 *
	 * UNDTAGELSERNE RESPEKTERES, fordi der spoerges gennem `Belltime_Query`
	 * og ikke gennem `$event->occurrences()` direkte: en flyttet staar paa sin
	 * nye tid, og en aflyst er med SOM AFLYST (fund 9) uden at tage en af
	 * pladserne. `event_id` snaevrer i kernen (fund 4), saa et tillaeg ikke
	 * kan faa et feeds forekomster ind paa en begivenheds side.
	 *
	 * @param Belltime_Event $event Begivenheden.
	 * @param int            $limit Hvor mange, der bliver til noget.
	 * @return Belltime_Occurrence[] Mindst én.
	 */
	private static function upcoming_occurrences( Belltime_Event $event, int $limit ): array {
		$window = Belltime_Query::window( BELLTIME_HORIZON_DAYS );
		$found  = Belltime_Query::find(
			array(
				'from'           => $window['from'],
				'to'             => $window['to'],
				'not_before'     => $window['now'],
				'event_id'       => $event->post_id,
				'limit'          => max( 1, $limit ),
				'mark_cancelled' => true,
			)
		);

		if ( ! empty( $found['occurrences'] ) ) {
			return $found['occurrences'];
		}

		// Ingen kommende. Vis den, der var - en afholdt begivenhed er ikke
		// en fejl, og en side uden tidspunkt er ubrugelig.
		return array( $event->to_occurrence( $event->start(), $event->start_local ) );
	}

	/**
	 * "Kommende datoer" under tidspunktet paa enkeltvisningen. C5.
	 *
	 * Hver dato er et link til SIN forekomst (fund 10), saa den, der vil have
	 * den 29. i sin kalender, kan komme dertil. En aflyst dato staar som
	 * aflyst (fund 9) og taeller ikke med i de fem.
	 *
	 * @param Belltime_Occurrence[] $upcoming Forekomsterne.
	 * @param Belltime_Occurrence   $shown    Den, der allerede staar oeverst paa siden.
	 * @return string Tom for en begivenhed, der kun sker én gang.
	 */
	private static function series_dates( array $upcoming, Belltime_Occurrence $shown ): string {
		$rows  = '';
		$count = 0;
		foreach ( $upcoming as $occurrence ) {
			// Den staar allerede oeverst paa siden.
			if ( self::same( $occurrence, $shown ) ) {
				continue;
			}
			$cancelled = $occurrence->is_cancelled();
			if ( ! $cancelled && $count >= self::SERIES_DATES - 1 ) {
				break;
			}

			$when = self::when_html( $occurrence, 'belltime-series-time' );
			$url  = $occurrence->url();
			if ( '' !== $url ) {
				$when = '<a href="' . esc_url( $url ) . '">' . $when . '</a>';
			}
			$rows .= '<li' . ( $cancelled ? ' class="belltime-series-cancelled"' : '' ) . '>' . $when . self::status_label( $occurrence ) . '</li>';
			if ( ! $cancelled ) {
				++$count;
			}
		}
		if ( '' === $rows ) {
			return '';
		}
		return '<div class="belltime-series"><h2 class="belltime-series-head">'
			. esc_html__( 'Coming up', 'belltime-events-calendar' ) . '</h2><ul class="belltime-series-list">'
			. $rows . '</ul></div>';
	}

	/**
	 * "Cancelled" eller "Rescheduled" - eller ingenting. Fund 9 og 11.
	 *
	 * Ét sted, saa listen, gitteret og enkeltsiden ikke kan komme til at sige
	 * hver sit. "Rescheduled" kun, naar tiden FAKTISK er flyttet: en aften med
	 * sit eget navn paa sin egen tid er ikke flyttet.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	private static function status_label( Belltime_Occurrence $occurrence ): string {
		if ( $occurrence->is_cancelled() ) {
			return ' <span class="belltime-cancelled">' . esc_html__( 'Cancelled', 'belltime-events-calendar' ) . '</span>';
		}
		if ( $occurrence->is_rescheduled() ) {
			return ' <span class="belltime-moved">' . esc_html__( 'Rescheduled', 'belltime-events-calendar' ) . '</span>';
		}
		return '';
	}

	/**
	 * Begivenhedens link - vejen til at booke - som en knap. Fund 6.
	 *
	 * A og B: feltet "Link" blev gemt og vist ingen steder, mens readme'en
	 * lover "Link to whatever system already holds your inventory". Teksten
	 * siger, hvad linket er TIL, og ikke bare "Link".
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string Tom, hvis der ikke er et link.
	 */
	private static function link_button( Belltime_Occurrence $occurrence ): string {
		$link = isset( $occurrence->meta['url'] ) ? (string) $occurrence->meta['url'] : '';
		// Et Pro-feed bruger feltet til kildens egen side, som titlen allerede peger paa.
		if ( '' === $link || $link === $occurrence->permalink ) {
			return '';
		}
		return '<a class="belltime-link" href="' . esc_url( $link ) . '">'
			. esc_html__( 'Tickets and information', 'belltime-events-calendar' ) . '</a>';
	}

	/**
	 * schema.org/Event som JSON-LD. C1.
	 *
	 * HVORFOR DEN FINDES. Pluginnet havde ingen strukturerede data overhovedet,
	 * og det stod ikke paa PLAN §6's fravalgsliste - det var et hul, ikke et
	 * valg. Maalgruppen er spillesteder og kursusudbydere, altsaa praecis dem,
	 * Googles begivenhedsvisninger betyder mest for, og konkurrenten har det i
	 * sin GRATIS-udgave.
	 *
	 * ÉN POST FOR HVER FOREKOMST. En serie er ikke ét Event med en
	 * `eventSchedule` i Googles oejne - den er N Events med hver sin
	 * `startDate`. Derfor er top-niveauet et array.
	 *
	 * `startDate` BAERER SIN FORSKYDNING (`2026-09-01T19:00:00+02:00`). En
	 * dato uden zone laeses som soegemaskinens egen, og saa staar koncerten en
	 * time forkert i resultatet - samme klasse af stille fejl, hele produktet
	 * er bygget imod.
	 *
	 * @param Belltime_Occurrence[] $occurrences Forekomsterne.
	 * @return string
	 */
	private static function json_ld( array $occurrences ): string {
		$events = array();
		foreach ( $occurrences as $occurrence ) {
			$one = array(
				'@context'  => 'https://schema.org',
				'@type'     => 'Event',
				'name'      => $occurrence->title,
				'startDate' => self::iso( $occurrence ),
				'endDate'   => self::iso_end( $occurrence ),
			);

			/*
			 * eventStatus. En AFLYST forekomst staar paa siden som aflyst
			 * (fund 9) og siger `EventCancelled`, saa en soegemaskine ikke
			 * bliver ved med at vise aftenen. For en FLYTTET er
			 * `EventRescheduled` sammen med `previousStartDate` det, der faar
			 * resultatet til at rette sig selv - men kun, naar tiden faktisk er
			 * flyttet (fund 11). En omdoebt aften paa sin egen tid er planlagt.
			 */
			if ( $occurrence->is_cancelled() ) {
				$one['eventStatus'] = 'https://schema.org/EventCancelled';
			} elseif ( $occurrence->is_rescheduled() ) {
				$one['eventStatus']       = 'https://schema.org/EventRescheduled';
				$one['previousStartDate'] = self::iso_local( $occurrence->recurrence_id, $occurrence->timezone );
			} else {
				$one['eventStatus'] = 'https://schema.org/EventScheduled';
			}

			$location = isset( $occurrence->meta['location'] ) ? (string) $occurrence->meta['location'] : '';
			if ( '' !== $location ) {
				$one['location'] = array(
					'@type'   => 'Place',
					'name'    => $location,
					// Google kraever en adresse paa et Place. Vi har kun ét
					// fritekstfelt - PLAN §6 punkt 4 fravalgte venue-entiteter -
					// saa den samme tekst staar begge steder frem for at blive
					// opfundet.
					'address' => $location,
				);
			}
			$organizer = isset( $occurrence->meta['organizer'] ) ? (string) $occurrence->meta['organizer'] : '';
			if ( '' !== $organizer ) {
				$one['organizer'] = array(
					'@type' => 'Organization',
					'name'  => $organizer,
				);
			}
			if ( '' !== $occurrence->permalink ) {
				$one['url'] = $occurrence->permalink;
			}

			$events[] = $one;
		}

		if ( empty( $events ) ) {
			return '';
		}

		$json = wp_json_encode( ( 1 === count( $events ) ) ? $events[0] : $events, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) {
			return '';
		}

		/*
		 * `</script>` inde i en titel ville LUKKE blokken, og resten af JSON'en
		 * ville blive til sidens indhold. Det er den ene escaping, en
		 * JSON-LD-blok skal have, og `wp_json_encode` goer den ikke.
		 * `<` er den samme streng for en JSON-laeser.
		 */
		$json = str_replace( '<', '\\u003C', $json );

		return '<script type="application/ld+json">' . $json . '</script>';
	}

	/**
	 * Forekomstens SLUT som ISO 8601 med forskydning.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	private static function iso_end( Belltime_Occurrence $occurrence ): string {
		return Belltime_Timezone::from_utc_string( $occurrence->end_utc )
			->setTimezone( Belltime_Timezone::zone( $occurrence->timezone ) )
			->format( 'c' );
	}

	/**
	 * En lokal vaegurstid som ISO 8601 med forskydning.
	 *
	 * @param string $local 'Y-m-d H:i:s'.
	 * @param string $tz    IANA-navn.
	 * @return string
	 */
	private static function iso_local( string $local, string $tz ): string {
		return Belltime_Timezone::local( $local, $tz )->format( 'c' );
	}

	/**
	 * Ét punkt i listen.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	private static function item( Belltime_Occurrence $occurrence ): string {
		$cancelled = $occurrence->is_cancelled();

		/*
		 * FUND 9: EN AFLYST AFTEN FORSVANDT BARE.
		 *
		 * B: den, der kom forbi listen, saa tirsdagen mangle og kunne ikke
		 * vide, om den var aflyst, flyttet eller glemt. Kun et abonneret feed
		 * fik `STATUS:CANCELLED`. Nu staar den, gennemstreget, med ordet
		 * "Cancelled" - ordet og ikke kun stregen, fordi en skaermlaeser ikke
		 * laeser en streg op.
		 */
		$html = '<li class="belltime-item' . ( $cancelled ? ' belltime-item-cancelled' : '' ) . '">';

		$html .= self::when_html( $occurrence, 'belltime-when' );

		/*
		 * KROPPEN SAMLER RESTEN. MAALT 14-09-2026 paa katalogbilledet: tid,
		 * titel, sted og knap var fire soeskende i én flex-raekke, og hver raekke
		 * broed, hvor pladsen slap op - én med datoen alene og titlen under, den
		 * naeste paa én linje. Med en krop kan tiden staa i sin egen kolonne.
		 */
		$html .= '<div class="belltime-item-body">';

		$title = ( '' !== $occurrence->title ) ? $occurrence->title : __( '(no title)', 'belltime-events-calendar' );
		// Fund 10: linket peger paa DEN forekomst, ikke paa seriens naeste.
		$url = $occurrence->url();
		if ( '' !== $url ) {
			$html .= '<a class="belltime-title" href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>';
		} else {
			$html .= '<span class="belltime-title">' . esc_html( $title ) . '</span>';
		}

		$location = isset( $occurrence->meta['location'] ) ? (string) $occurrence->meta['location'] : '';
		if ( '' !== $location ) {
			$html .= '<span class="belltime-where">' . esc_html( $location ) . '</span>';
		}
		$html .= self::status_label( $occurrence );
		if ( ! $cancelled ) {
			$html .= self::link_button( $occurrence );
		}

		return $html . '</div></li>';
	}

	/**
	 * Ét punkt i maanedsgitteret.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	private static function chip( Belltime_Occurrence $occurrence, bool $continues = false ): string {
		if ( $continues ) {
			/*
			 * C4: EN FORTSAETTELSE. Begivenheden begynder ikke i dag, saa et
			 * klokkeslaet ville vaere direkte forkert. Pilen siger, at den
			 * loeber videre hertil, og `aria-label` siger det med ord til dem,
			 * der ikke ser den.
			 */
			$label = '↳';
			$aria  = __( 'Continues', 'belltime-events-calendar' );
		} else {
			$label = $occurrence->all_day
				? __( 'All day', 'belltime-events-calendar' )
				: self::time_only( $occurrence );
			$aria  = '';

			/*
			 * B10: spanden og klokkeslaettet hoerer til SAMME tidszone -
			 * begivenhedens. Naar det ikke er sitets, siges det ogsaa: en
			 * forkortelse er kort nok til en celle, hvor listens fulde
			 * "(America/New_York)" ikke er. Samme betingelse som `range()`, saa
			 * de to visninger ikke kan komme til at sige forskellige ting.
			 */
			if ( ! $occurrence->all_day
				&& Belltime_Plugin::setting( 'show_timezone', 1 )
				&& $occurrence->timezone !== Belltime_Event::default_timezone()
			) {
				$label .= ' ' . self::zone_abbreviation( $occurrence );
			}
		}

		$title = ( '' !== $occurrence->title ) ? $occurrence->title : __( '(no title)', 'belltime-events-calendar' );
		$inner = '<span class="belltime-chip-time"' . ( '' !== $aria ? ' aria-label="' . esc_attr( $aria ) . '"' : '' ) . '>'
			. esc_html( $label ) . '</span> '
			. '<span class="belltime-chip-title">' . esc_html( $title ) . '</span>';

		/*
		 * FUND 9 OG 11: GITTERET SIGER OGSAA "AFLYST" OG "FLYTTET".
		 *
		 * B: kun listen og enkeltsiden markerede en flyttet aften, og en aflyst
		 * forsvandt helt fra gitteret. Samme etiket som listen, paa sin egen
		 * linje i cellen - og ikke paa en fortsaettelsesdag, hvor den allerede
		 * staar paa dag ét.
		 */
		if ( ! $continues ) {
			$flag = self::status_label( $occurrence );
			if ( '' !== $flag ) {
				$inner .= '<span class="belltime-chip-flag">' . trim( $flag ) . '</span>';
			}
		}

		// Titlen og hele intervallet, med zonens fulde navn, som hover-tekst.
		// Gitteret er snaevert og kan korte en lang titel af; en museovergang kan ikke.
		$hover   = ' title="' . esc_attr( $title . ' · ' . self::range( $occurrence ) ) . '"';
		$classes = 'belltime-chip' . ( $continues ? ' belltime-chip-cont' : '' ) . ( $occurrence->is_cancelled() ? ' belltime-chip-cancelled' : '' );

		// Fund 10: hver chip peger paa SIN forekomst.
		$url = $occurrence->url();
		if ( '' !== $url ) {
			return '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( $url ) . '"' . $hover . '>' . $inner . '</a>';
		}
		return '<span class="' . esc_attr( $classes ) . '"' . $hover . '>' . $inner . '</span>';
	}

	/**
	 * ALLE de datoer, forekomsten loeber hen over - i begivenhedens tidszone.
	 *
	 * C4. Den foerste er startdatoen i begivenhedens egen zone (se `month()`
	 * for hvorfor ikke sitets); resten er fortsaettelsesdage.
	 *
	 * SLUTTIDEN ER EKSKLUSIV, som i iCal: en heldags 1.-3. september slutter
	 * den 4. kl. 00:00 og hoerer altsaa til den 1., 2. og 3. Derfor traekkes ét
	 * minut fra, foer den sidste dag laeses - praecis som `range()` goer det for
	 * en heldagsbegivenhed.
	 *
	 * Et arrangement, der loeber over midnat, staar ogsaa paa dagen efter. Det
	 * ER stadig i gang dér, og det er den samme adfaerd, Google Calendar har.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string[] Mindst én dato, 'Y-m-d', i raekkefoelge.
	 */
	private static function local_dates( Belltime_Occurrence $occurrence ): array {
		$zone  = Belltime_Timezone::zone( $occurrence->timezone );
		$start = Belltime_Timezone::from_utc_string( $occurrence->start_utc )->setTimezone( $zone );
		$end   = Belltime_Timezone::from_utc_string( $occurrence->end_utc )->setTimezone( $zone );

		$last = ( $end > $start ) ? $end->sub( new DateInterval( 'PT1M' ) ) : $start;
		$stop = $last->format( 'Y-m-d' );

		$out    = array();
		$cursor = Belltime_Timezone::local( $start->format( 'Y-m-d' ) . ' 00:00:00', $occurrence->timezone );

		/*
		 * Loftet er der, fordi en misdannet varighed ellers kunne fylde spand-
		 * arrayet med aartier. Gitteret viser ~42 dage, saa alt over det er
		 * alligevel celler, ingen laeser.
		 */
		for ( $day = 0; $day < self::SPAN_DAYS_MAX; $day++ ) {
			$ymd   = $cursor->format( 'Y-m-d' );
			$out[] = $ymd;
			if ( $ymd >= $stop ) {
				break;
			}
			// Kalenderdage, ikke 1440 minutter: doegnet paa 23 og 25 timer skal
			// ogsaa vaere ét doegn her.
			$cursor = Belltime_Timezone::add_days( $cursor, 1 );
		}

		return $out;
	}

	/**
	 * Zonens forkortelse paa forekomstens dag - 'CEST', 'EDT', '+0530'.
	 *
	 * Den regnes paa DAGEN og ikke paa zonen, saa en begivenhed i oktober og en
	 * i juli i samme zone faar hver sin rigtige forkortelse.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	private static function zone_abbreviation( Belltime_Occurrence $occurrence ): string {
		return Belltime_Timezone::from_utc_string( $occurrence->start_utc )
			->setTimezone( Belltime_Timezone::zone( $occurrence->timezone ) )
			->format( 'T' );
	}

	/**
	 * Frem og tilbage mellem maanederne. Almindelige links med en query-arg -
	 * der er ikke ét gram JavaScript paa frontenden.
	 *
	 * @param string            $month 'YYYY-MM'.
	 * @param DateTimeImmutable $first Den 1. i maaneden.
	 * @return string
	 */
	private static function month_nav( string $month, DateTimeImmutable $first ): string {
		unset( $month );
		$prev_first = $first->sub( new DateInterval( 'P1M' ) );
		$next_first = $first->add( new DateInterval( 'P1M' ) );
		$base       = self::nav_base();

		$prev_label = self::month_label( $prev_first );
		$next_label = self::month_label( $next_first );

		/*
		 * D: TO PILE OG ET MAANEDSNAVN, LAEST HOEJT, ER "link, link, link".
		 *
		 * En skaermlaeser kan liste sidens landemaerker og dens links for sig.
		 * Uden et navn paa `<nav>` hedder vores "navigation", og de to pile
		 * hedder "Previous" og "Next" - uden at sige HVAD. Aria-etiketterne
		 * herunder saetter maaneden PAA linket, saa det ogsaa giver mening
		 * revet ud af sin sammenhaeng, som en linkliste netop goer.
		 */
		return '<nav class="belltime-nav" aria-label="' . esc_attr__( 'Calendar navigation', 'belltime-events-calendar' ) . '">'
			. '<a class="belltime-prev" href="' . esc_url( add_query_arg( 'belltime_month', $prev_first->format( 'Y-m' ), $base ) ) . '"'
			. ' aria-label="' . esc_attr(
				sprintf(
					/* translators: %s: the month being navigated to, e.g. "August 2026". */
					__( 'Previous month, %s', 'belltime-events-calendar' ),
					$prev_label
				)
			) . '">'
			. esc_html__( '&larr; Previous', 'belltime-events-calendar' ) . '</a>'
			. '<span class="belltime-month-label">' . esc_html( self::month_label( $first ) ) . '</span>'
			. '<a class="belltime-next" href="' . esc_url( add_query_arg( 'belltime_month', $next_first->format( 'Y-m' ), $base ) ) . '"'
			. ' aria-label="' . esc_attr(
				sprintf(
					/* translators: %s: the month being navigated to, e.g. "October 2026". */
					__( 'Next month, %s', 'belltime-events-calendar' ),
					$next_label
				)
			) . '">'
			. esc_html__( 'Next &rarr;', 'belltime-events-calendar' ) . '</a>'
			. '</nav>';
	}

	/**
	 * 'F Y' for en maaned, oversat af WordPress selv.
	 *
	 * Ét sted, fordi navnet nu bruges tre steder: i navigationen, paa dens to
	 * pile og i tabellens `<caption>`.
	 *
	 * @param DateTimeImmutable $first Den 1. i maaneden.
	 * @return string
	 */
	private static function month_label( DateTimeImmutable $first ): string {
		return (string) wp_date( 'F Y', (int) $first->getTimestamp(), $first->getTimezone() );
	}

	/**
	 * Adressen, maanedspilene skal pege paa. D.
	 *
	 * HVORFOR IKKE `get_permalink()`. Den svarer paa "hvad er permalinket for
	 * posten i den aktuelle loekke" - og det er kun det samme som "hvilken side
	 * staar den besoegende paa", naar kalenderen staar i indholdet paa en
	 * enkelt side. Staar den i en widget i sidebaren paa et arkiv, i sidefoden
	 * eller paa forsiden, peger pilene paa et tilfaeldigt blogindlaeg - eller,
	 * hvis der slet ingen loekke er, paa forsiden. At bladre til naeste maaned
	 * flyttede altsaa den besoegende et helt andet sted hen.
	 *
	 * Den aktuelle adresse er svaret, og den beholder ogsaa de andre
	 * query-parametre, der maatte staa der - en soegning, et sidetal.
	 *
	 * REST og AJAX faar ikke den behandling: dér ER adressen ikke sidens, men
	 * `/wp-json/...`. Blok-editorens forhaandsvisning gaar netop den vej, og
	 * den skal ikke lave links til en REST-rute.
	 *
	 * @return string
	 */
	private static function nav_base(): string {
		$is_rest = defined( 'REST_REQUEST' ) && REST_REQUEST;
		if ( ! $is_rest && ! wp_doing_ajax() && isset( $_SERVER['REQUEST_URI'] ) ) {
			// En RELATIV adresse. Den peger altid paa den side, man staar paa,
			// uanset domaene, undermappe og protokol.
			$request = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			if ( '' !== $request ) {
				return $request;
			}
		}

		$permalink = is_singular() ? get_permalink() : false;
		return ( false !== $permalink ) ? (string) $permalink : home_url( '/' );
	}

	/**
	 * Hvilken maaned skal vises?
	 *
	 * @param string $from_atts Attributtens vaerdi.
	 * @return string 'YYYY-MM'.
	 */
	private static function requested_month( string $from_atts ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- rent visningsvalg uden sideeffekter; en nonce ville goere kalenderen ulinkbar og ucachebar.
		$raw = isset( $_GET['belltime_month'] ) ? sanitize_text_field( wp_unslash( $_GET['belltime_month'] ) ) : '';
		if ( '' === $raw ) {
			$raw = $from_atts;
		}
		if ( preg_match( '/^\d{4}-\d{2}$/', $raw ) ) {
			$month = (int) substr( $raw, 5, 2 );
			if ( $month >= 1 && $month <= 12 ) {
				return $raw;
			}
		}
		$zone = Belltime_Timezone::zone( Belltime_Event::default_timezone() );
		return ( new DateTimeImmutable( 'now', $zone ) )->format( 'Y-m' );
	}

	/**
	 * "Abonnér"-linket til vores eget feed.
	 *
	 * @return string
	 */
	private static function subscribe_link(): string {
		if ( ! Belltime_Plugin::setting( 'ics_enabled', 1 ) ) {
			return '';
		}

		/*
		 * FUND 7: ABONNÉR SKAL ABONNERE. `webcal://` er det, en kalender-app
		 * tager som et abonnement; `https://` er en fil, browseren henter én
		 * gang. Filen staar ved siden af, for den, der ingen kalender-app har
		 * paa den maskine, og som vil importere den i haanden.
		 */
		return '<p class="belltime-subscribe">'
			. '<a class="belltime-subscribe-webcal" href="' . esc_url( Belltime_ICS_Writer::subscribe_url() ) . '">'
			. esc_html__( 'Subscribe to this calendar', 'belltime-events-calendar' ) . '</a> '
			. '<a class="belltime-subscribe-file" href="' . esc_url( Belltime_ICS_Writer::feed_url() ) . '">'
			. esc_html__( 'Download .ics file', 'belltime-events-calendar' ) . '</a></p>';
	}

	/**
	 * "Foej til kalender".
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	private static function add_to_calendar( Belltime_Occurrence $occurrence ): string {
		$links = Belltime_ICS_Writer::add_to_calendar_links( $occurrence );
		$html  = '<p class="belltime-add">'
			. '<a href="' . esc_url( $links['google'] ) . '" rel="nofollow noopener" target="_blank">'
			. esc_html__( 'Google Calendar', 'belltime-events-calendar' ) . '</a> '
			. '<a href="' . esc_url( $links['outlook'] ) . '" rel="nofollow noopener" target="_blank">'
			. esc_html__( 'Outlook', 'belltime-events-calendar' ) . '</a>';
		// Samme vagt som `subscribe_link()`: er feedet slaaet fra, er .ics-linket
		// et doedt link paa hver begivenhedsside. Google og Outlook er
		// uafhaengige af feedet og bliver staaende.
		if ( Belltime_Plugin::setting( 'ics_enabled', 1 ) ) {
			$html .= ' <a href="' . esc_url( $links['ics'] ) . '">'
				. esc_html__( 'Download .ics', 'belltime-events-calendar' ) . '</a>';
		}
		return $html . '</p>';
	}

	/**
	 * SPAERRE c, sagt hoejt.
	 *
	 * Naar jernloftet rammes, leverer vi en for kort liste - og en for kort
	 * liste, ingen naevner, er praecis den stille fejl, planen bygger udenom.
	 * Beskeden vises til den, der kan rette den, og staar altid i kilden.
	 *
	 * FUND 8: KUN DET RIGTIGE LOFT. Her stod `truncated`, og den er ogsaa sand,
	 * naar listen bare viser de ti, blokken bad om, af elleve kommende. B saa
	 * derfor advarslen paa en helt almindelig liste - og en advarsel, der altid
	 * staar der, er en, ingen laeser, den dag den er sand.
	 *
	 * @param array{occurrences:array,truncated:bool,expansion_limit?:bool,unsupported:string[]} $found Resultatet.
	 * @return string
	 */
	private static function diagnostics( array $found ): string {
		$html = '';
		if ( ! empty( $found['expansion_limit'] ) ) {
			$html .= "\n<!-- belltime: expansion limit reached; the list is short -->\n";
			if ( current_user_can( 'edit_posts' ) ) {
				$html .= '<p class="belltime-notice">'
					. esc_html__( 'This calendar hit its expansion limit, so the list may be incomplete. Narrow the window or shorten the recurrence.', 'belltime-events-calendar' )
					. '</p>';
			}
		}
		if ( ! empty( $found['unsupported'] ) && current_user_can( 'edit_posts' ) ) {
			$html .= '<p class="belltime-notice">' . esc_html(
				sprintf(
					/* translators: %s: comma separated list of unsupported iCalendar rule parts. */
					__( 'Some recurrence rules use parts this plugin does not expand (%s). Those events show their first occurrence only.', 'belltime-events-calendar' ),
					implode( ', ', $found['unsupported'] )
				)
			) . '</p>';
		}
		return $html;
	}

	/**
	 * "1. september 2026 kl. 19:00 - 21:00".
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	public static function range( Belltime_Occurrence $occurrence ): string {
		$parts = self::range_parts( $occurrence );

		$out = $parts['start'];
		if ( '' !== $parts['end'] ) {
			$out .= ' – ' . $parts['end'];
		}
		return $out . $parts['note'];
	}

	/**
	 * Det samme, men i tre dele. D.
	 *
	 * HVORFOR DEN FINDES. `<time datetime="">` betegner ÉT tidspunkt - det
	 * siger HTML-specifikationen ordret. Vores markering satte hele
	 * intervallet, ogsaa slutningen, ind i ét `<time>`, hvis `datetime` var
	 * STARTEN. En laeser, der stoler paa attributten - en skaermlaeser, en
	 * browser, der tilbyder "tilfoej til kalender", en soegemaskine - fik
	 * altsaa at vide, at begivenheden foregik i ét oejeblik.
	 *
	 * To tidspunkter kraever to `<time>`-elementer, og det kraever, at de to
	 * halvdele af teksten kan skilles ad. Det er alt, den her metode goer.
	 * `range()` saetter dem sammen igen, saa alle de steder, der bare skal
	 * bruge en linje tekst - fx chippens `title` - er uaendrede.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return array{start:string,end:string,note:string}
	 */
	private static function range_parts( Belltime_Occurrence $occurrence ): array {
		$zone  = Belltime_Timezone::zone( $occurrence->timezone );
		$start = Belltime_Timezone::from_utc_string( $occurrence->start_utc );
		$end   = Belltime_Timezone::from_utc_string( $occurrence->end_utc );

		$date_format = (string) get_option( 'date_format', 'j F Y' );
		$time_format = (string) get_option( 'time_format', 'H:i' );

		if ( $occurrence->all_day ) {
			// iCal's slutning er EKSKLUSIV: en heldag den 1. slutter den 2. kl.
			// 00:00. Det, mennesket skal laese, er den 1.
			$last = $end->sub( new DateInterval( 'PT1M' ) );
			$one  = (string) wp_date( $date_format, (int) $start->getTimestamp(), $zone );
			$two  = (string) wp_date( $date_format, (int) $last->getTimestamp(), $zone );
			return array(
				'start' => $one,
				'end'   => ( $one === $two ) ? '' : $two,
				'note'  => '',
			);
		}

		$note = '';
		// Tidszonen naevnes kun, naar begivenheden IKKE koerer i sitets egen.
		// Ellers er den stoej paa 99 ud af 100 begivenheder.
		if ( Belltime_Plugin::setting( 'show_timezone', 1 ) && $occurrence->timezone !== Belltime_Event::default_timezone() ) {
			$note = ' (' . $occurrence->timezone . ')';
		}

		return array(
			'start' => (string) wp_date( $date_format . ' ' . $time_format, (int) $start->getTimestamp(), $zone ),
			'end'   => (string) wp_date( $time_format, (int) $end->getTimestamp(), $zone ),
			'note'  => $note,
		);
	}

	/**
	 * Tidspunktet som markering: ét `<time>` per tidspunkt. D.
	 *
	 * Heldage faar en REN DATO i `datetime`, ikke et klokkeslaet. HTML kender
	 * begge former, og en heldag har ikke et klokkeslaet at oplyse - `00:00`
	 * ville vaere et, vi fandt paa.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @param string              $class      Klassen paa den ydre `<span>`.
	 * @return string
	 */
	private static function when_html( Belltime_Occurrence $occurrence, string $class ): string {
		$parts = self::range_parts( $occurrence );
		$dag   = $occurrence->all_day;

		$html = '<span class="' . esc_attr( $class ) . '">'
			. '<time datetime="' . esc_attr( $dag ? self::iso_date( $occurrence, false ) : self::iso( $occurrence ) ) . '">'
			. esc_html( $parts['start'] ) . '</time>';

		if ( '' !== $parts['end'] ) {
			$html .= ' – <time datetime="' . esc_attr( $dag ? self::iso_date( $occurrence, true ) : self::iso_end( $occurrence ) ) . '">'
				. esc_html( $parts['end'] ) . '</time>';
		}
		if ( '' !== $parts['note'] ) {
			$html .= esc_html( $parts['note'] );
		}
		return $html . '</span>';
	}

	/**
	 * En heldags dato som ren 'Y-m-d'.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @param bool                $end        Den sidste dag i stedet for den foerste?
	 * @return string
	 */
	private static function iso_date( Belltime_Occurrence $occurrence, bool $end ): string {
		$zone   = Belltime_Timezone::zone( $occurrence->timezone );
		$moment = Belltime_Timezone::from_utc_string( $end ? $occurrence->end_utc : $occurrence->start_utc );
		if ( $end ) {
			// Slutningen er eksklusiv. Den sidste DAG er minuttet foer.
			$moment = $moment->sub( new DateInterval( 'PT1M' ) );
		}
		return $moment->setTimezone( $zone )->format( 'Y-m-d' );
	}

	/**
	 * Kun klokkeslaettet.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	private static function time_only( Belltime_Occurrence $occurrence ): string {
		$zone  = Belltime_Timezone::zone( $occurrence->timezone );
		$start = Belltime_Timezone::from_utc_string( $occurrence->start_utc );
		return (string) wp_date( (string) get_option( 'time_format', 'H:i' ), (int) $start->getTimestamp(), $zone );
	}

	/**
	 * ISO 8601 til `<time datetime="">`.
	 *
	 * @param Belltime_Occurrence $occurrence Forekomsten.
	 * @return string
	 */
	private static function iso( Belltime_Occurrence $occurrence ): string {
		return Belltime_Timezone::from_utc_string( $occurrence->start_utc )
			->setTimezone( Belltime_Timezone::zone( $occurrence->timezone ) )
			->format( 'c' );
	}

	/**
	 * Ugedagens navn, oversat af WordPress selv.
	 *
	 * Offentlig, fordi meta-boksen bruger den til sine ugedags-afkrydsninger -
	 * C8(b). To lister med ugedagsnavne ville vaere to steder at oversaette og
	 * ét sted at glemme det.
	 *
	 * @param int  $day   0-6, soendag foerst.
	 * @param bool $short Forkortet?
	 * @return string
	 */
	public static function weekday_name( int $day, bool $short ): string {
		$reference = new DateTimeImmutable( '2024-01-07 12:00:00', Belltime_Timezone::zone( 'UTC' ) );
		$moment    = $reference->add( new DateInterval( 'P' . ( $day % 7 ) . 'D' ) );
		return (string) wp_date( $short ? 'D' : 'l', (int) $moment->getTimestamp(), Belltime_Timezone::zone( 'UTC' ) );
	}
}
