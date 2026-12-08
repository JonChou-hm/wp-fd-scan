<?php

namespace Heureka\Integrations;

/**
 * Polylang / WPML detection + language-context helpers.
 *
 * All methods are no-op when no supported plugin is detected.
 */
class MultilingualSupport {

	/**
	 * @var string|null 'wpml', 'polylang' or null when no plugin is active.
	 */
	private ?string $plugin_type;

	/**
	 * Stashed language code from before the most recent switch_to() call (WPML only).
	 */
	private ?string $previous_language = null;

	public function __construct() {
		$this->plugin_type = $this->detect();
	}

	/**
	 * Whether a supported multilingual plugin is active.
	 */
	public function is_active(): bool {
		return null !== $this->plugin_type;
	}

	/**
	 * List of site languages for settings select.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	public function get_available_languages(): array {
		if ( 'polylang' === $this->plugin_type && function_exists( 'pll_languages_list' ) ) {
			$codes = pll_languages_list( array( 'fields' => 'slug' ) );
			$names = pll_languages_list( array( 'fields' => 'name' ) );
			if ( is_array( $codes ) && is_array( $names ) && count( $codes ) === count( $names ) ) {
				$out = array();
				foreach ( $codes as $i => $code ) {
					$out[] = array( 'value' => (string) $code, 'label' => (string) $names[ $i ] );
				}

				return $out;
			}
		}

		if ( 'wpml' === $this->plugin_type ) {
			$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $languages ) ) {
				$out = array();
				foreach ( $languages as $code => $info ) {
					$out[] = array(
						'value' => (string) $code,
						'label' => isset( $info['translated_name'] ) ? (string) $info['translated_name'] : (string) $code,
					);
				}

				return $out;
			}
		}

		return array();
	}

	/**
	 * Switch the active language context. No-op when no plugin is active.
	 *
	 * Use together with restore() — always call restore() after the language-dependent work.
	 */
	public function switch_to( string $lang ): void {
		if ( 'wpml' === $this->plugin_type ) {
			global $sitepress;
			if ( $sitepress && method_exists( $sitepress, 'switch_lang' ) ) {
				$this->previous_language = (string) apply_filters( 'wpml_current_language', null );
				$sitepress->switch_lang( $lang );
			}
		}
		// Polylang filters WP_Query by the `lang` arg — no global switch needed.
	}

	/**
	 * Undo a previous switch_to() call.
	 */
	public function restore(): void {
		if ( 'wpml' === $this->plugin_type && null !== $this->previous_language ) {
			global $sitepress;
			if ( $sitepress && method_exists( $sitepress, 'switch_lang' ) ) {
				$sitepress->switch_lang( $this->previous_language );
			}
			$this->previous_language = null;
		}
	}

	/**
	 * Add language filter to WP_Query / wc_get_products args when applicable.
	 *
	 * @param array  $args
	 * @param string $lang
	 *
	 * @return array
	 */
	public function filter_query_args( array $args, string $lang ): array {
		if ( 'polylang' === $this->plugin_type ) {
			$args['lang'] = $lang;
		}

		// WPML auto-filters queries based on switch_to() context, no args change needed.
		return $args;
	}

	/**
	 * Detect active supported multilingual plugin.
	 */
	private function detect(): ?string {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && class_exists( 'SitePress' ) ) {
			return 'wpml';
		}

		if ( function_exists( 'pll_current_language' ) && function_exists( 'pll_get_post' ) ) {
			return 'polylang';
		}

		return null;
	}
}
