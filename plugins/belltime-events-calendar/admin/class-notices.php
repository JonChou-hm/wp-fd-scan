<?php
/**
 * Alle `admin_notice` ét sted.
 *
 * PLAN.md §3 regel 5: der findes ingen `wp_die()` i produktet uden for en
 * afvist nonce. En manglende noegle, en misdannet gentagelsesregel, en fejlet
 * bootstrap - alt sammen en BESKED. Aldrig en fatal for at afvise noget.
 *
 * KOEEN ER DELT MED PRO gennem `belltime_admin_notices`, saa driftsbeskeder fra
 * et tillaeg ser ud som vores egne i stedet for at vaere endnu et banner.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Beskeder i admin.
 */
final class Belltime_Notices {

	/**
	 * Haeng op.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
	}

	/**
	 * Tegn koeen.
	 *
	 * @return void
	 */
	public static function render(): void {
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$base      = ( $screen instanceof WP_Screen ) ? (string) $screen->base : '';
		$post_type = ( $screen instanceof WP_Screen ) ? (string) $screen->post_type : '';

		try {
			$post = ( 'post' === $base && BELLTIME_POST_TYPE === $post_type ) ? get_post() : null;
			$own  = self::collect( $base, $post_type, $post );
		} catch ( \Throwable $e ) {
			return;
		}
		/*
		 * SOEMMEN I SIN EGEN TRY. Et tillaeg, der kaster paa
		 * `belltime_admin_notices`, tog foer hele koeen med sig - ogsaa
		 * opstartsfejlen, mens fallbacken tav, fordi `render()` VAR haengt op.
		 * Nu falder koeen tilbage til pluginnets egne beskeder.
		 */
		try {
			$notices = Belltime_Extensions::notices( $own );
		} catch ( \Throwable $e ) {
			$notices = $own;
		}

		foreach ( $notices as $notice ) {
			if ( ! is_array( $notice ) || empty( $notice['text'] ) ) {
				continue;
			}
			$level = isset( $notice['level'] ) ? (string) $notice['level'] : 'info';
			if ( ! in_array( $level, array( 'error', 'warning', 'info', 'success' ), true ) ) {
				$level = 'info';
			}
			/*
			 * Et link er VALGFRIT og skal baade have en adresse og en tekst.
			 * Et tillaeg, der sender det gamle format, faar det gamle format.
			 */
			$link = '';
			if ( ! empty( $notice['link'] ) && ! empty( $notice['link_text'] ) ) {
				$link = ' <a href="' . esc_url( (string) $notice['link'] ) . '">' . esc_html( (string) $notice['link_text'] ) . '</a>';
			}
			printf(
				'<div class="notice notice-%1$s"><p>%2$s%3$s</p></div>',
				esc_attr( $level ),
				esc_html( (string) $notice['text'] ),
				$link // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bygget af esc_url og esc_html lige ovenfor.
			);
		}

		/*
		 * FUND 6: "Get started" paa den TOMME begivenhedsliste. Det er ikke en
		 * besked i koeen - den har links og en liste - men den hoerer til her,
		 * fordi det er her, skaermens beskeder bor. Den staar kun, hvor der
		 * ingen begivenheder er, og forsvinder af sig selv med den foerste.
		 */
		if ( self::start_box_due( $base, $post_type ) ) {
			echo wp_kses( Belltime_Admin::start_box( 'list' ), Belltime_Admin::allowed_html() );
		}
	}

	/**
	 * Skal startboksen staa paa den her skaerm?
	 *
	 * Kun paa begivenhedslisten, og kun naar der ingen begivenheder er -
	 * ogsaa ingen kladder. "Ingen paatraengende besked paa hele wp-admin".
	 *
	 * @param string $base      Skaermens base, fx 'edit'.
	 * @param string $post_type Skaermens indholdstype.
	 * @return bool
	 */
	public static function start_box_due( string $base, string $post_type ): bool {
		if ( 'edit' !== $base || BELLTIME_POST_TYPE !== $post_type ) {
			return false;
		}
		return ! Belltime_Admin::has_events();
	}

