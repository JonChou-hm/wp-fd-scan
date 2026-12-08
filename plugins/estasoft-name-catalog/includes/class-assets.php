<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues front-end CSS/JS. Assets are only registered here; WordPress
 * core handles dependency management, versioning (cache-busting) and
 * safe script/style output.
 */
class WPNED_Assets {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue() {
		wp_enqueue_style(
			'wpned-style',
			WPNED_PLUGIN_URL . 'assets/css/style.css',
			array(),
			WPNED_VERSION
		);

		$this->maybe_output_accent_color();
		$this->maybe_output_layout_width();

		wp_enqueue_script(
			'wpned-script',
			WPNED_PLUGIN_URL . 'assets/js/script.js',
			array(),
			WPNED_VERSION,
			true
		);

		// Only the admin-ajax URL is exposed; the actual security nonce
		// is scoped per search-widget instance (see class-shortcodes.php)
		// rather than globalized here. defaultLimit lets the JS "Load
		// more" step size match the site owner's Settings screen choice
		// instead of a hardcoded number.
		wp_localize_script(
			'wpned-script',
			'WPNED',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'defaultLimit' => class_exists( 'WPNED_Settings' ) ? (int) WPNED_Settings::get( 'results_per_page', 20 ) : 20,
				'favoritesCap' => class_exists( 'WPNED_Settings' ) ? (int) WPNED_Settings::get( 'favorites_cap', 300 ) : 300,
				'isLoggedIn'   => is_user_logged_in(),
				'namelistNonce' => wp_create_nonce( 'wpned_namelist_nonce' ),
				// Strings for the search status bar, so they're translatable like the rest of the plugin.
				'i18n'          => array(
					'loadMore'     => __( 'Load more', 'estasoft-name-catalog' ),
					'countOne'     => __( '1 name', 'estasoft-name-catalog' ),
					/* translators: %s: number of names */
					'countAll'     => __( '%s names', 'estasoft-name-catalog' ),
					/* translators: 1: names shown, 2: total names */
					'countPartial' => __( 'Showing %1$s of %2$s names', 'estasoft-name-catalog' ),
					/* translators: %s: what the visitor typed */
					'searchChip'   => __( 'Search: %s', 'estasoft-name-catalog' ),
					/* translators: %s: a letter, e.g. "K" */
					'letterChip'   => __( 'Starts with %s', 'estasoft-name-catalog' ),
					/* translators: %s: the filter's name */
					'removeFilter' => __( 'Remove filter: %s', 'estasoft-name-catalog' ),
					'clearAll'     => __( 'Clear all', 'estasoft-name-catalog' ),
					'activeFilters' => __( 'Active filters', 'estasoft-name-catalog' ),
					'emptyTitle'   => __( 'No names found', 'estasoft-name-catalog' ),
					'emptyTip'     => __( 'Check the spelling, try fewer letters, or remove a filter.', 'estasoft-name-catalog' ),
					'emptyClear'   => __( 'Clear all filters', 'estasoft-name-catalog' ),
					/* translators: %s: number of suggestions */
					'suggestionsAvailable' => __( '%s suggestions available. Use the up and down arrow keys to review them.', 'estasoft-name-catalog' ),
					'noSuggestions' => __( 'No suggestions', 'estasoft-name-catalog' ),
					// Share my list / names we both like.
					'shareTitle'   => __( 'My list of names', 'estasoft-name-catalog' ),
					'shareText'    => __( 'Here are the names I like. Open the link to see which ones we both like.', 'estasoft-name-catalog' ),
					'shareCopied'  => __( 'Link copied. Send it to your partner - anyone with the link can see these names.', 'estasoft-name-catalog' ),
					/* translators: %s: number of names */
					'shareTruncated' => __( 'The link includes your %s most recent names.', 'estasoft-name-catalog' ),
					'sharedHeading' => __( 'A list shared with you', 'estasoft-name-catalog' ),
					'sharedNoneSaved' => __( "You haven't saved any names yet. Tap the heart on any name below to start your own list.", 'estasoft-name-catalog' ),
					'sharedNoOverlap' => __( "You don't have any names in common yet.", 'estasoft-name-catalog' ),
					/* translators: 1: names you both like, 2: total names in their list */
					'sharedOverlap' => __( 'You both like %1$s of their %2$s names.', 'estasoft-name-catalog' ),
					/* translators: %s: number of names */
					'sharedBothHeading' => __( 'Names you both like (%s)', 'estasoft-name-catalog' ),
					/* translators: %s: number of names */
					'sharedTheirsHeading' => __( 'Their other names (%s)', 'estasoft-name-catalog' ),
					/* translators: %s: number of names */
					'sharedAllHeading' => __( 'Their names (%s)', 'estasoft-name-catalog' ),
					/* translators: 1: names shown, 2: total names */
					'sharedShowingFirst' => __( 'Showing the first %1$s of %2$s names.', 'estasoft-name-catalog' ),
					'sharedBack'   => __( 'See my own list', 'estasoft-name-catalog' ),
					'sharedInvalid' => __( 'That shared link looks incomplete, so here is your own list instead.', 'estasoft-name-catalog' ),
					'sharedLoading' => __( 'Loading…', 'estasoft-name-catalog' ),
					'errorGeneric'   => __( 'Something went wrong. Please try again.', 'estasoft-name-catalog' ),
					'favoritesEmpty' => __( "You haven't saved any names yet.", 'estasoft-name-catalog' ),
					'compareNeedMore' => __( 'Pick at least one more name to see the comparison.', 'estasoft-name-catalog' ),
					'namelistFull'   => __( 'Namelist full', 'estasoft-name-catalog' ),
					/* translators: %s: a name */
					'swipeSaved'    => __( '%s saved', 'estasoft-name-catalog' ),
					/* translators: %s: a name */
					'swipeSkipped'  => __( '%s skipped', 'estasoft-name-catalog' ),
					/* translators: %s: a name */
					'swipeUndone'   => __( '%s is back', 'estasoft-name-catalog' ),
					'swipeFull'     => __( 'Your Namelist is full. Remove a name to save more.', 'estasoft-name-catalog' ),
					'swipeEnd'      => __( "You've seen every name here.", 'estasoft-name-catalog' ),
					'swipeLoading'  => __( 'Finding names…', 'estasoft-name-catalog' ),
					'swipeDetails'  => __( 'See details', 'estasoft-name-catalog' ),
					'swipeRetry'    => __( 'Try again', 'estasoft-name-catalog' ),
					// Name combination checker.
					'comboPrompt'   => __( 'Type a first and a last name to see how they flow.', 'estasoft-name-catalog' ),
					'comboInitials' => __( 'Initials', 'estasoft-name-catalog' ),
					'comboRhythm'   => __( 'Rhythm', 'estasoft-name-catalog' ),
					'comboSyllableOne' => __( '1 syllable', 'estasoft-name-catalog' ),
					/* translators: %s: number of syllables */
					'comboSyllables' => __( '%s syllables', 'estasoft-name-catalog' ),
					'comboSteady'   => __( 'Steady beat: every name has the same number of syllables.', 'estasoft-name-catalog' ),
					'comboBalanced' => __( 'Nicely balanced: the syllable counts are close.', 'estasoft-name-catalog' ),
					'comboBuildUp'  => __( 'It builds: a shorter first name and a longer last name, which many people find flows well.', 'estasoft-name-catalog' ),
					'comboWindDown' => __( 'It starts long and ends short, which tends to sound decisive.', 'estasoft-name-catalog' ),
					'comboMouthful' => __( 'A mouthful! Nine or more syllables in total.', 'estasoft-name-catalog' ),
					'comboCrisp'    => __( 'Short and crisp: three syllables or fewer.', 'estasoft-name-catalog' ),
					'comboAlliteration' => __( 'Alliteration: every name starts with the same letter, so it is easy to remember.', 'estasoft-name-catalog' ),
					/* translators: 1: first name, 2: last name */
					'comboRhyme'    => __( '%1$s and %2$s end with the same sounds, so they rhyme. Cute or confusing?', 'estasoft-name-catalog' ),
					/* translators: 1: name, 2: next name, 3: the shared letter */
					'comboSameSound' => __( '%1$s ends with "%3$s" and %2$s starts with it, so said quickly they may blend together.', 'estasoft-name-catalog' ),
					/* translators: 1: name, 2: next name */
					'comboVowelMeet' => __( 'A vowel meets a vowel between %1$s and %2$s, so a tiny pause may help when speaking.', 'estasoft-name-catalog' ),
					'comboSmooth'   => __( 'Clean handoff between the names.', 'estasoft-name-catalog' ),
					/* translators: %s: the initials as one word */
					'comboInitialsWarn' => __( 'Heads up: the initials spell "%s".', 'estasoft-name-catalog' ),
					/* translators: %s: number of letters */
					'comboLong'     => __( 'A long full name (%s letters). It may not fit on some forms, badges or email addresses.', 'estasoft-name-catalog' ),
					'comboNonLatin' => __( 'Syllable and rhythm hints work for Latin spelling only, so only the initials are shown.', 'estasoft-name-catalog' ),
				),
			)
		);
	}

	/**
	 * If the site owner picked colors in Settings that differ from the stylesheet's own
	 * defaults, overrides the --wpned-accent / --wpned-accent-dark / --wpned-heading
	 * custom properties via an inline style attached to our own stylesheet - this loads
	 * right after style.css, so the later declaration simply wins without needing any
	 * extra specificity or !important.
	 */
	private function maybe_output_accent_color() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return;
		}

		$declarations = array();

		// Only a valid #rgb / #rrggbb value is ever allowed into the stylesheet.
		$accent = self::valid_hex( WPNED_Settings::get( 'accent_color' ) );
		if ( $accent && '#00bcd4' !== strtolower( $accent ) ) {
			$accent_dark = self::valid_hex( self::darken_hex_color( $accent, 0.25 ) );
			if ( ! $accent_dark ) {
				$accent_dark = $accent;
			}
			$declarations[] = '--wpned-accent: ' . $accent . '; --wpned-accent-dark: ' . $accent_dark . ';';
		}

		$heading = self::valid_hex( WPNED_Settings::get( 'heading_color' ) );
		if ( $heading && '#292929' !== strtolower( $heading ) ) {
			$declarations[] = '--wpned-heading: ' . $heading . ';';
		}

		if ( $declarations ) {
			// The values above are already restricted to hex colors; esc_html() is the
			// late, output-side guard so nothing but plain CSS text can reach the page.
			wp_add_inline_style( 'wpned-style', esc_html( ':root { ' . implode( ' ', $declarations ) . ' }' ) );
		}
	}

	/**
	 * A stored color is only ever printed into CSS if it is a real #rgb / #rrggbb value.
	 *
	 * @param mixed $value A saved setting - untrusted here, whatever the settings screen allowed.
	 * @return string The color, or '' when it is not a valid hex color.
	 */
	private static function valid_hex( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$hex = sanitize_hex_color( $value );
		return $hex ? $hex : '';
	}

	/**
	 * By default the pages take their width from the theme itself (see
	 * --wpned-container-max in style.css), so they line up with the theme's
	 * header and footer with no configuration. Only when the site owner
	 * has entered an explicit pixel width in Settings does this override
	 * that variable.
	 */
	private function maybe_output_layout_width() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return;
		}

		$width = (int) WPNED_Settings::get( 'container_width' );
		if ( $width < 720 ) {
			return; // 0 (or anything nonsensical) = keep matching the theme
		}

		wp_add_inline_style( 'wpned-style', esc_html( sprintf( ':root { --wpned-container-max: %dpx; }', min( 1920, $width ) ) ) );
	}

	/**
	 * Darkens a "#rrggbb" hex color by the given fraction (0-1) for a
	 * hover/active variant, so a site owner only ever has to pick one
	 * color rather than two.
	 *
	 * @param string $hex     e.g. "#00bcd4".
	 * @param float  $percent 0-1, how much darker (0.25 = 25% darker).
	 * @return string
	 */
	public static function darken_hex_color( $hex, $percent ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return '#' . $hex; // not a valid hex color - return as-is rather than guessing
		}

		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );

		$factor = max( 0, min( 1, 1 - $percent ) );
		$r      = (int) round( $r * $factor );
		$g      = (int) round( $g * $factor );
		$b      = (int) round( $b * $factor );

		return sprintf( '#%02x%02x%02x', $r, $g, $b );
	}
}
