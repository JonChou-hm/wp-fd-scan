<?php
/** Canonical Lite display configuration and preset resolution. */

defined( 'ABSPATH' ) || exit;

final class VBRIL_Config {
	public const DATA_VERSION = '7';
	/** Lite-owned switch for Review JSON-LD ('on'|'off'). Independent of the shared `schema_mode`, which Pro uses for business schema. */
	public const REVIEW_SCHEMA_OPTION = 'vbril_review_schema';
	public const DISPLAY_OPTION = 'vbril_display_settings';
	public const DISPLAY_REVISION_OPTION = 'vbril_display_revision';

	/** Keys owned by the Lite Display Builder. */
	public static function display_keys(): array {
		return array(
			'display_preset',
			'layout',
			'reviews_per_page',
			'min_rating_display',
			'display_source',
			'display_orderby',
			'show_date',
			'show_reviewer_photo',
			'show_reviewer_name',
			'show_google_icon',
			'show_rating',
			'review_excerpt_words',
			'show_read_more',
			'show_quote_marks',
			'display_theme',
			'style_primary_color',
			'style_accent_color',
			'style_background_color',
			'style_card_background_color',
			'style_text_color',
			'style_muted_text_color',
			'style_border_color',
			'style_star_color',
			'style_card_hover_border_color',
			'style_hover_glow_color',
			'style_card_radius',
			'style_card_shadow',
			'style_card_gap',
			'style_max_width',
			'style_outer_padding',
			'style_card_padding',
			'style_border_width',
			'style_equal_height',
			'style_reviewer_image_size',
			'style_reviewer_image_shape',
			'style_reviewer_name_size',
			'style_reviewer_name_color',
			'style_review_text_color',
			'style_review_text_align',
			'style_review_font_size',
			'style_star_size',
			'cards_desktop',
			'cards_tablet',
			'cards_mobile',
			'slider_visible_items',
			'slider_navigation',
			'review_form_placement',
			'website_review_form_heading',
			'website_review_form_intro',
			'website_review_field_help_text',
			'website_review_button_label',
			'review_form_show_email',
			'review_form_match_display',
			'empty_state_mode',
			'empty_state_heading',
			'empty_state_message',
			'empty_state_button_label',
			'empty_state_button_url',
		);
	}


