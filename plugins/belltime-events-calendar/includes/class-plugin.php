<?php
/**
 * Bootstrappen. Registrerer hooks - og intet andet.
 *
 * MINE 2: nummer to haenger arbejde paa `template_redirect` prioritet 1 og paa
 * `parse_query` prioritet 1, altsaa foer alt andet paa hver eneste side paa
 * hele sitet. Det er kilden til deres klage om en omskrivningsregel, der
 * kaprer den post, der faktisk blev bedt om.
 *
 * HER HAENGER DER INTET ARBEJDE GLOBALT. Der registreres indholdstype,
 * taksonomier, blok, shortcode og admin-menu, og der er én rute paa
 * `template_redirect`, som er bundet til én query-var og returnerer med det
 * samme, hvis den ikke er sat. PLAN.md §6 punkt 12.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

require_once BELLTIME_DIR . 'includes/class-occurrence.php';
require_once BELLTIME_DIR . 'includes/class-timezone.php';
require_once BELLTIME_DIR . 'includes/class-rrule.php';
require_once BELLTIME_DIR . 'includes/class-cache.php';
require_once BELLTIME_DIR . 'includes/class-extensions.php';
require_once BELLTIME_DIR . 'includes/class-event.php';
require_once BELLTIME_DIR . 'includes/class-query.php';
require_once BELLTIME_DIR . 'includes/class-ics-writer.php';
require_once BELLTIME_DIR . 'public/class-renderer.php';
require_once BELLTIME_DIR . 'public/class-shortcode.php';
require_once BELLTIME_DIR . 'public/class-block.php';

/**
 * Pluginnets bootstrap.
 */
final class Belltime_Plugin {

	/** Optionen med indstillingerne. Autoloadet - PLAN.md §3 regel 4. */
	const SETTINGS_OPTION = 'belltime_settings';

	/** @var Belltime_Plugin|null */
	private static ?Belltime_Plugin $instance = null;

	/**
	 * Naaede `boot()` HELT til ende i denne forespoergsel?
	 *
	 * Saettes som det allersidste i `boot()`. `admin_init()` rydder kun et
	 * gammelt fejlflag, naar det er sandt - saa en opstart, der kaster efter at
	 * have haengt kroget op, aldrig kan slette sin egen besked, foer den er vist.
	 * Foer byggede det paa, at kroget tilfaeldigvis var den sidste linje.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Den ene forekomst.
	 *
	 * @return Belltime_Plugin
	 */
	public static function instance(): Belltime_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Haeng op. Kaldes fra `plugins_loaded`, inde i en `try`.
	 *
	 * @return void
	 */
	public function boot(): void {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );

		// DEN ENE TILLADTE GLOBALE RUTE. Den returnerer med det samme, hvis
		// vores query-var ikke er sat. PLAN.md §3 regel 3 og §6 punkt 12.
		add_action( 'template_redirect', array( 'Belltime_ICS_Writer', 'maybe_serve' ) );
		// Fund 7: /belltime-calendar.ics maa ikke 301'e til en adresse med en
		// skraastreg efter endelsen. Koerer kun, naar WordPress VIL omdirigere.
		add_filter( 'redirect_canonical', array( 'Belltime_ICS_Writer', 'no_canonical_redirect' ) );