	/**
	 * Alle beskeder til en skaerm - ogsaa tillaeggets ikke, dem laegger
	 * `render()` til gennem soemmen.
	 *
	 * Offentlig og uden `get_current_screen()`, saa en proeve kan sige, HVILKEN
	 * skaerm den spoerger om.
	 *
	 * @param string       $base      Skaermens base: 'edit', 'post' ...
	 * @param string       $post_type Skaermens indholdstype.
	 * @param WP_Post|null $post      Posten paa redigeringsskaermen.
	 * @return array<int,array{level:string,text:string,id:string}>
	 */
	public static function collect( string $base, string $post_type, $post = null ): array {
		$out = self::own( $post_type );

		/*
		 * `edit_posts`: "egne skaerme" afgoeres af ?post_type= i adressen, og
		 * den kan en abonnent selv skrive (profile.php?post_type=...). Skaermen
		 * styrer kun PLACERINGEN - adgangen er rettighedens. Advarslen er til
		 * dem, der opretter begivenheder, for det er dem, der rammes.
		 */
		if ( BELLTIME_POST_TYPE === $post_type && current_user_can( 'edit_posts' ) ) {
			$zone = self::fixed_offset_warning();
			if ( ! empty( $zone ) ) {
				array_unshift( $out, $zone );
			}
		}

		/*
		 * FUND 5: beskederne efter gem stod kun i Occurrences-boksen. De staar
		 * nu ogsaa oeverst - regnet af det gemte i `Belltime_Meta_Box::notes()`.
		 */
		if ( 'post' === $base && BELLTIME_POST_TYPE === $post_type && $post instanceof WP_Post
			&& BELLTIME_POST_TYPE === $post->post_type && class_exists( 'Belltime_Meta_Box' )
		) {
			$out = array_merge( $out, Belltime_Meta_Box::notes( Belltime_Event::from_post( $post ) ) );
		}

		return $out;
	}

	/**
	 * FUND 7: sitet koerer paa en fast forskydning, ikke en by.
	 *
	 * Readme'en kalder det selv "the single most common cause of wrong event
	 * times": "UTC+1" skifter ikke til sommertid, saa en koncert kl. 20 staar
	 * en time forkert halvdelen af aaret - og pluginnet sagde intet (gennemgang
	 * A, 84-85). `timezone_string` er tom, praecis naar Settings -> General
	 * staar paa en UTC-forskydning.
	 *
	 * Kun paa begivenhedernes egne skaerme - ikke paa hele wp-admin. Linket
	 * vises kun for den, der maa aendre indstillingen; teksten vises for alle,
	 * der opretter begivenheder, for det er dem, der rammes.
	 *
	 * @return array<string,string> Tom, naar der intet er at sige.
	 */
	private static function fixed_offset_warning(): array {
		if ( '' !== (string) get_option( 'timezone_string', '' ) ) {
			return array();
		}
		$offset = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : '';
		if ( '' === $offset || 'UTC' === $offset ) {
			$offset = '+00:00';
		}
		$notice = array(
			'level' => 'warning',
			'id'    => 'fixed-offset',
			'text'  => sprintf(
				/* translators: %s: the site's fixed offset, e.g. "UTC+01:00". */
				__( 'Your site\'s time zone is a fixed offset (%s), not a city. A fixed offset does not change for summer time, so event times can be an hour wrong for half the year. Choose the city nearest you under Settings → General → Timezone.', 'belltime-events-calendar' ),
				'UTC' . $offset
			),
		);
		if ( current_user_can( 'manage_options' ) ) {
			$notice['link']      = admin_url( 'options-general.php#timezone_string' );
			$notice['link_text'] = __( 'Change the time zone', 'belltime-events-calendar' );
		}
		return $notice;
	}

