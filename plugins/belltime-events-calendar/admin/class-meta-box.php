<?php
/**
 * Dato, tid, tidszone og gentagelse paa redigeringsskaermen.
 *
 * TO META-BOKSE:
 *
 *  1 · "When and where" - KILDEN. Lokal vaegurstid, varighed, tidszone,
 *      gentagelsesregel, sted, arrangoer, link.
 *  2 · "Occurrences"    - undtagelserne. Flyt eller aflys ÉN forekomst uden
 *      at roere serien.
 *
 * UNDTAGELSERNE ER FELTER I POSTENS EGEN FORMULAR og gemmes med posten. En
 * formular inde i en meta-boks ville ligge inde i redigeringsskaermens egen
 * `<form>`, og det er ugyldig HTML. Det giver ogsaa ét nonce-tjek og ét
 * rettighedstjek for hele skaermen i stedet for ét per knap.
 *
 * MINE 1's modstykke: kun undtagelser bliver poster. Der er ikke ét
 * `wp_insert_post` i udfoldningsstien - `class-query.php` og `class-rrule.php`
 * skriver ikke i databasen overhovedet.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta-bokse paa begivenheden.
 */
final class Belltime_Meta_Box {

	/** Nonce-handlingen. */
	const NONCE = 'belltime_event_meta';

	/** Nonce-feltets navn. */
	const NONCE_FIELD = 'belltime_event_nonce';

	/** Hvor mange forekomster undtagelses-boksen viser. */
	const OCCURRENCE_ROWS = 25;

	/**
	 * Konteksten lige under titlen. WordPress kender den ikke og tegner den
	 * derfor ingen andre steder - kun dér, `after_title()` beder om den.
	 */
	const AFTER_TITLE = 'belltime_after_title';

	/**
	 * Vaern mod genindtraeden: at gemme en undtagelse er selv en `wp_insert_post`
	 * paa den samme indholdstype, og saa fyrer `save_post` igen - med foraeldrens
	 * `$_POST` stadig i luften.
	 *
	 * @var bool
	 */
	private static bool $saving = false;

	/**
	 * Raekker, hvor "Moved" blev valgt uden en dato. C8(c).
	 *
	 * Samles under gemningen og skrives paa posten, saa boksen kan sige det ved
	 * naeste tegning. En tavs halv-handling er praecis det, produktet er bygget
	 * imod.
	 *
	 * @var string[]
	 */
	private static array $incomplete = array();

	/**
	 * Haeng op.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'classic_editor' ), 10, 2 );
		add_action( 'edit_form_after_title', array( __CLASS__, 'after_title' ) );
		add_action( 'add_meta_boxes_' . BELLTIME_POST_TYPE, array( __CLASS__, 'add' ) );
		add_filter( 'default_hidden_meta_boxes', array( __CLASS__, 'hidden_boxes' ), 10, 2 );
		add_action( 'save_post_' . BELLTIME_POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Kernens bokse, en begivenhed sjaeldent bruger, er skjult som standard.
	 *
	 * HOVEDSESSIONENS MAALING 14-09-2026 (`ny-1366.png`): "Excerpt", "Custom
	 * Fields" og "Author" stod aabne mellem beskrivelsen og Occurrences, saa
	 * undtagelserne endte fire skaermhoejder nede. WordPress skjuler dem selv
	 * paa indlaeg og sider - `get_hidden_meta_boxes()` giver kun `slugdiv` til
	 * en custom post type.
	 *
	 * DET ER KUN STANDARDEN. Filteret koerer kun, saa laenge brugeren ikke selv
	 * har valgt i "Screen Options", og hans valg vinder altid.
	 *
	 * @param mixed $hidden Skjulte bokse.
	 * @param mixed $screen Skaermen.
	 * @return string[]
	 */
	public static function hidden_boxes( $hidden, $screen ) {
		$hidden = is_array( $hidden ) ? $hidden : array();
		if ( ! $screen instanceof WP_Screen || BELLTIME_POST_TYPE !== $screen->post_type ) {
			return $hidden;
		}
		foreach ( array( 'postexcerpt', 'postcustom', 'authordiv', 'revisionsdiv' ) as $id ) {
			if ( ! in_array( $id, $hidden, true ) ) {
				$hidden[] = $id;
			}
		}
		return $hidden;
	}

	/**
	 * Stilarket - kun paa begivenhedens egen skaerm.
	 *
	 * @param string $hook Skaermens hook.
	 * @return void
	 */
	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen instanceof WP_Screen || BELLTIME_POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style(
			'belltime-admin',
			plugins_url( 'public/assets/belltime-admin.css', BELLTIME_FILE ),
			array(),
			BELLTIME_VERSION
		);

