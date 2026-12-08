<?php
/**
 * Menu, indstillingsside, faneregister, begivenhedslisten - og doerene til Pro.
 *
 * ÉN RUTE, IKKE TREDIVE. Al admin-interaktion i gratis-pluginnet gaar gennem
 * `admin_post_belltime_action` og `Belltime_Admin::dispatch()`. Rettighed og
 * nonce tjekkes ét sted, én gang, foer noget som helst laeses ud af
 * forespoergslen. Alternativet - en `admin_post_*`-handler per opgave, hver med
 * sin egen kontrol - er ét sted at glemme det per opgave.
 *
 * Alt raat input laeses OG renses inde i `dispatch()`, aldrig i de metoder den
 * kalder. Saa kan der ikke opstaa en sti, hvor en vaerdi naaede frem uden at
 * komme forbi noglen.
 *
 * VEJEN IND, 14-09-2026. Gennemgang A aktiverede pluginnet og fik "Plugin
 * activated." - og saa ingenting: to links i plugin-raekken, "No events found"
 * paa den tomme liste, og blokken naevnt intetsteds i wp-admin. Gennemgang B
 * kunne ikke se paa listen, HVORNAAR en begivenhed var. Derfor bor her ogsaa
 * plugin-raekkens links, startboksen, "When"-kolonnen og "Event updated".
 * Ingen af dem laver arbejde uden for vores egne skaerme.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin-siden.
 */
final class Belltime_Admin {

	/** Doerens navn. */
	const ACTION = 'belltime_action';

	/** Nonce-handlingen. */
	const NONCE = 'belltime_action';

	/** Indstillingssidens slug. */
	const PAGE = 'belltime-settings';

	/** Kolonnen paa begivenhedslisten - og dens sorteringsnoegle. */
	const WHEN_COLUMN = 'belltime_when';

	/**
	 * Bruger-meta, der husker, at linjen om tillaegget paa General er afvist.
	 *
	 * BRUGER-META OG IKKE EN OPTION - C2. En option ville skjule linjen for
	 * HELE sitet, fordi én redaktoer trykkede vaek. Den, der har set beskeden,
	 * er den, der har afvist den.
	 *
	 * DOER 6 AF SEKS (ejerens beslutning 15-09-2026). Noeglen gaelder KUN den
	 * linje. Hver afvislig doer har sin egen; der findes ingen global slukknap.
	 */
	const DISMISS_META = 'belltime_pro_line_dismissed';

	/** Opgaven, doeren kender, naar linjen skal afvises. */
	const DISMISS_TASK = 'dismiss_pro_line';

	/**
	 * Bruger-meta for linjen paa "Add event" - doer 4. Sin EGEN noegle: at
	 * skjule den skjuler ingen anden doer, og omvendt.
	 */
	const HINT_META = 'belltime_pro_hint_dismissed';

	/** Opgaven, "Hide" paa "Add event" sender. */
	const HINT_TASK = 'dismiss_pro_hint';

	/**
	 * Fanen, alle doere til Pro peger paa - doer 1.
	 *
	 * 'sync' og ikke 'import': Pro importerer ikke begivenheder til
	 * Events -> All events. Det holder en kopi i sin egen tabel og viser den i
	 * blokken, shortcoden og feedet (Pro's readme og Feeds-fane siger det
	 * ordret). Og 'import' er holdt ledig til OPGAVER.md's aabne beslutning om
	 * en gratis engangsimport.
	 */
	const PRO_TAB = 'sync';

	/**
	 * Indstillingssidens hook-suffiks, som `add_submenu_page` gav det.
	 *
	 * @var string
	 */
	private static string $page_hook = '';

	/**
	 * Haeng op.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'dispatch' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// FUND 6 og 16: plugin-raekken.
		add_filter( 'plugin_action_links_' . plugin_basename( BELLTIME_FILE ), array( __CLASS__, 'action_links' ) );

		// FUND 12: "Event updated", ikke "Post updated".
		add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
		add_filter( 'bulk_post_updated_messages', array( __CLASS__, 'bulk_messages' ), 10, 2 );

		// FUND 8: begivenhedslisten viser, HVORNAAR.
		add_filter( 'manage_' . BELLTIME_POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . BELLTIME_POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . BELLTIME_POST_TYPE . '_sortable_columns', array( __CLASS__, 'sortable_columns' ) );
		add_filter( 'disable_months_dropdown', array( __CLASS__, 'disable_months' ), 10, 2 );
		add_action( 'load-edit.php', array( __CLASS__, 'load_list' ) );
	}

	/**
	 * Undersiden. Den ligger under Begivenheder og ikke som en ny topmenu -
	 * retningslinje 11 handler om at kapre adminoplevelsen.
	 *
	 * @return void
	 */
	public static function menu(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . BELLTIME_POST_TYPE,
			__( 'Belltime settings', 'belltime-events-calendar' ),
			__( 'Settings', 'belltime-events-calendar' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'screen' )
		);
		self::$page_hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Stilarket paa begivenhedslisten og indstillingssiden.
	 *
	 * Redigeringsskaermen faar det af `Belltime_Meta_Box::assets()`. Ingen af
	 * dem laegger noget paa resten af wp-admin.
	 *
	 * @param string $hook Skaermens hook.
	 * @return void
	 */
	public static function assets( string $hook ): void {
		$ours = ( '' !== self::$page_hook && self::$page_hook === $hook );
		$list = false;
		if ( ! $ours && 'edit.php' === $hook ) {
			$screen = get_current_screen();
			$ours   = ( $screen instanceof WP_Screen && BELLTIME_POST_TYPE === $screen->post_type );
			$list   = $ours;
		}
		if ( ! $ours ) {
			return;
		}
		wp_enqueue_style(
			'belltime-admin',
			plugins_url( 'public/assets/belltime-admin.css', BELLTIME_FILE ),
			array(),
			BELLTIME_VERSION
		);

		/*
		 * DOER 2: scriptet flytter knappen op ved "Add event". Kun paa listen,
		 * og kun naar knappen ER der - en redaktoer, en Pro-kunde og den tomme
		 * liste faar intet script. Uden JavaScript staar knappen i tabellens
		 * topbjaelke.
		 */
		if ( $list && self::list_door_due() ) {
			wp_enqueue_script(
				'belltime-admin',
				plugins_url( 'public/assets/belltime-admin.js', BELLTIME_FILE ),
				array( 'wp-i18n' ),
				BELLTIME_VERSION,
				true
			);
		}
	}