	/** Immutable complete factory configurations keyed by public preset identifier. */
	public static function presets(): array {
		$base = vbril_defaults();
		return array(
			'trust-grid'       => array_replace(
				$base,
				array(
					'display_preset'              => 'trust-grid',
					'layout'                      => 'grid',
					'cards_desktop'               => 3,
					'cards_tablet'                => 2,
					'cards_mobile'                => 1,
					'style_background_color'      => '#07111f',
					'style_card_background_color' => '#111827',
					'style_text_color'            => '#f8fafc',
					'style_muted_text_color'      => '#b3c2d1',
					'style_review_text_color'     => '#e7eef6',
					'style_reviewer_name_color'   => '#ffffff',
					'style_border_color'          => '#31506c',
					'style_star_color'            => '#f5a623',
					'style_card_radius'           => 18,
					'style_card_shadow'           => true,
					'style_card_gap'              => 24,
					'style_card_padding'          => 24,
					'style_border_width'          => 1,
					'style_review_font_size'      => 16,
					'show_quote_marks'            => true,
					'slider_navigation'           => false,
				)
			),
			'clean-cards'      => array_replace(
				$base,
				array(
					'display_preset'              => 'clean-cards',
					'layout'                      => 'grid',
					'cards_desktop'               => 2,
					'cards_tablet'                => 2,
					'cards_mobile'                => 1,
					'display_theme'               => 'light',
					'style_background_color'      => '#f1f5f9',
					'style_card_background_color' => '#ffffff',
					'style_text_color'            => '#1e293b',
					'style_muted_text_color'      => '#526579',
					'style_review_text_color'     => '#334155',
					'style_reviewer_name_color'   => '#0f172a',
					'style_border_color'          => '#c9d5e1',
					'style_star_color'            => '#b66d00',
					'style_card_radius'           => 12,
					'style_card_shadow'           => false,
					'style_card_gap'              => 18,
					'style_card_padding'          => 22,
					'style_border_width'          => 1,
					'style_review_font_size'      => 16,
					'show_quote_marks'            => false,
					'slider_navigation'           => false,
				)
			),
			'review-spotlight' => array_replace(
				$base,
				array(
					'display_preset'              => 'review-spotlight',
					'layout'                      => 'carousel',
					'cards_desktop'               => 1,
					'cards_tablet'                => 1,
					'cards_mobile'                => 1,
					'slider_visible_items'        => 1,
					'style_background_color'      => '#071a2b',
					'style_card_background_color' => '#0d2942',
					'style_text_color'            => '#f8fbff',
					'style_muted_text_color'      => '#b7cad9',
					'style_review_text_color'     => '#f2f8fc',
					'style_reviewer_name_color'   => '#ffffff',
					'style_border_color'          => '#16b8dc',
					'style_star_color'            => '#ffd166',
					'style_card_radius'           => 28,
					'style_card_shadow'           => true,
					'style_card_gap'              => 24,
					'style_card_padding'          => 36,
					'style_border_width'          => 1,
					'style_review_font_size'      => 19,
					'show_quote_marks'            => true,
					'slider_navigation'           => true,
				)
			),
			'carousel'         => array_replace(
				$base,
				array(
					'display_preset'              => 'carousel',
					'layout'                      => 'carousel',
					'cards_desktop'               => 3,
					'cards_tablet'                => 2,
					'cards_mobile'                => 1,
					'slider_visible_items'        => 3,
					'display_theme'               => 'light',
					'style_background_color'      => '#eef8fb',
					'style_card_background_color' => '#ffffff',
					'style_text_color'            => '#17324a',
					'style_muted_text_color'      => '#526c80',
					'style_review_text_color'     => '#36546d',
					'style_reviewer_name_color'   => '#102f49',
					'style_border_color'          => '#9bc9d6',
					'style_star_color'            => '#b96d00',
					'style_card_radius'           => 16,
					'style_card_shadow'           => true,
					'style_card_gap'              => 16,
					'style_card_padding'          => 20,
					'style_border_width'          => 1,
					'style_review_font_size'      => 16,
					'show_quote_marks'            => false,
					'slider_navigation'           => true,
				)
			),
		);
	}

	public static function preset( string $preset ): array {
		$presets = self::presets();
		return $presets[ $preset ] ?? $presets['trust-grid'];
	}

	/** Whether Lite review JSON-LD is enabled on this site. */
	public static function review_schema_enabled(): bool {
		self::ensure_review_schema_option();
		return 'on' === get_option( self::REVIEW_SCHEMA_OPTION, 'off' );
	}

	/** Persist the Lite review JSON-LD switch. */
	public static function set_review_schema( bool $enabled ): void {
		update_option( self::REVIEW_SCHEMA_OPTION, $enabled ? 'on' : 'off', false );
	}

	/**
	 * True when Lite (or the pre-release Lite) has already run on this site.
	 *
	 * Must be evaluated before the current request writes `vbril_data_version`.
	 */
	public static function is_existing_lite_install(): bool {
		return false !== get_option( 'vbril_data_version', false ) || false !== get_option( 'rie_lite_insights_cache_bump', false );
	}