		/*
		 * C8(a): gentagelses-UX. Scriptet ligger paa DEN HER SKAERM og ingen
		 * andre - samme afgraensning som stilarket. Det er ren hjaelp: hver
		 * vaerdi kan saettes og gemmes uden det, og PHP tjekker alt igen.
		 */
		wp_enqueue_script(
			'belltime-admin',
			plugins_url( 'public/assets/belltime-admin.js', BELLTIME_FILE ),
			// `wp-a11y`: doer 4's afvisning fortaeller en skaermlaeser, at
			// linjen er vaek (gennemgang 15-09-2026). Kernens egen, altid der.
			array( 'wp-i18n', 'wp-a11y' ),
			BELLTIME_VERSION,
			true
		);
		if ( function_exists( 'wp_set_script_translations' ) ) {
			// Samme grund som C7: uden det her naar sprogpakkerne aldrig JS'en.
			wp_set_script_translations( 'belltime-admin', 'belltime-events-calendar' );
		}
	}

	/**
	 * En begivenhed aabner i den klassiske editor.
	 *
	 * EJERENS FOERSTE TEST, 14-09-2026: i blokeditoren laa "When and where" i
	 * skuffen "Meta Boxes" helt nederst, KLAPPET SAMMEN paa et frisk site. Maalt
	 * i fem vinduer fra 1280x650 til 2560x1300: datofeltet havde hoejden 0 i
	 * dem alle. En ny bruger saa en titel og en tom tekstflade og intet om,
	 * hvornaar begivenheden var - i en kalender er det hele produktet. 703
	 * proever fangede det ikke, fordi de maalte, at felterne GEMMER, ikke at
	 * man kan SE dem.
	 *
	 * Den klassiske editor tegner boksene i siden selv, og `after_title()`
	 * saetter kilden lige under titlen. Blokeditoren giver en begivenhed
	 * ingenting, den har brug for: beskrivelsen er en tekst, og alt andet er
	 * felter.
	 *
	 * Prioritet 10 med vilje. Vil et site have blokeditoren tilbage, er det ét
	 * `add_filter( 'use_block_editor_for_post_type', ..., 20, 2 )` - og saa
	 * flytter `add()` selv boksen tilbage til en kontekst, blokeditoren kender.
	 *
	 * @param bool   $use       Om blokeditoren bruges.
	 * @param string $post_type Indholdstypen.
	 * @return bool
	 */
	public static function classic_editor( $use, $post_type ) {
		return ( BELLTIME_POST_TYPE === $post_type ) ? false : $use;
	}

	/**
	 * Tegn kilden lige under titlen, over beskrivelsen.
	 *
	 * I den klassiske editor ligger 'normal' UNDER tekstfeltet, og det er
	 * 300 px nede - under folden paa en baerbar. Datoen er det foerste, en
	 * arrangoer skal udfylde, saa den staar foerst.
	 *
	 * @param mixed $post Posten, som krogen leverer den - tjekkes nedenfor.
	 * @return void
	 */
	public static function after_title( $post ): void {
		if ( ! $post instanceof WP_Post || BELLTIME_POST_TYPE !== $post->post_type ) {
			return;
		}
		do_meta_boxes( get_current_screen(), self::AFTER_TITLE, $post );
	}

	/**
	 * Registrér boksene.
	 *
	 * @return void
	 */
	public static function add(): void {
		/*
		 * Konteksten foelger editoren. Blokeditoren tegner kun 'normal',
		 * 'advanced' og 'side' - en boks i vores egen kontekst ville dér
		 * forsvinde helt, og det er vaerre end skuffen. `use_block_editor_for_post_type`
		 * og ikke `..._for_post`: den sidste svarer altid nej under
		 * blokeditorens eget meta-box-loader-kald.
		 */
		$context = ( function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( BELLTIME_POST_TYPE ) )
			? 'normal'
			: self::AFTER_TITLE;

		add_meta_box(
			'belltime-when',
			__( 'When and where', 'belltime-events-calendar' ),
			array( __CLASS__, 'render_when' ),
			BELLTIME_POST_TYPE,
			$context,
			'high'
		);
		/*
		 * 'high' og ikke 'default': kernens bokse (uddrag, egne felter,
		 * forfatter) registreres i 'normal' med 'core', og 'core' tegnes FOER
		 * 'default'. Occurrences staar nu lige under beskrivelsen.
		 */
		add_meta_box(
			'belltime-occurrences',
			__( 'Occurrences', 'belltime-events-calendar' ),
			array( __CLASS__, 'render_occurrences' ),
			BELLTIME_POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Boks 1: kilden.
	 *
	 * @param WP_Post $post Posten.
	 * @return void
	 */
	public static function render_when( WP_Post $post ): void {
		$event = Belltime_Event::from_post( $post );
		$rule  = Belltime_RRule::parse( $event->rrule );
		$parts = $rule['parts'];

		$start = $event->start();
		$date  = $start->format( 'Y-m-d' );
		$time  = $start->format( 'H:i' );

		/*
		 * KILDEN ER VAEGURSTID + VARIGHED SOM TAL (se `class-event.php`). Det
		 * er det, der holder en totimers koncert to timer lang ogsaa natten,
		 * uret stilles - men det er vores sag, ikke arrangoerens, og det staar
		 * derfor her og ikke paa skaermen (fund 10, 14-09-2026).
		 *
		 * FUND 3: en heldag tegnede "0 hours 0 minutes". Fjernede man fluebenet
		 * uden JavaScript, gemtes 0 minutter - "21:00 - 21:00". Timefeltet
		 * ignoreres, saa laenge fluebenet er sat, saa det kan lige saa godt
		 * staa paa noget, der giver mening, den dag det fjernes.
		 */
		$hours   = $event->all_day ? 1 : intdiv( $event->duration, 60 );
		$minutes = $event->all_day ? 0 : ( $event->duration % 60 );
		$days    = $event->all_day ? max( 1, $event->duration ) : 1;

		$html  = wp_nonce_field( self::NONCE, self::NONCE_FIELD, true, false );
		$html .= '<table class="form-table belltime-meta" role="presentation"><tbody>';

		$html .= self::row(
			__( 'Starts', 'belltime-events-calendar' ),
			'<input type="date" name="belltime_date" id="belltime-date" value="' . esc_attr( $date ) . '" /> '
			. '<input type="time" name="belltime_time" id="belltime-time" value="' . esc_attr( $time ) . '" />'
			. '<p class="description">' . esc_html__( 'The local time where the event takes place.', 'belltime-events-calendar' ) . '</p>'
		);

		$html .= self::row(
			__( 'All day', 'belltime-events-calendar' ),
			'<label><input type="checkbox" name="belltime_all_day" id="belltime-all-day" value="1"' . checked( $event->all_day, true, false ) . ' /> '
			. esc_html__( 'This event has no start time', 'belltime-events-calendar' ) . '</label>'
		);

		/*
		 * FUND 11: "days - used only when all day is ticked" stod der ogsaa, naar
		 * det ikke var sat. De to halvdele ligger i hver sit element, og
		 * scriptet viser den, der gaelder. Uden JavaScript staar begge - og
		 * etiketten siger saa selv, hvornaar dagene bruges.
		 */
		$html .= self::row(
			__( 'Lasts', 'belltime-events-calendar' ),
			'<span id="belltime-lasts-time" class="belltime-lasts">'
			. '<input type="number" min="0" max="168" name="belltime_hours" id="belltime-hours" value="' . esc_attr( (string) $hours ) . '" /> '
			. esc_html__( 'hours', 'belltime-events-calendar' ) . ' '
			. '<input type="number" min="0" max="59" step="5" name="belltime_minutes" id="belltime-minutes" value="' . esc_attr( (string) $minutes ) . '" /> '
			. esc_html__( 'minutes', 'belltime-events-calendar' )
			. '</span> '
			. '<span id="belltime-lasts-days" class="belltime-lasts">'
			. '<input type="number" min="1" max="366" name="belltime_days" id="belltime-days" value="' . esc_attr( (string) $days ) . '" /> '
			. esc_html__( 'days (for an all-day event)', 'belltime-events-calendar' )
			. '</span>'
		);

		$html .= self::row(
			__( 'Time zone', 'belltime-events-calendar' ),
			self::timezone_select( $event->timezone )
			. '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: the site's own time zone, e.g. Europe/Copenhagen. */
					__( 'Your site uses %s. Only change this for an event that takes place in another time zone.', 'belltime-events-calendar' ),
					Belltime_Event::default_timezone()
				)
			) . '</p>'
		);

		$html .= '</tbody></table>';

		$html .= '<h3>' . esc_html__( 'Repeats', 'belltime-events-calendar' ) . '</h3>';
		$html .= '<table class="form-table belltime-meta" role="presentation"><tbody>';
		$html .= self::recurrence_rows( $parts, $event );
		$html .= '</tbody></table>';

		$html .= '<h3>' . esc_html__( 'Where and who', 'belltime-events-calendar' ) . '</h3>';
		$html .= '<table class="form-table belltime-meta" role="presentation"><tbody>';
		$html .= self::row(
			__( 'Place', 'belltime-events-calendar' ),
			'<input type="text" class="large-text" name="belltime_location" id="belltime-location" value="' . esc_attr( $event->location ) . '" />'
		);
		$html .= self::row(
			__( 'Organiser', 'belltime-events-calendar' ),
			'<input type="text" class="large-text" name="belltime_organizer" id="belltime-organizer" value="' . esc_attr( $event->organizer ) . '" />'
		);
		$html .= self::row(
			__( 'Link', 'belltime-events-calendar' ),
			'<input type="text" class="large-text" name="belltime_url" id="belltime-url" value="' . esc_attr( $event->link ) . '" />'
		);
		$html .= '</tbody></table>';

		$html .= self::pro_hint( $post );

		echo wp_kses( $html, Belltime_Admin::allowed_html() );
	}

	/**
	 * DOER 4: én stille linje nederst i "When and where" paa "Add event".
	 *
	 * HVORNAAR: kun paa en NY begivenhed (`auto-draft` er post-new.php's
	 * pladsholder), og kun naar der allerede findes én. Det er ved den anden,
	 * at dobbelt indtastning goer ondt - den foerste skriver man for at se,
	 * hvordan det virker. Aldrig, naar en eksisterende begivenhed redigeres.
	 *
	 * DEN LIGGER INDE I KERNENS `<form id="post">`. Derfor:
	 *  · INGEN formular og INGEN navngivne felter. `Belltime_Admin::nonce_field()`
	 *    ville skrive et andet `_wpnonce` og `_wp_http_referer` ind i postens
	 *    formular, og saa fejler gemningen med "link expired".
	 *  · Afvisningen er `type="button"` og sender opgaven med `fetch()` fra
	 *    `belltime-admin.js`. Nonce'n staar i `data-belltime`, den eneste
	 *    data-attribut, `allowed_html()` slipper igennem.
	 *  · `hide-if-no-js`: uden JavaScript er knappen vaek (kernens egen klasse -
	 *    `hidden` ville wp_kses strippe). Linjen staar saa bare.
	 *  · "How it works" aabner i en ny fane: det, brugeren har skrevet, bliver.
	 *    Og det SIGES - pilen og `Belltime_Admin::new_tab_mark()`.
	 *
	 * GENNEMGANG 15-09-2026 (tastatur, skaermlaeser, telefon):
	 *  · Knappen hed "Hide" - "skjul hvad?" for en skaermlaeser - og stod med
	 *    ét mellemrum efter linket, saa de to blev laest som "How it works
	 *    Hide". Nu hedder den det samme som linjen paa General, "Do not show
	 *    this again": den er lige saa varig, og brugeren ved, at den ikke
	 *    kommer igen. Et prik-tegn skiller de to, og CSS'en giver begge et
	 *    klikmaal paa mindst 24 px (WCAG 2.5.8).
	 *  · "calendar block and shortcode", ikke "your calendar": Pro's
	 *    begivenheder faar ingen side og ingen plads i arkivet.
	 *
	 * @param WP_Post $post Posten.
	 * @return string
	 */
	private static function pro_hint( WP_Post $post ): string {
		if ( 'auto-draft' !== $post->post_status || ! Belltime_Admin::has_events() || ! Belltime_Admin::pro_doors_open() ) {
			return '';
		}
		$user = get_current_user_id();
		if ( $user <= 0 || '' !== (string) get_user_meta( $user, Belltime_Admin::HINT_META, true ) ) {
			return '';
		}
		return '<p class="description belltime-pro-hint">'
			. esc_html__( 'Copying this from Google Calendar or Outlook? Belltime Pro, a paid add-on, can show those events in your calendar block and shortcode, so you do not have to type them in.', 'belltime-events-calendar' )
			. ' <a href="' . esc_url( Belltime_Admin::page_url( Belltime_Admin::PRO_TAB ) ) . '" target="_blank" rel="noopener noreferrer">'
			. esc_html__( 'How it works', 'belltime-events-calendar' ) . ' ' . Belltime_Admin::new_tab_mark() . '</a>'
			. '<span class="belltime-pro-hint-sep hide-if-no-js" aria-hidden="true"> &middot; </span>'
			. '<button type="button" class="button-link hide-if-no-js belltime-pro-hint-hide" data-belltime="' . esc_attr( wp_create_nonce( Belltime_Admin::NONCE ) ) . '">'
			. esc_html__( 'Do not show this again', 'belltime-events-calendar' ) . '</button></p>';
	}

	/**
	 * Boks 2: undtagelserne.
	 *
	 * @param WP_Post $post Posten.
	 * @return void
	 */
	public static function render_occurrences( WP_Post $post ): void {
		$event = Belltime_Event::from_post( $post );

		/*
		 * C8(c): sidste gems ufuldstaendige flytninger. Beskeden laeses OG
		 * SLETTES her, saa den staar én gang og ikke bliver ved.
		 *
		 * FUND 5: den samme besked staar nu ogsaa OEVERST (`notes()`), og den
		 * kommer foerst paa siden - `admin_notices` fyrer i sidehovedet, foer
		 * boksene tegnes. Derfor laeser `notes()` uden at slette, og det er
		 * STADIG kun her, den slettes. Og det sker FOER en eventuel tidlig
		 * udgang, saa en serie, der netop blev til en enkeltstaaende, ikke
		 * slaeber beskeden med sig for evigt.
		 */
		$pending = (string) get_post_meta( $event->post_id, Belltime_Event::MOVE_PENDING, true );
		if ( '' !== $pending ) {
			delete_post_meta( $event->post_id, Belltime_Event::MOVE_PENDING );
		}

		if ( '' === $event->rrule ) {
			echo '<p>' . esc_html__( 'This event happens once. Choose how it repeats under "Repeats" above, and each date appears here so you can cancel, move or rename just that one.', 'belltime-events-calendar' ) . '</p>';
			return;
		}

		$zone     = Belltime_Timezone::zone( $event->timezone );
		$now      = new DateTimeImmutable( 'now', $zone );
		$expanded = $event->occurrences(
			Belltime_Timezone::as_utc( $now ),
			Belltime_Timezone::as_utc( $now->add( new DateInterval( 'P' . BELLTIME_HORIZON_DAYS . 'D' ) ) )
		);

		$existing = Belltime_Query::exceptions( array( $event->post_id ) );
		$existing = isset( $existing[ $event->post_id ] ) ? $existing[ $event->post_id ] : array();

		/*
		 * Hver aendring her bliver én undtagelsespost under serien, og resten
		 * af serien beholder sine adresser og sit RECURRENCE-ID. Brugeren skal
		 * vide, HVAD han kan, ikke hvordan det er gemt (fund 10).
		 */
		$html = '<p class="description">' . esc_html__( 'Cancel, move or rename a single date here. The rest of the series stays as it is.', 'belltime-events-calendar' ) . '</p>';

		if ( ! empty( $expanded['unsupported'] ) ) {
			$html .= '<p class="belltime-warn">' . esc_html(
				sprintf(
					/* translators: %s: comma separated list of unsupported rule parts. */
					__( 'This repeat rule uses parts Belltime does not understand (%s), so only the first date is listed. Nothing was guessed.', 'belltime-events-calendar' ),
					implode( ', ', $expanded['unsupported'] )
				)
			) . '</p>';
		}
		if ( ! empty( $expanded['truncated'] ) ) {
			$html .= '<p class="belltime-warn">' . esc_html__( 'This series has more dates than can be listed here, so the list below stops early.', 'belltime-events-calendar' ) . '</p>';
		}

		if ( '' !== $pending ) {
			$html .= '<p class="belltime-warn">' . esc_html( self::pending_text( $pending, $event ) ) . '</p>';
		}

		$until_note = self::until_before_start( $event );
		if ( '' !== $until_note ) {
			$html .= '<p class="belltime-warn">' . esc_html( $until_note ) . '</p>';
		}

		$html .= '<table class="widefat striped belltime-occ"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Date', 'belltime-events-calendar' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'What should happen', 'belltime-events-calendar' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Moved to', 'belltime-events-calendar' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Own title (optional)', 'belltime-events-calendar' ) . '</th>'
			. '</tr></thead><tbody>';

		$rows = 0;
		$seen = array();
		foreach ( $expanded['occurrences'] as $occurrence ) {
			if ( $rows >= self::OCCURRENCE_ROWS ) {
				break;
			}
			$rid          = $occurrence->recurrence_id;
			$seen[ $rid ] = true;
			$mode         = '';
			$date         = '';
			$time         = '';
			$label        = '';
			if ( isset( $existing[ $rid ] ) ) {
				$child = $existing[ $rid ];
				$label = self::own_title( $child, $event );
				if ( 'cancelled' === $child->exception_status ) {
					/*
					 * FUND 13: en aflysning viste dato og tid i "Moved to" -
					 * dens START er noeglen selv, og den er ikke flyttet
					 * nogen steder hen. Feltet staar tomt.
					 */
					$mode = 'cancelled';
				} elseif ( self::is_moved( $child, $rid ) ) {
					$mode  = 'moved';
					$moved = $child->start();
					$date  = $moved->format( 'Y-m-d' );
					$time  = $moved->format( 'H:i' );
				}
				// Ellers: en OMDOEBNING paa sin egen tid. "As scheduled" med
				// titlen i feltet - fund 1.
			}

			$name = 'belltime_exception[' . $rows . ']';

			$html .= '<tr>';
			$html .= '<td><input type="hidden" name="' . esc_attr( $name . '[rid]' ) . '" value="' . esc_attr( $rid ) . '" />'
				. esc_html( Belltime_Renderer::range( $occurrence ) ) . '</td>';
			$html .= '<td><select name="' . esc_attr( $name . '[mode]' ) . '" aria-label="' . esc_attr__( 'What should happen to this occurrence', 'belltime-events-calendar' ) . '">'
				. '<option value=""' . selected( $mode, '', false ) . '>' . esc_html__( 'As scheduled', 'belltime-events-calendar' ) . '</option>'
				. '<option value="cancelled"' . selected( $mode, 'cancelled', false ) . '>' . esc_html__( 'Cancelled', 'belltime-events-calendar' ) . '</option>'
				. '<option value="moved"' . selected( $mode, 'moved', false ) . '>' . esc_html__( 'Moved', 'belltime-events-calendar' ) . '</option>'
				. '</select></td>';
			$html .= '<td><span class="belltime-moveto"><input type="date" name="' . esc_attr( $name . '[date]' ) . '" value="' . esc_attr( $date ) . '" aria-label="' . esc_attr__( 'New date', 'belltime-events-calendar' ) . '" /> '
				. '<input type="time" name="' . esc_attr( $name . '[time]' ) . '" value="' . esc_attr( $time ) . '" aria-label="' . esc_attr__( 'New time', 'belltime-events-calendar' ) . '" /></span></td>';
			// C6(a): readme'en lover ordret "Move, RENAME or cancel a single
			// occurrence". Feltet manglede - resten af vejen fandtes allerede,
			// helt ud i `class-query.php`, som bruger barnets titel, naar den
			// er der, og seriens naar den ikke er.
			$html .= '<td><input type="text" class="regular-text" name="' . esc_attr( $name . '[title]' ) . '" value="' . esc_attr( $label ) . '"'
				. ' placeholder="' . esc_attr( $event->title ) . '" aria-label="' . esc_attr__( 'Title for this occurrence only', 'belltime-events-calendar' ) . '" /></td>';
			$html .= '</tr>';
			++$rows;
		}

		if ( 0 === $rows ) {
			$html .= '<tr><td colspan="4">' . esc_html(
				sprintf(
					/* translators: %d: number of days ahead that are listed. */
					__( 'This series has no dates in the next %d days.', 'belltime-events-calendar' ),
					BELLTIME_HORIZON_DAYS
				)
			) . '</td></tr>';
		}

		$html .= '</tbody></table>';

		/*
		 * FORAELDRELOESE UNDTAGELSER. B1's anden halvdel: en gemt undtagelse,
		 * hvis `recurrence_id` ikke laengere svarer til en forekomst i serien,
		 * kunne foer hverken ses eller ryddes - boksen viste kun raekker for de
		 * NUVAERENDE id'er. `migrate_exceptions()` flytter dem med, naar det
		 * kun er klokkeslaettet, der er aendret; aendres selve reglen, er der
		 * ikke noget at flytte dem til, og saa skal de kunne fjernes i haanden.
		 *
		 * De faar den SAMME `belltime_exception[]`-formular som raekkerne
		 * ovenfor. Ét gemme-flow, ikke to.
		 *
		 * FUND 14: hjaelpeteksten bad om "As scheduled", mens valget hed
		 * "Remove this exception", og datoen stod som raa streng. Valget har nu
		 * sin EGEN vaerdi, 'remove' - for med fund 1 betyder en tom vaerdi med
		 * en titel "behold, bare omdoebt", og en foraeldreloes omdoebning goer
		 * ingenting.
		 */
		$orphans = self::orphans( $event, $existing, $seen );

		if ( ! empty( $orphans ) ) {
			$html .= '<h4>' . esc_html__( 'Exceptions with no matching occurrence', 'belltime-events-calendar' ) . '</h4>';
			$html .= '<p class="description">' . esc_html__( 'These changes were made to dates the series no longer has, usually because the weekday or the repeat rule changed. They do nothing now. Choose "Remove this exception" and save to delete one.', 'belltime-events-calendar' ) . '</p>';
			$html .= '<table class="widefat striped belltime-occ"><thead><tr>'
				. '<th scope="col">' . esc_html__( 'Was scheduled for', 'belltime-events-calendar' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'What should happen', 'belltime-events-calendar' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Moved to', 'belltime-events-calendar' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Own title (optional)', 'belltime-events-calendar' ) . '</th>'
				. '</tr></thead><tbody>';

			foreach ( $orphans as $rid => $child ) {
				$rid   = (string) $rid;
				$mode  = ( 'cancelled' === $child->exception_status ) ? 'cancelled' : 'moved';
				$start = $child->start();
				$name  = 'belltime_exception[' . $rows . ']';
				$date  = ( 'moved' === $mode ) ? $start->format( 'Y-m-d' ) : '';
				$time  = ( 'moved' === $mode ) ? $start->format( 'H:i' ) : '';

				$html .= '<tr>';
				$html .= '<td><input type="hidden" name="' . esc_attr( $name . '[rid]' ) . '" value="' . esc_attr( $rid ) . '" />'
					. esc_html( self::readable( $rid, $event ) ) . '</td>';
				$html .= '<td><select name="' . esc_attr( $name . '[mode]' ) . '" aria-label="' . esc_attr__( 'What should happen to this occurrence', 'belltime-events-calendar' ) . '">'
					. '<option value="remove">' . esc_html__( 'Remove this exception', 'belltime-events-calendar' ) . '</option>'
					. '<option value="cancelled"' . selected( $mode, 'cancelled', false ) . '>' . esc_html__( 'Cancelled', 'belltime-events-calendar' ) . '</option>'
					. '<option value="moved"' . selected( $mode, 'moved', false ) . '>' . esc_html__( 'Moved', 'belltime-events-calendar' ) . '</option>'
					. '</select></td>';
				$html .= '<td><span class="belltime-moveto"><input type="date" name="' . esc_attr( $name . '[date]' ) . '" value="' . esc_attr( $date ) . '" aria-label="' . esc_attr__( 'New date', 'belltime-events-calendar' ) . '" /> '
					. '<input type="time" name="' . esc_attr( $name . '[time]' ) . '" value="' . esc_attr( $time ) . '" aria-label="' . esc_attr__( 'New time', 'belltime-events-calendar' ) . '" /></span></td>';
				$html .= '<td><input type="text" class="regular-text" name="' . esc_attr( $name . '[title]' ) . '" value="' . esc_attr( self::own_title( $child, $event ) ) . '"'
					. ' placeholder="' . esc_attr( $event->title ) . '" aria-label="' . esc_attr__( 'Title for this occurrence only', 'belltime-events-calendar' ) . '" /></td>';
				$html .= '</tr>';
				++$rows;
			}

			$html .= '</tbody></table>';
		}

		$html .= '<input type="hidden" name="belltime_exception_rows" value="' . esc_attr( (string) $rows ) . '" />';

		echo wp_kses( $html, Belltime_Admin::allowed_html() );
	}

	/**
	 * Gem kilden. Rettighed og nonce foerst, som alle andre steder.
	 *
	 * @param int     $post_id Post-ID.
	 * @param WP_Post $post    Posten.
	 * @return void
	 */
	public static function save( int $post_id, WP_Post $post ): void {
		if ( self::$saving ) {
			// Vi er inde i vores egen `wp_insert_post` for en undtagelse.
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( BELLTIME_EXCEPTION_STATUS === $post->post_status || $post->post_parent > 0 ) {
			// En undtagelsespost har ingen meta-boks og maa aldrig faa
			// foraeldrens felter skrevet ind i sig.
			return;
		}
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			// Gemt et andet sted fra - REST, quick edit, en import. Kilden
			// roeres ikke; `Belltime_Plugin::on_save` regner stadig det
			// afledte ud af det, der staar.
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$all_day = isset( $_POST['belltime_all_day'] );
		$date    = isset( $_POST['belltime_date'] ) ? sanitize_text_field( wp_unslash( $_POST['belltime_date'] ) ) : '';
		$time    = isset( $_POST['belltime_time'] ) ? sanitize_text_field( wp_unslash( $_POST['belltime_time'] ) ) : '';

		if ( $all_day ) {
			$duration = isset( $_POST['belltime_days'] ) ? max( 1, min( 366, absint( wp_unslash( $_POST['belltime_days'] ) ) ) ) : 1;
			$time     = '00:00';
		} else {
			$hours    = isset( $_POST['belltime_hours'] ) ? max( 0, min( 168, absint( wp_unslash( $_POST['belltime_hours'] ) ) ) ) : 1;
			$minutes  = isset( $_POST['belltime_minutes'] ) ? max( 0, min( 59, absint( wp_unslash( $_POST['belltime_minutes'] ) ) ) ) : 0;
			$duration = ( $hours * 60 ) + $minutes;
		}

		$timezone = isset( $_POST['belltime_timezone'] ) ? sanitize_text_field( wp_unslash( $_POST['belltime_timezone'] ) ) : '';
		if ( ! Belltime_Timezone::is_valid( $timezone ) ) {
			// Der gemmes det KONKRETE navn og ikke "sitets standard": saa
			// flytter en gammel begivenhed sig ikke, hvis sitet senere skifter
			// tidszone. Det, arrangoeren saa paa skaermen, er det, der staar.
			$timezone = Belltime_Event::default_timezone();
		}

		$raw_input = array();
		foreach ( array( 'freq', 'interval', 'monthly_mode', 'setpos', 'end_mode', 'count', 'until', 'rrule_raw', 'rrule_raw_prev', 'rrule_built_prev', 'exdate' ) as $field ) {
			$key                 = 'belltime_' . $field;
			$raw_input[ $field ] = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		/*
		 * `map_deep` renser HVER vaerdi i et array, ogsaa et indlejret et.
		 * Den er WordPress' egen, og den er den eneste maade at rense et
		 * flerdimensionelt felt uden at flade det ud til en streng.
		 */
		$raw_input['byday'] = array();
		if ( isset( $_POST['belltime_byday'] ) && is_array( $_POST['belltime_byday'] ) ) {
			$raw_input['byday'] = (array) map_deep( wp_unslash( $_POST['belltime_byday'] ), 'sanitize_text_field' );
		}

		$exceptions = array();
		if ( isset( $_POST['belltime_exception'] ) && is_array( $_POST['belltime_exception'] ) ) {
			$rows = (array) map_deep( wp_unslash( $_POST['belltime_exception'] ), 'sanitize_text_field' );
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$exceptions[] = array(
					'rid'   => isset( $row['rid'] ) ? (string) $row['rid'] : '',
					'mode'  => isset( $row['mode'] ) ? sanitize_key( (string) $row['mode'] ) : '',
					'date'  => isset( $row['date'] ) ? (string) $row['date'] : '',
					'time'  => isset( $row['time'] ) ? (string) $row['time'] : '',
					'title' => isset( $row['title'] ) ? (string) $row['title'] : '',
				);
			}
		}

		// Det gemte klokkeslaet, FOER vi skriver det nye hen over. Metaen er
		// ikke roert endnu, saa posten baerer stadig den gamle vaerdi.
		$was = Belltime_Event::from_post( $post );

		/*
		 * FUND 3: HELDAG -> TIDSBESTEMT MED 0/0 ER IKKE ET VALG, DET ER EN REST.
		 *
		 * Gennemgang B fjernede fluebenet paa en heldagsbegivenhed og gemte:
		 * timefelterne stod paa de nuller, en heldag tegnede, og resultatet blev
		 * "21:00 - 21:00" uden en lyd. Skaermen tegner nu 1 time, og scriptet
		 * genskaber den forrige varighed - men en formular fra foer, eller en
		 * uden JavaScript, kan stadig sende nullerne. Saa staar der 1 time.
		 *
		 * KUN i overgangen. En tidsbestemt begivenhed, der ALLEREDE var
		 * tidsbestemt og nu faar 0/0, er skrevet med vilje og gemmes som skrevet
		 * - `notes()` siger det bare hoejt oeverst paa siden.
		 */
		if ( ! $all_day && 0 === $duration && $was->all_day ) {
			$duration = 60;
		}

		$start_local = self::normalise_datetime( $date, $time );

		Belltime_Event::save(
			$post_id,
			array(
				'start_local' => $start_local,
				'timezone'    => $timezone,
				'duration'    => $duration,
				'all_day'     => $all_day,
				'rrule'       => self::compose_rrule( $raw_input ),
				'exdate'      => self::normalise_list( $raw_input['exdate'] ),
				'rdate'       => '',
				'location'    => isset( $_POST['belltime_location'] ) ? sanitize_text_field( wp_unslash( $_POST['belltime_location'] ) ) : '',
				'organizer'   => isset( $_POST['belltime_organizer'] ) ? sanitize_text_field( wp_unslash( $_POST['belltime_organizer'] ) ) : '',
				'link'        => isset( $_POST['belltime_url'] ) ? esc_url_raw( wp_unslash( $_POST['belltime_url'] ) ) : '',
			)
		);

		/*
		 * RAEKKEFOELGEN ER IKKE TILFAELDIG. Formularen blev tegnet i den GAMLE
		 * verden, saa de rid'er, den sender med tilbage, er de gamle. De
		 * skrives derfor foerst - i den verden, de kom fra - og DEREFTER
		 * flyttes hele saettet med over i den nye. Bytter man om, skriver
		 * `save_exceptions()` en undtagelse paa en noegle, migreringen lige er
		 * gaaet forbi.
		 */
		self::$incomplete = array();
		self::save_exceptions( $post_id, $timezone, $duration, $all_day, $exceptions );
		self::migrate_exceptions( $post_id, substr( $was->start_local, 11 ), substr( $start_local, 11 ) );

		// C8(c): "Moved" uden en dato. Boksen siger det ved naeste tegning.
		if ( ! empty( self::$incomplete ) ) {
			update_post_meta( $post_id, Belltime_Event::MOVE_PENDING, implode( ',', self::$incomplete ) );
		} else {
			delete_post_meta( $post_id, Belltime_Event::MOVE_PENDING );
		}
	}

	/**
	 * Undtagelsens EGEN titel - eller tom, hvis den bare arver seriens.
	 *
	 * C6(a): feltet prefyldes kun, naar redaktoeren faktisk har givet den her
	 * forekomst sit eget navn. Ellers staar seriens titel som placeholder, saa
	 * det er tydeligt, at et tomt felt betyder "samme som serien" og ikke
	 * "ingen titel".
	 *
	 * @param Belltime_Event $child  Undtagelsesposten.
	 * @param Belltime_Event $parent Serien.
	 * @return string
	 */
	private static function own_title( Belltime_Event $child, Belltime_Event $parent ): string {
		return ( $child->title === $parent->title ) ? '' : $child->title;
	}

	/**
	 * Er undtagelsen FLYTTET - eller bare omdoebt paa sin egen tid?
	 *
	 * DATAKONTRAKTEN, FUND 1 (14-09-2026). En omdoebt, ikke-flyttet
	 * undtagelse gemmes som enhver anden ikke-aflyst undtagelse - status
	 * 'moved', egen titel - men med START == recurrence_id i seriens AKTUELLE
	 * klokkeslaet. Hjemmesiden laeser den samme ligning: "Rescheduled" vises
	 * kun, naar START og recurrence_id er forskellige. Der er ingen ny
	 * statusvaerdi, fordi `class-query.php`, feedet og Pro allerede behandler
	 * alt, der ikke er 'cancelled', som en erstatning paa sin egen tid - og en
	 * forekomst paa sin oprindelige tid med sit eget navn ER praecis det.
	 *
	 * @param Belltime_Event $child Undtagelsesposten.
	 * @param string         $rid   Dens noegle.
	 * @return bool
	 */
	private static function is_moved( Belltime_Event $child, string $rid ): bool {
		return 'cancelled' !== $child->exception_status && $child->start_local !== $rid;
	}

	/**
	 * Undtagelser, hvis noegle serien ikke laengere frembringer.
	 *
	 * @param Belltime_Event                $event    Serien.
	 * @param array<string,Belltime_Event> $existing Seriens undtagelser.
	 * @param array<string,bool>            $seen     Noegler, der allerede stod i listen.
	 * @return array<string,Belltime_Event>
	 */
	private static function orphans( Belltime_Event $event, array $existing, array $seen ): array {
		/*
		 * MAALT I BROWSEREN 14-09-2026: med "Ends on" foer starten frembringer
		 * serien INGEN datoer, og saa stod hver eneste undtagelse som
		 * foraeldreloes - med "Remove this exception" ved siden af. En
		 * slaaefejl i en dato maa ikke ende med, at brugeren sletter
		 * aflysninger, der virker. Aarsagen siges af `until_before_start()`;
		 * her vises ingen, saa laenge den staar, og raekkerne sendes ikke med,
		 * saa de heller ikke kan roeres.
		 */
		if ( '' !== self::until_before_start( $event ) ) {
			return array();
		}
		$orphans = array();
		foreach ( $existing as $rid => $child ) {
			$rid = (string) $rid;
			if ( isset( $seen[ $rid ] ) ) {
				continue;
			}
			// Listen er baade afkortet ved 25 raekker og afgraenset af
			// horisonten. "Stod ikke i listen" er derfor IKKE det samme som
			// foraeldreloes - der spoerges reglen selv.
			if ( self::series_generates( $event, $rid ) ) {
				continue;
			}
			$orphans[ $rid ] = $child;
		}
		return $orphans;
	}

	/**
	 * En lokal vaegurstid, som sitet selv skriver datoer - "1 October 2026 19:00".
	 *
	 * FUND 14: "Was scheduled for" viste "2026-10-01 19:00:00". Formatet er
	 * sitets eget (Settings -> General), det samme `Belltime_Renderer::range()`
	 * bruger, saa boksen og hjemmesiden skriver den samme dato ens.
	 *
	 * @param string         $local 'Y-m-d H:i:s' i begivenhedens zone.
	 * @param Belltime_Event $event Begivenheden - zonen og om det er en heldag.
	 * @return string
	 */
	private static function readable( string $local, Belltime_Event $event ): string {
		$moment = Belltime_Timezone::local( $local, $event->timezone );
		$format = (string) get_option( 'date_format', 'j F Y' );
		if ( ! $event->all_day ) {
			$format .= ' ' . (string) get_option( 'time_format', 'H:i' );
		}
		return (string) wp_date( $format, (int) $moment->getTimestamp(), Belltime_Timezone::zone( $event->timezone ) );
	}

	/**
	 * Teksten om "Moved" uden en dato.
	 *
	 * @param string         $pending Kommaseparerede noegler.
	 * @param Belltime_Event $event   Serien.
	 * @return string
	 */
	private static function pending_text( string $pending, Belltime_Event $event ): string {
		$dates = array();
		foreach ( explode( ',', $pending ) as $rid ) {
			$rid = trim( $rid );
			if ( '' !== $rid ) {
				$dates[] = self::readable( $rid, $event );
			}
		}
		return sprintf(
			/* translators: %s: comma separated list of dates, e.g. "15 September 2026 19:00". */
			__( '"Moved" was chosen without a new date for %s, so nothing was changed for those. Pick a date and time, or set them back to "As scheduled".', 'belltime-events-calendar' ),
			implode( '; ', $dates )
		);
	}

	/**
	 * Slutter serien, foer den begynder? Tom, hvis ikke.
	 *
	 * FUND 4: "Ends on" 1. august paa en serie, der starter 1. september, blev
	 * gemt uden en lyd. Boksen sagde "No occurrences inside the horizon", og
	 * enkeltsiden viste alligevel en dato. Reglen gemmes stadig SOM SKREVET -
	 * vi gaetter ikke en anden dato - men det siges ved feltet, i boksen og
	 * oeverst paa siden.
	 *
	 * Graensen laeses af `Belltime_RRule::series_end()`, altsaa af den samme
	 * motor, der udfolder serien, saa `Z`-form, flydende form og ren dato
	 * betyder det samme her som dér.
	 *
	 * @param Belltime_Event $event Serien.
	 * @return string
	 */
	private static function until_before_start( Belltime_Event $event ): string {
		if ( '' === $event->rrule ) {
			return '';
		}
		$parsed = Belltime_RRule::parse( $event->rrule );
		if ( empty( $parsed['parts']['UNTIL'] ) || ! empty( $parsed['unsupported'] ) ) {
			return '';
		}
		$start = $event->start();
		$end   = Belltime_RRule::series_end( $start, $event->rrule, BELLTIME_EXPAND_LIMIT );
		if ( ! $end instanceof DateTimeImmutable || $end >= $start ) {
			return '';
		}
		$zone   = Belltime_Timezone::zone( $event->timezone );
		$format = (string) get_option( 'date_format', 'j F Y' );
		return sprintf(
			/* translators: 1: the "Ends on" date, 2: the start date. */
			__( 'This series is set to end on %1$s, before it starts on %2$s, so it has no dates. Change "Ends" or the start date.', 'belltime-events-calendar' ),
			(string) wp_date( $format, (int) $end->getTimestamp(), $zone ),
			(string) wp_date( $format, (int) $start->getTimestamp(), $zone )
		);
	}

	/**
	 * Det, der skal staa OEVERST paa begivenhedens skaerm. FUND 5.
	 *
	 * Gennemgang B gemte og saa "Post updated." oeverst - forklaringen stod tre
	 * skaermhoejder nede i Occurrences-boksen. `Belltime_Notices` henter listen
	 * her og tegner den som almindelige beskeder.
	 *
	 * Alt her er REGNET af det gemte - intet skrives fra en visningssti - saa
	 * en besked staar, saa laenge problemet findes, og forsvinder, naar det er
	 * rettet. Den ene undtagelse er "Moved" uden dato, som ikke kan regnes ud
	 * bagefter: den laeses af `MOVE_PENDING` uden at slette; boksen sletter.
	 *
	 * @param Belltime_Event $event Begivenheden.
	 * @return array<int,array{level:string,id:string,text:string}>
	 */
	public static function notes( Belltime_Event $event ): array {
		$out = array();

		$pending = (string) get_post_meta( $event->post_id, Belltime_Event::MOVE_PENDING, true );
		if ( '' !== $pending ) {
			$out[] = array(
				'level' => 'warning',
				'id'    => 'move-pending',
				'text'  => self::pending_text( $pending, $event ),
			);
		}

		$until = self::until_before_start( $event );
		if ( '' !== $until ) {
			$out[] = array(
				'level' => 'warning',
				'id'    => 'until-before-start',
				'text'  => $until,
			);
		}

		if ( ! $event->all_day && 0 === $event->duration && '' !== (string) get_post_meta( $event->post_id, Belltime_Event::START, true ) ) {
			$out[] = array(
				'level' => 'warning',
				'id'    => 'zero-duration',
				'text'  => __( 'This event lasts 0 minutes: it starts and ends at the same moment. Set how long it lasts under "Lasts".', 'belltime-events-calendar' ),
			);
		}

		if ( '' !== $event->rrule ) {
			$existing = Belltime_Query::exceptions( array( $event->post_id ) );
			$existing = isset( $existing[ $event->post_id ] ) ? $existing[ $event->post_id ] : array();
			if ( ! empty( $existing ) && ! empty( self::orphans( $event, $existing, array() ) ) ) {
				$out[] = array(
					'level' => 'warning',
					'id'    => 'orphans',
					'text'  => __( 'Some changes to single dates no longer match the series, usually because the weekday or the repeat rule changed. They do nothing now. You can remove them at the bottom of "Occurrences".', 'belltime-events-calendar' ),
				);
			}
		}

		return $out;
	}

	/**
	 * Frembringer reglen faktisk den her forekomst?
	 *
	 * Bruges kun til at afgoere, om en gemt undtagelse er FORAELDRELOES.
	 * Spoergsmaalet er reglens, ikke visningens: den viste liste er baade
	 * afkortet ved `OCCURRENCE_ROWS` og afgraenset af horisonten, saa en
	 * undtagelse paa forekomst nr. 40 - eller en i fortiden - er ikke
	 * foraeldreloes, bare fordi den ikke stod paa skaermen.
	 *
	 * EXDATE og RDATE udelades med vilje: spoergsmaalet er, om SERIEN har den
	 * dato, ikke om den ogsaa er trukket fra bagefter.
	 *
	 * @param Belltime_Event $event Serien.
	 * @param string         $rid   RECURRENCE-ID, 'Y-m-d H:i:s'.
	 * @return bool
	 */
	private static function series_generates( Belltime_Event $event, string $rid ): bool {
		if ( '' === $event->rrule || 19 !== strlen( $rid ) ) {
			return false;
		}
		$moment = Belltime_Timezone::local( $rid, $event->timezone );
		if ( $moment->format( Belltime_Timezone::FORMAT ) !== $rid ) {
			// Et klokkeslaet, der ikke findes i tidszonen - fx timen, der
			// springes over om foraaret. Saa kan noeglen aldrig matche.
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
	 * Flyt undtagelsernes noegler med, naar seriens KLOKKESLAET aendres.
	 *
	 * B1, 01-09-2026: en undtagelse haenger paa serien med `recurrence_id` =
	 * den oprindelige lokale starttid som streng. Flyttes serien fra 19:00 til
	 * 20:00, holder ingen af dem op med at findes - de holder op med at MATCHE.
	 * Aflyste aftener genopstod tavst, ogsaa i ICS-feedet, og de foraeldreloese
	 * poster kunne ikke ryddes fra UI'et, fordi Occurrences-boksen kun viser
	 * raekker for de NUVAERENDE rid'er.
	 *
	 * KUN klokkeslaettet flyttes med. Datoerne i en rid kommer fra REGLEN, ikke
	 * fra DTSTART, saa de foelger ikke et skift af starttidspunktet - mens
	 * klokkeslaettet er DTSTART's og kun DTSTART's. Aendres reglen eller
	 * ugedagen ogsaa, bliver nogle rid'er foraeldreloese; dem viser
	 * `render_occurrences()` nu i sit eget afsnit, saa de kan ryddes i haanden
	 * i stedet for at ligge usynligt og virke.
	 *
	 * @param int    $parent_id Seriens post-ID.
	 * @param string $old_time  Det gamle klokkeslaet, 'H:i:s'.
	 * @param string $new_time  Det nye, 'H:i:s'.
	 * @return void
	 */
	private static function migrate_exceptions( int $parent_id, string $old_time, string $new_time ): void {
		if ( 8 !== strlen( $old_time ) || 8 !== strlen( $new_time ) || $old_time === $new_time ) {
			return;
		}

		$existing = Belltime_Query::exceptions( array( $parent_id ) );
		$existing = isset( $existing[ $parent_id ] ) ? $existing[ $parent_id ] : array();

		foreach ( $existing as $rid => $child ) {
			$rid = (string) $rid;
			if ( 19 !== strlen( $rid ) || substr( $rid, 11 ) !== $old_time ) {
				// Ikke en noegle, det her skift kan flytte. Den bliver staaende
				// og dukker op som foraeldreloes i boksen.
				continue;
			}
			$moved = substr( $rid, 0, 11 ) . $new_time;
			update_post_meta( $child->post_id, Belltime_Event::REC_ID, $moved );

			/*
			 * En AFLYSNING har ingen egen tid - dens start ER noeglen. En
			 * FLYTNING har redaktoerens valgte tid, og den roeres ikke.
			 *
			 * FUND 1: og en OMDOEBNING paa sin egen tid har heller ingen egen
			 * tid. Foer blev den staaende paa 18:30, da serien gik til 19:00 -
			 * altsaa flyttet af os, uden at nogen havde bedt om det. Den er
			 * genkendelig paa START == den gamle noegle (`is_moved()`).
			 */
			if ( ! self::is_moved( $child, $rid ) ) {
				update_post_meta( $child->post_id, Belltime_Event::START, $moved );
			}
			Belltime_Event::recompute( $child->post_id );
		}
	}

	// -----------------------------------------------------------------

	/**
	 * Skriv undtagelserne. Kun her findes `wp_insert_post` i hele pluginnet.
	 *
	 * @param int    $parent_id  Seriens post-ID.
	 * @param string $timezone   Tidszonen.
	 * @param int    $duration   Varigheden.
	 * @param bool   $all_day    Heldags?
	 * @param array  $exceptions Rensede raekker.
	 * @return void
	 */
	private static function save_exceptions( int $parent_id, string $timezone, int $duration, bool $all_day, array $exceptions ): void {
		if ( empty( $exceptions ) ) {
			return;
		}
		$parent = get_post( $parent_id );
		if ( ! $parent instanceof WP_Post ) {
			return;
		}

		$existing = Belltime_Query::exceptions( array( $parent_id ) );
		$existing = isset( $existing[ $parent_id ] ) ? $existing[ $parent_id ] : array();

		self::$saving = true;
		try {
			foreach ( $exceptions as $row ) {
				$rid = (string) $row['rid'];
				if ( '' === $rid ) {
					continue;
				}
				$mode = (string) $row['mode'];
				$have = isset( $existing[ $rid ] ) ? $existing[ $rid ] : null;

				/*
				 * FUND 1: EN TITEL PAA "AS SCHEDULED" ER EN OMDOEBNING.
				 *
				 * Foer slettede en tom `mode` undtagelsen uden at se paa
				 * titlen, saa en titel skrevet paa en "As scheduled"-raekke
				 * forsvandt ved gem uden en lyd. Et felt, der hedder "Own
				 * title", og som kasserer det, man skriver i det, er praecis den
				 * tavse halv-handling, produktet er bygget imod.
				 *
				 * "Egen" betyder forskellig fra seriens titel. Samme tekst som
				 * serien er ikke et navn, forekomsten har for sig selv.
				 */
				$title_in = trim( (string) ( $row['title'] ?? '' ) );
				$own      = ( '' !== $title_in && $title_in !== (string) $parent->post_title );

				if ( 'remove' === $mode || ( '' === $mode && ! $own ) ) {
					// Tilbage til serien: undtagelsen slettes helt. 'remove' er
					// den foraeldreloese raekkes valg - den sletter OGSAA med en
					// titel i feltet, for dér staar der "Remove this exception".
					if ( null !== $have ) {
						wp_delete_post( $have->post_id, true );
					}
					continue;
				}
				if ( ! in_array( $mode, array( '', 'cancelled', 'moved' ), true ) ) {
					// En vaerdi, skaermen aldrig sender. Roer ingenting.
					continue;
				}

				$start = $rid;
				if ( 'moved' === $mode ) {
					$moved = self::normalise_datetime( (string) $row['date'], (string) $row['time'] );
					if ( '' === $moved ) {
						/*
						 * C8(c): "Moved" UDEN EN DATO ER IKKE EN FLYTNING.
						 *
						 * Foer faldt den tilbage paa `$rid` - forekomstens
						 * uaendrede tidspunkt - og gemte en flytning TIL DET
						 * SAMME KLOKKESLAET. Frontenden satte saa "Rescheduled"
						 * paa en aften, der ikke var flyttet nogen steder hen.
						 *
						 * Raekken springes over i stedet: en eksisterende
						 * undtagelse roeres ikke, og der oprettes ingen ny.
						 * Redaktoeren faar besked i stedet for en tavs
						 * halv-handling.
						 */
						self::$incomplete[] = $rid;
						continue;
					}
					if ( $moved === $rid && ! $own ) {
						/*
						 * FUND 1's OMVEJ: "Moved" til forekomstens EGEN dato og
						 * tid er ikke en flytning. Uden en titel er der intet
						 * tilbage at gemme - forekomsten er "As scheduled".
						 * Med en titel falder den igennem som omdoebning
						 * nedenfor, START == noeglen.
						 */
						if ( null !== $have ) {
							wp_delete_post( $have->post_id, true );
						}
						continue;
					}
					$start = $moved;
				}

				/*
				 * C6(a): forekomstens EGET navn. Et tomt felt betyder "samme
				 * som serien" - derfor skrives foraeldrens titel og ikke en tom
				 * streng, saa posten aldrig staar uden titel i basen. Vejen
				 * videre fandtes allerede: `class-query.php` bruger barnets
				 * titel, naar den er der, og seriens naar den ikke er.
				 *
				 * Status: 'cancelled' eller 'moved'. En omdoebning paa sin egen
				 * tid er 'moved' med START == noeglen - se `is_moved()`.
				 */
				$title = ( '' !== $title_in ) ? $title_in : (string) $parent->post_title;

				$child_id = ( null !== $have ) ? $have->post_id : 0;
				if ( 0 === $child_id ) {
					$child_id = (int) wp_insert_post(
						array(
							'post_type'   => BELLTIME_POST_TYPE,
							'post_status' => BELLTIME_EXCEPTION_STATUS,
							'post_parent' => $parent_id,
							'post_title'  => $title,
						),
						true
					);
				} elseif ( $have->title !== $title ) {
					wp_update_post(
						array(
							'ID'         => $child_id,
							'post_title' => $title,
						)
					);
				}
				if ( $child_id <= 0 ) {
					continue;
				}

				update_post_meta( $child_id, Belltime_Event::REC_ID, $rid );
				update_post_meta( $child_id, Belltime_Event::EXC_STATUS, ( 'cancelled' === $mode ) ? 'cancelled' : 'moved' );
				update_post_meta( $child_id, Belltime_Event::START, $start );
				update_post_meta( $child_id, Belltime_Event::TIMEZONE, $timezone );
				update_post_meta( $child_id, Belltime_Event::DURATION, (string) $duration );
				update_post_meta( $child_id, Belltime_Event::ALL_DAY, $all_day ? '1' : '0' );
				update_post_meta( $child_id, Belltime_Event::RRULE, '' );
				Belltime_Event::recompute( $child_id );
			}
		} finally {
			self::$saving = false;
		}
	}

	/**
	 * Hvem vandt - byggeren eller raafeltet?
	 *
	 * RAAFELTET ER PREFYLDT MED DEN GEMTE REGEL, og indtil 01-09-2026 vandt et
	 * ikke-tomt raafelt UBETINGET. Der findes ingen admin-JS, saa intet ryddede
	 * feltet, naar byggeren blev aendret: redaktoeren rettede "hver tirsdag" til
	 * "anden tirsdag i maaneden", gemte - og den gamle regel stod tilbage uden
	 * en linje om det. Det ramte HVER redigering efter det foerste gem.
	 *
	 * Det naive svar - "byggeren vinder, naar raafeltet er uaendret" - braekker
	 * den anden vej: en regel som `FREQ=DAILY;BYHOUR=9` kan byggeren ikke
	 * udtrykke, saa et gem, hvor INTET blev roert, ville tavst smide `BYHOUR`
	 * vaek. Derfor sammenlignes BEGGE veje med det, skaermen viste:
	 *
	 *   `belltime_rrule_raw_prev`   - reglen, raafeltet blev prefyldt med
	 *   `belltime_rrule_built_prev` - reglen, byggerfelterne stod paa
	 *
	 * og den, der er AENDRET, vinder. Er ingen af dem aendret, staar reglen
	 * praecis som den var, kanter og det hele.
	 *
	 * Er de skjulte felter der ikke (en gammel formular, en programmatisk
	 * POST), er begge "foer"-vaerdier tomme, og et udfyldt raafelt vinder som
	 * foer. Rettelsen indfoerer ingen ny tavs aendring.
	 *
	 * @param array $input Rensede felter.
	 * @return string
	 */
	private static function compose_rrule( array $input ): string {
		$raw   = trim( (string) $input['rrule_raw'] );
		$built = self::build_rrule( $input );

		$raw_changed   = ( $raw !== trim( (string) ( $input['rrule_raw_prev'] ?? '' ) ) );
		$built_changed = ( $built !== trim( (string) ( $input['rrule_built_prev'] ?? '' ) ) );

		if ( '' !== $raw && ( $raw_changed || ! $built_changed ) ) {
			// Den avancerede vej vinder. Den er ogsaa den, et importeret feed
			// taler, saa den skal kunne skrives direkte.
			return strtoupper( preg_replace( '/[^A-Za-z0-9=;,:+\-]/', '', $raw ) ?? '' );
		}

		return $built;
	}

	/**
	 * Byg RRULE-strengen af byggerens felter alene.
	 *
	 * Skilt ud af `compose_rrule()`, fordi skaermen skal kunne kalde den paa
	 * FORHAAND: den vaerdi, byggerfelterne stod paa, da siden blev tegnet, er
	 * det eneste, der kan afgoere, om redaktoeren siden har roert dem.
	 *
	 * @param array $input Rensede felter.
	 * @return string
	 */
	private static function build_rrule( array $input ): string {
		$freq = strtoupper( (string) $input['freq'] );
		if ( ! in_array( $freq, Belltime_RRule::SUPPORTED_FREQ, true ) ) {
			return '';
		}

		$parts    = array( 'FREQ=' . $freq );
		$interval = max( 1, (int) $input['interval'] );
		if ( $interval > 1 ) {
			$parts[] = 'INTERVAL=' . $interval;
		}

		$days = array();
		foreach ( (array) $input['byday'] as $day ) {
			$day = strtoupper( substr( (string) $day, 0, 2 ) );
			if ( isset( Belltime_RRule::DAYS[ $day ] ) ) {
				$days[ $day ] = true;
			}
		}
		$days = array_keys( $days );

		if ( 'WEEKLY' === $freq && ! empty( $days ) ) {
			$parts[] = 'BYDAY=' . implode( ',', $days );
		}

		if ( 'MONTHLY' === $freq && 'weekday' === (string) $input['monthly_mode'] && ! empty( $days ) ) {
			$setpos = (int) $input['setpos'];
			if ( 0 === $setpos ) {
				$setpos = 1;
			}
			// "anden tirsdag" skrives som BYDAY=2TU, ikke som BYSETPOS - saa er
			// reglen den samme streng, et feed ville sende os.
			$parts[] = 'BYDAY=' . implode(
				',',
				array_map(
					static function ( $day ) use ( $setpos ) {
						return $setpos . $day;
					},
					$days
				)
			);
		}

		if ( 'count' === (string) $input['end_mode'] ) {
			$parts[] = 'COUNT=' . max( 1, (int) $input['count'] );
		} elseif ( 'until' === (string) $input['end_mode'] ) {
			$until = preg_replace( '/[^0-9]/', '', (string) $input['until'] );
			if ( is_string( $until ) && 8 === strlen( $until ) ) {
				/*
				 * UDEN `Z`. Datovaelgeren er et LOKALT loefte - "serien slutter
				 * den 30. juni" - og `Z` gjorde den til et UTC-oejeblik. Vest
				 * for UTC kostede det den sidste forekomst (New York kl. 21 den
				 * 30. juni er 1. juli 01:00Z, og det ligger efter graensen);
				 * oest for UTC gav det en dag for meget. `recurrence_rows()`
				 * viser bagefter kun datocifrene, saa der var intet at se.
				 *
				 * Den flydende form er RFC 5545's egen for en lokal graense, og
				 * `Belltime_RRule::parse_until()` har altid kunnet laese den -
				 * basislinjens 6e/6f/6g maaler netop den.
				 */
				$parts[] = 'UNTIL=' . $until . 'T235959';
			}
		}

		return implode( ';', $parts );
	}

	/**
	 * Gentagelsesfelterne.
	 *
	 * @param array<string,string> $parts Reglens dele.
	 * @param Belltime_Event       $event Begivenheden.
	 * @return string
	 */
	private static function recurrence_rows( array $parts, Belltime_Event $event ): string {
		/*
		 * FELTERNES VAERDIER KOMMER FRA ÉN KILDE. Foer stod udlaesningen af
		 * `$parts` her og opbygningen af reglen i `compose_rrule()`, og de to
		 * kunne drive fra hinanden uden at nogen kunne se det. Nu er det den
		 * SAMME oversaettelse begge veje, saa `build_rrule( builder_input() )`
		 * er reglen, byggerfelterne faktisk staar paa.
		 */
		$input = self::builder_input( $parts );

		$freq          = (string) $input['freq'];
		$interval      = (int) $input['interval'];
		$selected_days = array_fill_keys( (array) $input['byday'], true );
		$setpos        = (int) $input['setpos'];
		$monthly_mode  = (string) $input['monthly_mode'];
		$end_mode      = (string) $input['end_mode'];
		$until_value   = (string) $input['until'];

		$frequencies = array(
			''        => __( 'Does not repeat', 'belltime-events-calendar' ),
			'DAILY'   => __( 'Daily', 'belltime-events-calendar' ),
			'WEEKLY'  => __( 'Weekly', 'belltime-events-calendar' ),
			'MONTHLY' => __( 'Monthly', 'belltime-events-calendar' ),
			'YEARLY'  => __( 'Yearly', 'belltime-events-calendar' ),
		);

		$options = '';
		foreach ( $frequencies as $value => $label ) {
			$options .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( $freq, $value, false ) . '>'
				. esc_html( $label ) . '</option>';
		}

		/*
		 * FREKVENSEN STAAR I SIN EGEN RAEKKE. Indsendelses-revisionen
		 * 03-09-2026: select'en og interval-feltet delte én <tr>, og
		 * admin-scriptet skjulte den raekke, saa snart frekvensen var tom.
		 * Paa en NY begivenhed er den altid tom - saa kontrollen, der skulle
		 * aabne resten, var selv skjult fra foerste sekund, og den eneste vej
		 * til en ugentlig serie var at kunne RFC 5545 udenad. Raekken med
		 * frekvensen skjules aldrig; det er kun "every N period(s)", der
		 * foelger valget.
		 */
		$html = self::row(
			__( 'Repeats', 'belltime-events-calendar' ),
			'<select name="belltime_freq" id="belltime-freq">' . $options . '</select>'
		);

		$html .= self::row(
			__( 'Every', 'belltime-events-calendar' ),
			'<input type="number" min="1" max="52" name="belltime_interval" id="belltime-interval" value="' . esc_attr( (string) max( 1, $interval ) ) . '" /> '
			. '<span id="belltime-interval-unit">' . esc_html__( 'period(s)', 'belltime-events-calendar' ) . '</span>'
		);

		/*
		 * C8(b): UGEDAGENE MED RIGTIGE NAVNE. Feltet viste raa iCal-koder -
		 * "MO TU WE" - saa redaktoeren skulle kende RFC 5545 for at saette
		 * flueben ved onsdag. Frontenden har hele tiden brugt WordPress' egne
		 * oversatte navne (`wp_date`), og det er den samme funktion, der kaldes
		 * her, saa de to ikke kan komme til at sige hver sit.
		 *
		 * Koden staar stadig som `title`: den er det, der gemmes, og den, et
		 * feed taler.
		 */
		$boxes = '';
		foreach ( array( 'MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU' ) as $day ) {
			$dow    = Belltime_RRule::DAYS[ $day ];
			$boxes .= '<label class="belltime-day-box" title="' . esc_attr( $day ) . '">'
				. '<input type="checkbox" name="belltime_byday[]" value="' . esc_attr( $day ) . '"'
				. checked( isset( $selected_days[ $day ] ), true, false ) . ' /> '
				. esc_html( Belltime_Renderer::weekday_name( $dow, true ) ) . '</label> ';
		}
		$html .= self::row( __( 'On these days', 'belltime-events-calendar' ), $boxes );

		$positions = array(
			'1'  => __( 'first', 'belltime-events-calendar' ),
			'2'  => __( 'second', 'belltime-events-calendar' ),
			'3'  => __( 'third', 'belltime-events-calendar' ),
			'4'  => __( 'fourth', 'belltime-events-calendar' ),
			'-1' => __( 'last', 'belltime-events-calendar' ),
		);
		$pos_options = '';
		foreach ( $positions as $value => $label ) {
			$pos_options .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $setpos, (string) $value, false ) . '>'
				. esc_html( $label ) . '</option>';
		}

		$html .= self::row(
			__( 'Monthly rule', 'belltime-events-calendar' ),
			'<label><input type="radio" name="belltime_monthly_mode" value="day"' . checked( $monthly_mode, 'day', false ) . ' /> '
			. esc_html__( 'on the same date each month', 'belltime-events-calendar' ) . '</label><br />'
			. '<label><input type="radio" name="belltime_monthly_mode" value="weekday"' . checked( $monthly_mode, 'weekday', false ) . ' /> '
			. esc_html__( 'on the', 'belltime-events-calendar' ) . ' </label>'
			. '<select name="belltime_setpos">' . $pos_options . '</select> '
			. esc_html__( 'ticked weekday of the month', 'belltime-events-calendar' )
			. '<p class="description">' . esc_html__( 'For example "the second Tuesday of every month".', 'belltime-events-calendar' ) . '</p>'
		);

		/*
		 * FUND 4: en slutdato FOER starten blev gemt uden en lyd. Den gemmes
		 * stadig som skrevet, men det staar ved feltet - her for den, der ikke
		 * har JavaScript, og i scriptet med det samme, mens der skrives.
		 */
		$until_note = self::until_before_start( $event );
		$html      .= self::row(
			__( 'Ends', 'belltime-events-calendar' ),
			'<label><input type="radio" name="belltime_end_mode" value="never"' . checked( $end_mode, 'never', false ) . ' /> '
			. esc_html__( 'never', 'belltime-events-calendar' ) . '</label> '
			. '<label><input type="radio" name="belltime_end_mode" value="count"' . checked( $end_mode, 'count', false ) . ' /> '
			. esc_html__( 'after', 'belltime-events-calendar' ) . '</label> '
			. '<input type="number" min="1" max="999" name="belltime_count" value="' . esc_attr( isset( $parts['COUNT'] ) ? (string) (int) $parts['COUNT'] : '12' ) . '" /> '
			. esc_html__( 'times', 'belltime-events-calendar' ) . ' '
			. '<label><input type="radio" name="belltime_end_mode" value="until"' . checked( $end_mode, 'until', false ) . ' /> '
			. esc_html__( 'on', 'belltime-events-calendar' ) . '</label> '
			. '<input type="date" name="belltime_until" id="belltime-until" value="' . esc_attr( $until_value ) . '" />'
			. ( '' !== $until_note ? '<p class="belltime-warn belltime-until-note">' . esc_html( $until_note ) . '</p>' : '' )
		);

		/*
		 * "Skip these dates" er EXDATE: en ren dato fjerner hele doegnet
		 * (RFC 5545's VALUE=DATE, se B3 i `normalise_list()`), en dato med
		 * klokkeslaet fjerner praecis den forekomst. Datoerne er i
		 * begivenhedens egen tidszone. Brugeren skal kun vide, hvad han skriver.
		 */
		$html .= self::row(
			__( 'Skip these dates', 'belltime-events-calendar' ),
			'<input type="text" class="large-text" name="belltime_exdate" id="belltime-exdate" value="' . esc_attr( implode( ', ', $event->exdates ) ) . '" placeholder="2026-12-24, 2026-12-31" />'
			. '<p class="description">' . esc_html__( 'Dates when this event does not happen, separated by commas, for example 2026-12-24. To cancel, move or rename a single date, you can also use "Occurrences" below.', 'belltime-events-calendar' ) . '</p>'
		);

		/*
		 * DE TO SKJULTE FELTER er hele rettelsen af A1. De baerer, hvad
		 * skaermen VISTE, hen til `compose_rrule()`, som saa kan se, hvad
		 * redaktoeren har roert - i stedet for at gaette paa, at et udfyldt
		 * raafelt betyder "brug raafeltet". Se `compose_rrule()` for hvorfor
		 * begge to skal med, og ikke kun raafeltets.
		 *
		 * Raafeltet er RFC 5545's RRULE - den samme streng, et iCalendar-feed
		 * sender - og et AENDRET raafelt vinder over byggeren.
		 *
		 * FUND 11: feltet ligger bag en sammenklappet <details>. Et lukket
		 * <details> sender stadig sine felter med, saa skaermen gemmer alt
		 * uden JavaScript. Den er AABEN, naar den gemte regel er noget, byggeren
		 * ikke kan vise (`FREQ=DAILY;BYHOUR=9`) - saa er feltet det eneste sted,
		 * reglen kan ses.
		 */
		$built = self::build_rrule( $input );
		$open  = ( '' !== $event->rrule && $built !== $event->rrule ) ? ' open="open"' : '';
		$html .= self::row(
			__( 'Advanced', 'belltime-events-calendar' ),
			'<details class="belltime-advanced"' . $open . '><summary>' . esc_html__( 'Type the repeat rule by hand', 'belltime-events-calendar' ) . '</summary>'
			. '<input type="text" class="large-text" name="belltime_rrule_raw" id="belltime-rrule-raw" value="' . esc_attr( $event->rrule ) . '" aria-label="' . esc_attr__( 'Repeat rule', 'belltime-events-calendar' ) . '" />'
			. '<input type="hidden" name="belltime_rrule_raw_prev" value="' . esc_attr( $event->rrule ) . '" />'
			. '<input type="hidden" name="belltime_rrule_built_prev" value="' . esc_attr( $built ) . '" />'
			. '<p class="description">' . esc_html__( 'Only for rules the choices above cannot make, written the way Google Calendar and Outlook export them (for example FREQ=WEEKLY;BYDAY=TU). If you change this, it is used instead of the choices above.', 'belltime-events-calendar' ) . '</p>'
			. '</details>'
		);

		return $html;
	}

	/**
	 * Reglens dele -> byggerfelternes vaerdier.
	 *
	 * ÉN oversaettelse, brugt to steder: skaermen tegner felterne af den, og
	 * `build_rrule()` bygger reglen af den igen. Det er den runde tur, der goer
	 * "har redaktoeren roert byggeren?" til et spoergsmaal, der kan besvares.
	 *
	 * @param array<string,string> $parts Reglens dele fra `Belltime_RRule::parse()`.
	 * @return array<string,mixed>
	 */
	private static function builder_input( array $parts ): array {
		$selected_days = array();
		$setpos        = 1;
		$monthly_mode  = 'day';
		if ( isset( $parts['BYDAY'] ) ) {
			foreach ( explode( ',', strtoupper( $parts['BYDAY'] ) ) as $chunk ) {
				if ( preg_match( '/^([+-]?\d{1,2})?(SU|MO|TU|WE|TH|FR|SA)$/', trim( $chunk ), $m ) ) {
					$selected_days[ $m[2] ] = true;
					if ( '' !== $m[1] ) {
						$setpos       = (int) $m[1];
						$monthly_mode = 'weekday';
					}
				}
			}
		}

		$end_mode = 'never';
		if ( isset( $parts['COUNT'] ) ) {
			$end_mode = 'count';
		} elseif ( isset( $parts['UNTIL'] ) ) {
			$end_mode = 'until';
		}

		$until_value = '';
		// Baade '20260630T235959Z', '20260630T235959' og '20260630'. Datoen er
		// det eneste, datovaelgeren kan vise - jf. A2.
		if ( isset( $parts['UNTIL'] ) && preg_match( '/^(\d{4})(\d{2})(\d{2})/', $parts['UNTIL'], $m ) ) {
			$until_value = $m[1] . '-' . $m[2] . '-' . $m[3];
		}

		return array(
			'freq'         => isset( $parts['FREQ'] ) ? strtoupper( $parts['FREQ'] ) : '',
			'interval'     => isset( $parts['INTERVAL'] ) ? max( 1, (int) $parts['INTERVAL'] ) : 1,
			'byday'        => array_keys( $selected_days ),
			'monthly_mode' => $monthly_mode,
			'setpos'       => $setpos,
			'end_mode'     => $end_mode,
			'count'        => isset( $parts['COUNT'] ) ? max( 1, (int) $parts['COUNT'] ) : 12,
			'until'        => $until_value,
			'rrule_raw'    => '',
		);
	}

	/**
	 * Tidszonevaelgeren.
	 *
	 * @param string $current Nuvaerende vaerdi.
	 * @return string
	 */
	private static function timezone_select( string $current ): string {
		$html = '<select name="belltime_timezone" id="belltime-timezone">';

		/*
		 * VAELGEREN MAA ALDRIG STAA PAA NOGET, INGEN HAR VALGT. Er den
		 * nuvaerende vaerdi ikke i IANA-listen - et site, der kun har en
		 * forskydning som "+01:00" - saa faar den sin egen option oeverst.
		 * Uden den fik ingen option `selected`, browseren viste den foerste
		 * (Africa/Abidjan), og redaktoeren gemte den uden at vide det.
		 */
		$known = false;
		foreach ( Belltime_Timezone::grouped_identifiers() as $zones ) {
			if ( in_array( $current, $zones, true ) ) {
				$known = true;
				break;
			}
		}
		if ( ! $known && '' !== $current ) {
			$html .= '<optgroup label="' . esc_attr__( 'Site setting', 'belltime-events-calendar' ) . '">'
				. '<option value="' . esc_attr( $current ) . '" selected="selected">' . esc_html( $current ) . '</option>'
				. '</optgroup>';
		}

		foreach ( Belltime_Timezone::grouped_identifiers() as $group => $zones ) {
			$html .= '<optgroup label="' . esc_attr( (string) $group ) . '">';
			foreach ( $zones as $zone ) {
				$html .= '<option value="' . esc_attr( $zone ) . '"' . selected( $current, $zone, false ) . '>'
					. esc_html( $zone ) . '</option>';
			}
			$html .= '</optgroup>';
		}
		return $html . '</select>';
	}

	/**
	 * 'YYYY-MM-DD' + 'HH:MM' -> 'YYYY-MM-DD HH:MM:SS'.
	 *
	 * @param string $date Datoen.
	 * @param string $time Klokkeslaettet.
	 * @return string Tom, hvis datoen ikke ligner en dato.
	 */
	private static function normalise_datetime( string $date, string $time ): string {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}
		if ( ! preg_match( '/^\d{2}:\d{2}(:\d{2})?$/', $time ) ) {
			$time = '00:00';
		}
		if ( 5 === strlen( $time ) ) {
			$time .= ':00';
		}
		return $date . ' ' . $time;
	}

	/**
	 * Rens en kommasepareret liste af lokale tidspunkter.
	 *
	 * @param string $raw Vaerdien.
	 * @return string
	 */
	private static function normalise_list( string $raw ): string {
		$out = array();
		foreach ( explode( ',', $raw ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $chunk ) ) {
				/*
				 * B3: en REN DATO faar IKKE laengere midnat paavet. Feltet
				 * hedder "Skip these dates", og en dato uden klokkeslaet er
				 * RFC 5545's `VALUE=DATE` - hele doegnet. Foer blev den til
				 * '00:00:00', som ingen 19:00-forekomst kunne matche, og
				 * aflysningen gjorde tavst ingenting.
				 * `Belltime_RRule::finish()` laeser den nu som et doegn.
				 */
				$out[] = $chunk;
				continue;
			}
			if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $chunk ) ) {
				if ( 16 === strlen( $chunk ) ) {
					$chunk .= ':00';
				}
				$out[] = $chunk;
			}
		}
		return implode( ',', $out );
	}

	/**
	 * Én raekke i en form-table.
	 *
	 * @param string $label Etiketten.
	 * @param string $field Feltet.
	 * @return string
	 */
	private static function row( string $label, string $field ): string {
		return '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $field . '</td></tr>';
	}
}
