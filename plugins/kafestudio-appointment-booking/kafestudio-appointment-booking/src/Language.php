<?php
/**
 * Language of the plugin, independent of the site language if the user wants.
 *
 * Setting « Plugin language »: the site language (default), English, or a language whose
 * translation is installed (language pack in wp-content/languages/plugins/, or file in the
 * languages/ folder of the plugin).
 * The translations of the text domain are loaded here, before the first display,
 * and the same choice applies to what is sent (e-mails, calendar files).
 * English is the language of the source strings: « English » loads no translation.
 */

namespace KafeStudio\BookingDeposit;

defined( 'ABSPATH' ) || exit;

final class Language {

	public const DOMAIN = 'kafestudio-appointment-booking';

	/** Locale whose translations are loaded now. */
	private static ?string $current = null;

	public static function boot(): void {
		add_filter( 'plugin_locale', [ self::class, 'filterLocale' ], 10, 2 );
		// switch_to_locale() / restore_previous_locale() reload every text domain: put ours back.
		add_action( 'change_locale', [ self::class, 'onChangeLocale' ] );
		self::load( self::locale() );
	}

	public static function choice(): string {
		$c = (string) Settings::get( 'language' );
		if ( ! self::isChoice( $c ) ) {
			return 'site';
		}
		// A language chosen earlier whose translation is no longer installed: the site language applies.
		return 'site' === $c || isset( self::available()[ $c ] ) ? $c : 'site';
	}

	/** A value the setting may hold: « site » or a locale code (« fr_FR »). Pure, tested. */
	public static function isChoice( string $choice ): bool {
		return 'site' === $choice || (bool) preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?(_[a-z0-9]+)?$/', $choice );
	}

	/** Locale chosen for a context: the forced one, or the locale WordPress gives. Pure, tested. */
	public static function resolve( string $choice, string $wpLocale ): string {
		return 'site' === $choice || ! self::isChoice( $choice ) ? ( $wpLocale ?: 'en_US' ) : $choice;
	}

	/** Locale of the screens shown now (admin: the user's language; site: the site language). */
	public static function locale(): string {
		return self::resolve( self::choice(), determine_locale() );
	}

	/** Locale of what is sent to clients and to the business: never the language of the admin who clicks. */
	public static function outboundLocale(): string {
		return self::resolve( self::choice(), get_locale() );
	}

	public static function current(): string {
		return self::$current ?? self::locale();
	}

	/** « fr », « en »… */
	public static function lang(): string {
		return strtolower( substr( self::current(), 0, 2 ) );
	}

	/** Language of pages hosted elsewhere (checkout pages): the plugin language when translated, else English. */
	public static function pageLang(): string {
		return isset( self::available()[ self::current() ] ) ? self::lang() : 'en';
	}

	/** « fr-FR » (JavaScript Intl). */
	public static function tag(): string {
		return str_replace( '_', '-', self::current() );
	}

	/** @param string $locale */
	public static function filterLocale( $locale, $domain ) {
		return self::DOMAIN === $domain ? self::current() : $locale;
	}

	public static function onChangeLocale( $locale ): void {
		self::load( self::resolve( self::choice(), (string) $locale ) );
	}

	/**
	 * Languages that can be chosen: English, and those whose translation file is present
	 * (wp-content/languages/plugins/, then the languages/ folder of the plugin).
	 *
	 * @return array<string,string> locale => name of the language, in itself
	 */
	public static function available(): array {
		$out     = [ 'en_US' => 'English' ];
		$pattern = '/^' . preg_quote( self::DOMAIN, '/' ) . '-([a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?)\.(?:mo|l10n\.php)$/';
		foreach ( [ WP_LANG_DIR . '/plugins', KSBD_DIR . 'languages' ] as $dir ) {
			foreach ( (array) glob( $dir . '/' . self::DOMAIN . '-*' ) as $file ) {
				if ( preg_match( $pattern, basename( (string) $file ), $m ) && ! isset( $out[ $m[1] ] ) ) {
					$out[ $m[1] ] = self::name( $m[1] );
				}
			}
		}
		return $out;
	}

	/** Name of a language in itself (« Français »), or its code when PHP cannot tell. */
	public static function name( string $locale ): string {
		if ( function_exists( 'locale_get_display_language' ) ) {
			$name = (string) locale_get_display_language( $locale, $locale );
			if ( '' !== $name && $name !== $locale ) {
				return function_exists( 'mb_convert_case' ) ? mb_convert_case( $name, MB_CASE_TITLE, 'UTF-8' ) : ucfirst( $name );
			}
		}
		return $locale;
	}

	/** Files tried for a locale: the language pack of translate.wordpress.org first, then the one shipped. */
	public static function files( string $locale ): array {
		$name = self::DOMAIN . '-' . $locale . '.mo';
		return [ WP_LANG_DIR . '/plugins/' . $name, KSBD_DIR . 'languages/' . $name ];
	}

	/**
	 * Loads the translations of a locale (none for English).
	 *
	 * The translations object of the text domain is set directly. load_textdomain() is not
	 * enough when the plugin language differs from the site language: since WordPress 6.5,
	 * it files the translations under their locale and looks them up in the site locale only,
	 * and with nothing loaded, WordPress loads the site language just in time.
	 */
	public static function load( string $locale ): void {
		global $l10n;
		self::$current = $locale;
		unset( $l10n[ self::DOMAIN ] );
		if ( ! str_starts_with( $locale, 'en_' ) && 'en' !== $locale ) {
			foreach ( self::files( $locale ) as $file ) {
				// PHP format first (WordPress 6.5+ language packs and ours): faster, and no binary reader.
				$php = substr( $file, 0, -3 ) . '.l10n.php';
				if ( is_readable( $php ) ) {
					$data = include $php;
					if ( is_array( $data ) && is_array( $data['messages'] ?? null ) ) {
						$l10n[ self::DOMAIN ] = self::fromArray( $data );
						return;
					}
				}
				$mo = new \MO();
				if ( is_readable( $file ) && $mo->import_from_file( $file ) ) {
					$l10n[ self::DOMAIN ] = $mo;
					return;
				}
			}
		}
		// English (the language of the source strings), or no translation for this locale.
		$l10n[ self::DOMAIN ] = new \NOOP_Translations();
	}

	/**
	 * Translations object from a .l10n.php array: keys « context\4singular\0plural »,
	 * values « translation\0plural translation ».
	 */
	public static function fromArray( array $data ): \Gettext_Translations {
		$t = new \Gettext_Translations();
		$t->set_header( 'Plural-Forms', (string) ( $data['plural-forms'] ?? 'nplurals=2; plural=(n != 1);' ) );
		foreach ( $data['messages'] as $key => $value ) {
			$context = null;
			$key     = (string) $key;
			if ( str_contains( $key, "\4" ) ) {
				[ $context, $key ] = explode( "\4", $key, 2 );
			}
			$original = explode( "\0", $key );
			$t->add_entry(
				new \Translation_Entry(
					[
						'context'      => $context,
						'singular'     => $original[0],
						'plural'       => $original[1] ?? null,
						'translations' => explode( "\0", (string) $value ),
					]
				)
			);
		}
		return $t;
	}

	/**
	 * Runs $fn with the translations of the outbound locale, then puts the current ones back.
	 *
	 * @return mixed What $fn returns.
	 */
	public static function outbound( callable $fn ) {
		$want = self::outboundLocale();
		$prev = self::current();
		if ( $want === $prev ) {
			return $fn();
		}
		self::load( $want );
		try {
			return $fn();
		} finally {
			self::load( $prev );
		}
	}
}