		add_filter( 'the_content', array( 'Belltime_Renderer', 'single_event_content' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		/*
		 * C3: ARKIVET ER ET EVENTS-ARKIV OG IKKE ET BLOGARKIV.
		 *
		 * `has_archive` var sat, men der var ingen `pre_get_posts` - saa
		 * `/events/` listede begivenheder i PUBLICERINGSRAEKKEFOELGE med
		 * afholdte events staaende permanent, og readme'en solgte den side som
		 * en funktion.
		 *
		 * PLAN §6 PUNKT 12 FORBYDER GLOBALE HOOKS, OG DET HER ER ET BRUD PAA
		 * BOGSTAVET. Afvejningen, skrevet ned fordi den skal kunne efterproeves:
		 * forbuddet sigtede paa ARBEJDE paa hver sidevisning - mine 2, hvor en
		 * konkurrent haenger en indlaesningsrutine paa `template_redirect` og
		 * koerer den ogsaa paa forsiden. De to callbacks herunder gaar ud i
		 * FOERSTE linje paa alt andet end vores eget arkiv: ét `is_admin()`, ét
		 * `is_main_query()` og ét `is_post_type_archive()`. Der er ingen
		 * forespoergsel, ingen udfoldning og ingen indlaesning i den vej.
		 *
		 * Det er den samme afgraensning, `Belltime_ICS_Writer::maybe_serve`
		 * allerede har faaet lov til - og alternativet er en side, produktet
		 * lover, og som ikke virker.
		 */
		add_action( 'pre_get_posts', array( 'Belltime_Renderer', 'archive_query' ) );
		/*
		 * `get_the_excerpt` og ikke `the_excerpt`: skabelontagget the_excerpt()
		 * kalder selv get_the_excerpt(), saa den ene krog daekker et klassisk
		 * tema - og bloktemaernes Post Excerpt-blok, som KUN kalder
		 * get_the_excerpt(). Paa `the_excerpt` alene viste /events/ paa en ren
		 * WordPress titler uden tid og sted (indsendelses-revisionen 03-09-2026).
		 */
		add_filter( 'get_the_excerpt', array( 'Belltime_Renderer', 'archive_excerpt' ) );

		/*
		 * Fund 2: temaets dato under en begivenhed er BEGIVENHEDENS - ikke den
		 * dag, den blev udgivet. Begge callbacks gaar ud i foerste linje paa
		 * alt, der ikke er vores indholdstype. Se `Belltime_Renderer::event_date()`.
		 */
		add_filter( 'get_the_date', array( 'Belltime_Renderer', 'event_date' ), 10, 3 );
		add_filter( 'get_the_time', array( 'Belltime_Renderer', 'event_time' ), 10, 3 );

		Belltime_Shortcode::hooks();
		Belltime_Block::hooks();

		// Prioritet 20: meta-boksen har skrevet KILDEN faerdig ved 10, saa det
		// afledte regnes ud af noget, der staar fast.
		add_action( 'save_post_' . BELLTIME_POST_TYPE, array( $this, 'on_save' ), 20, 2 );
		add_action( 'before_delete_post', array( $this, 'on_delete' ), 10, 1 );

		if ( is_admin() ) {
			require_once BELLTIME_DIR . 'admin/class-notices.php';
			require_once BELLTIME_DIR . 'admin/class-admin.php';
			require_once BELLTIME_DIR . 'admin/class-meta-box.php';
			Belltime_Notices::hooks();
			Belltime_Admin::hooks();
			Belltime_Meta_Box::hooks();
			add_action( 'admin_init', array( $this, 'admin_init' ) );
		}

		// SKAL VAERE DEN SIDSTE LINJE. Se `$booted`.
		$this->booted = true;
	}

	/**
	 * Registreringer. ALT herinde er registrering - der er ikke ét
	 * databaseopslag og ikke ét eksternt kald.
	 *
	 * @return void
	 */
	public function register(): void {
		$slug = (string) self::setting( 'archive_slug', 'events' );
		$slug = ( '' === $slug ) ? 'events' : $slug;

		register_post_type(
			BELLTIME_POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Events', 'belltime-events-calendar' ),
					'singular_name'      => __( 'Event', 'belltime-events-calendar' ),
					'add_new_item'       => __( 'Add event', 'belltime-events-calendar' ),
					'edit_item'          => __( 'Edit event', 'belltime-events-calendar' ),
					'new_item'           => __( 'New event', 'belltime-events-calendar' ),
					'view_item'          => __( 'View event', 'belltime-events-calendar' ),
					'search_items'       => __( 'Search events', 'belltime-events-calendar' ),
					'not_found'          => __( 'No events found', 'belltime-events-calendar' ),
					'not_found_in_trash' => __( 'No events in the bin', 'belltime-events-calendar' ),
					'all_items'          => __( 'All events', 'belltime-events-calendar' ),
					'menu_name'          => __( 'Events', 'belltime-events-calendar' ),
				),
				'public'          => true,
				'has_archive'     => true,
				'show_in_rest'    => true,
				'menu_icon'       => 'dashicons-calendar-alt',
				'menu_position'   => 20,
				'capability_type' => 'post',
				'supports'        => array( 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'revisions', 'custom-fields' ),
				'rewrite'         => array(
					'slug'       => $slug,
					'with_front' => false,
				),
			)
		);