	/**
	 * Vores egne beskeder.
	 *
	 * HVER BESKED TIL DEM, DER KAN GOERE NOGET VED DEN - OG KUN DER, DEN HOERER
	 * TIL. Foer stod alle tre paa hver eneste admin-side til hver eneste
	 * bruger, ogsaa en abonnent paa sin egen profil (katalogets
	 * forhaandsgennemgang 21-09-2026, retningslinje 11):
	 *
	 * - Opstarten fejlede: til den, der kan deaktivere og aktivere pluginnet,
	 *   og paa alle skaerme - kalenderen mangler paa hele sitet. Den er ikke
	 *   en evig besked: `Belltime_Plugin::admin_init()` rydder flaget, saa
	 *   snart en opstart lykkes.
	 * - En gemning fejlede: kun paa begivenhedernes skaerme, og kun til den,
	 *   der maa redigere NETOP den begivenhed. Ellers kunne en privat titel
	 *   staa i et banner hos en, der ikke maa se den.
	 * - Tidszonedatabasen skiftede: kun paa begivenhedernes skaerme, til dem,
	 *   der redigerer indhold. Den forsvinder selv, naar omregningen er faerdig.
	 *
	 * @param string $post_type Skaermens indholdstype.
	 * @return array<int,array{level:string,text:string,id:string}>
	 */
	private static function own( string $post_type ): array {
		$out  = array();
		$egen = ( BELLTIME_POST_TYPE === $post_type );

		$failed = get_option( 'belltime_boot_failed', '' );
		if ( is_string( $failed ) && '' !== $failed && current_user_can( 'activate_plugins' ) ) {
			$out[] = array(
				'level' => 'error',
				'id'    => 'boot',
				'text'  => Belltime_Plugin::boot_failed_text( $failed ),
			);
		}

		/*
		 * EN FEJLET GEMNING ER IKKE EN FEJLET OPSTART. Den stod foer under
		 * samme noegle og samme tekst - "could not start up" - og forsvandt
		 * aldrig igen (indsendelses-revisionen 03-09-2026, retningslinje 11).
		 * Nu har den sin egen noegle, sin egen tekst med en handling, og
		 * `Belltime_Plugin::on_save()` sletter den, naar DEN begivenhed er
		 * gemt igen eller slettet. Linket gaar til netop den begivenhed.
		 */
		$save_failed = get_option( 'belltime_save_failed', '' );
		if ( $egen && is_array( $save_failed ) && ! empty( $save_failed['error'] ) && self::may_see_save_failure( $save_failed ) ) {
			$notice = array(
				'level' => 'error',
				'id'    => 'save',
				'text'  => sprintf(
					/* translators: 1: event title, 2: the error message. */
					__( 'The last save of "%1$s" did not finish: %2$s. Open the event and save it again; this message disappears when a save succeeds.', 'belltime-events-calendar' ),
					isset( $save_failed['title'] ) ? (string) $save_failed['title'] : '',
					(string) $save_failed['error']
				),
			);
			$edit = self::edit_link( isset( $save_failed['post_id'] ) ? (int) $save_failed['post_id'] : 0 );
			if ( '' !== $edit ) {
				$notice['link']      = $edit;
				$notice['link_text'] = __( 'Open the event', 'belltime-events-calendar' );
			}
			$out[] = $notice;
		}

		// UR NUMMER ÉT, mens det arbejder. En kalender, der regner om, skal
		// sige det - ellers ser den bare langsom ud.
		$stored = (string) get_option( 'belltime_tz_version', '' );
		if ( $egen && '' !== $stored && $stored !== Belltime_Timezone::tzdata_version() && current_user_can( 'edit_posts' ) ) {
			$out[] = array(
				'level' => 'info',
				'id'    => 'tz',
				'text'  => sprintf(
					/* translators: 1: stored time zone database version, 2: current version. */
					__( 'The time zone database changed (%1$s to %2$s). Belltime is recalculating event times in the background; the times you typed are untouched.', 'belltime-events-calendar' ),
					$stored,
					Belltime_Timezone::tzdata_version()
				),
			);
		}

		$out = array_merge( $out, self::rule_warnings() );

		return $out;
	}