	/**
	 * Adressen paa en fane.
	 *
	 * @param string $tab Fanens slug.
	 * @return string
	 */
	public static function page_url( string $tab = 'general' ): string {
		return add_query_arg(
			array(
				'post_type' => BELLTIME_POST_TYPE,
				'page'      => self::PAGE,
				'tab'       => $tab,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Indstillingssiden.
	 *
	 * @return void
	 */
	public static function screen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// SOEMMEN: et tillaeg registrerer sine egne faner her. Ejerens proeve nr. 13.
		$tabs = Belltime_Extensions::settings_tabs(
			array( 'general' => __( 'General', 'belltime-events-calendar' ) )
		);

		/*
		 * DOER 1: fanen om Pro. Den laegges til HER, EFTER filteret, og aldrig
		 * med `add_filter( 'belltime_settings_tabs' )`: hver doer spoerger
		 * soemmen, om et tillaeg er aktivt, ved at se, om nogen har registreret
		 * en fane. Gik vores egen fane gennem filteret, ville svaret altid vaere
		 * ja, og alle doere ville lukke sig selv for altid.
		 *
		 * `$doors` spoerges ÉN gang og styrer ALT om fanen: at den laegges til,
		 * dens maerke, dens indhold, og at et tillaegs fane saa IKKE tegnes.
		 * Gennemgang 15-09-2026, maalt: registrerede et tillaeg selv en fane med
		 * slug'en 'sync', fik den vores Pro-maerke, vores reklame som indhold, og
		 * dens egen skaerm blev aldrig tegnet. Er doerene lukkede, er en fane ved
		 * det navn tillaeggets, ikke vores.
		 */
		$doors = self::pro_doors_open();
		if ( $doors ) {
			$tabs[ self::PRO_TAB ] = __( 'Sync from other calendars', 'belltime-events-calendar' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- rent navigationsvalg mellem faner; der aendres ingenting.
		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		if ( ! isset( $tabs[ $active ] ) ) {
			$active = 'general';
		}
		$pro_tab = ( $doors && self::PRO_TAB === $active );

		$html = '<div class="wrap"><h1>' . esc_html__( 'Belltime Events Calendar', 'belltime-events-calendar' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- kvitteringen efter et redirect fra vores egen dispatcher, som selv har tjekket nonce.
		if ( isset( $_GET['belltime_done'] ) ) {
			$html .= '<div class="notice notice-success is-dismissible"><p>'
				. esc_html__( 'Saved.', 'belltime-events-calendar' ) . '</p></div>';
		}

		/*
		 * FUND 15: én enlig fane, "General", er en fane uden noget at skifte
		 * til. Fanerne tegnes foerst, naar et tillaeg har registreret sin egen.
		 */
		if ( count( $tabs ) > 1 ) {
			$html .= '<h2 class="nav-tab-wrapper">';
			foreach ( $tabs as $slug => $label ) {
				$html .= '<a class="nav-tab' . ( $slug === $active ? ' nav-tab-active' : '' ) . '" href="'
					. esc_url( self::page_url( (string) $slug ) ) . '">' . esc_html( (string) $label )
					// Fanen om Pro siger, at den ER om Pro, foer der klikkes.
					. ( $doors && self::PRO_TAB === $slug ? self::pro_badge() : '' ) . '</a>';
			}
			$html .= '</h2>';
		}

		if ( 'general' === $active ) {
			// FUND 15: vejen ind FOER reklamen. Den nye bruger skal foerst
			// vide, hvad han goer; tillaegget kommer bagefter.
			$html .= self::start_box( 'settings' );
			$html .= self::addon_line();
			$html .= self::general_tab();
		} elseif ( $pro_tab ) {
			$html .= self::pro_tab();
		}

		echo wp_kses( $html, self::allowed_html() );

		if ( 'general' !== $active && ! $pro_tab ) {
			// Et tillaegs fane tegner sig selv. Den echoer, den bygger ikke en
			// streng - saa vi kan ikke escape paa dens vegne, og den skal ikke
			// vaere inde i vores `wp_kses`. Den skal derimod ligge INDE i
			// `.wrap`, ellers laegger wp-admin den uden for indholdsomraadet.
			Belltime_Extensions::render_settings_tab( $active );
		}

		echo '</div>';
	}

	/**
	 * DOEREN. Rettighed og nonce, én gang, foerst.
	 *
	 * @return void
	 */
	public static function dispatch(): void {
		check_admin_referer( self::NONCE );

		$task     = isset( $_POST['belltime_task'] ) ? sanitize_key( wp_unslash( $_POST['belltime_task'] ) ) : '';
		$redirect = self::page_url();

		/*
		 * DE AFVISLIGE DOERE: opgave => sin EGEN bruger-meta. Ingen opgave
		 * skriver mere end sin egen noegle, saa der findes ingen global
		 * slukknap (ejerens beslutning 15-09-2026).
		 */
		$dismiss = array(
			self::DISMISS_TASK => self::DISMISS_META,
			self::HINT_TASK    => self::HINT_META,
		);
		if ( isset( $dismiss[ $task ] ) ) {
			/*
			 * C2: afvisningen skrives paa BRUGEREN. En option ville skjule
			 * linjen for hele sitet, fordi én redaktoer trykkede vaek.
			 * `manage_options` kraeves ikke - enhver, der kan se siden, maa
			 * kunne lukke en besked, der staar paa den.
			 *
			 * Doer 4's "Hide" kommer fra `fetch()` med `redirect: 'manual'`,
			 * saa omdirigeringen herunder indlaeser ingen side: redigeringen,
			 * brugeren er midt i, bliver staaende.
			 */
			$user = get_current_user_id();
			if ( $user > 0 ) {
				update_user_meta( $user, $dismiss[ $task ], '1' );
			}
			wp_safe_redirect( $redirect );
			exit;
		}

		if ( 'settings' === $task ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_safe_redirect( $redirect );
				exit;
			}
			Belltime_Plugin::save_settings(
				array(
					'default_view'  => isset( $_POST['default_view'] ) ? sanitize_key( wp_unslash( $_POST['default_view'] ) ) : 'list',
					'archive_slug'  => isset( $_POST['archive_slug'] ) ? sanitize_title( wp_unslash( $_POST['archive_slug'] ) ) : 'events',
					'horizon_days'  => isset( $_POST['horizon_days'] ) ? max( 1, min( Belltime_Query::MAX_SPAN_DAYS, absint( wp_unslash( $_POST['horizon_days'] ) ) ) ) : BELLTIME_HORIZON_DAYS,
					'list_limit'    => isset( $_POST['list_limit'] ) ? max( 1, min( 100, absint( wp_unslash( $_POST['list_limit'] ) ) ) ) : 10,
					'ics_enabled'   => isset( $_POST['ics_enabled'] ) ? 1 : 0,
					'show_timezone' => isset( $_POST['show_timezone'] ) ? 1 : 0,
					'delete_data'   => isset( $_POST['delete_data'] ) ? 1 : 0,
				)
			);
			wp_safe_redirect( add_query_arg( 'belltime_done', '1', $redirect ) );
			exit;
		}

		/*
		 * Undtagelser gaar IKKE gennem den her doer, og det er med vilje.
		 *
		 * En formular inde i en meta-boks ville ligge inde i redigeringsskaermens
		 * egen `<form>`, og en formular i en formular er ugyldig HTML, som
		 * browsere loeser hver sin vej. Alternativet - en state-aendrende GET
		 * med en nonce i adressen - er en adresse, en prefetcher kan finde paa
		 * at hente. Derfor er undtagelser felter i POSTENS egen formular og
		 * gemmes med posten. Se `Belltime_Meta_Box`.
		 */
		wp_safe_redirect( $redirect );
		exit;
	}

	// -----------------------------------------------------------------
	//  Vejen ind - fund 6
	// -----------------------------------------------------------------

	/**
	 * Plugin-raekkens links: "Settings" og "Add event" foran "Deactivate".
	 *
	 * DOER 5 (15-09-2026): og et link til fanen om Pro - paa VORES EGEN raekke,
	 * aldrig et banner over listen. "(Pro)" staar i linket, saa ingen klikker
	 * i den tro, at det er en gratis funktion.
	 *
	 * SIDST, EFTER KERNENS LINKS. Gennemgang 15-09-2026, maalt i en browser:
	 * foran "Deactivate" var det raekkens laengste link og skubbede
	 * "Deactivate" ned paa en anden linje. En admin, der rydder op, skal finde
	 * "Deactivate", hvor den plejer at staa - og en upsell foran den er
	 * paatraengende.
	 *
	 * @param mixed $links WordPress' egne - et filter kan faa hvad som helst.
	 * @return array<string,string>
	 */
	public static function action_links( $links ) {
		$links = is_array( $links ) ? $links : array();
		$own   = array();
		if ( current_user_can( 'manage_options' ) ) {
			$own['belltime-settings'] = '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'belltime-events-calendar' ) . '</a>';
		}
		if ( current_user_can( 'edit_posts' ) ) {
			$own['belltime-add'] = '<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . BELLTIME_POST_TYPE ) ) . '">' . esc_html__( 'Add event', 'belltime-events-calendar' ) . '</a>';
		}
		$pro = array();
		if ( self::pro_doors_open() ) {
			$pro['belltime-sync'] = '<a href="' . esc_url( self::page_url( self::PRO_TAB ) ) . '">' . esc_html__( 'Sync from Google Calendar (Pro)', 'belltime-events-calendar' ) . '</a>';
		}
		return array_merge( $own, $links, $pro );
	}

	/**
	 * Findes der én begivenhed - udgivet, planlagt, kladde, afventende, privat?
	 *
	 * `wp_count_posts()` er cachet af WordPress selv; undtagelsesposterne har
	 * deres egen status og taeller ikke med.
	 *
	 * @return bool
	 */
	public static function has_events(): bool {
		$counts = wp_count_posts( BELLTIME_POST_TYPE );
		foreach ( array( 'publish', 'future', 'draft', 'pending', 'private' ) as $status ) {
			if ( isset( $counts->$status ) && (int) $counts->$status > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * DEN FAELLES PORT for alle seks doere til Pro. Ejerens beslutning 15-09-2026.
	 *
	 * Ét sted, saa ingen doer kan glemme en graense:
	 *
	 *  1 · Sitets adresse findes. Uden den er der ingen side at vise Pro paa.
	 *  2 · Intet tillaeg er aktivt - spurgt gennem SOEMMEN (`settings_tabs`),
	 *      aldrig ved at lede efter et pluginnavn. Gratis kender ikke Pro.
	 *  3 · `manage_options`. Hver doer peger paa fanen om Pro, og fanen ligger
	 *      paa indstillingssiden, der kraever netop den rettighed. En redaktoer
	 *      maa ikke sendes hen til "Sorry, you are not allowed".
	 *      IKKE `install_plugins`: den bliver `do_not_allow` under
	 *      DISALLOW_FILE_MODS, som administrerede sites bruger - og dér er det
	 *      stadig administratoren, der beslutter koebet. Fanen siger det saa.
	 *  4 · Paa et netvaerk installerer kun en superadmin plugins. En
	 *      site-administrator faar ingen doer til noget, han ikke kan goere.
	 *
	 * @return bool
	 */
	public static function pro_doors_open(): bool {
		// `keys.php` skrives per produkt. I den her kopi er adressen sat, saa
		// PHPStan ser vagten som doed - den er til en kopi, hvor den ikke er.
		// @phpstan-ignore identical.alwaysFalse
		if ( '' === BELLTIME_HOME_URL ) {
			return false;
		}
		$tabs = Belltime_Extensions::settings_tabs( array() );
		if ( ! empty( $tabs ) ) {
			return false;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		return ! is_multisite() || current_user_can( 'manage_network_plugins' );
	}

	/**
	 * "Get started": to trin og en adresse. FUND 6.
	 *
	 * Gennemgang A: efter aktivering stod der "Plugin activated." og intet
	 * andet. Blokken var naevnt intetsteds i wp-admin, og shortcoden stod
	 * gemt i "What is running" mellem to fejlfindingstal. En ny bruger, der
	 * ikke ved, at en kalender skal SAETTES paa en side, har ikke et produkt.
	 *
	 * BLOKKENS NAVN LAESES AF REGISTRERINGEN, ikke skrevet af igen: saa staar
	 * her altid det navn, brugeren finder i blokvaelgeren - oversat, og ogsaa
	 * hvis `block.json` en dag kalder den noget andet. Faldbagud-strengen
	 * bruges kun, hvis blokken ikke er registreret.
	 *
	 * @param string $where 'list' (en besked paa den tomme liste) eller 'settings'.
	 * @return string
	 */
	public static function start_box( string $where = 'settings' ): string {
		$block = __( 'Belltime Events Calendar', 'belltime-events-calendar' );
		if ( class_exists( 'WP_Block_Type_Registry' ) ) {
			$type = WP_Block_Type_Registry::get_instance()->get_registered( 'belltime/events' );
			if ( $type instanceof WP_Block_Type && '' !== (string) $type->title ) {
				$block = (string) $type->title;
			}
		}

		$archive = function_exists( 'get_post_type_archive_link' ) ? (string) get_post_type_archive_link( BELLTIME_POST_TYPE ) : '';

		$class = ( 'list' === $where ) ? 'notice notice-info belltime-start' : 'belltime-start belltime-start-settings';

		$html  = '<div class="' . esc_attr( $class ) . '">';
		$html .= '<h2>' . esc_html__( 'Get started', 'belltime-events-calendar' ) . '</h2><ol>';

		$html .= '<li><strong>' . esc_html__( 'Add an event.', 'belltime-events-calendar' ) . '</strong> '
			. esc_html__( 'Give it a title, a date and a start time, then publish it.', 'belltime-events-calendar' );
		if ( current_user_can( 'edit_posts' ) ) {
			$html .= ' <a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=' . BELLTIME_POST_TYPE ) ) . '">'
				. esc_html__( 'Add event', 'belltime-events-calendar' ) . '</a>';
		}
		$html .= '</li>';

		$html .= '<li><strong>' . esc_html__( 'Show the calendar on a page.', 'belltime-events-calendar' ) . '</strong> '
			. esc_html(
				sprintf(
					/* translators: %s: the block's name in the block inserter, e.g. "Events calendar". */
					__( 'Edit a page and add the block "%s".', 'belltime-events-calendar' ),
					$block
				)
			)
			. ' ' . esc_html__( 'Not using the block editor? Paste this shortcode instead:', 'belltime-events-calendar' )
			. ' <code>[' . esc_html( Belltime_Shortcode::TAG ) . ']</code>';
		if ( current_user_can( 'edit_pages' ) ) {
			$html .= ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=page' ) ) . '">'
				. esc_html__( 'Add a page', 'belltime-events-calendar' ) . '</a>';
		}
		$html .= '</li></ol>';

		if ( '' !== $archive ) {
			$html .= '<p>' . esc_html__( 'Your events also have a page of their own:', 'belltime-events-calendar' )
				. ' <a href="' . esc_url( $archive ) . '">' . esc_html( $archive ) . '</a></p>';
		}

		/*
		 * DOER 3: kun paa den TOMME LISTE - det oejeblik, en ny bruger skal til
		 * at skrive sine foerste begivenheder ind, og maaske har dem et andet
		 * sted. Ikke i indstillingssidens udgave: dér staar fanen og linjen
		 * (doer 1 og 6) allerede, og tre gange Pro paa én skaerm er det
		 * "sparingly", retningslinje 11 beder om, ikke. Porten er ikke boksens
		 * egen: listen ses ogsaa af redaktoerer, og fanen er kun for
		 * `manage_options`. Mens linjen staar her, er knappen (doer 2) vaek -
		 * se `list_door_due()`.
		 *
		 * "CALENDAR BLOCK AND SHORTCODE", ikke "this calendar": linjen staar
		 * lige under "Your events also have a page of their own", og Pro's
		 * begivenheder faar hverken en side eller en plads i arkivet (de har
		 * event_id 0, og `archive_query()` tager kun event_id > 0).
		 */
		if ( 'list' === $where && self::pro_doors_open() ) {
			$html .= '<p class="belltime-start-pro">'
				. esc_html__( 'Already keep your events in Google Calendar, Outlook or iCloud? Belltime Pro, a paid add-on, can show them in your calendar block and shortcode and keep them up to date.', 'belltime-events-calendar' )
				. ' <a href="' . esc_url( self::page_url( self::PRO_TAB ) ) . '">' . esc_html__( 'How it works', 'belltime-events-calendar' ) . '</a></p>';
		}

		return $html . '</div>';
	}

	// -----------------------------------------------------------------
	//  Begivenhedslisten - fund 8
	// -----------------------------------------------------------------

	/**
	 * "When" lige efter titlen; "Date" hedder "Published".
	 *
	 * Gennemgang B, 80-all-events: listen havde elleve begivenheder og
	 * "Published 2026/09/14" ud for dem alle, og filteret tilboed kun
	 * udgivelsesmaaneder. For en kalender er udgivelsesdatoen den mindst
	 * interessante dato, der findes.
	 *
	 * @param mixed $columns Kolonnerne.
	 * @return array<string,string>
	 */
	public static function columns( $columns ) {
		$columns = is_array( $columns ) ? $columns : array();
		$out     = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$label = __( 'Published', 'belltime-events-calendar' );
			}
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out[ self::WHEN_COLUMN ] = __( 'When', 'belltime-events-calendar' );
			}
		}
		if ( ! isset( $out[ self::WHEN_COLUMN ] ) ) {
			$out[ self::WHEN_COLUMN ] = __( 'When', 'belltime-events-calendar' );
		}
		return $out;
	}

	/**
	 * "When"-cellen: starten i begivenhedens egen tid og gentagelsen i ord.
	 *
	 * Starten laeses af KILDEN - vaegurstid og zone - og ikke af den afledte
	 * UTC-vaerdi. En post uden gemt start faar en streg: `from_post()` ville
	 * ellers foreslaa "naeste hele time", og en liste maa ikke vise en tid,
	 * ingen har skrevet.
	 *
	 * @param string $column  Kolonnen.
	 * @param int    $post_id Posten.
	 * @return void
	 */
	public static function column( $column, $post_id ): void {
		if ( self::WHEN_COLUMN !== $column ) {
			return;
		}
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post || '' === (string) get_post_meta( $post->ID, Belltime_Event::START, true ) ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}

		$event  = Belltime_Event::from_post( $post );
		$start  = $event->start();
		$format = (string) get_option( 'date_format', 'j F Y' );
		if ( ! $event->all_day ) {
			$format .= ' ' . (string) get_option( 'time_format', 'H:i' );
		}
		$when = (string) wp_date( $format, (int) $start->getTimestamp(), Belltime_Timezone::zone( $event->timezone ) );
		if ( $event->timezone !== Belltime_Event::default_timezone() ) {
			$when .= ' (' . $event->timezone . ')';
		}

		$html = '<strong>' . esc_html( $when ) . '</strong>';
		$rule = self::describe_rule( $event->rrule );
		if ( '' !== $rule ) {
			$html .= '<br /><span class="belltime-when-rule">' . esc_html( $rule ) . '</span>';
		}
		echo wp_kses( $html, self::allowed_html() );
	}

	/**
	 * "When" kan sorteres.
	 *
	 * @param mixed $columns Sorterbare kolonner.
	 * @return array<string,string>
	 */
	public static function sortable_columns( $columns ) {
		$columns                      = is_array( $columns ) ? $columns : array();
		$columns[ self::WHEN_COLUMN ] = self::WHEN_COLUMN;
		return $columns;
	}

	/**
	 * Maanedsfilteret paa listen er UDGIVELSESmaaneder. Vaek for begivenheder.
	 *
	 * @param bool   $disable   Slaaet fra?
	 * @param string $post_type Indholdstypen.
	 * @return bool
	 */
	public static function disable_months( $disable, $post_type ) {
		return ( BELLTIME_POST_TYPE === $post_type ) ? true : (bool) $disable;
	}

	/**
	 * Sorteringen haenges KUN op paa begivenhedslisten.
	 *
	 * `load-edit.php` fyrer paa edit.php og intet andet sted, og vi spoerger
	 * skaermen, foer der haenges noget paa `pre_get_posts`. PLAN.md §8: intet
	 * globalt arbejde.
	 *
	 * @return void
	 */
	public static function load_list(): void {
		$screen = get_current_screen();
		if ( ! $screen instanceof WP_Screen || BELLTIME_POST_TYPE !== $screen->post_type ) {
			return;
		}
		add_action( 'pre_get_posts', array( __CLASS__, 'sort_query' ) );
		// Doer 2. `manage_posts_extra_tablenav` fyrer paa ALLE indlaegslister og
		// har intet posttype-argument - derfor haenges den op her, efter tjekket.
		add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'list_door' ) );
	}

