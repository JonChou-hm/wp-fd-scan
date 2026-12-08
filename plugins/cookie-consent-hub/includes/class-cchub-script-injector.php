<?php
/**
 * Places the consent script on the front end.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Puts the CookieConsentHub script into the front-end <head>.
 */
class CCHub_Script_Injector {

	const HANDLE = 'cookie-consent-hub';

	/**
	 * Hook the injector into the front end.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_head', array( $this, 'inject_script' ), 1 );
		add_filter( 'script_loader_tag', array( $this, 'filter_tag' ), 10, 2 );
	}

	/**
	 * Enqueue the consent script and print it immediately.
	 *
	 * A consent script has to run before the trackers it exists to gate, so it
	 * cannot wait for the normal enqueue flush at `wp_head` priority 9. It is
	 * still registered through wp_enqueue_script — printing it here just marks
	 * the handle done so it is not emitted a second time later.
	 */
	public function inject_script() {
		if ( ! $this->should_inject() ) {
			return;
		}

		$script_url = get_option( 'cchub_script_url', '' );
		$data_id    = get_option( 'cchub_encrypted_data_id', '' );

		if ( empty( $script_url ) || empty( $data_id ) ) {
			return;
		}

		// Null version: the URL is already version-pinned by the CDN, and a
		// ?ver= query string would only fragment its cache.
		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The CDN URL embeds the release version.
		wp_enqueue_script( self::HANDLE, $script_url, array(), null, false );
		wp_scripts()->do_items( self::HANDLE );
	}

	/**
	 * Rewrite our own tag so it carries the identifiers the CDN runtime reads.
	 *
	 * The id MUST be `CookieConsentHub` — it is the primary selector used by
	 * the runtime's ConfigurationManager.extractDataId.
	 *
	 * `data-lang` tells the runtime which language the page around it is in, so
	 * the banner is rendered in that language rather than whatever the visitor's
	 * browser happens to be set to.
	 *
	 * What arrives here is `$translations . $before . <our script> . $after`, so
	 * it can hold more than one script element — inline scripts other plugins
	 * attached to the handle, or tags a filter running before ours prepended.
	 * Only our own element is rewritten; blanket-replacing the first `<script `
	 * token would put a duplicate `id` and a copy of the data-id on somebody
	 * else's tag.
	 *
	 * @param string $tag    The full script tag WordPress built.
	 * @param string $handle The script handle.
	 * @return string
	 */
	public function filter_tag( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}

		if ( ! preg_match_all( '/<script\b[^>]*>/i', (string) $tag, $matches, PREG_OFFSET_CAPTURE ) ) {
			return $tag;
		}

		$index = $this->locate_own_tag( array_column( $matches[0], 0 ) );

		if ( null === $index ) {
			return $tag;
		}

		list( $opening, $offset ) = $matches[0][ $index ];

		$data_id    = get_option( 'cchub_encrypted_data_id', '' );
		$block_mode = get_option( 'cchub_blocking_mode', 'auto' );
		$language   = $this->current_language();

		$attributes = sprintf(
			' id="CookieConsentHub" data-id="%s" data-blockingmode="%s"',
			esc_attr( $data_id ),
			esc_attr( $block_mode )
		);

		// Left off entirely rather than sent empty, so the runtime falls through
		// to <html lang> and the browser instead of reading a blank signal.
		if ( '' !== $language ) {
			$attributes .= sprintf( ' data-lang="%s"', esc_attr( $language ) );
		}

		// Drop the id WordPress generated from the handle before adding ours.
		$rewritten = preg_replace( $this->own_id_pattern(), '', $opening );
		$rewritten = substr_replace( $rewritten, $attributes, strlen( '<script' ), 0 );