	/**
	 * Maa den, der ser skaermen, se en fejlet gemnings titel?
	 *
	 * Med `post_id` (skrevet siden 21-09-2026): kun den, der maa redigere netop
	 * den begivenhed. En aeldre vaerdi uden id: kun den, der maa redigere
	 * andres indhold - saa kan titlen ikke vaere en, brugeren ikke maatte se.
	 *
	 * @param array<string,mixed> $save_failed Den gemte vaerdi.
	 * @return bool
	 */
	private static function may_see_save_failure( array $save_failed ): bool {
		$id = isset( $save_failed['post_id'] ) ? (int) $save_failed['post_id'] : 0;
		if ( $id > 0 ) {
			return current_user_can( 'edit_post', $id );
		}
		return current_user_can( 'edit_others_posts' );
	}

	/**
	 * MINE 6: en gentagelsesregel maa aldrig vaere TAVST forkert.
	 *
	 * Advarslen ligger paa posten, skrevet ved gemning, og hentes her - saa
	 * der ikke skrives i databasen fra en visningssti.
	 *
	 * @return array<int,array{level:string,text:string,id:string}>
	 */
	private static function rule_warnings(): array {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof WP_Screen || BELLTIME_POST_TYPE !== $screen->post_type ) {
			return array();
		}

		$query = new WP_Query(
			array(
				'post_type'              => BELLTIME_POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'         => 5,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- kun paa begivenheds-skaerme i admin, hoejst 5 raekker.
					array(
						'key'     => Belltime_Event::WARNING,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$out = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			/*
			 * Forespoergslen tager 'private' og 'draft' med, saa en advarsel
			 * ikke gemmer sig bag en status. Men saa maa titlen kun vises til
			 * den, der maa se posten: en Contributor har adgang til listen og
			 * skal ikke laese en anden redaktoers private overskrift i et
			 * banner (indsendelses-revisionen 03-09-2026).
			 */
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$parts = get_post_meta( $post->ID, Belltime_Event::WARNING, true );
			/*
			 * Retningslinje 11: "Error messages and alerts must include
			 * information on how to resolve the situation". Den her sagde, hvad
			 * der var galt, men ikke hvad man skulle goere - den eneste besked i
			 * gratis, der ikke gjorde (katalogets forhaandsgennemgang 21-09-2026).
			 */
			$notice = array(
				'level' => 'warning',
				'id'    => 'rule-' . $post->ID,
				'text'  => sprintf(
					/* translators: 1: event title, 2: comma separated list of unsupported rule parts. */
					__( '"%1$s" uses recurrence parts Belltime does not expand (%2$s). Only its first occurrence is shown; nothing was silently guessed. Open the event and change its repeat rule to one of the options in the editor.', 'belltime-events-calendar' ),
					(string) $post->post_title,
					is_string( $parts ) ? $parts : ''
				),
			);
			$edit = self::edit_link( (int) $post->ID );
			if ( '' !== $edit ) {
				$notice['link']      = $edit;
				$notice['link_text'] = __( 'Open the event', 'belltime-events-calendar' );
			}
			$out[] = $notice;
		}
		return $out;
	}

	/**
	 * Adressen til redigeringen af én begivenhed - tom, naar brugeren ikke
	 * maa redigere den. `get_edit_post_link()` spoerger selv om rettigheden.
	 *
	 * @param int $post_id Begivenheden.
	 * @return string Ikke escaped; `render()` escaper.
	 */
	private static function edit_link( int $post_id ): string {
		if ( $post_id <= 0 ) {
			return '';
		}
		$url = get_edit_post_link( $post_id, 'raw' );
		return is_string( $url ) ? $url : '';
	}
}