	/**
	 * Decide the review JSON-LD switch once per site, without changing existing behaviour.
	 *
	 * New Lite installs start with review JSON-LD off (owner decision, VIEA issue #15).
	 * Existing Lite installs keep their current behaviour: on unless they had
	 * explicitly switched schema off through the shared `schema_mode` setting.
	 *
	 * @param bool|null $existing_install Override for callers that evaluated it earlier in the request.
	 */
	public static function ensure_review_schema_option( ?bool $existing_install = null ): void {
		if ( false !== get_option( self::REVIEW_SCHEMA_OPTION, false ) ) {
			return;
		}
		if ( null === $existing_install ) {
			$existing_install = self::is_existing_lite_install();
		}
		$value = 'off';
		if ( $existing_install ) {
			$shared = get_option( 'varm_settings', array() );
			$mode   = is_array( $shared ) ? (string) ( $shared['schema_mode'] ?? 'conservative' ) : 'conservative';
			$value  = 'off' === $mode ? 'off' : 'on';
		}
		add_option( self::REVIEW_SCHEMA_OPTION, $value, '', false );
	}

	/** Migrate only known ambiguous legacy keys and retain every unknown Pro setting. */
	public static function migrate( ?array $settings = null, bool $persist = true ): array {
		$settings = null === $settings ? get_option( 'varm_settings', array() ) : $settings;
		$settings = is_array( $settings ) ? $settings : array();
		if ( ! array_key_exists( 'reviews_per_page', $settings ) && isset( $settings['count'] ) ) {
			$legacy = absint( $settings['count'] );
			if ( $legacy >= 1 && $legacy <= 100 ) {
				$settings['reviews_per_page'] = $legacy;
			}
		}
		// Google Connected Reviews is a separate live source and is never a local display filter.
		if ( 'google' === sanitize_key( (string) ( $settings['display_source'] ?? '' ) ) ) {
			$settings['display_source'] = 'all';
		}
		if ( $persist ) {
			// Decide the review JSON-LD default before this request marks Lite as installed.
			self::ensure_review_schema_option();
			if ( false === get_option( 'vbril_insights_cache_bump', false ) ) {
				$legacy_bump = get_option( 'rie_lite_insights_cache_bump', false );
				if ( false !== $legacy_bump ) {
					update_option( 'vbril_insights_cache_bump', absint( $legacy_bump ), false );
				}
			}
			update_option( 'varm_settings', $settings );
			update_option( 'vbril_data_version', self::DATA_VERSION, false );
		}
		return $settings;
	}

	/** Complete persisted public configuration from the dedicated Lite display option. */
	public static function saved(): array {
		$shared = self::migrate();
		$stored = get_option( self::DISPLAY_OPTION, false );
		if ( ! is_array( $stored ) ) {
			$stored = self::seed_display_option( $shared );
		}

		$preset = self::valid_preset( (string) ( $stored['display_preset'] ?? 'trust-grid' ) );
		return array_replace(
			self::preset( $preset ),
			self::operational(),
			self::display_subset( $stored ),
			array( 'display_preset' => $preset )
		);
	}

	/** Persist and verify the complete Display Builder state. */
	public static function persist( array $config ): array|WP_Error {
		$preset          = self::valid_preset( (string) ( $config['display_preset'] ?? 'trust-grid' ) );
		$display         = self::display_subset( array_replace( self::preset( $preset ), $config ) );
		$display['display_preset'] = $preset;
		$display['layout']         = in_array( $preset, array( 'review-spotlight', 'carousel' ), true ) ? 'carousel' : 'grid';

		update_option( self::DISPLAY_OPTION, $display, false );
		wp_cache_delete( self::DISPLAY_OPTION, 'options' );
		$readback = get_option( self::DISPLAY_OPTION, false );
		$readback = is_array( $readback ) ? self::display_subset( $readback ) : array();

		if ( $display !== $readback ) {
			return new WP_Error(
				'vbril_display_not_persisted',
				__( 'The display settings could not be verified after saving. No success response was issued.', 'vanblaisa-review-intelligence-lite' )
			);
		}

		// Mirror the builder keys into the historical shared option so a later
		// Lite-to-Pro transition can retain the current presentation. The
		// dedicated option remains authoritative for Lite runtime rendering.
		$shared = get_option( 'varm_settings', array() );
		$shared = is_array( $shared ) ? $shared : array();
		foreach ( $display as $key => $value ) {
			$shared[ $key ] = $value;
		}
		update_option( 'varm_settings', $shared, false );

		$revision = max( 0, absint( get_option( self::DISPLAY_REVISION_OPTION, 0 ) ) ) + 1;
		update_option( self::DISPLAY_REVISION_OPTION, $revision, false );

		return self::saved();
	}