	/**
	 * Sortér paa den GEMTE UTC-start.
	 *
	 * UTC og ikke vaegurstid: to begivenheder i hver sin tidszone kan kun
	 * sammenlignes paa ét ur. Den afledte vaerdi findes netop til det
	 * (se `class-event.php`).
	 *
	 * EXISTS ELLER NOT EXISTS i én navngiven clause-gruppe: en `meta_key` alene
	 * ville kaste kladder uden en gemt start ud af listen, bare fordi der blev
	 * klikket paa en kolonneoverskrift.
	 *
	 * @param mixed $query Forespoergslen - `pre_get_posts` giver en WP_Query.
	 * @return void
	 */
	public static function sort_query( $query ): void {
		if ( ! $query instanceof WP_Query || ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( self::WHEN_COLUMN !== $query->get( 'orderby' ) ) {
			return;
		}
		$query->set(
			'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- kun paa begivenhedslisten i admin, og kun naar der sorteres paa "When".
			array(
				'relation'                     => 'OR',
				self::WHEN_COLUMN              => array(
					'key'     => Belltime_Event::START_UTC,
					'compare' => 'EXISTS',
				),
				self::WHEN_COLUMN . '_missing' => array(
					'key'     => Belltime_Event::START_UTC,
					'compare' => 'NOT EXISTS',
				),
			)
		);
		$query->set( 'orderby', self::WHEN_COLUMN );
	}

	/**
	 * En gentagelsesregel i hverdagssprog: "Every month on the second Tuesday".
	 *
	 * `Belltime_RRule::summarise()` taler RFC 5545 ("weekly, on TU") og er til
	 * fejlfinding. Det her er til en arrangoer. Dele, byggeren ikke kan vise
	 * (BYMONTHDAY, BYHOUR ...), naevnes ikke enkeltvis - saetningen faar
	 * "(custom rule)", saa den aldrig ser mere praecis ud, end den er.
	 *
	 * @param string $rrule Reglen.
	 * @return string Tom for en enkeltstaaende begivenhed.
	 */
	public static function describe_rule( string $rrule ): string {
		if ( '' === trim( $rrule ) ) {
			return '';
		}
		$parsed   = Belltime_RRule::parse( $rrule );
		$parts    = $parsed['parts'];
		$freq     = isset( $parts['FREQ'] ) ? strtoupper( (string) $parts['FREQ'] ) : '';
		$interval = isset( $parts['INTERVAL'] ) ? max( 1, (int) $parts['INTERVAL'] ) : 1;

		$units = array(
			/* translators: %d: number of days between occurrences, always 2 or more. */
			'DAILY'   => array( __( 'Every day', 'belltime-events-calendar' ), __( 'Every %d days', 'belltime-events-calendar' ) ),
			/* translators: %d: number of weeks between occurrences, always 2 or more. */
			'WEEKLY'  => array( __( 'Every week', 'belltime-events-calendar' ), __( 'Every %d weeks', 'belltime-events-calendar' ) ),
			/* translators: %d: number of months between occurrences, always 2 or more. */
			'MONTHLY' => array( __( 'Every month', 'belltime-events-calendar' ), __( 'Every %d months', 'belltime-events-calendar' ) ),
			/* translators: %d: number of years between occurrences, always 2 or more. */
			'YEARLY'  => array( __( 'Every year', 'belltime-events-calendar' ), __( 'Every %d years', 'belltime-events-calendar' ) ),
		);
		if ( ! isset( $units[ $freq ] ) ) {
			return __( 'Custom repeat rule', 'belltime-events-calendar' );
		}

		$text   = ( 1 === $interval ) ? $units[ $freq ][0] : sprintf( $units[ $freq ][1], $interval );
		$custom = ! empty( $parsed['unsupported'] ) || isset( $parts['BYMONTHDAY'] ) || isset( $parts['BYMONTH'] ) || isset( $parts['BYSETPOS'] );

		if ( isset( $parts['BYDAY'] ) ) {
			$positions = array(
				1  => __( 'first', 'belltime-events-calendar' ),
				2  => __( 'second', 'belltime-events-calendar' ),
				3  => __( 'third', 'belltime-events-calendar' ),
				4  => __( 'fourth', 'belltime-events-calendar' ),
				-1 => __( 'last', 'belltime-events-calendar' ),
			);
			$names     = array();
			$ordinal   = null;
			foreach ( explode( ',', strtoupper( (string) $parts['BYDAY'] ) ) as $chunk ) {
				if ( ! preg_match( '/^([+-]?\d{1,2})?(SU|MO|TU|WE|TH|FR|SA)$/', trim( $chunk ), $m ) ) {
					$custom = true;
					continue;
				}
				$names[] = Belltime_Renderer::weekday_name( Belltime_RRule::DAYS[ $m[2] ], false );
				if ( '' !== $m[1] ) {
					$ordinal = (int) $m[1];
				}
			}
			if ( ! empty( $names ) ) {
				if ( null === $ordinal ) {
					/* translators: 1: e.g. "Every week", 2: weekday names, e.g. "Tuesday, Thursday". */
					$text = sprintf( __( '%1$s on %2$s', 'belltime-events-calendar' ), $text, implode( ', ', $names ) );
				} elseif ( 'MONTHLY' === $freq && isset( $positions[ $ordinal ] ) ) {
					/* translators: 1: e.g. "Every month", 2: "first", "second" ... "last", 3: weekday name. */
					$text = sprintf( __( '%1$s on the %2$s %3$s', 'belltime-events-calendar' ), $text, $positions[ $ordinal ], implode( ', ', $names ) );
				} else {
					$custom = true;
				}
			}
		}

		if ( isset( $parts['COUNT'] ) ) {
			$count = max( 1, (int) $parts['COUNT'] );
			/* translators: 1: e.g. "Every week on Tuesday", 2: how many times in total. */
			$text = sprintf( _n( '%1$s, %2$d time', '%1$s, %2$d times', $count, 'belltime-events-calendar' ), $text, $count );
		} elseif ( isset( $parts['UNTIL'] ) && preg_match( '/^(\d{4})(\d{2})(\d{2})/', (string) $parts['UNTIL'], $m ) ) {
			// Kun datoen: det er den, "Ends on" viser, og den, arrangoeren valgte.
			$utc  = Belltime_Timezone::zone( 'UTC' );
			$day  = new DateTimeImmutable( $m[1] . '-' . $m[2] . '-' . $m[3] . ' 12:00:00', $utc );
			$date = (string) wp_date( (string) get_option( 'date_format', 'j F Y' ), (int) $day->getTimestamp(), $utc );
			/* translators: 1: e.g. "Every week on Tuesday", 2: the last date. */
			$text = sprintf( __( '%1$s, until %2$s', 'belltime-events-calendar' ), $text, $date );
		}

		if ( $custom ) {
			/* translators: %s: e.g. "Every day". */
			$text = sprintf( __( '%s (custom rule)', 'belltime-events-calendar' ), $text );
		}
		return $text;
	}

	// -----------------------------------------------------------------
	//  Beskederne efter gem - fund 12
	// -----------------------------------------------------------------

	/**
	 * "Event updated. View event" - ikke "Post updated. View post".
	 *
	 * Samme ti pladser som kernens egen liste for indlaeg. Teksterne her er
	 * HTML, som WordPress skriver ud, saa alt dynamisk er escaped.
	 *
	 * @param mixed $messages Kernens beskeder.
	 * @return array<string,array<int,string|false>>
	 */
	public static function updated_messages( $messages ) {
		$messages = is_array( $messages ) ? $messages : array();
		$post     = get_post();
		if ( ! $post instanceof WP_Post || BELLTIME_POST_TYPE !== $post->post_type ) {
			return $messages;
		}

		$view    = ' <a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html__( 'View event', 'belltime-events-calendar' ) . '</a>';
		$preview = ' <a target="_blank" href="' . esc_url( (string) get_preview_post_link( $post ) ) . '">' . esc_html__( 'Preview event', 'belltime-events-calendar' ) . '</a>';

		$scheduled = '';
		if ( '' !== (string) $post->post_date && function_exists( 'mysql2date' ) ) {
			$scheduled = (string) mysql2date( (string) get_option( 'date_format', 'j F Y' ) . ' ' . (string) get_option( 'time_format', 'H:i' ), (string) $post->post_date );
		}

		$revision = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- kernens egen visningsparameter efter en gendannelse; der aendres ingenting.
		if ( isset( $_GET['revision'] ) && function_exists( 'wp_post_revision_title' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- se ovenfor.
			$revision_id = absint( wp_unslash( $_GET['revision'] ) );
			$revision    = sprintf(
				/* translators: %s: date and time of the revision. */
				esc_html__( 'Event restored to the version from %s.', 'belltime-events-calendar' ),
				esc_html( (string) wp_post_revision_title( $revision_id, false ) )
			);
		}

		$messages[ BELLTIME_POST_TYPE ] = array(
			0  => '',
			1  => esc_html__( 'Event updated.', 'belltime-events-calendar' ) . $view,
			2  => esc_html__( 'Custom field updated.', 'belltime-events-calendar' ),
			3  => esc_html__( 'Custom field deleted.', 'belltime-events-calendar' ),
			4  => esc_html__( 'Event updated.', 'belltime-events-calendar' ),
			5  => $revision,
			6  => esc_html__( 'Event published.', 'belltime-events-calendar' ) . $view,
			7  => esc_html__( 'Event saved.', 'belltime-events-calendar' ),
			8  => esc_html__( 'Event submitted.', 'belltime-events-calendar' ) . $preview,
			9  => sprintf(
				/* translators: %s: the date and time the event will be published. */
				esc_html__( 'Event scheduled to be published on %s.', 'belltime-events-calendar' ),
				'<strong>' . esc_html( $scheduled ) . '</strong>'
			) . $preview,
			10 => esc_html__( 'Event draft updated.', 'belltime-events-calendar' ) . $preview,
		);
		return $messages;
	}

	/**
	 * "3 events moved to the Bin" - ikke "3 posts".
	 *
	 * @param mixed $bulk_messages Kernens beskeder.
	 * @param mixed $bulk_counts   Antallene.
	 * @return array<string,array<string,string>>
	 */
	public static function bulk_messages( $bulk_messages, $bulk_counts ) {
		$bulk_messages = is_array( $bulk_messages ) ? $bulk_messages : array();
		$bulk_counts   = is_array( $bulk_counts ) ? $bulk_counts : array();
		$n             = static function ( string $key ) use ( $bulk_counts ): int {
			return isset( $bulk_counts[ $key ] ) ? (int) $bulk_counts[ $key ] : 0;
		};

		$bulk_messages[ BELLTIME_POST_TYPE ] = array(
			/* translators: %s: number of events. */
			'updated'   => _n( '%s event updated.', '%s events updated.', $n( 'updated' ), 'belltime-events-calendar' ),
			/* translators: %s: number of events. */
			'locked'    => _n( '%s event not updated, somebody is editing it.', '%s events not updated, somebody is editing them.', $n( 'locked' ), 'belltime-events-calendar' ),
			/* translators: %s: number of events. */
			'deleted'   => _n( '%s event permanently deleted.', '%s events permanently deleted.', $n( 'deleted' ), 'belltime-events-calendar' ),
			/* translators: %s: number of events. */
			'trashed'   => _n( '%s event moved to the Bin.', '%s events moved to the Bin.', $n( 'trashed' ), 'belltime-events-calendar' ),
			/* translators: %s: number of events. */
			'untrashed' => _n( '%s event restored from the Bin.', '%s events restored from the Bin.', $n( 'untrashed' ), 'belltime-events-calendar' ),
		);
		return $bulk_messages;
	}

	// -----------------------------------------------------------------

	/**
	 * Den afvislige linje om tillaegget paa General. C2 - og doer 6 af seks.
	 *
	 * HVORFOR DEN FINDES. `readme.txt` lovede en afvislig linje paa
	 * indstillingssiden, og den fandtes ikke i koden. Den blev bygget 01-09-2026
	 * som den ENESTE doer.
	 *
	 * EJERENS BESLUTNING 15-09-2026: de fleste brugere aabner aldrig
	 * indstillingerne, saa Pro vises nu ogsaa dér, hvor koeberen er - se
	 * `pro_doors_open()` og tabellen i PLAN.md §2.3. Linjen her beholder sine
	 * graenser:
	 *
	 *  1 · Den kan afvises VARIGT, og afvisningen staar paa BRUGEREN - i SIN
	 *      EGEN noegle. At lukke den lukker ingen anden doer.
	 *  2 · Den vises ikke, naar der allerede ER et tillaeg (den faelles port).
	 *  3 · "Read about it" peger paa fanen om Pro, ikke direkte ud af huset:
	 *      fanen siger, hvad Pro goer, og hvor begivenhederne havner, FOER
	 *      nogen sendes til sitet.
	 *
	 * `inline`: wp-admin flytter ellers enhver `.notice` op lige under
	 * overskriften - og saa stod reklamen igen foer startboksen (fund 15).
	 *
	 * @return string
	 */
	private static function addon_line(): string {
		if ( ! self::pro_doors_open() ) {
			return '';
		}

		$user = get_current_user_id();
		if ( $user > 0 && '' !== (string) get_user_meta( $user, self::DISMISS_META, true ) ) {
			return '';
		}

		return '<div class="notice notice-info inline belltime-addon-line"><p>'
			. esc_html__( 'Need to pull events in from Google Calendar, Outlook or iCloud? A separate paid add-on does that. Everything on this page works without it.', 'belltime-events-calendar' )
			. ' <a href="' . esc_url( self::page_url( self::PRO_TAB ) ) . '">'
			. esc_html__( 'Read about it', 'belltime-events-calendar' ) . '</a>'
			. '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />'
			. '<input type="hidden" name="belltime_task" value="' . esc_attr( self::DISMISS_TASK ) . '" />'
			. self::nonce_field()
			. '<button type="submit" class="button-link">' . esc_html__( 'Do not show this again', 'belltime-events-calendar' ) . '</button>'
			. '</form></div>';
	}

	/**
	 * Det lille "Pro"-maerke. Én streng, ét udseende, alle steder.
	 *
	 * @return string
	 */
	public static function pro_badge(): string {
		return ' <span class="belltime-pro-badge">' . esc_html__( 'Pro', 'belltime-events-calendar' ) . '</span>';
	}

	/**
	 * "Aabner i en ny fane" - synligt som en pil, og sagt til en skaermlaeser.
	 *
	 * Gennemgang 15-09-2026: to links aabnede en ny fane uden at sige det, og
	 * en skaermlaeser-bruger stod bagefter med en tilbageknap, der ikke virkede.
	 * Kernens `ExternalLink` goer praecis det her: en pil og en skjult tekst.
	 *
	 * @return string
	 */
	public static function new_tab_mark(): string {
		return '<span class="belltime-new-tab" aria-hidden="true">&#8599;</span><span class="screen-reader-text"> '
			. esc_html__( '(opens in a new tab)', 'belltime-events-calendar' ) . '</span>';
	}

	/**
	 * Knappens og plugin-raekkens tekst - doer 2 og 5 siger det samme.
	 *
	 * "SYNC", IKKE "IMPORT". Pro laegger ikke begivenheder ind under
	 * Events -> All events; det holder en kopi i sin egen tabel og viser den i
	 * blokken, shortcoden og feedet. En knap paa netop den liste, der sagde
	 * "Import", ville sende koeberen paa jagt efter begivenheder, der aldrig
	 * kommer dér. "Sync" er Pro's eget ord ("incoming synchronisation").
	 *
	 * @return string Escaped.
	 */
	private static function pro_door_label(): string {
		return esc_html__( 'Sync from Google Calendar', 'belltime-events-calendar' );
	}

	/**
	 * DOER 2: knappen paa begivenhedslisten.
	 *
	 * Kernen har INGEN krog mellem "Add event" og `<hr class="wp-header-end">`
	 * (edit.php i 7.1). Knappen tegnes derfor i tabellens topbjaelke - den krog
	 * fyrer ogsaa paa en tom liste - og `belltime-admin.js` flytter den op ved
	 * siden af "Add event", som WooCommerce goer med sine. Uden JavaScript
	 * bliver den staaende i topbjaelken, synlig.
	 *
	 * Tre ting, kernen ellers tager fra den:
	 *  · INGEN klasse `actions` - list-tables.css skjuler `.tablenav.top .actions`
	 *    under 782 px, altsaa paa enhver telefon.
	 *  · INGEN `<button>` eller `<input>` - den staar i `form#posts-filter`.
	 *  · Kun 'top'. Krogen fyrer ogsaa i bunden, naar der er raekker.
	 *
	 * @param mixed $which 'top' eller 'bottom', som krogen leverer det.
	 * @return void
	 */
	public static function list_door( $which ): void {
		if ( 'top' !== $which || ! self::list_door_due() ) {
			return;
		}
		$html = '<div class="alignleft belltime-pro-door-wrap"><a class="page-title-action belltime-pro-door" href="' . esc_url( self::page_url( self::PRO_TAB ) ) . '">'
			. self::pro_door_label() . self::pro_badge() . '</a></div>';
		echo wp_kses( $html, self::allowed_html() );
	}

	/**
	 * Skal knappen paa listen (doer 2) tegnes?
	 *
	 * IKKE MENS "GET STARTED" STAAR DER. Gennemgang 15-09-2026: den tomme
	 * liste - den foerste skaerm, en ny bruger arbejder paa - bar to doere til
	 * den samme fane, foer der var skrevet én begivenhed: knappen og linjen i
	 * startboksen (doer 3). Linjen er den bedste af de to i det oejeblik, fordi
	 * den forklarer sig selv. Knappen kommer med den foerste begivenhed, saa
	 * listen altid har praecis én doer. Spurgt gennem `start_box_due()`, saa de
	 * to aldrig kan skilles.
	 *
	 * @return bool
	 */
	private static function list_door_due(): bool {
		if ( ! self::pro_doors_open() ) {
			return false;
		}
		return ! ( class_exists( 'Belltime_Notices' ) && Belltime_Notices::start_box_due( 'edit', BELLTIME_POST_TYPE ) );
	}

	/**
	 * DOER 1: fanen "Sync from other calendars". Den, alle andre doere peger paa.
	 *
	 * RAEKKEFOELGEN (gennemgang 15-09-2026, maalt): fanen var 293 ord, og dens
	 * eneste knap stod sidst - under folden paa en baerbar (1366x657) og paa en
	 * telefon. Nu: hvad Pro goer, knappen, at alt andet er gratis - og FOERST
	 * derefter trinnene og det, en koeber skal vide foer han betaler.
	 *
	 * HVER SAETNING ER SAND OM PRO'S KODE, laest 15-09-2026:
	 *  · kilderne og "no API key": Feeds-fanen og `class-feed-source.php`.
	 *    Google-API'et er valgfrit og sammenklappet ("You never need it").
	 *  · trin 2 og 3: "Fetch now" findes kun som en knap paa raekken EFTER
	 *    "Save calendar" (`class-feeds-screen.php` `form()` og `row_buttons()`).
	 *  · "about once an hour ... when your site has visitors":
	 *    `wp_schedule_event(..., 'hourly', 'belltime_pro_sync')` paa WP-Cron,
	 *    som kun koerer ved trafik - Pro's egen tekst om et foraeldet feed.
	 *  · "several calendars": ingen graense i koden. "A status panel":
	 *    Feeds-fanens "Last fetched" og "State"; en fejlet hentning beholder
	 *    den sidste gode kopi.
	 *  · "not added to Events, All events and do not get an event page": Pro's
	 *    forekomster har event_id 0 og linker til kilden (`class-sync.php`
	 *    `occurrence()`), og `archive_query()` tager kun event_id > 0.
	 * IKKE "what changed" (vises ingen steder), IKKE "import" til listen, IKKE
	 * "real time", ingen pris - og IKKE Pro's abonnementsvilkaar. "Only new
	 * versions stop" var usandt mod `terms.html` §5 (support stopper ogsaa), og
	 * vilkaar er sitets, ikke et dashboards.
	 *
	 * @return string
	 */
	private static function pro_tab(): string {
		$html  = '<div class="belltime-pro-tab">';
		$html .= '<h2>' . esc_html__( 'Show events from Google Calendar, Outlook or iCloud in this calendar', 'belltime-events-calendar' ) . '</h2>';
		$html .= '<p>' . esc_html__( 'If your events already live in another calendar, you do not have to type them in twice. A separate paid add-on, Belltime Events Calendar Pro, subscribes to that calendar and keeps this one in step with it.', 'belltime-events-calendar' ) . '</p>';

		// Sitets egen side om Pro - den, Pro's egen koebsknap ogsaa bruger, og
		// med `trailingslashit` som dér: `keys.php` kraever ingen skraastreg.
		$html .= '<p class="belltime-pro-cta"><a class="button button-primary" href="' . esc_url( trailingslashit( BELLTIME_HOME_URL ) . 'pricing' ) . '" target="_blank" rel="noopener noreferrer">'
			. esc_html__( 'See Belltime Pro', 'belltime-events-calendar' ) . ' ' . self::new_tab_mark() . '</a></p>';

		$html .= '<p><strong>' . esc_html__( 'Everything in this plugin stays free.', 'belltime-events-calendar' ) . '</strong> '
			. esc_html__( 'Nothing here is locked, limited or switched off without the add-on.', 'belltime-events-calendar' ) . '</p>';

		/*
		 * Et site med DISALLOW_FILE_MODS: administratoren beslutter koebet, men
		 * kan ikke installere selv. Det siges, i stedet for at doeren skjules
		 * for den, der betaler.
		 */
		if ( ! current_user_can( 'install_plugins' ) ) {
			$html .= '<p class="description">' . esc_html__( 'Your account cannot install plugins on this site, so whoever manages plugins here would add it.', 'belltime-events-calendar' ) . '</p>';
		}

		$html .= '<h3>' . esc_html__( 'How it works', 'belltime-events-calendar' ) . '</h3><ol>';
		$html .= '<li>' . esc_html__( 'Copy the iCal address of your calendar. In Google Calendar this is the secret address in iCal format, and in Outlook it is the ICS link you get when you publish a calendar.', 'belltime-events-calendar' ) . '</li>';
		$html .= '<li>' . esc_html__( 'With the add-on installed, paste the address on its Feeds tab, which appears here under Events, Settings, and press "Save calendar".', 'belltime-events-calendar' ) . '</li>';
		$html .= '<li>' . esc_html__( 'Press "Fetch now" next to the saved calendar. After that, each calendar is fetched again about once an hour by the WordPress scheduler, which runs when your site has visitors.', 'belltime-events-calendar' ) . '</li>';
		$html .= '</ol>';

		$html .= '<h3>' . esc_html__( 'Good to know', 'belltime-events-calendar' ) . '</h3><ul>';
		$html .= '<li>' . esc_html__( 'It works with Google Calendar, Outlook and Microsoft 365, Apple iCloud, Nextcloud, Teamup and any other calendar that publishes an iCal (.ics) address. No API key and no sign-in to Google or Microsoft are needed.', 'belltime-events-calendar' ) . '</li>';
		$html .= '<li>' . esc_html__( 'You can add several calendars at once. A status panel shows when each one was last fetched and, if a fetch fails, what went wrong, while the last good copy stays on your site. Repeating events, cancelled dates and moved dates come across, and nothing is ever changed in the calendar they come from.', 'belltime-events-calendar' ) . '</li>';
		$html .= '<li>' . esc_html__( 'The events appear in your calendar block, your shortcode and your outgoing calendar feed. They are not added to Events, All events and do not get an event page of their own on your site: you change or delete them in the calendar they come from, and the change arrives with the next fetch.', 'belltime-events-calendar' ) . '</li>';
		$html .= '</ul>';

		return $html . '</div>';
	}

	/**
	 * Fanen "Generelt".
	 *
	 * FUND 15: siden talte programmoer - "Archive slug", "rules are flushed".
	 * Etiketterne siger nu, hvad indstillingen GOER for den besoegende.
	 * Omskrivningsreglerne skylles stadig én gang ved naeste admin-indlaesning
	 * (`Belltime_Plugin::save_settings()` og `maybe_flush()`); det er vores
	 * sag, ikke brugerens.
	 *
	 * @return string
	 */
	private static function general_tab(): string {
		$s = Belltime_Plugin::settings();

		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		$html .= '<input type="hidden" name="belltime_task" value="settings" />';
		$html .= self::nonce_field();

		$html .= '<table class="form-table" role="presentation"><tbody>';

		$html .= self::row(
			__( 'Default layout', 'belltime-events-calendar' ),
			'<select name="default_view" id="belltime-default-view">'
			. '<option value="list"' . selected( (string) $s['default_view'], 'list', false ) . '>' . esc_html__( 'List', 'belltime-events-calendar' ) . '</option>'
			. '<option value="month"' . selected( (string) $s['default_view'], 'month', false ) . '>' . esc_html__( 'Month', 'belltime-events-calendar' ) . '</option>'
			. '</select>'
		);

		$html .= self::row(
			__( 'Address of the events page', 'belltime-events-calendar' ),
			'<code>' . esc_html( home_url( '/' ) ) . '</code>'
			. '<input type="text" class="regular-text" name="archive_slug" id="belltime-archive-slug" value="' . esc_attr( (string) $s['archive_slug'] ) . '" aria-label="' . esc_attr__( 'Address of the events page', 'belltime-events-calendar' ) . '" /><code>/</code>'
			. '<p class="description">' . esc_html__( 'Your events are listed at this address, and each event has its own page under it. If you change it, links people already have to your events stop working.', 'belltime-events-calendar' ) . '</p>'
			. self::slug_clash_notice( (string) $s['archive_slug'] )
		);

		$html .= self::row(
			__( 'How far ahead to show', 'belltime-events-calendar' ),
			'<input type="number" min="1" max="400" name="horizon_days" id="belltime-horizon" value="' . esc_attr( (string) (int) $s['horizon_days'] ) . '" /> '
			. esc_html__( 'days', 'belltime-events-calendar' )
			. '<p class="description">' . esc_html__( 'Counted from today. Events further ahead are left out of lists and the calendar subscription.', 'belltime-events-calendar' ) . '</p>'
		);

		$html .= self::row(
			__( 'Events per list', 'belltime-events-calendar' ),
			'<input type="number" min="1" max="100" name="list_limit" id="belltime-limit" value="' . esc_attr( (string) (int) $s['list_limit'] ) . '" />'
		);

		$html .= self::row(
			__( 'Calendar subscription', 'belltime-events-calendar' ),
			'<label><input type="checkbox" name="ics_enabled" value="1"' . checked( ! empty( $s['ics_enabled'] ), true, false ) . ' /> '
			. esc_html__( 'Let visitors add your events to Google Calendar, Apple Calendar or Outlook', 'belltime-events-calendar' ) . '</label>'
			. '<p class="description">' . esc_html__( 'Subscription address:', 'belltime-events-calendar' ) . ' <code>' . esc_html( Belltime_ICS_Writer::feed_url() ) . '</code></p>'
		);

		$html .= self::row(
			__( 'Show the time zone', 'belltime-events-calendar' ),
			'<label><input type="checkbox" name="show_timezone" value="1"' . checked( ! empty( $s['show_timezone'] ), true, false ) . ' /> '
			. esc_html__( 'Name the time zone when an event takes place in a different one from your site', 'belltime-events-calendar' ) . '</label>'
		);

		$html .= self::row(
			__( 'When the plugin is deleted', 'belltime-events-calendar' ),
			'<label><input type="checkbox" name="delete_data" value="1"' . checked( ! empty( $s['delete_data'] ), true, false ) . ' /> '
			. esc_html__( 'Also delete my events', 'belltime-events-calendar' ) . '</label>'
			. '<p class="description">' . esc_html__( 'Off by default: deleting the plugin keeps your events, so reinstalling brings them back. If this is ticked when the plugin is deleted, the events are gone for good.', 'belltime-events-calendar' ) . '</p>'
		);

		$html .= '</tbody></table>';
		$html .= '<p class="submit"><button type="submit" class="button button-primary">'
			. esc_html__( 'Save settings', 'belltime-events-calendar' ) . '</button></p>';
		$html .= '</form>';

		$html .= self::facts();

		return $html;
	}

	/**
	 * Advar, naar arkivets slug ogsaa er en side.
	 *
	 * Standarden 'events' overtog en eksisterende /events/-side ved
	 * aktivering, tavst: posttypens arkiv vinder over siden i
	 * omskrivningsreglerne, og sideejeren opdager det foerst, naar siden er
	 * vaek. Her siges det ved feltet; intet aendres automatisk.
	 *
	 * @param string $slug Sluggen.
	 * @return string Tom, naar der ikke er et sammenfald.
	 */
	public static function slug_clash_notice( string $slug ): string {
		if ( '' === $slug || ! function_exists( 'get_page_by_path' ) ) {
			return '';
		}
		$page = get_page_by_path( $slug );
		if ( ! $page instanceof WP_Post ) {
			return '';
		}
		return '<p class="description belltime-slug-clash">' . esc_html(
			sprintf(
				/* translators: 1: the address, e.g. "events", 2: the title of the page with the same address. */
				__( 'A page already lives at /%1$s/ ("%2$s"). The events page takes that address over, so choose another address here or change the address of that page.', 'belltime-events-calendar' ),
				$slug,
				(string) $page->post_title
			)
		) . '</p>';
	}

	/**
	 * Fejlfindingstallene, sammenklappet nederst. FUND 15.
	 *
	 * De stod foer som "What is running" aabent paa siden, med shortcoden
	 * klemt ind mellem "Time zone database" og "Extension API version".
	 * Shortcoden staar nu i startboksen; tallene er til support.
	 *
	 * @return string
	 */
	private static function facts(): string {
		return '<details class="belltime-facts"><summary>' . esc_html__( 'Troubleshooting information', 'belltime-events-calendar' ) . '</summary>'
			. '<p class="description">' . esc_html__( 'Support may ask you for these.', 'belltime-events-calendar' ) . '</p>'
			. '<table class="widefat striped"><tbody>'
			. '<tr><td>' . esc_html__( 'Plugin version', 'belltime-events-calendar' ) . '</td><td><code>' . esc_html( BELLTIME_VERSION ) . '</code></td></tr>'
			. '<tr><td>' . esc_html__( 'Site time zone', 'belltime-events-calendar' ) . '</td><td><code>' . esc_html( Belltime_Event::default_timezone() ) . '</code></td></tr>'
			. '<tr><td>' . esc_html__( 'Time zone data version', 'belltime-events-calendar' ) . '</td><td><code>' . esc_html( Belltime_Timezone::tzdata_version() ) . '</code></td></tr>'
			. '<tr><td>' . esc_html__( 'Add-on interface version', 'belltime-events-calendar' ) . '</td><td><code>' . esc_html( (string) BELLTIME_API_VERSION ) . '</code></td></tr>'
			. '</tbody></table></details>';
	}

	/**
	 * Én raekke i en form-table.
	 *
	 * @param string $label Etiketten.
	 * @param string $field Feltet, faerdigt escaped.
	 * @return string
	 */
	private static function row( string $label, string $field ): string {
		return '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $field . '</td></tr>';
	}

	/**
	 * Nonce-feltet som streng.
	 *
	 * @return string
	 */
	public static function nonce_field(): string {
		return wp_nonce_field( self::NONCE, '_wpnonce', true, false );
	}

	/**
	 * Hvad `wp_kses` maa slippe igennem.
	 *
	 * `wp_kses` er her ikke pynt: den er den escaping, PHPCS' EscapeOutput-sniff
	 * genkender, OG den er en rigtig sidste sikring paa en formular, der er sat
	 * sammen af strenge.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function allowed_html(): array {
		$attrs = array(
			'id'          => true,
			'class'       => true,
			'style'       => true,
			'name'        => true,
			'value'       => true,
			'type'        => true,
			'checked'     => true,
			'selected'    => true,
			'disabled'    => true,
			'readonly'    => true,
			'min'         => true,
			'max'         => true,
			'step'        => true,
			'rows'        => true,
			'cols'        => true,
			'placeholder' => true,
			'for'         => true,
			'href'        => true,
			'target'      => true,
			'rel'         => true,
			'title'       => true,
			'scope'       => true,
			'colspan'     => true,
			'role'        => true,
			'method'      => true,
			'action'      => true,
			'datetime'    => true,
			'label'       => true,
			// FUND 11: "Advanced" er en <details>, der aabnes af sig selv, naar
			// reglen er noget, byggeren ikke kan vise.
			'open'        => true,
			'data-belltime' => true,
			// wp_kses' egen undtagelse gaelder kun data-*. Uden de her blev
			// hver aria-label i Occurrences-boksen strippet, saa en
			// skaermlaeser moedte tre navnloese felter per raekke.
			'aria-label'       => true,
			'aria-describedby' => true,
			'aria-hidden'      => true,
			'aria-live'        => true,
			'aria-current'     => true,
		);

		$tags = array(
			'div', 'p', 'span', 'label', 'strong', 'em', 'small', 'code', 'pre', 'br', 'hr',
			'h1', 'h2', 'h3', 'h4', 'nav', 'ul', 'ol', 'li', 'a', 'time', 'abbr',
			'form', 'input', 'select', 'option', 'optgroup', 'textarea', 'button',
			'fieldset', 'legend', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
			'details', 'summary',
		);

		$out = array();
		foreach ( $tags as $tag ) {
			$out[ $tag ] = $attrs;
		}
		return $out;
	}
}
