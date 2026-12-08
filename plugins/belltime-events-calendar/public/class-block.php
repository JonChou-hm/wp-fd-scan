<?php
/**
 * Blokken.
 *
 * INGEN BUILD, INGEN node_modules, INGEN JSX. PLAN.md §6 punkt 10.
 * `editor.js` er almindelig JavaScript, der kalder `wp.element.createElement`
 * direkte. Den er laesbar for et menneske og skal ikke oversaettes af noget.
 *
 * Blokken er DYNAMISK: `save` returnerer null, og hele HTML'en dannes i PHP af
 * `Belltime_Renderer`. Det er ogsaa den eneste maade, en gemt side kan vise
 * morgendagens begivenheder i stedet for dem, der var, da den blev gemt.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gutenberg-blokken.
 */
final class Belltime_Block {

	/** Blokkens navn. */
	const NAME = 'belltime/events';

	/**
	 * Registrér.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		// Kun i blokeditoren - aldrig paa frontenden. Se `editor_defaults()`.
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_defaults' ) );
	}

	/**
	 * Fortael editoren, hvad "Site default" ER. Fund 5.
	 *
	 * Tomme felter i blokken betyder nu "brug indstillingen", og et tomt felt,
	 * der ikke siger hvad det bliver til, er et gaet for redaktoeren. Editoren
	 * skriver derfor "Site default (Month)" og "Site default: 30 days" med de
	 * rigtige tal. Indstillingerne er ét autoloadet array - der er ingen
	 * forespoergsel i det.
	 *
	 * @return void
	 */
	public static function editor_defaults(): void {
		$data = array(
			'default_view' => (string) Belltime_Plugin::setting( 'default_view', 'list' ),
			'list_limit'   => (int) Belltime_Plugin::setting( 'list_limit', 10 ),
			'horizon_days' => (int) Belltime_Plugin::setting( 'horizon_days', BELLTIME_HORIZON_DAYS ),
		);
		wp_add_inline_script(
			'belltime-events-editor',
			'window.belltimeBlockDefaults = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}

	/**
	 * Registrér blok og dens to handles.
	 *
	 * `block.json` peger paa handles frem for filer, saa afhaengighederne kan
	 * skrives ud. Uden dem indlaeses `editor.js`, foer `wp.blocks` findes.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'belltime-events-editor',
			plugins_url( 'public/blocks/events/editor.js', BELLTIME_FILE ),
			// `wp-data`, `wp-core-data` og `wp-html-entities`: kategori-rullemenuen
			// henter kategorierne og viser deres navne som tekst (fund 12).
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n', 'wp-data', 'wp-core-data', 'wp-html-entities' ),
			BELLTIME_VERSION,
			true
		);

		/*
		 * C7: SPROGPAKKERNE NAAR ALDRIG JS'EN AF SIG SELV.
		 *
		 * PHP-siderne er i18n'et hele vejen, men uden det her kald ved
		 * WordPress ikke, at `editor.js` HAR oversaettelige strenge - saa
		 * `wp.i18n.__()` i editoren giver den engelske streng tilbage, uanset
		 * hvor mange sprogpakker der er hentet. Kaldet skal staa efter
		 * `wp_register_script` og pege paa det SAMME handle.
		 */
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'belltime-events-editor', 'belltime-events-calendar' );
		}

		wp_register_style(
			'belltime-events',
			plugins_url( 'public/assets/belltime.css', BELLTIME_FILE ),
			array(),
			BELLTIME_VERSION
		);

		register_block_type(
			BELLTIME_DIR . 'public/blocks/events',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Render-callbacken.
	 *
	 * @param mixed $attributes Blokkens attributter, som WordPress leverer dem.
	 * @return string
	 */
	public static function render( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();

		/*
		 * FUND 5: TOM ELLER 0 BETYDER "BRUG INDSTILLINGEN".
		 *
		 * A: `block.json` gav altid view=list, limit=10 og days=365, og de
		 * vaerdier naaede hertil som eksplicitte valg - saa Events -> Settings'
		 * "Default view" og "How far ahead" naaede aldrig blokken, mens
		 * shortcoden fulgte dem. Standarderne er nu '' og 0, og de springes
		 * over her, praecis som shortcoden springer et tomt felt over. Saa er
		 * det `Belltime_Renderer::defaults()` - ét sted - der bestemmer.
		 *
		 * EN GEMT BLOK VIRKER SOM FOER. Blokeditoren gemmer kun en attribut,
		 * der er FORSKELLIG fra standarden, saa en blok, hvor redaktoeren
		 * valgte "90 dage", har `"days":90` i sin kommentar og faar 90. En
		 * blok, der aldrig blev roert, foelger nu indstillingen - hvilket er
		 * det, redaktoeren troede, den gjorde.
		 */
		$clean = array();
		if ( isset( $attributes['view'] ) && '' !== (string) $attributes['view'] ) {
			$clean['view'] = sanitize_key( (string) $attributes['view'] );
		}
		if ( isset( $attributes['limit'] ) && (int) $attributes['limit'] > 0 ) {
			$clean['limit'] = max( 1, min( BELLTIME_QUERY_LIMIT, (int) $attributes['limit'] ) );
		}
		if ( isset( $attributes['days'] ) && (int) $attributes['days'] > 0 ) {
			$clean['days'] = max( 1, min( Belltime_Query::MAX_SPAN_DAYS, (int) $attributes['days'] ) );
		}
		if ( isset( $attributes['category'] ) ) {
			$clean['category'] = sanitize_title( (string) $attributes['category'] );
		}
		/*
		 * D: MAANEDEN. Shortcoden har haft den hele tiden; blokken havde den
		 * ikke, saa "vis altid september 2026" kunne kun skrives i en
		 * shortcode. To veje ind til den samme renderer skal kunne det samme -
		 * ellers er blokken den daarligere af de to, uden at det staar nogen
		 * steder.
		 *
		 * Tom vaerdi springes over, saa `requested_month()` bestemmer som foer.
		 */
		if ( isset( $attributes['month'] ) && '' !== trim( (string) $attributes['month'] ) ) {
			$clean['month'] = sanitize_text_field( (string) $attributes['month'] );
		}

		return Belltime_Renderer::render( $clean );
	}
}