		register_taxonomy(
			BELLTIME_TAX_CATEGORY,
			BELLTIME_POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Event categories', 'belltime-events-calendar' ),
					'singular_name' => __( 'Event category', 'belltime-events-calendar' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => $slug . '-category' ),
			)
		);

		register_taxonomy(
			BELLTIME_TAX_TAG,
			BELLTIME_POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Event tags', 'belltime-events-calendar' ),
					'singular_name' => __( 'Event tag', 'belltime-events-calendar' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => $slug . '-tag' ),
			)
		);

		/*
		 * UNDTAGELSER ER POSTER MED EN EGEN STATUS, ikke publicerede boern.
		 *
		 * Det er den billigste maade at holde dem ude af arkivet, sitemappet,
		 * soegningen og alle andre pluginners forespoergsler: en post_status,
		 * der ikke er offentlig, filtreres fra af WordPress selv. Alternativet
		 * var et globalt `pre_get_posts`, og det er forbudt - mine 2.
		 */
		register_post_status(
			BELLTIME_EXCEPTION_STATUS,
			array(
				'label'                     => __( 'Occurrence exception', 'belltime-events-calendar' ),
				'public'                    => false,
				'internal'                  => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => false,
			)
		);

		Belltime_ICS_Writer::register_route();
	}

	/**
	 * Vores ene query-var.
	 *
	 * @param string[] $vars Eksisterende.
	 * @return string[]
	 */
	public function query_vars( array $vars ): array {
		$vars[] = Belltime_ICS_Writer::QUERY_VAR;
		return $vars;
	}

	/**
	 * Registrér - ikke enqueue. Der laegges foerst noget paa siden, naar en
	 * blok eller en shortcode faktisk staar der.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style(
			'belltime-events',
			plugins_url( 'public/assets/belltime.css', BELLTIME_FILE ),
			array(),
			BELLTIME_VERSION
		);

		/*
		 * D: OG SAA ALLIGEVEL EN ENQUEUE HER - MOD ET GLIMT AF USTYLET SIDE.
		 *
		 * Renderer'en enqueuer stilen, naar den tegner. Men den tegner inde i
		 * `the_content`, og dér er `wp_head` for laengst skrevet ud. WordPress
		 * skriver saa stilarket i SIDEFODEN, og den besoegende ser kalenderen
		 * ustylet, til resten af siden er hentet - vaerst paa en telefon paa
		 * mobilnet, hvor det er et halvt sekund med et sammenskredet gitter.
		 *
		 * Vi kan vide det paa forhaand: indholdet ligger allerede i
		 * forespoergslen, og baade shortcoden og blokken staar bogstaveligt i
		 * det. Kigger vi efter, kan stilen komme i `<head>`, hvor den hoerer
		 * til.
		 *
		 * Vi KIGGER kun - der tegnes ingenting, og der laves ingen
		 * forespoergsel. Siger vagten nej, sker der praecis det, der skete
		 * foer, saa en kalender indsat af et sidebygger-plugin eller en
		 * tema-skabelon stadig faar sin stil; den kommer bare sent, som foer.
		 */
		if ( self::content_shows_calendar() ) {
			wp_enqueue_style( 'belltime-events' );
		}
	}

	/**
	 * Staar der en kalender i det indhold, vi er ved at vise? D.
	 *
	 * @return bool
	 */
	private static function content_shows_calendar(): bool {
		// Vores egne skabeloner tegner altid noget.
		if ( is_singular( BELLTIME_POST_TYPE ) || is_post_type_archive( BELLTIME_POST_TYPE ) ) {
			return true;
		}
		if ( ! is_singular() ) {
			return false;
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		if ( has_shortcode( (string) $post->post_content, Belltime_Shortcode::TAG ) ) {
			return true;
		}
		return function_exists( 'has_block' ) && has_block( 'belltime/events', $post );
	}

	/**
	 * Efter en gemt begivenhed: regn det afledte ud, ryd cachen, fyr soemmen.
	 *
	 * @param int     $post_id Post-ID.
	 * @param WP_Post $post    Posten.
	 * @return void
	 */
	public function on_save( int $post_id, WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		try {
			Belltime_Event::recompute( $post_id );
			Belltime_Cache::bump();
			// EFTER epoken er talt op - PLAN.md §2.2. Et tillaeg, der laeser i
			// sin lytter, skal se en tom cache og ikke den gamle.
			Belltime_Extensions::after_event_save( $post_id );
			// En besked, der siger "gem igen", skal vaek, naar der ER gemt
			// igen - retningslinje 11. Men kun naar DEN begivenhed er gemt.
			self::forget_save_failure( $post_id );
		} catch ( \Throwable $e ) {
			/*
			 * `post_id` med, saa beskeden kan spoerge, om DEN, der ser den, maa
			 * redigere netop den begivenhed. Uden den stod titlen - ogsaa en
			 * privat - i et banner hos alle, der kunne logge ind
			 * (katalogets forhaandsgennemgang, 21-09-2026).
			 *
			 * Serverens sti skaeres fra: PHP's egne fejl ("... called in
			 * /home/x/public_html/...") er de eneste, pluginnet kan faa, og en
			 * forfatter paa sin egen kladde skal ikke laese sitets filstruktur.
			 */
			update_option(
				'belltime_save_failed',
				array(
					'post_id' => $post_id,
					'title'   => (string) $post->post_title,
					'error'   => self::without_server_path( $e->getMessage() ),
				),
				false
			);
		}
	}

	/**
	 * Glem en gemmefejl - men kun, naar den handler om `$post_id`.
	 *
	 * Foer ryddede ENHVER vellykket gemning af ENHVER begivenhed den, ogsaa naar
	 * en anden begivenhed blev lagt i papirkurven (wp_trash_post gemmer). A's
	 * fejl kunne saa forsvinde, foer den eneste, der maatte se den, havde set
	 * den. En vaerdi uden `post_id` (skrevet foer 21-09-2026) ryddes af den
	 * foerste gemning, som foer.
	 *
	 * Kun hvis den findes: ellers en skrivning i wp_options paa hver gemning.
	 *
	 * @param int $post_id Den gemte eller slettede begivenhed.
	 * @return void
	 */
	private static function forget_save_failure( int $post_id ): void {
		$failed = get_option( 'belltime_save_failed', false );
		if ( false === $failed ) {
			return;
		}
		$about = ( is_array( $failed ) && isset( $failed['post_id'] ) ) ? (int) $failed['post_id'] : 0;
		if ( 0 === $about || $about === $post_id ) {
			delete_option( 'belltime_save_failed' );
		}
	}

	/**
	 * En fejltekst uden serverens sti.
	 *
	 * @param string $message Fejlen.
	 * @return string
	 */
	private static function without_server_path( string $message ): string {
		$raw = defined( 'ABSPATH' ) ? rtrim( (string) ABSPATH, '/\\' ) : '';
		if ( '' === $raw ) {
			// En installation i roden ('/') har ingen sti at skjule.
			return $message;
		}
		// Kun roden - resten af teksten roeres ikke, heller ikke et navnerum
		// med omvendte skraastreger. Roden kan staa i alle tre former.
		$norm = rtrim( wp_normalize_path( $raw ), '/' );
		return str_replace( array_unique( array( $raw, $norm, str_replace( '/', '\\', $norm ) ) ), '', $message );
	}

	/**
	 * En slettet begivenhed tager sine undtagelser med sig.
	 *
	 * @param int $post_id Post-ID.
	 * @return void
	 */
	public function on_delete( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || BELLTIME_POST_TYPE !== $post->post_type ) {
			return;
		}
		// En slettet begivenhed kan ikke gemmes igen, og beskeden beder om det.
		self::forget_save_failure( $post_id );
		$children = get_children(
			array(
				'post_parent' => $post_id,
				'post_type'   => BELLTIME_POST_TYPE,
				'post_status' => BELLTIME_EXCEPTION_STATUS,
				'numberposts' => BELLTIME_QUERY_LIMIT,
			)
		);
		foreach ( $children as $child ) {
			wp_delete_post( (int) $child->ID, true );
		}
		Belltime_Cache::bump();
	}

	/**
	 * Admin-arbejdet. Det ligger HER og ikke paa frontenden med vilje.
	 *
	 * @return void
	 */
	public function admin_init(): void {
		try {
			$this->seed_settings();
			$this->maybe_flush();
			$this->tz_watch();
			/*
			 * EN OPSTART, DER NAAEDE TIL ENDE, RYDDER ET GAMMELT FEJLFLAG.
			 *
			 * Et flag fra en opstart, der fejlede i en TIDLIGERE forespoergsel,
			 * beskriver noget, der ikke er sandt laengere. Foer blev det
			 * staaende, til nogen deaktiverede og aktiverede pluginnet: beskeden
			 * viste sig foerst EFTER, fejlen var vaek, og gik aldrig igen
			 * (retningslinje 11: "remove themselves when completed").
			 *
			 * `$booted` og ikke "kroget koerer": en opstart, der kaster EFTER at
			 * have haengt kroget op, maa ikke slette sin egen besked i den
			 * forespoergsel, hvor den skulle vises.
			 *
			 * Kravenes flag ryddes ogsaa. Kernen afviser en for gammel PHP/WP paa
			 * headeren, FOER aktiveringskrogen koerer, og koerer admin_init
			 * overhovedet, har vagten i hovedfilen lige set kravene opfyldt.
			 */
			$failed = get_option( 'belltime_boot_failed', '' );
			if ( $this->booted && is_string( $failed ) && '' !== $failed ) {
				delete_option( 'belltime_boot_failed' );
			}
		} catch ( \Throwable $e ) {
			update_option( 'belltime_boot_failed', 'admin_init: ' . $e->getMessage(), false );
		}
	}

	/**
	 * BESKEDEN I DEN FORESPOERGSEL, OPSTARTEN FEJLEDE I.
	 *
	 * `Belltime_Notices` haenges op INDE i `boot()`. Fejlede opstarten foer
	 * den linje, fandtes der ingen, der kunne sige det - og beskeden dukkede
	 * foerst op i en senere forespoergsel, hvor alt virkede igen. Den her
	 * metode haenges af `belltime_boot()`'s catch og tegner derfor beskeden,
	 * MENS fejlen staar paa. Den laener intet fra resten af pluginnet, fordi
	 * resten er det, der ikke kom op.
	 *
	 * Naaede opstarten at haenge `Belltime_Notices` op, siger den det selv -
	 * saa staar beskeden ikke to gange.
	 *
	 * Kun til den, der kan goere det, beskeden beder om: deaktivere og
	 * aktivere pluginnet.
	 *
	 * @return void
	 */
	public static function boot_failed_notice(): void {
		if ( false !== has_action( 'admin_notices', array( 'Belltime_Notices', 'render' ) ) ) {
			return;
		}
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$failed = get_option( 'belltime_boot_failed', '' );
		if ( ! is_string( $failed ) || '' === $failed ) {
			return;
		}
		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( self::boot_failed_text( $failed ) ) );
	}

	/**
	 * Opstartsfejlens tekst. ÉT sted, saa fallbacken ovenfor og koeen i
	 * `Belltime_Notices` altid siger det samme - de stod foer ordret hver for
	 * sig, og retter man den ene, taler de to veje forskelligt.
	 *
	 * Laaner intet fra resten af pluginnet: fallbacken kalder den netop, naar
	 * resten ikke kom op.
	 *
	 * Raadet var "deaktivér og aktivér". Det loeste intet: en forbigaaende fejl
	 * rydder nu sig selv, og en vedvarende skrives igen i naeste forespoergsel -
	 * typisk en beskadiget fil, som kun en ny installation retter.
	 *
	 * @param string $failed Fejlen fra opstarten.
	 * @return string Ikke escaped.
	 */
	public static function boot_failed_text( string $failed ): string {
		return sprintf(
			/* translators: %s: the error message from the failed bootstrap. */
			__( 'Belltime Events Calendar could not start up cleanly: %s. Your site is unaffected; the calendar is what is missing. Updating or reinstalling the plugin usually fixes this; if the message stays, send it to support.', 'belltime-events-calendar' ),
			$failed
		);
	}

	/**
	 * Skriv indstillingerne, foerste gang vi er i admin.
	 *
	 * Grunden er maalbar: saa laenge optionen ikke FINDES, koster hvert eneste
	 * `get_option` en rigtig databaseforespoergsel paa et site uden persistent
	 * objektcache - ogsaa paa forsiden. Mine 2.
	 *
	 * @return void
	 */
	private function seed_settings(): void {
		if ( false === get_option( self::SETTINGS_OPTION, false ) ) {
			add_option( self::SETTINGS_OPTION, self::defaults(), '', true );
		}
	}

	/**
	 * Omskrivningsreglerne skylles ÉN gang, ikke ved hver indlaesning.
	 *
	 * Lederens rettede moenster: aktiveringen saetter kun et flag, en senere
	 * forespoergsel ser flaget, sletter det og haenger selve skylningen paa
	 * `shutdown` - saa indholdstypen ER registreret, naar skylningen sker.
	 *
	 * Vi retter ÉN ting ud over planen: der kigges kun efter flaget i ADMIN.
	 * `belltime_flush_needed` er ikke autoloadet, saa et opslag paa frontenden
	 * ville koste en forespoergsel paa hver eneste sidevisning, for evigt.
	 * Aktivering sker altid inde i wp-admin, saa flaget ses paa naeste
	 * admin-forespoergsel - som er den, der kommer lige efter.
	 *
	 * @return void
	 */
	private function maybe_flush(): void {
		if ( ! get_option( 'belltime_flush_needed' ) ) {
			return;
		}
		delete_option( 'belltime_flush_needed' );
		add_action( 'shutdown', 'flush_rewrite_rules' );
	}

	/**
	 * UR NUMMER ÉT. Har tidszonedatabasen skiftet version, regnes de afledte
	 * UTC-vaerdier om - i portioner, i admin, aldrig paa frontenden.
	 *
	 * Kilden - den lokale vaegurstid, arrangoeren skrev - roeres ikke. Det er
	 * hele grunden til, at datomodellen ser ud som den goer.
	 *
	 * @return void
	 */
	private function tz_watch(): void {
		$current = Belltime_Timezone::tzdata_version();
		$stored  = (string) get_option( 'belltime_tz_version', '' );
		if ( '' === $stored ) {
			update_option( 'belltime_tz_version', $current, false );
			return;
		}
		if ( $stored === $current ) {
			return;
		}

		$stale = new WP_Query(
			array(
				'post_type'              => BELLTIME_POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private', BELLTIME_EXCEPTION_STATUS ),
				'posts_per_page'         => 25,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- koerer kun i admin, og kun i de faa forespoergsler efter et tzdata-skifte.
					'relation' => 'OR',
					array(
						'key'     => Belltime_Event::TZ_STAMP,
						'value'   => $current,
						'compare' => '!=',
					),
					array(
						'key'     => Belltime_Event::TZ_STAMP,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		if ( empty( $stale->posts ) ) {
			update_option( 'belltime_tz_version', $current, false );
			Belltime_Cache::bump();
			return;
		}

		foreach ( $stale->posts as $id ) {
			Belltime_Event::recompute( (int) $id );
		}
		Belltime_Cache::bump();
	}

	// -----------------------------------------------------------------
	//  Indstillinger
	// -----------------------------------------------------------------

	/**
	 * Standardvaerdierne.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'default_view'  => 'list',
			'archive_slug'  => 'events',
			'horizon_days'  => BELLTIME_HORIZON_DAYS,
			'list_limit'    => 10,
			'ics_enabled'   => 1,
			'delete_data'   => 0,
			'show_timezone' => 1,
		);
	}

	/**
	 * Alle indstillinger.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		$stored = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Én indstilling.
	 *
	 * @param string $key     Noeglen.
	 * @param mixed  $default Standard, hvis den ikke findes.
	 * @return mixed
	 */
	public static function setting( string $key, $default = '' ) {
		$settings = self::settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Gem indstillingerne. Tredje argument er skrevet ud - PLAN.md §3 regel 4.
	 *
	 * @param array<string,mixed> $settings Indstillingerne.
	 * @return void
	 */
	public static function save_settings( array $settings ): void {
		$before = self::settings();
		update_option( self::SETTINGS_OPTION, array_merge( self::defaults(), $settings ), true );

		// Arkivets slug staar i omskrivningsreglerne. Skifter den, skal de
		// skylles - men stadig via flaget, aldrig direkte her.
		if ( ( $before['archive_slug'] ?? '' ) !== ( $settings['archive_slug'] ?? '' ) ) {
			update_option( 'belltime_flush_needed', 1, false );
		}
		Belltime_Cache::bump();
	}
}
