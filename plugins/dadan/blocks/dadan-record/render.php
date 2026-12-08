<?php
/**
 * Front-end render for dadan/record — settings come from block attributes.
 *
 * @package Dadan_Video
 *
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

( static function ( $attributes, $content = '', $block = null ) {
	// DADAN-14: only attrs actually saved on the block (not block.json defaults).
	$dadan_explicit = array();
	if ( $block instanceof WP_Block && isset( $block->parsed_block['attrs'] ) && is_array( $block->parsed_block['attrs'] ) ) {
		$dadan_explicit = $block->parsed_block['attrs'];
	}
	$dadan_has = static function ( $key ) use ( $dadan_explicit ) {
		return array_key_exists( $key, $dadan_explicit );
	};

	// NEW-1 / NEW-2: privileged attrs only when the post author is an admin.
	$dadan_trust = Dadan_Settings::placement_author_can_set_credentials();

	$dadan_raw = array(
		'public_app_id'             => ( $dadan_trust && $dadan_has( 'publicAppId' ) ) ? $attributes['publicAppId'] : '',
		'video_title'               => $dadan_has( 'videoTitle' ) ? $attributes['videoTitle'] : '',
		'recording_quality'         => $dadan_has( 'recordingQuality' ) ? $attributes['recordingQuality'] : '',
		'default_mode'              => $dadan_has( 'defaultMode' ) ? $attributes['defaultMode'] : '',
		'folder_id'                 => ( $dadan_trust && $dadan_has( 'folderId' ) ) ? $attributes['folderId'] : '',
		'team_id'                   => ( $dadan_trust && $dadan_has( 'teamId' ) ) ? $attributes['teamId'] : '',
		'mount'                     => $dadan_has( 'mount' ) ? $attributes['mount'] : '',
		'locale'                    => $dadan_has( 'locale' ) ? $attributes['locale'] : '',
		'countdown_seconds'         => $dadan_has( 'countdownSeconds' ) ? $attributes['countdownSeconds'] : null,
		'insert_button_text'        => $dadan_has( 'insertButtonText' ) ? $attributes['insertButtonText'] : '',
		'feature_modes'             => $dadan_has( 'featureModes' ) ? $attributes['featureModes'] : array(),
		'feature_mode_picker'       => $dadan_has( 'featureModePicker' ) ? ! empty( $attributes['featureModePicker'] ) : null,
		'feature_camera_picker'     => $dadan_has( 'featureCameraPicker' ) ? ! empty( $attributes['featureCameraPicker'] ) : null,
		'feature_mic_picker'        => $dadan_has( 'featureMicPicker' ) ? ! empty( $attributes['featureMicPicker'] ) : null,
		'feature_system_audio'      => $dadan_has( 'featureSystemAudio' ) ? ! empty( $attributes['featureSystemAudio'] ) : null,
		'feature_backdrop'          => $dadan_has( 'featureBackdrop' ) ? ! empty( $attributes['featureBackdrop'] ) : null,
		'feature_deck_grip'         => $dadan_has( 'featureDeckGrip' ) ? ! empty( $attributes['featureDeckGrip'] ) : null,
		'feature_close_button'      => $dadan_has( 'featureCloseButton' ) ? ! empty( $attributes['featureCloseButton'] ) : null,
		'feature_restore_pending'   => $dadan_has( 'featureRestorePending' ) ? ! empty( $attributes['featureRestorePending'] ) : null,
		'cta_preset'                => $dadan_has( 'ctaPreset' ) ? $attributes['ctaPreset'] : '',
		'cta_variant'               => $dadan_has( 'ctaVariant' ) ? $attributes['ctaVariant'] : '',
		'cta_label'                 => $dadan_has( 'ctaLabel' ) ? $attributes['ctaLabel'] : ( $dadan_has( 'label' ) ? $attributes['label'] : '' ),
		'cta_bg'                    => $dadan_has( 'ctaBg' ) ? $attributes['ctaBg'] : '',
		'cta_fg'                    => $dadan_has( 'ctaFg' ) ? $attributes['ctaFg'] : '',
		'cta_shape'                 => $dadan_has( 'ctaShape' ) ? $attributes['ctaShape'] : '',
		'cta_size'                  => $dadan_has( 'ctaSize' ) ? $attributes['ctaSize'] : '',
		'cta_image_id'              => $dadan_has( 'ctaImageId' ) ? absint( $attributes['ctaImageId'] ) : null,
		'cta_hide_on_phones'        => $dadan_has( 'ctaHideOnPhones' ) ? ! empty( $attributes['ctaHideOnPhones'] ) : null,
		'cta_custom_class'          => $dadan_has( 'ctaCustomClass' ) ? $attributes['ctaCustomClass'] : '',
		'cta_custom_id'             => $dadan_has( 'ctaCustomId' ) ? $attributes['ctaCustomId'] : '',
		'theme_primary'             => $dadan_has( 'themePrimary' ) ? $attributes['themePrimary'] : '',
		'theme_appearance'          => $dadan_has( 'themeAppearance' ) ? $attributes['themeAppearance'] : '',
		'theme_font_family'         => $dadan_has( 'themeFontFamily' ) ? $attributes['themeFontFamily'] : '',
		'theme_border_radius'       => $dadan_has( 'themeBorderRadius' ) ? $attributes['themeBorderRadius'] : '',
		'theme_logo_url'            => $dadan_has( 'themeLogoUrl' ) ? $attributes['themeLogoUrl'] : '',
		'theme_surface'             => $dadan_has( 'themeSurface' ) ? $attributes['themeSurface'] : '',
		'theme_surface_muted'       => $dadan_has( 'themeSurfaceMuted' ) ? $attributes['themeSurfaceMuted'] : '',
		'theme_ink'                 => $dadan_has( 'themeInk' ) ? $attributes['themeInk'] : '',
		'theme_ink_soft'            => $dadan_has( 'themeInkSoft' ) ? $attributes['themeInkSoft'] : '',
		'theme_ink_muted'           => $dadan_has( 'themeInkMuted' ) ? $attributes['themeInkMuted'] : '',
		'theme_border'              => $dadan_has( 'themeBorder' ) ? $attributes['themeBorder'] : '',
		'theme_border_strong'       => $dadan_has( 'themeBorderStrong' ) ? $attributes['themeBorderStrong'] : '',
		'theme_danger'              => $dadan_has( 'themeDanger' ) ? $attributes['themeDanger'] : '',
		'theme_success'             => $dadan_has( 'themeSuccess' ) ? $attributes['themeSuccess'] : '',
		'theme_shadow'              => $dadan_has( 'themeShadow' ) ? $attributes['themeShadow'] : '',
		'screen_surfaces_set'       => $dadan_has( 'screenSurfaces' ) ? 1 : 0,
		'screen_surfaces'           => $dadan_has( 'screenSurfaces' ) ? $attributes['screenSurfaces'] : array(),
		'screen_prefer_current_tab' => $dadan_has( 'screenPreferCurrentTab' ) ? ! empty( $attributes['screenPreferCurrentTab'] ) : null,
		'screen_self_browser'       => $dadan_has( 'screenSelfBrowser' ) ? $attributes['screenSelfBrowser'] : '',
		'screen_surface_switching'  => $dadan_has( 'screenSurfaceSwitching' ) ? $attributes['screenSurfaceSwitching'] : '',
		'screen_monitor_type'       => $dadan_has( 'screenMonitorType' ) ? $attributes['screenMonitorType'] : '',
		'dispatch_browser_events'   => $dadan_has( 'dispatchBrowserEvents' ) ? ! empty( $attributes['dispatchBrowserEvents'] ) : null,
		// NEW-2: admin authors may set per-block access; others inherit Instance.
		'front_record_access'       => ( $dadan_trust && $dadan_has( 'frontRecordAccess' ) ) ? $attributes['frontRecordAccess'] : '',
	);

	// Fill gaps from Instance (explicit block attrs win). DADAN-14.
	$dadan_legacy_id = isset( $attributes['instanceId'] ) ? absint( $attributes['instanceId'] ) : 0;
	$dadan_fill_id   = $dadan_legacy_id > 0 ? $dadan_legacy_id : (int) Dadan_Instance::default_id();
	if ( $dadan_fill_id > 0 ) {
		$dadan_inst = Dadan_Instance::get_settings( $dadan_fill_id );
		$dadan_raw  = array_merge(
			$dadan_inst,
			array_filter(
				$dadan_raw,
				static function ( $v ) {
					return ! ( '' === $v || null === $v || array() === $v );
				}
			)
		);
		$dadan_raw['screen_surfaces_set'] = 1;
	}

	$dadan_forced = Dadan_Settings::sanitize_array( $dadan_raw );

	$dadan_config = Dadan_Settings::with_forced_settings(
		$dadan_forced,
		static function () {
			return Dadan_Settings::recorder_config( 0 );
		}
	);

	$dadan_app_id = isset( $dadan_config['publicAppId'] ) ? trim( (string) $dadan_config['publicAppId'] ) : '';
	if ( ! Dadan_Settings::is_valid_public_app_id( $dadan_app_id ) ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$dadan_wrapper = get_block_wrapper_attributes( array( 'class' => 'wp-block-dadan-record' ) );
		printf(
			'<div %1$s><p class="dadan-embed-error">%2$s</p></div>',
			$dadan_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes().
			esc_html__( 'Set a valid Public App ID (app_…) in this block’s sidebar (General), or pick an Instance.', 'dadan' )
		);
		return;
	}

	$dadan_allowed = Dadan_Settings::with_forced_settings(
		$dadan_forced,
		static function () {
			return Dadan_Settings::visitor_can_record( 0 );
		}
	);
	if ( ! $dadan_allowed ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$dadan_wrapper = get_block_wrapper_attributes( array( 'class' => 'wp-block-dadan-record' ) );
		printf(
			'<div %1$s><p class="dadan-embed-error">%2$s</p></div>',
			$dadan_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes().
			esc_html__( 'Recording is restricted for visitors on this placement.', 'dadan' )
		);
		return;
	}

	if ( ! Dadan_Recorder::bundle_ready() ) {
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			$dadan_wrapper = get_block_wrapper_attributes( array( 'class' => 'wp-block-dadan-record' ) );
			printf(
				'<div %1$s><p class="dadan-embed-error">%2$s</p></div>',
				$dadan_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes().
				esc_html__( 'Recorder unavailable. Reinstall the Dadan plugin or contact the site admin.', 'dadan' )
			);
		}
		return;
	}

	$dadan_legacy_for_assets = $dadan_legacy_id > 0 ? $dadan_legacy_id : 0;
	Dadan_Record_Shortcode::request_assets( $dadan_legacy_for_assets );

	$dadan_uid   = 'dadan-rec-' . wp_unique_id();
	$dadan_label = isset( $attributes['label'] ) ? sanitize_text_field( (string) $attributes['label'] ) : '';
	$dadan_wrap  = 'dadan-public-record';
	if ( ! empty( $dadan_forced['cta_hide_on_phones'] ) ) {
		$dadan_wrap .= ' dadan-hide-on-phone';
	}

	// Server-trusted config for JS (DADAN-02) — not echoed into data-dadan-config.
	Dadan_Record_Shortcode::register_placement( $dadan_uid, $dadan_config );

	$dadan_btn = Dadan_Settings::with_forced_settings(
		$dadan_forced,
		static function () use ( $dadan_uid, $dadan_label ) {
			return Dadan_Settings::render_trigger_button(
				array(
					'class' => 'dadan-record-trigger',
					'label' => $dadan_label,
					'id'    => $dadan_uid . '-btn',
				)
			);
		}
	);

	$dadan_wrapper = get_block_wrapper_attributes(
		array(
			'class' => 'wp-block-dadan-record',
		)
	);

	printf(
		'<div %1$s><div class="%2$s" data-dadan-record-root="%3$s"%4$s>%5$s<p class="dadan-record-status" data-dadan-status aria-live="polite"></p></div></div>',
		$dadan_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WP core helper; attributes already escaped.
		esc_attr( $dadan_wrap ),
		esc_attr( $dadan_uid ),
		$dadan_legacy_for_assets ? ' data-dadan-instance="' . esc_attr( (string) $dadan_legacy_for_assets ) . '"' : '',
		wp_kses( $dadan_btn, Dadan_Settings::kses_trigger_button() )
	);
} )(
	isset( $attributes ) && is_array( $attributes ) ? $attributes : array(),
	isset( $content ) ? $content : '',
	isset( $block ) ? $block : null
);
