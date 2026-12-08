<?php
/**
 * Per-locale deal variants — separate content/status per language, shared rules.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deal locale variant business logic.
 */
class WPEXT_Dealpulse_Deal_Translation_Service {

	const PRIMARY_LOCALE_META = '_wpext_dealpulse_primary_locale';

	/**
	 * Settings tabs stored per-locale (filterable). Rules are always shared on base row.
	 *
	 * @return array<int, string>
	 */
	public static function get_translatable_tabs() {
		$tabs = array( 'elements' );

		/**
		 * Filter which settings tabs are locale-specific.
		 *
		 * @param array<int, string> $tabs Tab ids.
		 */
		return apply_filters( 'wpext_dealpulse_deal_translatable_tabs', $tabs );
	}

	/**
	 * Create empty locale variants for every non-default language.
	 *
	 * @param int                  $deal_id Deal id.
	 * @param array<string, mixed> $base        Base deal row.
	 * @return void
	 */
	public static function seed_variants( $deal_id, $base ) {
		if ( ! WPEXT_Dealpulse_Locale_Registry::is_multilingual_enabled() ) {
			return;
		}

		$default   = WPEXT_Dealpulse_Locale_Registry::get_default_locale();
		$languages = WPEXT_Dealpulse_Locale_Registry::get_languages();

		foreach ( array_keys( $languages ) as $locale ) {
			if ( $locale === $default ) {
				continue;
			}

			if ( WPEXT_Dealpulse_Deal_Translation_Table::get( $deal_id, $locale ) ) {
				continue;
			}

			WPEXT_Dealpulse_Deal_Translation_Table::upsert(
				$deal_id,
				$locale,
				array(
					'title'    => '',
					'status'   => 'inactive',
					'settings' => array(),
				)
			);
		}

		/**
		 * After locale variants are seeded.
		 *
		 * @param int                  $deal_id Deal id.
		 * @param array<string, mixed> $base        Base deal.
		 */
		do_action( 'wpext_dealpulse_deal_variants_seeded', $deal_id, $base );
	}

	/**
	 * Seed locale variants for deals created before multilingual support.
	 *
	 * @return void
	 */
	public static function maybe_seed_existing_deals() {
		if ( get_option( 'wpext_dealpulse_deal_variants_seeded', false ) ) {
			return;
		}

		foreach ( WPEXT_Dealpulse_Deal_Table::all() as $deal ) {
			self::seed_variants( (int) $deal['id'], $deal );
		}

		update_option( 'wpext_dealpulse_deal_variants_seeded', '1', false );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return string
	 */
	public static function get_primary_locale( $deal ) {
		$default  = WPEXT_Dealpulse_Locale_Registry::get_default_locale();
		$settings = isset( $deal['settings'] ) && is_array( $deal['settings'] )
			? $deal['settings']
			: array();

		if ( ! empty( $settings[ self::PRIMARY_LOCALE_META ] ) ) {
			return WPEXT_Dealpulse_Locale_Registry::resolve_locale(
				$settings[ self::PRIMARY_LOCALE_META ]
			);
		}

		return $default;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $settings Settings array.
	 * @param string               $locale   Primary locale.
	 * @return array<string, mixed>
	 */
	public static function with_primary_locale( $settings, $locale ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$settings[ self::PRIMARY_LOCALE_META ] = WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );
		return $settings;
	}

	/**
	 * Whether a deal appears in the admin list for the given locale tab.
	 *
	 * @param array<string, mixed> $deal Base deal row.
	 * @param string               $locale   Active admin locale.
	 * @return bool
	 */
	public static function is_visible_in_admin_locale( $deal, $locale ) {
		if ( ! WPEXT_Dealpulse_Locale_Registry::is_multilingual_enabled() ) {
			return true;
		}

		$locale  = WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );
		$default = WPEXT_Dealpulse_Locale_Registry::get_default_locale();
		$primary = self::get_primary_locale( $deal );
		$id      = (int) ( $deal['id'] ?? 0 );

		if ( $locale === $primary ) {
			return true;
		}

		if ( $primary === $default && $locale !== $default ) {
			$translation = WPEXT_Dealpulse_Deal_Translation_Table::get( $id, $locale );
			return $translation && ! empty( $translation['configured'] );
		}

		return false;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Base deal.
	 * @param string               $locale   Locale.
	 * @return array<string, mixed>
	 */
	public static function localize_deal( $deal, $locale ) {
		if ( empty( $deal ) || ! is_array( $deal ) ) {
			return $deal;
		}

		$locale  = WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );
		$default = WPEXT_Dealpulse_Locale_Registry::get_default_locale();

		$deal['locale']          = $locale;
		$deal['default_locale']  = $default;
		$deal['locale_variants'] = self::get_variant_summary( (int) $deal['id'], $deal );
		$deal['rules_shared']    = true;

		if ( $locale === $default ) {
			$deal['locale_status'] = $deal['status'] ?? 'inactive';
			return $deal;
		}

		$translation = WPEXT_Dealpulse_Deal_Translation_Table::get(
			(int) $deal['id'],
			$locale
		);

		if ( ! $translation ) {
			$deal['locale_status']     = $deal['status'] ?? 'inactive';
			$deal['locale_configured'] = false;
			return $deal;
		}

		if ( ! empty( $translation['title'] ) ) {
			$deal['title'] = $translation['title'];
		}

		$deal['status']            = $translation['status'];
		$deal['locale_status']     = $translation['status'];
		$deal['locale_configured'] = ! empty( $translation['configured'] );

		if ( ! empty( $translation['settings'] ) && is_array( $translation['settings'] ) ) {
			$settings = isset( $deal['settings'] ) && is_array( $deal['settings'] )
				? $deal['settings']
				: array();

			foreach ( self::get_translatable_tabs() as $tab_id ) {
				if ( isset( $translation['settings'][ $tab_id ] ) ) {
					$settings[ $tab_id ] = $translation['settings'][ $tab_id ];
				}
			}

			$deal['settings'] = $settings;
		}

		/**
		 * Filter localized deal row.
		 *
		 * @param array<string, mixed> $deal    Deal.
		 * @param string               $locale      Locale.
		 * @param array<string, mixed> $translation Translation row.
		 */
		return apply_filters( 'wpext_dealpulse_localized_deal', $deal, $locale, $translation );
	}