	public static function revision(): int {
		return absint( get_option( self::DISPLAY_REVISION_OPTION, 0 ) );
	}

	/** Preview factory preset plus the complete submitted working values. */
	public static function preview( array $submitted ): array {
		$preset = sanitize_key( (string) ( $submitted['display_preset'] ?? 'trust-grid' ) );
		return array_replace( self::preset( $preset ), self::operational(), $submitted, array( 'display_preset' => $preset ) );
	}

	/** Resolve saved/default/explicit layers without inspecting an already merged array. */
	public static function shortcode( array $attributes ): array {
		$explicit = self::normalize_attributes( $attributes );
		if ( array_key_exists( 'display_preset', $explicit ) ) {
			$preset = sanitize_key( (string) $explicit['display_preset'] );
			return array_replace( self::preset( $preset ), self::operational(), $explicit, array( 'display_preset' => $preset ) );
		}
		return array_replace( self::saved(), $explicit );
	}

	/** Global operational switches are not preset styling and remain site-owned. */
	private static function operational(): array {
		$stored = get_option( 'varm_settings', array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array_intersect_key(
			$stored,
			array_flip( array( 'show_website_review_button', 'website_reviews_require_approval', 'website_review_success_message', 'website_review_field_help_text', 'review_form_placement', 'website_review_form_heading', 'website_review_form_intro', 'website_review_button_label', 'review_form_show_email', 'review_form_match_display', 'empty_state_mode', 'empty_state_heading', 'empty_state_message', 'empty_state_button_label', 'empty_state_button_url', 'schema_mode', 'show_attribution', 'delete_data_on_uninstall' ) )
		);
	}

	/** Create the dedicated option once from known legacy/shared builder keys. */
	private static function seed_display_option( array $shared ): array {
		$preset = self::valid_preset( (string) ( $shared['display_preset'] ?? 'trust-grid' ) );
		$seed   = self::display_subset( array_replace( self::preset( $preset ), $shared ) );
		$seed['display_preset'] = $preset;
		$seed['layout']         = in_array( $preset, array( 'review-spotlight', 'carousel' ), true ) ? 'carousel' : 'grid';

		add_option( self::DISPLAY_OPTION, $seed, '', false );
		$stored = get_option( self::DISPLAY_OPTION, false );
		if ( ! is_array( $stored ) ) {
			update_option( self::DISPLAY_OPTION, $seed, false );
			$stored = $seed;
		}
		return self::display_subset( $stored );
	}

	private static function display_subset( array $config ): array {
		return array_intersect_key( $config, array_flip( self::display_keys() ) );
	}

	private static function valid_preset( string $preset ): string {
		$preset = sanitize_key( $preset );
		return array_key_exists( $preset, self::presets() ) ? $preset : 'trust-grid';
	}

	/** Map public aliases into the single current settings vocabulary. */
	private static function normalize_attributes( array $attributes ): array {
		$mapped = $attributes;
		foreach ( array(
			'preset'     => 'display_preset',
			'count'      => 'reviews_per_page',
			'source'     => 'display_source',
			'min_rating' => 'min_rating_display',
			'orderby'    => 'display_orderby',
		) as $old => $current ) {
			if ( array_key_exists( $old, $mapped ) ) {
				$mapped[ $current ] = $mapped[ $old ];
				unset( $mapped[ $old ] );
			}
		}
		return $mapped;
	}
}