		return substr_replace( $tag, $rewritten, $offset, strlen( $opening ) );
	}

	/**
	 * Pick our own script element out of the opening tags in a filtered tag.
	 *
	 * Three signals, in falling order of confidence: the id WordPress derives
	 * from the handle, the src we enqueued, and — only when there is nothing
	 * else in the string to confuse it — the single element present.
	 *
	 * @param string[] $openings Opening `<script …>` tags, in document order.
	 * @return int|null Index into $openings, or null when none of them is ours.
	 */
	private function locate_own_tag( array $openings ) {
		foreach ( $openings as $index => $opening ) {
			if ( preg_match( $this->own_id_pattern(), $opening ) ) {
				return $index;
			}
		}

		$src = (string) get_option( 'cchub_script_url', '' );

		if ( '' !== $src ) {
			foreach ( $openings as $index => $opening ) {
				if ( $this->src_matches( $opening, $src ) ) {
					return $index;
				}
			}
		}

		// Nothing else was added to the tag, so the one element in it is ours
		// even if a filter ahead of us stripped the id off it.
		if ( 1 === count( $openings ) ) {
			return 0;
		}

		return null;
	}

	/**
	 * Pattern matching the `id` attribute WordPress derives from our handle.
	 *
	 * The closing quote is anchored so it cannot also match the id of the
	 * translations block, `<handle>-js-translations`.
	 *
	 * @return string
	 */
	private function own_id_pattern() {
		return "/\sid=(['\"])" . preg_quote( self::HANDLE, '/' ) . "-js\\1/";
	}

	/**
	 * Whether an opening script tag carries the src we enqueued.
	 *
	 * @param string $opening Opening `<script …>` tag.
	 * @param string $src     The script URL as it was enqueued.
	 * @return bool
	 */
	private function src_matches( $opening, $src ) {
		if ( ! preg_match( '/\ssrc=([\'"])(.*?)\1/i', $opening, $found ) ) {
			return false;
		}

		// WordPress prints the src through esc_url, which turns "&" into
		// "&amp;", so compare against both spellings.
		$actual = html_entity_decode( $found[2], ENT_QUOTES, 'UTF-8' );

		return $src === $actual || esc_url( $src ) === $actual;
	}

	/**
	 * Resolve the language the page in front of the visitor is being served in.
	 *
	 * Multilingual plugins each keep their own notion of "the current language"
	 * and none of them can be relied on to move get_locale() on the front end,
	 * so ask each of the three we support in turn before falling back to the
	 * site locale. Every lookup is guarded, so a site running none of them
	 * behaves exactly as it did before.
	 *
	 * @return string BCP-47 language tag, or an empty string when a filter removed it.
	 */
	private function current_language() {
		$locale = '';

		// WPML. The constant is set once the language has been resolved for the
		// request; "all" is WPML's admin-only pseudo-language, never a real one.
		if ( defined( 'ICL_LANGUAGE_CODE' ) && 'all' !== ICL_LANGUAGE_CODE ) {
			$locale = (string) ICL_LANGUAGE_CODE;
		}
		if ( '' === $locale && has_filter( 'wpml_current_language' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook, read here rather than declared.
			$filtered = (string) apply_filters( 'wpml_current_language', null );

			// Same "all" guard as the constant above: when WPML is in its
			// all-languages mode the constant is "all", which leaves $locale
			// empty and falls through to here — where an unguarded read would
			// put the pseudo-language straight back and emit data-lang="all".
			if ( 'all' !== $filtered ) {
				$locale = $filtered;
			}
		}

		// Polylang. Asking for 'locale' returns the WordPress form, "pt_BR",
		// rather than Polylang's bare slug.
		if ( '' === $locale && function_exists( 'pll_current_language' ) ) {
			$locale = (string) pll_current_language( 'locale' );
		}

		// TranslatePress. The helper only exists in newer releases; older ones
		// publish the same value as a global and nothing else.
		if ( '' === $locale && function_exists( 'trp_get_current_language' ) ) {
			$locale = (string) trp_get_current_language();
		}
		if ( '' === $locale && ! empty( $GLOBALS['TRP_LANGUAGE'] ) && is_scalar( $GLOBALS['TRP_LANGUAGE'] ) ) {
			$locale = (string) $GLOBALS['TRP_LANGUAGE'];
		}

		$language = $this->to_bcp47( $locale );

		if ( '' === $language ) {
			$language = $this->to_bcp47( get_locale() );
		}

		/**
		 * Filters the language tag the consent banner is asked to speak.
		 *
		 * The banner text is chosen from this value, so it is the hook to reach
		 * for whenever a site decides language in a way the plugin cannot see:
		 * a country sub-directory, a cookie, a header set by a CDN, or simply a
		 * translation plugin other than the three detected above.
		 *
		 *     add_filter( 'cchub_language_code', function ( $language ) {
		 *         return is_page( 'brasil' ) ? 'pt-BR' : $language;
		 *     } );
		 *
		 * What comes back is normalised exactly as the detected value is, so
		 * "pt_BR", "pt-br" and "pt-BR" are all accepted. Return an empty string
		 * to leave the attribute off the tag altogether and let the banner pick
		 * the language from <html lang> and the browser instead.
		 *
		 * @since 1.0.2
		 *
		 * @param string $language Detected BCP-47 language tag, e.g. "pt-BR".
		 */
		$override = apply_filters( 'cchub_language_code', $language );

		if ( ! is_scalar( $override ) ) {
			return $language;
		}

		return $this->to_bcp47( $override );
	}

	/**
	 * Rewrite a WordPress or translation-plugin locale as a BCP-47 tag.
	 *
	 * WordPress spells locales with an underscore and sometimes a trailing
	 * variant — "pt_BR", "en_US", "de_DE_formal" — while browsers, the `lang`
	 * attribute and the consent runtime all speak BCP-47. Translation plugins
	 * add spellings of their own on top: WPML hands back "pt-br", Polylang the
	 * WordPress form.
	 *
	 * Subtags are recognised by shape and anything unrecognised is dropped, so
	 * a variant suffix never reaches the browser:
	 *
	 *     pt_BR        -> pt-BR
	 *     en_US        -> en-US
	 *     de_DE_formal -> de-DE
	 *     pt-br        -> pt-BR
	 *     zh-hant      -> zh-Hant
	 *     fr           -> fr
	 *
	 * @param string $locale Locale in WordPress or translation-plugin form.
	 * @return string BCP-47 tag, or an empty string when there is no language in it.
	 */
	private function to_bcp47( $locale ) {
		$parts = preg_split( '/[_-]/', trim( (string) $locale ), -1, PREG_SPLIT_NO_EMPTY );

		if ( empty( $parts ) || ! preg_match( '/^[A-Za-z]{2,3}$/', $parts[0] ) ) {
			return '';
		}

		$language = strtolower( array_shift( $parts ) );

		// An optional script subtag: four letters, title case — "Hant".
		if ( ! empty( $parts ) && preg_match( '/^[A-Za-z]{4}$/', $parts[0] ) ) {
			$language .= '-' . ucfirst( strtolower( array_shift( $parts ) ) );
		}

		// An optional region: two letters upper case, or the UN M.49 digits.
		if ( ! empty( $parts ) && preg_match( '/^(?:[A-Za-z]{2}|[0-9]{3})$/', $parts[0] ) ) {
			$language .= '-' . strtoupper( $parts[0] );
		}

		return $language;
	}

	/**
	 * Whether this request should carry the consent script at all.
	 *
	 * @return bool
	 */
	private function should_inject() {
		if ( ! get_option( 'cchub_connected', false ) ) {
			return false;
		}
		if ( ! get_option( 'cchub_popup_enabled', true ) ) {
			return false;
		}
		if ( is_admin() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( wp_doing_cron() ) {
			return false;
		}
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return false;
		}
		if ( is_customize_preview() ) {
			return false;
		}
		return true;
	}
}