	/**
	 * Whether the deal should run for the given locale on storefront.
	 *
	 * @param array<string, mixed> $deal Base deal row.
	 * @param string               $locale   Locale.
	 * @return bool
	 */
	public static function is_locale_active( $deal, $locale ) {
		$locale  = WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );
		$default = WPEXT_Dealpulse_Locale_Registry::get_default_locale();

		if ( $locale === $default ) {
			return ( $deal['status'] ?? 'inactive' ) === 'active';
		}

		$translation = WPEXT_Dealpulse_Deal_Translation_Table::get(
			(int) ( $deal['id'] ?? 0 ),
			$locale
		);

		if ( ! $translation ) {
			return ( $deal['status'] ?? 'inactive' ) === 'active';
		}

		return 'active' === $translation['status'];
	}

	/**
	 * Summary.
	 * @param int                  $deal_id Deal id.
	 * @param array<string, mixed> $base        Base deal.
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_variant_summary( $deal_id, $base ) {
		$summary   = array();
		$default   = WPEXT_Dealpulse_Locale_Registry::get_default_locale();
		$languages = WPEXT_Dealpulse_Locale_Registry::get_languages();
		$variants  = WPEXT_Dealpulse_Deal_Translation_Table::get_all_for_deal( $deal_id );

		foreach ( array_keys( $languages ) as $locale ) {
			$primary = self::get_primary_locale( $base );

			if ( $locale === $default ) {
				$summary[ $locale ] = array(
					'status'     => $base['status'] ?? 'inactive',
					'configured' => ( $primary === $default ),
					'is_default' => true,
				);
				continue;
			}

			$variant            = $variants[ $locale ] ?? null;
			$summary[ $locale ] = array(
				'status'     => $variant['status'] ?? 'inactive',
				'configured' => ( $primary === $locale ) || ! empty( $variant['configured'] ),
				'is_default' => false,
			);
		}

		return $summary;
	}

	/**
	 * Summary.
	 * @param int                  $deal_id Deal id.
	 * @param string               $locale      Locale.
	 * @param array<string, mixed> $payload     Save payload.
	 * @return void
	 */
	public static function save_translation_from_payload( $deal_id, $locale, $payload ) {
		$locale  = WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );
		$default = WPEXT_Dealpulse_Locale_Registry::get_default_locale();

		if ( $locale === $default ) {
			return;
		}

		$settings = isset( $payload['settings'] ) && is_array( $payload['settings'] )
			? $payload['settings']
			: array();

		$translatable = array();
		foreach ( self::get_translatable_tabs() as $tab_id ) {
			if ( isset( $settings[ $tab_id ] ) ) {
				$translatable[ $tab_id ] = self::sanitize_tab_settings( $settings[ $tab_id ] );
			}
		}

		$title  = isset( $payload['title'] ) ? sanitize_text_field( $payload['title'] ) : '';
		$status = isset( $payload['status'] ) ? sanitize_key( $payload['status'] ) : 'inactive';
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = 'inactive';
		}

		WPEXT_Dealpulse_Deal_Translation_Table::upsert(
			$deal_id,
			$locale,
			array(
				'title'    => $title,
				'status'   => $status,
				'settings' => $translatable,
			)
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $tab_settings Tab settings.
	 * @return array<string, mixed>
	 */
	private static function sanitize_tab_settings( $tab_settings ) {
		if ( ! is_array( $tab_settings ) ) {
			return array();
		}

		$clean = array();
		foreach ( $tab_settings as $key => $value ) {
			$key = sanitize_key( $key );
			if ( is_string( $value ) ) {
				$clean[ $key ] = sanitize_text_field( $value );
			} elseif ( is_bool( $value ) ) {
				$clean[ $key ] = $value;
			} elseif ( is_numeric( $value ) ) {
				$clean[ $key ] = $value;
			} elseif ( is_array( $value ) ) {
				$clean[ $key ] = self::sanitize_tab_settings( $value );
			}
		}

		return $clean;
	}

	/**
	 * Restore shared base-table fields when saving a non-default locale variant.
	 *
	 * @param array<string, mixed> $item     Merged deal.
	 * @param array<string, mixed> $existing Base deal row.
	 * @return array<string, mixed>
	 */
	public static function strip_translatable_for_base( $item, $existing ) {
		$item['title']    = $existing['title'] ?? $item['title'];
		$item['status']   = $existing['status'] ?? $item['status'];
		$item['priority'] = $existing['priority'] ?? $item['priority'];

		$settings      = isset( $item['settings'] ) && is_array( $item['settings'] )
			? $item['settings']
			: array();
		$base_settings = isset( $existing['settings'] ) && is_array( $existing['settings'] )
			? $existing['settings']
			: array();

		foreach ( self::get_translatable_tabs() as $tab_id ) {
			if ( isset( $base_settings[ $tab_id ] ) ) {
				$settings[ $tab_id ] = $base_settings[ $tab_id ];
			} elseif ( isset( $settings[ $tab_id ] ) ) {
				unset( $settings[ $tab_id ] );
			}
		}

		$item['settings'] = $settings;

		return $item;
	}
}
