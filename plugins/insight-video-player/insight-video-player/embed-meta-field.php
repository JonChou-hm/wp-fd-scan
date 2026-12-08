<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Insight Video Player bootstrap (loaded by dynamic-video-block.php).
 *
 * @package Dynamic_Video_Player
 */

if ( defined( 'DVPLY_BOOTSTRAP_LOADED' ) ) {
	return;
}

define( 'DVPLY_BOOTSTRAP_LOADED', true );

if ( ! defined( 'DVPLY_PLUGIN_FILE' ) ) {
	define( 'DVPLY_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'DVPLY_VERSION' ) ) {
	define( 'DVPLY_VERSION', '4.1.36' );
}

if ( ! defined( 'DVPLY_DEFAULT_POPUP_WIDTH' ) ) {
	define( 'DVPLY_DEFAULT_POPUP_WIDTH', 720 );
}

if ( ! defined( 'DVPLY_DEFAULT_PLAY_ICON_COLOR' ) ) {
	define( 'DVPLY_DEFAULT_PLAY_ICON_COLOR', '#0000008c' );
}

if ( ! defined( 'DVPLY_PLUGIN_DIR' ) ) {
	define( 'DVPLY_PLUGIN_DIR', plugin_dir_path( DVPLY_PLUGIN_FILE ) );
}

require_once DVPLY_PLUGIN_DIR . 'wpinsight-block-category.php';

if ( ! defined( 'DVPLY_PLUGIN_URL' ) ) {
	define( 'DVPLY_PLUGIN_URL', plugin_dir_url( DVPLY_PLUGIN_FILE ) );
}

if ( ! defined( 'DVPLY_PLUGIN_SLUG' ) ) {
	define( 'DVPLY_PLUGIN_SLUG', 'dynamic-video-block-plugin' );
}

/**
 * Required plugin files for a complete install.
 *
 * @return string[]
 */
function dvply_get_required_files() {
	return array(
		'includes/class-dvb-admin.php',
		'blocks/dynamic-video/block.json',
		'blocks/dynamic-video/render.php',
	);
}

/**
 * @return string[]
 */
function dvply_get_missing_required_files() {
	$missing = array();

	foreach ( dvply_get_required_files() as $relative_path ) {
		if ( ! is_readable( DVPLY_PLUGIN_DIR . $relative_path ) ) {
			$missing[] = $relative_path;
		}
	}

	return $missing;
}

/**
 * Load admin components after all plugins are loaded.
 *
 * @return void
 */
function dvply_bootstrap_plugin_services() {
	static $bootstrapped = false;

	if ( $bootstrapped ) {
		return;
	}

	$bootstrapped = true;

	$missing = dvply_get_missing_required_files();

	if ( ! empty( $missing ) ) {
		if ( is_admin() ) {
			add_action(
				'admin_notices',
				static function () use ( $missing ) {
					printf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: %s: comma-separated relative file paths */
								__( 'Insight Video Player is incomplete. Missing file(s): %s. Delete the plugin folder and upload a fresh copy.', 'insight-video-player' ),
								implode( ', ', $missing )
							)
						)
					);
				}
			);
		}

		return;
	}

	require_once DVPLY_PLUGIN_DIR . 'includes/class-dvb-admin.php';

	if ( is_admin() ) {
		new DVPLY_Admin();
	}
}
add_action( 'plugins_loaded', 'dvply_bootstrap_plugin_services', 0 );

/**
 * Sanitize a custom field / meta key name.
 *
 * @param string $meta_key Raw meta key.
 * @return string
 */
function dvply_sanitize_meta_key( $meta_key ) {
	$meta_key = sanitize_text_field( (string) $meta_key );
	return preg_replace( '/[^a-zA-Z0-9_\-]/', '', $meta_key );
}

/**
 * Whether a responsive popup width value inherits the previous breakpoint.
 *
 * @param mixed $value Raw width value.
 * @return bool
 */
function dvply_is_inherit_popup_width( $value ) {
	return '' === trim( (string) $value ) || 'inherit' === strtolower( trim( (string) $value ) );
}

/**
 * Sanitize a responsive popup width with px or % units.
 *
 * @param mixed  $value Raw width value.
 * @param string $unit  Width unit (`px` or `%`).
 * @return string|null CSS size or null when inheriting.
 */
function dvply_sanitize_responsive_popup_width( $value, $unit = 'px' ) {
	if ( dvply_is_inherit_popup_width( $value ) ) {
		return null;
	}

	$unit = '%' === $unit ? '%' : 'px';

	if ( '%' === $unit ) {
		$number = is_numeric( $value ) ? (float) $value : 0;
		$number = max( 0, min( 100, $number ) );

		return $number . '%';
	}

	return (string) dvply_sanitize_popup_width( $value ) . 'px';
}

/**
 * Resolve popup width settings from block config.
 *
 * @param array<string, mixed> $config Block config.
 * @return array{desktop:string,tablet:?string,mobile:?string}
 */
function dvply_resolve_popup_width_settings( $config ) {
	$config = is_array( $config ) ? $config : array();

	$desktop = isset( $config['popupWidth'] )
		? dvply_sanitize_popup_width( $config['popupWidth'] ) . 'px'
		: DVPLY_DEFAULT_POPUP_WIDTH . 'px';

	$tablet_unit = ! empty( $config['popupWidthTabletUnit'] ) && '%' === $config['popupWidthTabletUnit'] ? '%' : 'px';
	$mobile_unit = ! empty( $config['popupWidthMobileUnit'] ) && '%' === $config['popupWidthMobileUnit'] ? '%' : 'px';

	$tablet = null;
	$mobile = null;

	if ( isset( $config['popupWidthTablet'] ) ) {
		$tablet = dvply_sanitize_responsive_popup_width( $config['popupWidthTablet'], $tablet_unit );
	}

	if ( isset( $config['popupWidthMobile'] ) ) {
		$mobile = dvply_sanitize_responsive_popup_width( $config['popupWidthMobile'], $mobile_unit );
	}

	return array(
		'desktop' => $desktop,
		'tablet'  => $tablet,
		'mobile'  => $mobile,
	);
}

/**
 * Build responsive popup width data attributes for the player element.
 *
 * @param array<string, mixed> $config Block config.
 * @return string
 */
function dvply_build_popup_width_data_attributes( $config ) {
	$settings = dvply_resolve_popup_width_settings( $config );
	$attrs    = ' data-popup-width="' . esc_attr( $settings['desktop'] ) . '"';

	if ( null !== $settings['tablet'] ) {
		$attrs .= ' data-popup-width-tablet="' . esc_attr( $settings['tablet'] ) . '"';
	}

	if ( null !== $settings['mobile'] ) {
		$attrs .= ' data-popup-width-mobile="' . esc_attr( $settings['mobile'] ) . '"';
	}

	return $attrs;
}

/**
 * Sanitize popup width in pixels.
 *
 * @param int|string $width Popup width.
 * @return int
 */
function dvply_sanitize_popup_width( $width ) {
	$width = absint( $width );

	if ( $width < 320 ) {
		return DVPLY_DEFAULT_POPUP_WIDTH;
	}

	if ( $width > 1920 ) {
		return 1920;
	}

	return $width;
}

/**
 * Build block config array from attributes.
 *
 * @param array $attributes Block attributes.
 * @return array{videoSource:string,video:string,videoUrl:string,posterSource:string,poster:string,posterUrl:string,posterAspectRatio:string,posterBorderRadius:int,posterLogoUrl:string,posterLogoMaxWidth:int,posterLogoPosition:string,openWithClass:bool,triggerClass:string,popupWidth:int,popupWidthTablet:string,popupWidthMobile:string,popupWidthTabletUnit:string,popupWidthMobileUnit:string,accessibleAbout:string,schemaDescription:string,playIconColor:string,convertHlsToMp4:bool,useHlsJs:bool,autoplay:bool}
 */
function dvply_get_config_from_attributes( $attributes ) {
	$attributes = is_array( $attributes ) ? $attributes : array();

	$accessible_about = '';

	if ( ! empty( $attributes['dvbAccessibleAbout'] ) ) {
		$accessible_about = dvply_attribute_string( $attributes['dvbAccessibleAbout'] );
	} elseif ( ! empty( $attributes['dvbAccessibleLabel'] ) ) {
		// Legacy attribute: treat stored value as custom "about" text.
		$accessible_about = dvply_attribute_string( $attributes['dvbAccessibleLabel'] );
	}

	$video_source = 'field';
	$video_source_raw = dvply_attribute_string( isset( $attributes['dvbVideoSource'] ) ? $attributes['dvbVideoSource'] : '' );

	if ( in_array( $video_source_raw, array( 'field', 'url' ), true ) ) {
		$video_source = $video_source_raw;
	}

	$poster_source = 'field';

	if ( ! empty( $attributes['dvbPosterSource'] ) ) {
		$poster_source = dvply_normalize_poster_source( dvply_attribute_string( $attributes['dvbPosterSource'] ) );
	}

	return array(
		'videoSource'     => $video_source,
		'video'           => ! empty( $attributes['dvbVideoKey'] ) ? dvply_sanitize_meta_key( dvply_attribute_string( $attributes['dvbVideoKey'] ) ) : '',
		'videoUrl'        => dvply_sanitize_media_url( dvply_attribute_string( isset( $attributes['dvbVideoUrl'] ) ? $attributes['dvbVideoUrl'] : '' ) ),
		'posterSource'    => $poster_source,
		'poster'          => ! empty( $attributes['dvbPosterKey'] ) ? dvply_sanitize_meta_key( dvply_attribute_string( $attributes['dvbPosterKey'] ) ) : '',
		'posterUrl'       => dvply_sanitize_media_url( dvply_attribute_string( isset( $attributes['dvbPosterUrl'] ) ? $attributes['dvbPosterUrl'] : '' ) ),
		'posterAspectRatio' => dvply_sanitize_poster_aspect_ratio( dvply_attribute_string( isset( $attributes['dvbPosterAspectRatio'] ) ? $attributes['dvbPosterAspectRatio'] : '' ) ),
		'posterBorderRadius' => dvply_sanitize_poster_border_radius( isset( $attributes['dvbPosterBorderRadius'] ) ? $attributes['dvbPosterBorderRadius'] : 0 ),
		'posterLogoUrl'       => dvply_sanitize_media_url( dvply_attribute_string( isset( $attributes['dvbPosterLogoUrl'] ) ? $attributes['dvbPosterLogoUrl'] : '' ) ),
		'posterLogoMaxWidth'  => dvply_sanitize_poster_logo_max_width( isset( $attributes['dvbPosterLogoMaxWidth'] ) ? $attributes['dvbPosterLogoMaxWidth'] : 80 ),
		'posterLogoPosition'  => dvply_sanitize_poster_logo_position( dvply_attribute_string( isset( $attributes['dvbPosterLogoPosition'] ) ? $attributes['dvbPosterLogoPosition'] : '' ) ),
		'openWithClass'   => ! empty( $attributes['dvbOpenWithClass'] ),
		'triggerClass'    => dvply_sanitize_trigger_class( dvply_attribute_string( isset( $attributes['dvbTriggerClass'] ) ? $attributes['dvbTriggerClass'] : '' ) ),
		'popupWidth'            => isset( $attributes['dvbPopupWidth'] ) ? dvply_sanitize_popup_width( $attributes['dvbPopupWidth'] ) : DVPLY_DEFAULT_POPUP_WIDTH,
		'popupWidthTablet'      => isset( $attributes['dvbPopupWidthTablet'] ) ? dvply_attribute_string( $attributes['dvbPopupWidthTablet'] ) : 'inherit',
		'popupWidthMobile'      => isset( $attributes['dvbPopupWidthMobile'] ) ? dvply_attribute_string( $attributes['dvbPopupWidthMobile'] ) : 'inherit',
		'popupWidthTabletUnit'  => ! empty( $attributes['dvbPopupWidthTabletUnit'] ) && '%' === $attributes['dvbPopupWidthTabletUnit'] ? '%' : 'px',
		'popupWidthMobileUnit'  => ! empty( $attributes['dvbPopupWidthMobileUnit'] ) && '%' === $attributes['dvbPopupWidthMobileUnit'] ? '%' : 'px',
		'accessibleAbout'  => dvply_sanitize_accessible_about( $accessible_about ),
		'schemaDescription' => dvply_sanitize_schema_description( dvply_attribute_string( isset( $attributes['dvbSchemaDescription'] ) ? $attributes['dvbSchemaDescription'] : '' ) ),
		'playIconColor'   => dvply_sanitize_play_icon_color( dvply_attribute_string( isset( $attributes['dvbPlayIconColor'] ) ? $attributes['dvbPlayIconColor'] : '' ) ),
		'convertHlsToMp4' => ! empty( $attributes['dvbConvertHlsToMp4'] ),
		'useHlsJs'        => ! empty( $attributes['dvbUseHlsJs'] ),
		'autoplay'        => ! isset( $attributes['dvbAutoplay'] ) || (bool) $attributes['dvbAutoplay'],
	);
}

/**
 * Sanitize the play icon circle color.
 *
 * @param string $color Raw color value.
 * @return string
 */
function dvply_sanitize_play_icon_color( $color ) {
	$color = strtolower( trim( (string) $color ) );

	if ( 'transparent' === $color ) {
		return 'transparent';
	}

	if ( preg_match( '/^#([a-f0-9]{3}|[a-f0-9]{6}|[a-f0-9]{8})$/', $color ) ) {
		$sanitized = sanitize_hex_color( $color );

		if ( $sanitized ) {
			return $sanitized;
		}

		return $color;
	}

	if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(0(?:\.\d+)?|1(?:\.0+)?))?\s*\)$/', $color, $matches ) ) {
		$r = min( 255, max( 0, (int) $matches[1] ) );
		$g = min( 255, max( 0, (int) $matches[2] ) );
		$b = min( 255, max( 0, (int) $matches[3] ) );
		$a = 255;

		if ( isset( $matches[4] ) && '' !== $matches[4] ) {
			$a = (int) round( min( 1, max( 0, (float) $matches[4] ) ) * 255 );
		}

		return sprintf( '#%02x%02x%02x%02x', $r, $g, $b, $a );
	}

	return DVPLY_DEFAULT_PLAY_ICON_COLOR;
}

/**
 * Sanitize a direct media URL.
 *
 * @param string $url Raw URL.
 * @return string
 */
function dvply_sanitize_media_url( $url ) {
	$url = trim( wp_strip_all_tags( (string) $url ) );

	if ( '' === $url ) {
		return '';
	}

	$sanitized = esc_url_raw( $url );

	return is_string( $sanitized ) ? $sanitized : '';
}

/**
 * Check whether a block has a configured video source.
 *
 * @param array $config Block settings.
 * @return bool
 */
function dvply_is_video_source_configured( $config ) {
	if ( ! is_array( $config ) ) {
		return false;
	}

	return isset( $config['videoSource'] ) && 'url' === $config['videoSource'] && ! empty( $config['videoUrl'] );
}

/**
 * Resolve the video URL from block config.
 *
 * @param array $config  Block settings.
 * @param int   $post_id Post ID for custom field lookups.
 * @return string
 */
function dvply_resolve_video_url( $config, $post_id ) {
	if ( ! is_array( $config ) ) {
		return '';
	}

	$url = '';

	if ( isset( $config['videoSource'] ) && 'url' === $config['videoSource'] ) {
		$url = ! empty( $config['videoUrl'] ) ? $config['videoUrl'] : '';
	}

	return $url;
}

/**
 * Normalize poster source values, including legacy "none" (default placeholder).
 *
 * @param string $source Raw poster source.
 * @return string
 */
function dvply_normalize_poster_source( $source ) {
	$source = sanitize_key( (string) $source );

	if ( 'none' === $source ) {
		// Legacy blocks stored "none" for the default simple poster.
		return 'default';
	}

	if ( in_array( $source, array( 'field', 'url', 'library', 'default', 'hidden' ), true ) ) {
		return $source;
	}

	return 'field';
}

/**
 * Whether this poster source stores an image URL (direct URL or Media Library).
 *
 * @param string $source Normalized poster source.
 * @return bool
 */
function dvply_poster_source_uses_url( $source ) {
	return in_array( (string) $source, array( 'url', 'library' ), true );
}

/**
 * Sanitize poster aspect ratio option.
 *
 * @param string $ratio Raw ratio value.
 * @return string
 */
function dvply_sanitize_poster_aspect_ratio( $ratio ) {
	$ratio = sanitize_key( (string) $ratio );

	$allowed = array( '16-9', '4-3', '1-1', '3-4', '21-9', 'circle' );

	if ( in_array( $ratio, $allowed, true ) ) {
		return $ratio;
	}

	return '16-9';
}

/**
 * Sanitize poster corner radius in pixels (all corners equal).
 *
 * @param mixed $value Raw radius value.
 * @return int
 */
function dvply_sanitize_poster_border_radius( $value ) {
	return min( absint( $value ), 999 );
}

/**
 * Sanitize poster logo max width in pixels.
 *
 * @param mixed $value Raw max width value.
 * @return int
 */
function dvply_sanitize_poster_logo_max_width( $value ) {
	$width = absint( $value );

	if ( $width < 16 ) {
		return 80;
	}

	return min( $width, 500 );
}

/**
 * Sanitize poster logo placement on the page poster.
 *
 * @param string $position Raw position value.
 * @return string
 */
function dvply_sanitize_poster_logo_position( $position ) {
	$position = sanitize_key( (string) $position );

	$allowed = array( 'top-left', 'top-right', 'bottom-left', 'bottom-right' );

	if ( 'center' === $position ) {
		return 'top-left';
	}

	if ( in_array( $position, $allowed, true ) ) {
		return $position;
	}

	return 'top-left';
}

/**
 * Sanitize a CSS class name used to trigger the video popup.
 *
 * @param string $class Raw class name.
 * @return string
 */
function dvply_sanitize_trigger_class( $class ) {
	$class = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $class );

	return is_string( $class ) ? $class : '';
}

/**
 * Resolve the poster URL from block config.
 *
 * @param array $config  Block settings.
 * @param int   $post_id Post ID for custom field lookups.
 * @return string
 */
function dvply_resolve_poster_url( $config, $post_id ) {
	if ( ! is_array( $config ) ) {
		return '';
	}

	$poster_source = isset( $config['posterSource'] ) ? $config['posterSource'] : 'field';

	if ( in_array( $poster_source, array( 'default', 'hidden' ), true ) ) {
		return '';
	}

	if ( dvply_poster_source_uses_url( $poster_source ) ) {
		return ! empty( $config['posterUrl'] ) ? $config['posterUrl'] : '';
	}

	return '';
}

/**
 * Sanitize optional custom text used after "about" in the accessible label.
 *
 * @param string $about Raw custom text.
 * @return string
 */
function dvply_sanitize_accessible_about( $about ) {
	return sanitize_text_field( (string) $about );
}

/**
 * Sanitize optional VideoObject schema description text.
 *
 * @param string $description Raw schema description.
 * @return string
 */
function dvply_sanitize_schema_description( $description ) {
	return sanitize_textarea_field( (string) $description );
}

/**
 * Resolve the full accessible label for a video.
 *
 * Default: "Play video about {post title}".
 * When custom about text is set, it replaces the post title in that phrase.
 *
 * @param string $accessible_about Optional custom text after "about".
 * @param int    $post_id          Post ID for the default title.
 * @return string
 */
function dvply_resolve_accessible_label( $accessible_about, $post_id = 0 ) {
	$accessible_about = dvply_sanitize_accessible_about( $accessible_about );
	$subject          = $accessible_about;

	if ( '' === $subject ) {
		$post_id = dvply_resolve_schema_post_id( $post_id );

		if ( $post_id ) {
			$subject = get_the_title( $post_id );
		}
	}

	$subject = is_string( $subject ) ? trim( wp_strip_all_tags( $subject ) ) : '';

	if ( '' === $subject ) {
		return __( 'Play video', 'insight-video-player' );
	}

	/* translators: %s: video subject — post title or custom text */
	return sprintf( __( 'Play video about %s', 'insight-video-player' ), $subject );
}

/**
 * Sanitize a resolved accessible label.
 *
 * @param string $label Raw label.
 * @return string
 */
function dvply_sanitize_accessible_label( $label ) {
	return sanitize_text_field( dvply_attribute_string( $label ) );
}

/**
 * Poster button label. Kept in the free plugin because every rendered player calls it.
 *
 * @param string $accessible_label Resolved accessible video label.
 * @return string
 */
function dvply_get_play_button_label( $accessible_label ) {
	$accessible_label = dvply_sanitize_accessible_label( $accessible_label );

	return '' !== $accessible_label ? $accessible_label : __( 'Play video', 'insight-video-player' );
}

/**
 * Read a block attribute as text. Arrays and objects from older saves are ignored.
 *
 * @param mixed $value Raw attribute value.
 * @return string
 */
function dvply_attribute_string( $value ) {
	if ( is_string( $value ) ) {
		return $value;
	}

	if ( is_int( $value ) || is_float( $value ) ) {
		return (string) $value;
	}

	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}

	return '';
}

/**
 * Resolve a post ID for schema metadata when the render context ID is missing.
 *
 * @param int $post_id Candidate post ID from block context.
 * @return int
 */
function dvply_resolve_schema_post_id( $post_id = 0 ) {
	$post_id = absint( $post_id );

	if ( $post_id ) {
		return $post_id;
	}

	if ( is_singular() ) {
		$queried_object_id = get_queried_object_id();

		if ( $queried_object_id ) {
			return (int) $queried_object_id;
		}
	}

	if ( in_the_loop() ) {
		$loop_post_id = get_the_ID();

		if ( $loop_post_id ) {
			return (int) $loop_post_id;
		}
	}

	return 0;
}

/**
 * Extract settings from a core/video block.
 *
 * @param array $block Parsed block data.
 * @return array{video:string,poster:string,popupWidth:int}
 */
function dvply_get_video_block_config( $block ) {
	if ( ! is_array( $block ) ) {
		return dvply_get_config_from_attributes( array() );
	}

	$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

	return dvply_get_config_from_attributes( $attrs );
}

/**
 * Parse video and poster field keys from legacy Custom HTML block content.
 *
 * @param string $content Raw block content.
 * @return array{video:string,poster:string,popupWidth:int}
 */
function dvply_parse_config_from_string( $content ) {
	$config = array(
		'video'      => '',
		'poster'     => '',
		'popupWidth' => DVPLY_DEFAULT_POPUP_WIDTH,
	);

	$content = trim( (string) $content );

	if ( '' === $content ) {
		return $config;
	}

	if ( preg_match( '/<!--\s*emf-video:\s*([a-zA-Z0-9_\-]+)\s*-->/i', $content, $matches ) ) {
		$config['video'] = dvply_sanitize_meta_key( $matches[1] );
	}

	if ( preg_match( '/<!--\s*emf-poster:\s*([a-zA-Z0-9_\-]+)\s*-->/i', $content, $matches ) ) {
		$config['poster'] = dvply_sanitize_meta_key( $matches[1] );
	}

	if ( preg_match( '/<!--\s*emf-popup-width:\s*(\d+)\s*-->/i', $content, $matches ) ) {
		$config['popupWidth'] = dvply_sanitize_popup_width( $matches[1] );
	}

	if ( '' === $config['video'] && preg_match( '/<!--\s*emf-meta-key:\s*([a-zA-Z0-9_\-]+)\s*-->/i', $content, $matches ) ) {
		$config['video'] = dvply_sanitize_meta_key( $matches[1] );
	}

	if ( '' === $config['video'] && preg_match( '/data-emf-meta-key=["\']([a-zA-Z0-9_\-]+)["\']/i', $content, $matches ) ) {
		$config['video'] = dvply_sanitize_meta_key( $matches[1] );
	}

	if ( '' === $config['video'] ) {
		$stripped = trim( wp_strip_all_tags( $content ) );

		if ( preg_match( '/^[a-zA-Z0-9_\-]+$/', $stripped ) ) {
			$config['video'] = dvply_sanitize_meta_key( $stripped );
		}
	}

	return $config;
}

/**
 * Extract settings from a legacy Custom HTML block.
 *
 * @param array  $block         Parsed block data.
 * @param string $block_content Rendered block HTML.
 * @return array{video:string,poster:string,popupWidth:int}
 */
function dvply_get_html_block_config( $block, $block_content = '' ) {
	$config = array(
		'video'      => '',
		'poster'     => '',
		'popupWidth' => DVPLY_DEFAULT_POPUP_WIDTH,
	);

	if ( is_array( $block ) ) {
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		if ( ! empty( $attrs['metaKey'] ) ) {
			$config['video'] = dvply_sanitize_meta_key( $attrs['metaKey'] );
		}

		$sources = array();

		if ( ! empty( $attrs['content'] ) ) {
			$sources[] = $attrs['content'];
		}

		if ( ! empty( $block['innerHTML'] ) ) {
			$sources[] = $block['innerHTML'];
		}

		if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			$sources[] = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
		}

		foreach ( $sources as $source ) {
			$parsed = dvply_parse_config_from_string( $source );

			if ( '' === $config['video'] && '' !== $parsed['video'] ) {
				$config['video'] = $parsed['video'];
			}

			if ( '' === $config['poster'] && '' !== $parsed['poster'] ) {
				$config['poster'] = $parsed['poster'];
			}

			if ( DVPLY_DEFAULT_POPUP_WIDTH === $config['popupWidth'] && DVPLY_DEFAULT_POPUP_WIDTH !== $parsed['popupWidth'] ) {
				$config['popupWidth'] = $parsed['popupWidth'];
			}
		}
	}

	if ( is_string( $block_content ) && '' !== trim( $block_content ) ) {
		$parsed = dvply_parse_config_from_string( $block_content );

		if ( '' === $config['video'] && '' !== $parsed['video'] ) {
			$config['video'] = $parsed['video'];
		}

		if ( '' === $config['poster'] && '' !== $parsed['poster'] ) {
			$config['poster'] = $parsed['poster'];
		}

		if ( DVPLY_DEFAULT_POPUP_WIDTH === $config['popupWidth'] && DVPLY_DEFAULT_POPUP_WIDTH !== $parsed['popupWidth'] ) {
			$config['popupWidth'] = $parsed['popupWidth'];
		}
	}

	return $config;
}

/**
 * Resolve the post ID for a block render context.
 *
 * @param array         $block    Parsed block data.
 * @param WP_Block|null $instance Block instance.
 * @return int
 */
function dvply_get_context_post_id( $block, $instance ) {
	if ( $instance instanceof WP_Block && ! empty( $instance->context['postId'] ) ) {
		return (int) $instance->context['postId'];
	}

	if ( in_the_loop() ) {
		$loop_post_id = get_the_ID();

		if ( $loop_post_id ) {
			return (int) $loop_post_id;
		}
	}

	if ( is_singular() ) {
		$queried_object_id = get_queried_object_id();

		if ( $queried_object_id ) {
			return (int) $queried_object_id;
		}
	}

	if ( is_array( $block ) && ! empty( $block['attrs']['postId'] ) ) {
		return (int) $block['attrs']['postId'];
	}

	$post_id = get_the_ID();

	return $post_id ? (int) $post_id : 0;
}

/**
 * Check whether a URL points to a direct video file.
 *
 * @param string $url Media URL.
 * @return bool
 */
function dvply_is_direct_video_file( $url ) {
	$path = wp_parse_url( $url, PHP_URL_PATH );

	if ( ! is_string( $path ) || '' === $path ) {
		return false;
	}

	$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

	return in_array( $extension, array( 'mp4', 'webm', 'm4v', 'ogv', 'mov' ), true );
}

/**
 * Check whether a URL points to an HLS playlist.
 *
 * @param string $url Media URL.
 * @return bool
 */
function dvply_is_hls_url( $url ) {
	$path = wp_parse_url( $url, PHP_URL_PATH );

	if ( ! is_string( $path ) || '' === $path ) {
		return false;
	}

	return (bool) preg_match( '/\.m3u8$/i', $path );
}

/**
 * Check whether a URL should use the HTML5 video element.
 *
 * @param string $url Media URL.
 * @return bool
 */
function dvply_is_html5_video_url( $url ) {
	return dvply_is_direct_video_file( $url ) || dvply_is_hls_url( $url );
}

/**
 * Get the MIME type for a direct video file URL.
 *
 * @param string $url Video file URL.
 * @return string
 */
function dvply_get_video_mime_type( $url ) {
	$path      = wp_parse_url( $url, PHP_URL_PATH );
	$extension = is_string( $path ) ? strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) : '';

	$map = array(
		'mp4'  => 'video/mp4',
		'm4v'  => 'video/mp4',
		'webm' => 'video/webm',
		'ogv'  => 'video/ogg',
		'mov'  => 'video/quicktime',
		'm3u8' => 'application/x-mpegURL',
	);

	return isset( $map[ $extension ] ) ? $map[ $extension ] : 'video/mp4';
}

/**
 * Replace oEmbed YouTube iframe URLs with a clean embed URL (no feature=oembed).
 *
 * WordPress oEmbed adds ?feature=oembed, which triggers YouTube's heavy mobile UI.
 *
 * @param string $html      Embed HTML.
 * @param string $video_url Original video URL.
 * @return string
 */
function dvply_normalize_youtube_iframe_src( $html, $video_url = '' ) {
	if ( ! is_string( $html ) || '' === $html || false === stripos( $html, 'youtube' ) ) {
		return $html;
	}

	$youtube_id = dvply_get_youtube_video_id( $video_url );

	if ( '' === $youtube_id && preg_match( '#youtube\.com/embed/([a-zA-Z0-9_-]{11})#i', $html, $matches ) ) {
		$youtube_id = $matches[1];
	}

	if ( '' === $youtube_id ) {
		return $html;
	}

	$clean_src = 'https://www.youtube.com/embed/' . $youtube_id;

	return (string) preg_replace_callback(
		'/(<iframe\b[^>]*\bsrc=(["\']))(?:https?:)?\/\/(?:www\.)?youtube\.com\/embed\/[a-zA-Z0-9_-]{11}[^"\']*(\2)/i',
		static function ( $matches ) use ( $clean_src ) {
			return $matches[1] . esc_url( $clean_src ) . $matches[3];
		},
		$html
	);
}

/**
 * Ensure iframe embeds use the configured popup width.
 *
 * @param string $html  Embed HTML.
 * @param int    $width Popup width in pixels.
 * @return string
 */
function dvply_normalize_embed_iframe_size( $html, $width ) {
	if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<iframe' ) ) {
		return $html;
	}

	$width  = dvply_sanitize_popup_width( $width );
	$height = (int) round( $width * 9 / 16 );

	return (string) preg_replace_callback(
		'/<iframe\b([^>]*)>/i',
		static function ( $matches ) use ( $width, $height ) {
			$attrs = preg_replace( '/\s(width|height|style)=("|\').*?\2/i', '', $matches[1] );

			return sprintf(
				'<iframe%1$s width="%2$d" height="%3$d" style="width:100%%;max-width:%2$dpx;aspect-ratio:16/9;" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen>',
				$attrs,
				$width,
				$height
			);
		},
		$html
	);
}

/**
 * Build HTML5 video markup for direct file URLs (MP4, WebM, etc.).
 *
 * @param string $url               Video file URL.
 * @param int    $width             Max display width in pixels.
 * @param string $poster_url        Optional poster image URL.
 * @param string $accessible_label  Accessible video title.
 * @param bool   $autoplay          Whether to autoplay in the popup.
 * @return string
 */
function dvply_build_direct_video_markup( $url, $width = 0, $poster_url = '', $accessible_label = '', $autoplay = false ) {
	$width            = dvply_sanitize_popup_width( $width ? $width : DVPLY_DEFAULT_POPUP_WIDTH );
	$accessible_label = dvply_sanitize_accessible_label( $accessible_label );
	$aria_label       = $accessible_label ? ' aria-label="' . esc_attr( $accessible_label ) . '"' : '';
	$title_attr       = $accessible_label ? ' title="' . esc_attr( $accessible_label ) . '"' : '';
	$autoplay_attr    = $autoplay ? ' autoplay' : '';
	$preload          = $autoplay ? 'auto' : 'metadata';
	$crossorigin_attr   = dvply_is_hls_url( $url ) ? ' crossorigin="anonymous"' : '';

	return sprintf(
		'<video class="dvb-video-file skip-lazy" controls playsinline preload="%7$s" data-skip-lazy="1" style="max-width:%1$dpx;width:100%%;height:auto;"%2$s%3$s%4$s%8$s%9$s>' .
		'<source src="%5$s" type="%6$s" data-skip-lazy="1" />' .
		'</video>',
		$width,
		$poster_url ? ' poster="' . esc_url( $poster_url ) . '"' : '',
		$aria_label,
		$title_attr,
		esc_url( $url ),
		esc_attr( dvply_get_video_mime_type( $url ) ),
		esc_attr( $preload ),
		$autoplay_attr,
		$crossorigin_attr
	);
}

/**
 * Build embed markup from a video URL (direct file or oEmbed).
 *
 * @param string $url        Video URL.
 * @param int    $width      Max width in pixels.
 * @param string $poster_url       Optional poster for HTML5 video.
 * @param string $accessible_label Accessible video title.
 * @param bool   $autoplay         Whether to autoplay in the popup.
 * @return string
 */
function dvply_build_embed_markup( $url, $width = 0, $poster_url = '', $accessible_label = '', $autoplay = false ) {
	if ( ! is_string( $url ) || '' === $url ) {
		return '';
	}

	if ( dvply_is_html5_video_url( $url ) ) {
		return dvply_build_direct_video_markup( $url, $width, $poster_url, $accessible_label, $autoplay );
	}

	$width        = dvply_sanitize_popup_width( $width ? $width : DVPLY_DEFAULT_POPUP_WIDTH );
	$embed_height = (int) round( $width * 9 / 16 );

	// Prefer a known provider embed URL (YouTube, Vimeo, Livid, …).
	// Watch-page URLs often fail as iframe src and may not resolve via WP oEmbed yet.
	$known_embed_url = dvply_get_video_embed_url( $url );

	if ( '' !== $known_embed_url ) {
		return dvply_build_provider_iframe_markup( $known_embed_url, $width );
	}

	$args = array(
		'width'  => $width,
		'height' => $embed_height,
	);

	global $wp_embed;

	if ( $wp_embed instanceof WP_Embed ) {
		$autoembed = $wp_embed->autoembed( $url );

		if ( is_string( $autoembed ) && '' !== trim( $autoembed ) && $autoembed !== $url ) {
			return dvply_normalize_youtube_iframe_src( dvply_normalize_embed_iframe_size( $autoembed, $width ), $url );
		}
	}

	$embed = wp_oembed_get( $url, $args );

	if ( is_string( $embed ) && '' !== $embed ) {
		return dvply_normalize_youtube_iframe_src( dvply_normalize_embed_iframe_size( $embed, $width ), $url );
	}

	return sprintf(
		'<figure class="wp-block-embed is-type-video is-provider-generic wp-block-embed-generic dvb-embed-fallback">' .
		'<div class="wp-block-embed__wrapper">' .
		'<iframe src="%1$s" width="%2$d" height="%3$d" style="width:100%%;max-width:%2$dpx;aspect-ratio:16/9;" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>' .
		'</div></figure>',
		esc_url( $url ),
		$width,
		$embed_height
	);
}

/**
 * Build a front-end placeholder for editors when rendering fails.
 *
 * @param string $meta_key Meta key.
 * @param int    $post_id  Post ID.
 * @return string
 */
function dvply_build_missing_video_message( $meta_key, $post_id, $source = 'field' ) {
	if ( 'url' === $source ) {
		return '<div class="dvb-placeholder">' .
			esc_html__( 'No video URL configured for this block.', 'insight-video-player' ) .
			'</div>';
	}

	return '<div class="dvb-placeholder">' .
		esc_html(
			sprintf(
				/* translators: 1: custom field meta key, 2: post ID */
				__( 'No video URL found in custom field "%1$s" for post ID %2$d.', 'insight-video-player' ),
				$meta_key,
				$post_id
			)
		) .
		'</div>';
}

/**
 * Build the video player markup.
 *
 * @param string $video_url    Video URL.
 * @param string $poster_url   Poster image URL.
 * @param string               $embed_markup     oEmbed HTML.
 * @param array<string, mixed>|int $width_config Popup width settings or legacy desktop px value.
 * @param string               $accessible_label Accessible video title.
 * @param string               $play_icon_color  Play icon circle color.
 * @param bool                 $autoplay         Whether to autoplay in the popup.
 * @param bool                 $use_hls_js       Whether to use HLS.js for m3u8 streams in non-Safari browsers.
 * @return string
 */
function dvply_build_video_player( $video_url, $poster_url, $embed_markup, $width_config, $accessible_label = '', $play_icon_color = '', $autoplay = false, $use_hls_js = false ) {
	if ( is_numeric( $width_config ) ) {
		$width_config = array( 'popupWidth' => (int) $width_config );
	}

	$width_config     = is_array( $width_config ) ? $width_config : array();
	$popup_width      = isset( $width_config['popupWidth'] ) ? dvply_sanitize_popup_width( $width_config['popupWidth'] ) : DVPLY_DEFAULT_POPUP_WIDTH;
	$width_attrs      = dvply_build_popup_width_data_attributes( $width_config );
	$accessible_label = dvply_sanitize_accessible_label( $accessible_label );
	$play_icon_color  = dvply_sanitize_play_icon_color( $play_icon_color );
	$is_file_video    = dvply_is_html5_video_url( $video_url );
	$type_attr        = $is_file_video ? ' data-video-type="file"' : ' data-video-type="embed"';
	$label_attr       = $accessible_label ? ' data-accessible-label="' . esc_attr( $accessible_label ) . '"' : '';
	$play_label       = esc_attr( dvply_get_play_button_label( $accessible_label ) );
	$poster_alt       = $accessible_label ? esc_attr( $accessible_label ) : '';
	$autoplay_attr    = $autoplay ? ' data-autoplay="1"' : ' data-autoplay="0"';
	$hls_js_attr      = ( $use_hls_js && dvply_is_hls_url( $video_url ) ) ? ' data-use-hls-js="1"' : '';
	$poster_source    = isset( $width_config['posterSource'] ) ? $width_config['posterSource'] : 'default';
	$hide_poster      = false;
	$aspect_ratio     = dvply_sanitize_poster_aspect_ratio( isset( $width_config['posterAspectRatio'] ) ? $width_config['posterAspectRatio'] : '' );
	$poster_radius    = dvply_sanitize_poster_border_radius( isset( $width_config['posterBorderRadius'] ) ? $width_config['posterBorderRadius'] : 0 );
	$trigger_attr     = '';
	$ratio_class      = ' dvb-video--ratio-' . esc_attr( $aspect_ratio );
	$placeholder_attr = ! $hide_poster && '' === $poster_url ? ' dvb-video--placeholder' : '';
	$hidden_attr      = $hide_poster ? ' dvb-video--no-poster' : '';
	$poster_markup    = '';
	$style_parts      = array( '--dvb-play-icon-color:' . esc_attr( $play_icon_color ) );

	if ( $poster_radius > 0 ) {
		$style_parts[] = '--dvb-poster-radius:' . $poster_radius . 'px';
	}

	$play_color_attr = ' style="' . implode( ';', $style_parts ) . ';"';

	if ( ! $hide_poster ) {
		if ( '' === $poster_url ) {
			$poster_surface = '<span class="dvb-video__poster-placeholder" aria-hidden="true"></span>';
		} else {
			$poster_surface = sprintf(
				'<img class="dvb-video__poster-image skip-lazy" src="%1$s" alt="%2$s" loading="eager" decoding="async" draggable="false" data-skip-lazy="1" />',
				esc_url( $poster_url ),
				$poster_alt
			);
		}

		$logo_markup = '';

		$poster_markup = sprintf(
			'<div class="dvb-video__poster" role="button" tabindex="0" aria-haspopup="dialog" aria-label="%1$s" onclick="%2$s">' .
			'%3$s%4$s<span class="dvb-video__play" aria-hidden="true"></span></div>',
			$play_label,
			esc_attr( dvply_get_poster_onclick_handler() ),
			$poster_surface,
			$logo_markup
		);
	}

	return sprintf(
		'<div class="dvb-video dvb-video--poster kt-no-lightbox%1$s%2$s%3$s"%4$s%5$s data-video-url="%6$s"%7$s%8$s%9$s%10$s%11$s>' .
		'%12$s' .
		'<template class="dvb-video__embed-template">%13$s</template>' .
		'</div>',
		$placeholder_attr,
		$hidden_attr,
		$ratio_class,
		$type_attr,
		$label_attr,
		esc_url( $video_url ),
		$width_attrs,
		$play_color_attr,
		$autoplay_attr,
		$hls_js_attr,
		$trigger_attr,
		$poster_markup,
		$embed_markup
	);
}

/**
 * Inline poster tap handler: works before frontend.js loads (WP Compress mobile).
 *
 * @return string
 */
function dvply_get_poster_onclick_handler() {
	return 'if(window.dvplyOpenModal){window.dvplyOpenModal(this.closest(".dvb-video--poster"));return false}' . dvply_get_poster_emergency_open_js();
}

/**
 * Minimal popup open logic embedded in onclick (no external JS required).
 *
 * @return string
 */
function dvply_get_poster_emergency_open_js() {
	return 'var p=this.closest(".dvb-video--poster");if(!p)return false;var t=p.querySelector("template.dvb-video__embed-template");var m=document.getElementById("dvb-modal");if(!m){m=document.createElement("div");m.id="dvb-modal";m.className="dvb-modal";m.innerHTML=\'<div class="dvb-modal__backdrop" data-dvb-close></div><div class="dvb-modal__dialog" role="dialog" aria-modal="true" aria-label="Video"><button type="button" class="dvb-modal__close" data-dvb-close aria-label="Sluiten">&times;</button><div class="dvb-modal__body wp-embed-responsive"></div></div>\';document.body.appendChild(m);m.addEventListener("click",function(e){if(e.target.hasAttribute("data-dvb-close")){var b=m.querySelector(".dvb-modal__body");if(b){b.querySelectorAll("iframe").forEach(function(f){f.src=""});b.querySelectorAll("video").forEach(function(v){v.pause();v.currentTime=0});b.innerHTML="";b.classList.remove("dvb-modal__body--native-video")}var d=m.querySelector(".dvb-modal__dialog");if(d){d.classList.remove("dvb-modal__dialog--native-video")}m.classList.remove("dvb-modal--open");m.setAttribute("hidden","hidden");document.body.classList.remove("dvb-modal-open")}})}var d=m.querySelector(".dvb-modal__dialog");var b=m.querySelector(".dvb-modal__body");b.innerHTML="";b.classList.remove("dvb-modal__body--native-video");if(d){d.classList.remove("dvb-modal__dialog--native-video");var pw=p.getAttribute("data-popup-width")||"720px";if(window.matchMedia("(max-width:767px)").matches){pw=p.getAttribute("data-popup-width-mobile")||p.getAttribute("data-popup-width-tablet")||pw}else if(window.matchMedia("(max-width:1024px)").matches){pw=p.getAttribute("data-popup-width-tablet")||pw}d.style.setProperty("--dvb-popup-width",pw)}var vu=p.getAttribute("data-video-url")||"";var yt=vu.match(/(?:[?&]v=|youtu\\.be\\/|embed\\/|shorts\\/)([\\w-]{11})/);var lv=vu.match(/livid\\.com\\/(?:watch|embed)\\/([A-Za-z0-9_-]+)/i);if(yt){b.innerHTML=\'<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper"><iframe src="https://www.youtube.com/embed/\'+yt[1]+\'?autoplay=1&mute=1&playsinline=1&modestbranding=1&rel=0&controls=1&fs=1&iv_load_policy=3" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe></div></figure>\'}else if(lv){b.innerHTML=\'<figure class="wp-block-embed is-type-video is-provider-livid wp-block-embed-livid"><div class="wp-block-embed__wrapper"><iframe src="https://livid.com/embed/\'+encodeURIComponent(lv[1])+\'?autoplay=1&mute=1&playsinline=1" allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture; web-share" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div></figure>\'}else if(t&&t.content){var n=t.content.cloneNode(true);n.querySelectorAll("iframe").forEach(function(i){var s=i.getAttribute("data-wpc-src")||i.getAttribute("data-src")||i.getAttribute("src")||"";var lm=(s||vu).match(/livid\\.com\\/(?:watch|embed)\\/([A-Za-z0-9_-]+)/i);if(lm){s="https://livid.com/embed/"+encodeURIComponent(lm[1])}if(s){try{var u=new URL(s,location.href);if(!u.searchParams.has("autoplay")){u.searchParams.set("autoplay","1")}if(!u.searchParams.has("mute")){u.searchParams.set("mute","1")}if(!u.searchParams.has("playsinline")){u.searchParams.set("playsinline","1")}i.setAttribute("src",u.toString())}catch(e){i.setAttribute("src",s+(s.indexOf("?")>-1?"&":"?")+"autoplay=1&mute=1&playsinline=1")}}i.setAttribute("allow","autoplay; fullscreen; picture-in-picture");i.setAttribute("allowfullscreen","");i.removeAttribute("data-wpc-src");i.removeAttribute("data-src");i.classList.remove("wpc-iframe-delay")});n.querySelectorAll("video").forEach(function(v){var ds=v.getAttribute("data-wpc-src")||v.getAttribute("data-src");if(ds){v.setAttribute("src",ds);v.removeAttribute("data-wpc-src");v.removeAttribute("data-src")}});n.querySelectorAll("video source").forEach(function(s){var ds=s.getAttribute("data-wpc-src")||s.getAttribute("data-src");if(ds){s.setAttribute("src",ds);s.removeAttribute("data-wpc-src");s.removeAttribute("data-src")}else if(!s.getAttribute("src")&&vu){s.setAttribute("src",vu)}});b.appendChild(n);if(b.querySelector("video")){b.classList.add("dvb-modal__body--native-video");if(d){d.classList.add("dvb-modal__dialog--native-video")}}b.querySelectorAll("video").forEach(function(v){v.setAttribute("playsinline","");v.setAttribute("webkit-playsinline","");v.setAttribute("controls","");if(!v.getAttribute("preload")){v.setAttribute("preload","auto")}v.muted=true;v.load();var pr=v.play();if(pr&&pr.catch){pr.catch(function(){})}})}m.classList.add("dvb-modal--open");m.removeAttribute("hidden");document.body.classList.add("dvb-modal-open");return false';
}

/**
 * Extract a YouTube video ID from a URL.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_youtube_video_id( $video_url ) {
	$video_url = trim( (string) $video_url );

	if ( '' === $video_url ) {
		return '';
	}

	if ( preg_match( '#(?:youtube\.com/watch\?(?:.*&)?v=|youtu\.be/|youtube\.com/embed/|youtube\.com/shorts/)([a-zA-Z0-9_-]{11})#', $video_url, $matches ) ) {
		return $matches[1];
	}

	return '';
}

/**
 * Extract a Vimeo video ID from a URL.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_vimeo_video_id( $video_url ) {
	$video_url = trim( (string) $video_url );

	if ( '' === $video_url ) {
		return '';
	}

	if ( preg_match( '#vimeo\.com/(?:video/)?(\d+)#', $video_url, $matches ) ) {
		return $matches[1];
	}

	return '';
}

/**
 * Extract a Livid video slug from a watch or embed URL.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_livid_video_id( $video_url ) {
	$video_url = trim( (string) $video_url );

	if ( '' === $video_url ) {
		return '';
	}

	if ( preg_match( '#livid\.com/(?:watch|embed)/([A-Za-z0-9_-]+)#i', $video_url, $matches ) ) {
		return $matches[1];
	}

	return '';
}

/**
 * Build an embed player URL for known video providers.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_video_embed_url( $video_url ) {
	$youtube_id = dvply_get_youtube_video_id( $video_url );

	if ( '' !== $youtube_id ) {
		return 'https://www.youtube.com/embed/' . $youtube_id;
	}

	$vimeo_id = dvply_get_vimeo_video_id( $video_url );

	if ( '' !== $vimeo_id ) {
		return 'https://player.vimeo.com/video/' . $vimeo_id;
	}

	$livid_id = dvply_get_livid_video_id( $video_url );

	if ( '' !== $livid_id ) {
		return 'https://livid.com/embed/' . rawurlencode( $livid_id );
	}

	return '';
}

/**
 * Build iframe markup for a known provider embed URL.
 *
 * @param string $embed_url Embed player URL.
 * @param int    $width     Popup width in pixels.
 * @return string
 */
function dvply_build_provider_iframe_markup( $embed_url, $width = 0 ) {
	$embed_url = trim( (string) $embed_url );

	if ( '' === $embed_url ) {
		return '';
	}

	$width        = dvply_sanitize_popup_width( $width ? $width : DVPLY_DEFAULT_POPUP_WIDTH );
	$embed_height = (int) round( $width * 9 / 16 );

	return sprintf(
		'<figure class="wp-block-embed is-type-video is-provider-generic wp-block-embed-generic">' .
		'<div class="wp-block-embed__wrapper">' .
		'<iframe src="%1$s" width="%2$d" height="%3$d" style="width:100%%;max-width:%2$dpx;aspect-ratio:16/9;" allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture; web-share" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>' .
		'</div></figure>',
		esc_url( $embed_url ),
		$width,
		$embed_height
	);
}

/**
 * Build a stable key for a platform video poster in the Media Library.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_video_poster_source_key( $video_url ) {
	$youtube_id = dvply_get_youtube_video_id( $video_url );

	if ( '' !== $youtube_id ) {
		return 'youtube:' . $youtube_id;
	}

	$vimeo_id = dvply_get_vimeo_video_id( $video_url );

	if ( '' !== $vimeo_id ) {
		return 'vimeo:' . $vimeo_id;
	}

	$livid_id = dvply_get_livid_video_id( $video_url );

	if ( '' !== $livid_id ) {
		return 'livid:' . $livid_id;
	}

	$bunny_guid = dvply_get_bunny_stream_video_guid( $video_url );

	if ( '' !== $bunny_guid ) {
		return 'bunny:' . $bunny_guid;
	}

	$gumlet_key = dvply_get_gumlet_canonical_source_key( dvply_get_gumlet_asset_info( $video_url ) );

	if ( '' !== $gumlet_key ) {
		return 'gumlet:' . $gumlet_key;
	}

	return '';
}

/**
 * Extract a Bunny Stream video GUID from a pull-zone URL.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_bunny_stream_video_guid( $video_url ) {
	$video_url = trim( (string) $video_url );

	if ( '' === $video_url ) {
		return '';
	}

	if ( preg_match( '#https?://[^/]+/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/(?:playlist\.m3u8|play_\d+p\.mp4|[^/]+\.m3u8|[^/]+\.mp4|preview\.webp|thumbnail[^/]*\.(?:jpg|jpeg|webp|png))#i', $video_url, $matches ) ) {
		return strtolower( $matches[1] );
	}

	return '';
}

/**
 * Check whether a URL uses Gumlet's canonical video.gumlet.io/{workspace}/{asset}/ path.
 *
 * @param string $video_url Video URL.
 * @return bool
 */
function dvply_is_gumlet_structured_asset_url( $video_url ) {
	return (bool) preg_match( '#https?://video\.gumlet\.io/([^/]+)/([^/]+)/#i', (string) $video_url );
}

/**
 * Build the canonical Gumlet source key from workspace and asset IDs.
 *
 * @param array{workspace_id:string,asset_id:string,oembed_url:string} $info Gumlet asset info.
 * @return string
 */
function dvply_get_gumlet_canonical_source_key( $info ) {
	if ( ! is_array( $info ) || empty( $info['asset_id'] ) ) {
		return '';
	}

	$asset_id = strtolower( (string) $info['asset_id'] );

	if ( ! empty( $info['workspace_id'] ) ) {
		return strtolower( (string) $info['workspace_id'] ) . ':' . $asset_id;
	}

	return $asset_id;
}

/**
 * Build a structured Gumlet thumbnail URL from workspace and asset IDs.
 *
 * @param string   $workspace_id Workspace ID.
 * @param string   $asset_id     Asset ID.
 * @param int|null $time         Optional frame offset in seconds.
 * @return string
 */
function dvply_build_gumlet_structured_thumbnail_url( $workspace_id, $asset_id, $time = null ) {
	$workspace_id = trim( (string) $workspace_id );
	$asset_id     = trim( (string) $asset_id );

	if ( '' === $workspace_id || '' === $asset_id ) {
		return '';
	}

	$url = 'https://video.gumlet.io/' . rawurlencode( $workspace_id ) . '/' . rawurlencode( $asset_id ) . '/thumbnail-1-0.png';

	if ( null !== $time && $time >= 0 ) {
		$url .= '?time=' . rawurlencode( (string) (int) $time );
	}

	return $url;
}

/**
 * Try to fill missing Gumlet workspace ID from an oEmbed thumbnail URL.
 *
 * @param array{workspace_id:string,asset_id:string,oembed_url:string} $info Gumlet asset info.
 * @return array{workspace_id:string,asset_id:string,oembed_url:string}
 */
function dvply_enrich_gumlet_asset_info( $info ) {
	if ( ! is_array( $info ) || '' !== $info['workspace_id'] || '' === $info['oembed_url'] ) {
		return $info;
	}

	$response = wp_remote_get(
		'https://api.gumlet.com/v1/oembed?url=' . rawurlencode( $info['oembed_url'] ),
		array(
			'timeout' => 12,
		)
	);

	if ( is_wp_error( $response ) ) {
		return $info;
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $body ) || empty( $body['thumbnail_url'] ) || ! is_string( $body['thumbnail_url'] ) ) {
		return $info;
	}

	if ( preg_match( '#https?://video\.gumlet\.io/([^/]+)/([^/]+)/#i', $body['thumbnail_url'], $matches ) ) {
		$info['workspace_id'] = $matches[1];

		if ( '' === $info['asset_id'] ) {
			$info['asset_id'] = $matches[2];
		}
	}

	return $info;
}

/**
 * Check whether a host belongs to Gumlet delivery (*.gumlet.io).
 *
 * @param string $host Hostname.
 * @return bool
 */
function dvply_is_gumlet_delivery_host( $host ) {
	return is_string( $host ) && '' !== $host && (bool) preg_match( '/(?:^|\.)gumlet\.io$/i', $host );
}

/**
 * Check whether a host belongs to Gumlet object storage.
 *
 * @param string $host Hostname.
 * @return bool
 */
function dvply_is_gumlet_storage_host( $host ) {
	return is_string( $host )
		&& '' !== $host
		&& false !== stripos( $host, 'gumlet' )
		&& false !== stripos( $host, 'digitaloceanspaces.com' );
}

/**
 * Build a stable Gumlet source key from a delivery or storage URL.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_gumlet_source_key_from_url( $video_url ) {
	$path = wp_parse_url( $video_url, PHP_URL_PATH );
	$path = is_string( $path ) ? trim( $path, '/' ) : '';

	if ( '' === $path ) {
		return md5( $video_url );
	}

	$basename = basename( $path );
	$basename = preg_replace( '/\.[^.]+$/', '', $basename );

	return strtolower( sanitize_file_name( (string) $basename ) );
}

/**
 * Extract Gumlet workspace and asset IDs from a video URL.
 *
 * @param string $video_url Video URL.
 * @return array{workspace_id:string,asset_id:string,oembed_url:string}
 */
function dvply_get_gumlet_asset_info( $video_url ) {
	$empty = array(
		'workspace_id' => '',
		'asset_id'     => '',
		'oembed_url'   => '',
	);

	$video_url = trim( (string) $video_url );

	if ( '' === $video_url ) {
		return $empty;
	}

	if ( preg_match( '#https?://video\.gumlet\.io/([^/]+)/([^/]+)/#i', $video_url, $matches ) ) {
		return array(
			'workspace_id' => $matches[1],
			'asset_id'     => $matches[2],
			'oembed_url'   => 'https://gumlet.tv/watch/' . $matches[2],
		);
	}

	if ( preg_match( '#https?://play\.gumlet\.io/embed/([^/?#]+)#i', $video_url, $matches ) ) {
		return array(
			'workspace_id' => '',
			'asset_id'     => $matches[1],
			'oembed_url'   => $video_url,
		);
	}

	if ( preg_match( '#https?://(?:www\.)?gumlet\.tv/watch/([^/?#]+)#i', $video_url, $matches ) ) {
		return array(
			'workspace_id' => '',
			'asset_id'     => $matches[1],
			'oembed_url'   => $video_url,
		);
	}

	$host = wp_parse_url( $video_url, PHP_URL_HOST );
	$host = is_string( $host ) ? $host : '';

	if ( dvply_is_gumlet_delivery_host( $host ) && ! dvply_is_gumlet_structured_asset_url( $video_url ) ) {
		$redirect_target = dvply_resolve_gumlet_redirect_target_url( $video_url );

		if ( '' !== $redirect_target && $redirect_target !== $video_url ) {
			$resolved_info = dvply_get_gumlet_asset_info( $redirect_target );

			if ( '' !== $resolved_info['asset_id'] ) {
				return $resolved_info;
			}
		}
	}

	if ( ( dvply_is_gumlet_delivery_host( $host ) || dvply_is_gumlet_storage_host( $host ) )
		&& ( dvply_is_direct_video_file( $video_url ) || dvply_is_hls_url( $video_url ) ) ) {
		return array(
			'workspace_id' => '',
			'asset_id'     => dvply_get_gumlet_source_key_from_url( $video_url ),
			'oembed_url'   => '',
		);
	}

	return $empty;
}

/**
 * Resolve a Gumlet redirect target URL (for example votf.gumlet.io → video.gumlet.io).
 *
 * @param string $url Video or thumbnail URL.
 * @return string
 */
function dvply_resolve_gumlet_redirect_target_url( $url ) {
	$url = trim( (string) $url );

	if ( '' === $url ) {
		return '';
	}

	$response = wp_remote_head(
		$url,
		array(
			'timeout'     => 12,
			'redirection' => 0,
		)
	);

	if ( is_wp_error( $response ) ) {
		return '';
	}

	$status = (int) wp_remote_retrieve_response_code( $response );

	if ( ! in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
		return '';
	}

	$location = wp_remote_retrieve_header( $response, 'location' );

	if ( ! is_string( $location ) || '' === $location ) {
		return '';
	}

	return esc_url_raw( $location );
}

/**
 * Check whether a response body starts with common image magic bytes.
 *
 * @param string $body Response body.
 * @return bool
 */
function dvply_response_body_looks_like_image( $body ) {
	$body = (string) $body;

	if ( strlen( $body ) < 12 ) {
		return false;
	}

	if ( 0 === strncmp( $body, "\x89PNG\r\n\x1a\n", 8 ) ) {
		return true;
	}

	if ( 0 === strncmp( $body, "\xFF\xD8\xFF", 3 ) ) {
		return true;
	}

	if ( 0 === strncmp( $body, 'RIFF', 4 ) && false !== strpos( substr( $body, 0, 16 ), 'WEBP' ) ) {
		return true;
	}

	return false;
}

/**
 * Check whether a URL points to a Gumlet video.
 *
 * @param string $video_url Video URL.
 * @return bool
 */
function dvply_is_gumlet_video_url( $video_url ) {
	return '' !== dvply_get_gumlet_asset_info( $video_url )['asset_id'];
}

/**
 * Build a Gumlet thumbnail URL using the ?thumbnail=true query pattern.
 *
 * @param string   $video_url Video URL.
 * @param int|null $time      Optional frame offset in seconds.
 * @return string
 */
function dvply_build_gumlet_thumbnail_query_url( $video_url, $time = null ) {
	$video_url = trim( (string) $video_url );

	if ( '' === $video_url || ! dvply_is_direct_video_file( $video_url ) || dvply_is_gumlet_structured_asset_url( $video_url ) ) {
		return '';
	}

	$parts = wp_parse_url( $video_url );

	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}

	$host = (string) $parts['host'];

	if ( ! dvply_is_gumlet_delivery_host( $host ) ) {
		return '';
	}

	$query = array();

	if ( ! empty( $parts['query'] ) ) {
		parse_str( (string) $parts['query'], $query );
	}

	unset( $query['thumbnail'], $query['time'] );
	$query['thumbnail'] = 'true';

	if ( null !== $time && $time >= 0 ) {
		$query['time'] = (string) (int) $time;
	}

	$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';

	return $parts['scheme'] . '://' . $parts['host'] . $path . '?' . http_build_query( $query );
}

/**
 * Resolve candidate Gumlet poster URLs for a video file URL.
 *
 * @param string $video_url Video URL.
 * @return string[]
 */
function dvply_get_gumlet_poster_candidate_urls( $video_url ) {
	$info       = dvply_enrich_gumlet_asset_info( dvply_get_gumlet_asset_info( $video_url ) );
	$candidates = array();

	if ( '' === $info['asset_id'] ) {
		return $candidates;
	}

	if ( '' !== $info['workspace_id'] ) {
		$candidates[] = dvply_build_gumlet_structured_thumbnail_url( $info['workspace_id'], $info['asset_id'] );
		$candidates[] = dvply_build_gumlet_structured_thumbnail_url( $info['workspace_id'], $info['asset_id'], 1 );
	}

	if ( '' !== $info['oembed_url'] ) {
		$response = wp_remote_get(
			'https://api.gumlet.com/v1/oembed?url=' . rawurlencode( $info['oembed_url'] ),
			array(
				'timeout' => 12,
			)
		);

		if ( ! is_wp_error( $response ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

			if ( is_array( $body ) && ! empty( $body['thumbnail_url'] ) && is_string( $body['thumbnail_url'] ) ) {
				$candidates[] = esc_url_raw( $body['thumbnail_url'] );
			}
		}
	}

	$thumbnail_query_url = dvply_build_gumlet_thumbnail_query_url( $video_url );

	if ( '' !== $thumbnail_query_url ) {
		$candidates[] = $thumbnail_query_url;
	}

	return array_values( array_unique( array_filter( $candidates ) ) );
}

/**
 * Verify a Gumlet thumbnail query URL with GET when HEAD is unreliable.
 *
 * @param string $url Candidate poster URL.
 * @return string
 */
function dvply_probe_gumlet_thumbnail_via_get( $url ) {
	$url = esc_url_raw( (string) $url );

	if ( '' === $url ) {
		return '';
	}

	$response = wp_remote_get(
		$url,
		array(
			'timeout'     => 12,
			'redirection' => 3,
			'headers'     => array(
				'Range' => 'bytes=0-4095',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return '';
	}

	$status = (int) wp_remote_retrieve_response_code( $response );

	if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
		$location = wp_remote_retrieve_header( $response, 'location' );

		if ( is_string( $location ) && '' !== $location ) {
			return dvply_probe_gumlet_thumbnail_via_get( esc_url_raw( $location ) );
		}

		return '';
	}

	if ( $status < 200 || $status >= 400 ) {
		return '';
	}

	$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );
	$body         = (string) wp_remote_retrieve_body( $response );
	$is_thumbnail = false !== stripos( $url, 'thumbnail=true' );

	if ( '' !== $content_type && false === stripos( $content_type, 'image/' ) && ! $is_thumbnail ) {
		return '';
	}

	if ( dvply_response_body_looks_like_image( $body ) ) {
		return $url;
	}

	if ( $is_thumbnail ) {
		$redirect_target = dvply_resolve_gumlet_redirect_target_url( $url );

		if ( '' !== $redirect_target && $redirect_target !== $url ) {
			return dvply_probe_gumlet_thumbnail_via_get( $redirect_target );
		}
	}

	return '';
}

/**
 * Resolve a Gumlet poster image URL from a video URL.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_gumlet_poster_url( $video_url ) {
	foreach ( dvply_get_gumlet_poster_candidate_urls( $video_url ) as $candidate_url ) {
		if ( dvply_remote_poster_image_is_usable( $candidate_url ) ) {
			return $candidate_url;
		}

		$probed_url = dvply_probe_gumlet_thumbnail_via_get( $candidate_url );

		if ( '' !== $probed_url ) {
			return $probed_url;
		}
	}

	return '';
}

/**
 * Build the Bunny Stream folder URL for a video file URL.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_bunny_stream_base_url( $video_url ) {
	$guid = dvply_get_bunny_stream_video_guid( $video_url );

	if ( '' === $guid ) {
		return '';
	}

	if ( ! preg_match( '#^(https?://[^/]+/)#i', $video_url, $matches ) ) {
		return '';
	}

	return trailingslashit( $matches[1] . $guid );
}

/**
 * Copy Bunny CDN query args (for example token auth) onto another URL.
 *
 * @param string $target_url Target URL.
 * @param string $source_url Source video URL.
 * @return string
 */
function dvply_append_bunny_url_query_args( $target_url, $source_url ) {
	$query = wp_parse_url( $source_url, PHP_URL_QUERY );

	if ( ! is_string( $query ) || '' === $query ) {
		return $target_url;
	}

	return $target_url . ( false === strpos( $target_url, '?' ) ? '?' : '&' ) . $query;
}

/**
 * Discover Bunny Stream poster filenames referenced near the video URL.
 *
 * @param string $video_url Video URL.
 * @param string $base_url  Bunny Stream folder URL.
 * @return string[]
 */
function dvply_discover_bunny_stream_poster_filenames( $video_url, $base_url ) {
	$filenames = array();
	$base_url  = trailingslashit( (string) $base_url );

	if ( '' === $base_url ) {
		return $filenames;
	}

	foreach ( array( 'metadata.json', 'info.json', 'config.json', 'video.json' ) as $meta_file ) {
		$meta_url  = dvply_append_bunny_url_query_args( $base_url . $meta_file, $video_url );
		$response  = wp_remote_get(
			$meta_url,
			array(
				'timeout' => 12,
			)
		);
		$body      = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
		$json      = json_decode( $body, true );
		$candidate = '';

		if ( is_array( $json ) ) {
			foreach ( array( 'thumbnailFileName', 'thumbnail', 'thumbnailUrl', 'thumbnail_url' ) as $key ) {
				if ( empty( $json[ $key ] ) || ! is_string( $json[ $key ] ) ) {
					continue;
				}

				$value = trim( $json[ $key ] );

				if ( preg_match( '#(?:thumbnail|preview)[^/?#]*\.(?:jpg|jpeg|webp|png)$#i', $value ) ) {
					$candidate = basename( wp_parse_url( $value, PHP_URL_PATH ) ?? $value );
					break;
				}
			}
		}

		if ( '' !== $candidate ) {
			$filenames[] = $candidate;
		}

		if ( preg_match_all( '#\b(thumbnail(?:_[a-zA-Z0-9-]+)?\.(?:jpg|jpeg|webp|png))\b#i', $body, $matches ) ) {
			$filenames = array_merge( $filenames, $matches[1] );
		}
	}

	if ( false !== stripos( $video_url, '.m3u8' ) ) {
		$playlist_url = dvply_append_bunny_url_query_args( $video_url, $video_url );
		$response     = wp_remote_get(
			$playlist_url,
			array(
				'timeout' => 12,
			)
		);
		$body         = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );

		if ( preg_match_all( '#\b(thumbnail(?:_[a-zA-Z0-9-]+)?\.(?:jpg|jpeg|webp|png))\b#i', $body, $matches ) ) {
			$filenames = array_merge( $filenames, $matches[1] );
		}
	}

	$index_url = dvply_append_bunny_url_query_args( $base_url, $video_url );
	$response  = wp_remote_get(
		$index_url,
		array(
			'timeout' => 12,
		)
	);
	$body      = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );

	if ( preg_match_all( '#\b(thumbnail(?:_[a-zA-Z0-9-]+)?\.(?:jpg|jpeg|webp|png))\b#i', $body, $matches ) ) {
		$filenames = array_merge( $filenames, $matches[1] );
	}

	$guid = dvply_get_bunny_stream_video_guid( $video_url );

	if ( '' !== $guid ) {
		$embed_urls = array(
			'https://iframe.mediadelivery.net/embed/' . rawurlencode( $guid ),
		);

		foreach ( $embed_urls as $embed_url ) {
			$response = wp_remote_get(
				$embed_url,
				array(
					'timeout' => 12,
				)
			);

			if ( is_wp_error( $response ) ) {
				continue;
			}

			$embed_body = (string) wp_remote_retrieve_body( $response );

			if ( preg_match_all( '#https?://[^"\']+/(' . preg_quote( $guid, '#' ) . '/thumbnail(?:_[a-zA-Z0-9-]+)?\.(?:jpg|jpeg|webp|png))#i', $embed_body, $matches ) ) {
				foreach ( $matches[1] as $relative_path ) {
					$filenames[] = basename( $relative_path );
				}
			}

			if ( preg_match( '#https?://[^"\']+/(' . preg_quote( $guid, '#' ) . '/thumbnail(?:_[a-zA-Z0-9-]+)?\.(?:jpg|jpeg|webp|png))#i', $embed_body, $match ) ) {
				$filenames[] = basename( $match[1] );
			}
		}
	}

	$filenames = array_values(
		array_unique(
			array_filter(
				array_map(
					static function ( $filename ) {
						$filename = basename( (string) $filename );

						return preg_match( '#^thumbnail(?:_[a-zA-Z0-9-]+)?\.(?:jpg|jpeg|webp|png)$#i', $filename ) ? $filename : '';
					},
					$filenames
				)
			)
		)
	);

	return $filenames;
}

/**
 * Resolve candidate Bunny Stream poster URLs for a video file URL.
 *
 * @param string $video_url Video URL.
 * @return string[]
 */
function dvply_get_bunny_stream_poster_candidate_urls( $video_url ) {
	$base_url = dvply_get_bunny_stream_base_url( $video_url );

	if ( '' === $base_url ) {
		return array();
	}

	$candidates = array();

	foreach ( dvply_discover_bunny_stream_poster_filenames( $video_url, $base_url ) as $filename ) {
		$candidates[] = dvply_append_bunny_url_query_args( $base_url . $filename, $video_url );
	}

	$standard_files = array(
		'thumbnail.jpg',
		'preview.webp',
		'thumbnail.webp',
	);

	for ( $index = 1; $index <= 5; $index++ ) {
		$standard_files[] = 'thumbnail_' . $index . '.jpg';
	}

	foreach ( $standard_files as $filename ) {
		$candidates[] = dvply_append_bunny_url_query_args( $base_url . $filename, $video_url );
	}

	return array_values( array_unique( $candidates ) );
}

/**
 * Resolve a Bunny Stream poster URL from a playlist or MP4 URL.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_bunny_stream_poster_url( $video_url ) {
	foreach ( dvply_get_bunny_stream_poster_candidate_urls( $video_url ) as $candidate_url ) {
		if ( dvply_remote_poster_image_is_usable( $candidate_url ) ) {
			return $candidate_url;
		}

		$probed_url = dvply_probe_bunny_stream_poster_via_get( $candidate_url );

		if ( '' !== $probed_url ) {
			return $probed_url;
		}
	}

	return '';
}

/**
 * Verify a Bunny poster URL with GET when HEAD is unreliable.
 *
 * @param string $url Candidate poster URL.
 * @return string
 */
function dvply_probe_bunny_stream_poster_via_get( $url ) {
	$url = esc_url_raw( (string) $url );

	if ( '' === $url ) {
		return '';
	}

	$response = wp_remote_get(
		$url,
		array(
			'timeout'     => 12,
			'redirection' => 3,
			'headers'     => array(
				'Range' => 'bytes=0-4095',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return '';
	}

	$status = (int) wp_remote_retrieve_response_code( $response );

	if ( $status < 200 || $status >= 400 ) {
		return '';
	}

	$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );

	if ( '' !== $content_type && false === stripos( $content_type, 'image/' ) ) {
		return '';
	}

	$body = (string) wp_remote_retrieve_body( $response );

	if ( strlen( $body ) < 1500 ) {
		return '';
	}

	return $url;
}

/**
 * Resolve a YouTube poster image URL from a watch or youtu.be link.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_youtube_poster_url( $video_url ) {
	$video_id = dvply_get_youtube_video_id( $video_url );

	if ( '' === $video_id ) {
		return '';
	}

	return 'https://img.youtube.com/vi/' . rawurlencode( $video_id ) . '/maxresdefault.jpg';
}

/**
 * Resolve candidate remote poster URLs for a YouTube video.
 *
 * @param string $video_id YouTube video ID.
 * @return string[]
 */
function dvply_get_youtube_poster_candidate_urls( $video_id ) {
	$video_id = trim( (string) $video_id );

	if ( '' === $video_id ) {
		return array();
	}

	$encoded = rawurlencode( $video_id );

	return array(
		'https://img.youtube.com/vi/' . $encoded . '/maxresdefault.jpg',
		'https://img.youtube.com/vi/' . $encoded . '/sddefault.jpg',
		'https://img.youtube.com/vi/' . $encoded . '/hqdefault.jpg',
	);
}

/**
 * Resolve a Vimeo poster image URL via oEmbed.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_vimeo_poster_url( $video_url ) {
	$video_url = trim( (string) $video_url );

	if ( '' === $video_url || '' === dvply_get_vimeo_video_id( $video_url ) ) {
		return '';
	}

	$response = wp_remote_get(
		'https://vimeo.com/api/oembed.json?url=' . rawurlencode( $video_url ),
		array(
			'timeout' => 12,
		)
	);

	if ( is_wp_error( $response ) ) {
		return '';
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $body ) || empty( $body['thumbnail_url'] ) || ! is_string( $body['thumbnail_url'] ) ) {
		return '';
	}

	return esc_url_raw( $body['thumbnail_url'] );
}

/**
 * Resolve a Livid poster image URL via oEmbed.
 *
 * @param string $video_url Video URL.
 * @return string
 */
function dvply_get_livid_poster_url( $video_url ) {
	$video_url = trim( (string) $video_url );
	$livid_id  = dvply_get_livid_video_id( $video_url );

	if ( '' === $livid_id ) {
		return '';
	}

	$oembed_url = 'https://livid.com/oembed?url=' . rawurlencode( 'https://livid.com/watch/' . $livid_id ) . '&format=json';

	$response = wp_remote_get(
		$oembed_url,
		array(
			'timeout' => 12,
		)
	);

	if ( is_wp_error( $response ) ) {
		return '';
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $body ) || empty( $body['thumbnail_url'] ) || ! is_string( $body['thumbnail_url'] ) ) {
		return '';
	}

	return esc_url_raw( $body['thumbnail_url'] );
}

/**
 * Resolve a remote poster URL for a supported platform video.
 *
 * @param string $video_url Video URL.
 * @return string|WP_Error
 */
function dvply_resolve_remote_video_poster_url( $video_url ) {
	$video_url = trim( (string) $video_url );

	if ( '' === $video_url ) {
		return new WP_Error(
			'dvply_no_video_url',
			__( 'No video URL is configured yet.', 'insight-video-player' )
		);
	}

	$youtube_id = dvply_get_youtube_video_id( $video_url );

	if ( '' !== $youtube_id ) {
		foreach ( dvply_get_youtube_poster_candidate_urls( $youtube_id ) as $candidate_url ) {
			if ( dvply_remote_poster_image_is_usable( $candidate_url ) ) {
				return $candidate_url;
			}
		}

		return new WP_Error(
			'dvply_no_poster',
			__( 'No YouTube poster image could be downloaded for this video.', 'insight-video-player' )
		);
	}

	if ( '' !== dvply_get_vimeo_video_id( $video_url ) ) {
		$poster_url = dvply_get_vimeo_poster_url( $video_url );

		if ( '' !== $poster_url && dvply_remote_poster_image_is_usable( $poster_url ) ) {
			return $poster_url;
		}

		return new WP_Error(
			'dvply_no_poster',
			__( 'No Vimeo poster image could be downloaded for this video.', 'insight-video-player' )
		);
	}

	if ( '' !== dvply_get_livid_video_id( $video_url ) ) {
		$poster_url = dvply_get_livid_poster_url( $video_url );

		if ( '' !== $poster_url && dvply_remote_poster_image_is_usable( $poster_url ) ) {
			return $poster_url;
		}

		return new WP_Error(
			'dvply_no_poster',
			__( 'No Livid poster image could be downloaded for this video.', 'insight-video-player' )
		);
	}

	if ( '' !== dvply_get_bunny_stream_video_guid( $video_url ) ) {
		$poster_url = dvply_get_bunny_stream_poster_url( $video_url );

		if ( '' !== $poster_url ) {
			return $poster_url;
		}

		return new WP_Error(
			'dvply_no_poster',
			__( 'No Bunny Stream poster image could be downloaded for this video.', 'insight-video-player' )
		);
	}

	if ( dvply_is_gumlet_video_url( $video_url ) ) {
		$poster_url = dvply_get_gumlet_poster_url( $video_url );

		if ( '' !== $poster_url && dvply_remote_poster_image_is_usable( $poster_url ) ) {
			return $poster_url;
		}

		return new WP_Error(
			'dvply_no_poster',
			__( 'No Gumlet poster image could be downloaded for this video.', 'insight-video-player' )
		);
	}

	return new WP_Error(
		'dvply_unsupported_video',
		__( 'Automatic posters are available for YouTube, Vimeo, Livid, Bunny Stream, and Gumlet videos.', 'insight-video-player' )
	);
}

/**
 * Check whether a remote image URL looks like a usable poster.
 *
 * @param string $url              Remote image URL.
 * @param bool   $return_wp_error  When true, return WP_Error instead of false.
 * @return bool|WP_Error
 */
function dvply_remote_poster_image_is_usable( $url, $return_wp_error = false ) {
	$url = esc_url_raw( (string) $url );

	if ( '' === $url ) {
		return $return_wp_error
			? new WP_Error( 'dvply_invalid_poster_url', __( 'Invalid poster URL.', 'insight-video-player' ) )
			: false;
	}

	$response = wp_remote_head(
		$url,
		array(
			'timeout'     => 12,
			'redirection' => 3,
		)
	);

	if ( is_wp_error( $response ) ) {
		return $return_wp_error ? $response : false;
	}

	$status = (int) wp_remote_retrieve_response_code( $response );

	if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
		$location = wp_remote_retrieve_header( $response, 'location' );

		if ( is_string( $location ) && '' !== $location ) {
			return dvply_remote_poster_image_is_usable( $location, $return_wp_error );
		}

		return $return_wp_error
			? new WP_Error( 'dvply_poster_unavailable', __( 'Poster image is unavailable.', 'insight-video-player' ) )
			: false;
	}

	if ( 405 === $status || 403 === $status ) {
		return dvply_probe_bunny_stream_poster_via_get( $url ) ? true : ( $return_wp_error ? new WP_Error( 'dvply_poster_unavailable', __( 'Poster image is unavailable.', 'insight-video-player' ) ) : false );
	}

	if ( $status < 200 || $status >= 300 ) {
		return $return_wp_error
			? new WP_Error( 'dvply_poster_unavailable', __( 'Poster image is unavailable.', 'insight-video-player' ) )
			: false;
	}

	$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );

	if ( '' !== $content_type && false === stripos( $content_type, 'image/' ) ) {
		if ( false === stripos( $url, 'thumbnail=true' ) ) {
			return $return_wp_error
				? new WP_Error( 'dvply_poster_not_image', __( 'The remote file is not an image.', 'insight-video-player' ) )
				: false;
		}

		return dvply_probe_gumlet_thumbnail_via_get( $url ) ? true : ( $return_wp_error ? new WP_Error( 'dvply_poster_not_image', __( 'The remote file is not an image.', 'insight-video-player' ) ) : false );
	}

	$content_length = (int) wp_remote_retrieve_header( $response, 'content-length' );

	if ( $content_length > 0 && $content_length < 1500 ) {
		return $return_wp_error
			? new WP_Error( 'dvply_poster_too_small', __( 'Poster image is too small to use.', 'insight-video-player' ) )
			: false;
	}

	return true;
}

function dvply_get_poster_attachment_map() {
	$map = get_option( 'dvply_poster_attachment_map', null );

	if ( null === $map ) {
		$legacy = get_option( 'dvb_poster_attachment_map', array() );
		$map    = is_array( $legacy ) ? $legacy : array();

		if ( ! empty( $map ) ) {
			update_option( 'dvply_poster_attachment_map', $map, false );
		}
	}

	return is_array( $map ) ? $map : array();
}

/**
 * Find an existing poster attachment imported for a platform video.
 *
 * @param string $source_key Stable source key.
 * @return int Attachment ID or 0.
 */
function dvply_find_existing_video_poster_attachment( $source_key ) {
	$source_key = trim( (string) $source_key );

	if ( '' === $source_key ) {
		return 0;
	}

	$map = dvply_get_poster_attachment_map();

	if ( ! is_array( $map ) || empty( $map[ $source_key ] ) ) {
		return 0;
	}

	$attachment_id = (int) $map[ $source_key ];
	$url           = $attachment_id > 0 ? wp_get_attachment_url( $attachment_id ) : '';

	if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) || ! is_string( $url ) || '' === $url ) {
		unset( $map[ $source_key ] );
		update_option( 'dvply_poster_attachment_map', $map, false );

		return 0;
	}

	return $attachment_id;
}

/**
 * Download a remote poster image into the Media Library.
 *
 * @param string $video_url Video URL.
 * @param int    $post_id   Parent post ID.
 * @return array<string, mixed>|WP_Error
 */
function dvply_fetch_and_store_video_poster( $video_url, $post_id ) {
	$post_id = absint( $post_id );

	if ( $post_id <= 0 ) {
		return new WP_Error(
			'dvply_invalid_post',
			__( 'A valid post ID is required.', 'insight-video-player' )
		);
	}

	if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to import poster images.', 'insight-video-player' ),
			array( 'status' => 403 )
		);
	}

	$source_key = dvply_get_video_poster_source_key( $video_url );

	if ( '' === $source_key ) {
		return dvply_resolve_remote_video_poster_url( $video_url );
	}

	$existing_attachment_id = dvply_find_existing_video_poster_attachment( $source_key );

	if ( $existing_attachment_id > 0 ) {
		$existing_url = wp_get_attachment_url( $existing_attachment_id );

		if ( is_string( $existing_url ) && '' !== $existing_url ) {
			return array(
				'success'       => true,
				'reused'        => true,
				'attachment_id' => $existing_attachment_id,
				'url'           => $existing_url,
				'filename'      => basename( (string) get_attached_file( $existing_attachment_id ) ),
				'edit_url'      => get_edit_post_link( $existing_attachment_id, 'raw' ),
				'message'       => __( 'Poster already exists in the Media Library.', 'insight-video-player' ),
			);
		}
	}

	$remote_url = dvply_resolve_remote_video_poster_url( $video_url );

	if ( is_wp_error( $remote_url ) ) {
		return $remote_url;
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$tmp_file = download_url( $remote_url, 30 );

	if ( is_wp_error( $tmp_file ) ) {
		return new WP_Error(
			'dvply_poster_download_failed',
			__( 'Could not download the poster image.', 'insight-video-player' ),
			array( 'status' => 502 )
		);
	}

	$filename = dvply_build_video_poster_filename( $video_url, $remote_url );
	$file     = array(
		'name'     => $filename,
		'tmp_name' => $tmp_file,
	);

	$attachment_id = media_handle_sideload( $file, $post_id );

	if ( is_wp_error( $attachment_id ) ) {
		wp_delete_file( $tmp_file );

		return $attachment_id;
	}

	update_post_meta( $attachment_id, '_dvply_poster_source_key', $source_key );
	update_post_meta( $attachment_id, '_dvply_poster_source_video_url', esc_url_raw( $video_url ) );

	$poster_map = dvply_get_poster_attachment_map();

	if ( ! is_array( $poster_map ) ) {
		$poster_map = array();
	}

	$poster_map[ $source_key ] = (int) $attachment_id;
	update_option( 'dvply_poster_attachment_map', $poster_map, false );

	$attachment_url = wp_get_attachment_url( $attachment_id );

	return array(
		'success'       => true,
		'reused'        => false,
		'attachment_id' => (int) $attachment_id,
		'url'           => is_string( $attachment_url ) ? $attachment_url : '',
		'filename'      => basename( (string) get_attached_file( $attachment_id ) ),
		'edit_url'      => get_edit_post_link( $attachment_id, 'raw' ),
		'message'       => __( 'Poster saved to the Media Library.', 'insight-video-player' ),
	);
}

/**
 * @param string $video_url  Video URL.
 * @param string $remote_url Remote poster URL.
 * @return string
 */
function dvply_build_video_poster_filename( $video_url, $remote_url ) {
	$extension = pathinfo( wp_parse_url( $remote_url, PHP_URL_PATH ) ?? '', PATHINFO_EXTENSION );
	$extension = strtolower( (string) $extension );

	if ( ! in_array( $extension, array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ) {
		$extension = 'jpg';
	}

	$youtube_id = dvply_get_youtube_video_id( $video_url );

	if ( '' !== $youtube_id ) {
		return 'dvb-poster-youtube-' . sanitize_file_name( $youtube_id ) . '.' . $extension;
	}

	$vimeo_id = dvply_get_vimeo_video_id( $video_url );

	if ( '' !== $vimeo_id ) {
		return 'dvb-poster-vimeo-' . sanitize_file_name( $vimeo_id ) . '.' . $extension;
	}

	$bunny_guid = dvply_get_bunny_stream_video_guid( $video_url );

	if ( '' !== $bunny_guid ) {
		$remote_name = basename( (string) wp_parse_url( $remote_url, PHP_URL_PATH ) );

		if ( is_string( $remote_name ) && '' !== $remote_name ) {
			$remote_name = preg_replace( '/\.[^.]+$/', '', $remote_name );
			return 'dvb-poster-bunny-' . sanitize_file_name( $bunny_guid ) . '-' . sanitize_file_name( $remote_name ) . '.' . $extension;
		}

		return 'dvb-poster-bunny-' . sanitize_file_name( $bunny_guid ) . '.' . $extension;
	}

	$gumlet_key = dvply_get_gumlet_canonical_source_key( dvply_get_gumlet_asset_info( $video_url ) );

	if ( '' !== $gumlet_key ) {
		return 'dvb-poster-gumlet-' . sanitize_file_name( $gumlet_key ) . '.' . $extension;
	}

	return 'dvb-poster-' . wp_generate_password( 8, false, false ) . '.' . $extension;
}



/**
 * Build dynamic video output from block config.
 *
 * @param array         $config        Block settings.
 * @param array         $block         Parsed block.
 * @param WP_Block|null $instance      Block instance.
 * @param string        $wrapper_class Wrapper CSS class.
 * @return string|null Markup or null when no dynamic video key is set.
 */
function dvply_build_dynamic_output( $config, $block, $instance, $wrapper_class ) {
	if ( ! dvply_is_video_source_configured( $config ) ) {
		return null;
	}

	static $depth = 0;

	if ( $depth > 0 ) {
		return null;
	}

	++$depth;

	$post_id          = dvply_get_context_post_id( $block, $instance );
	$video_url        = dvply_resolve_video_url( $config, $post_id );
	$poster_url       = dvply_resolve_poster_url( $config, $post_id );
	$video_source     = isset( $config['videoSource'] ) ? $config['videoSource'] : 'field';
	$missing_source   = 'url' === $video_source ? 'url' : 'field';
	$missing_meta_key = ! empty( $config['video'] ) ? $config['video'] : '';

	if ( ! $video_url ) {
		--$depth;

		if ( current_user_can( 'edit_posts' ) ) {
			return dvply_build_missing_video_message( $missing_meta_key, $post_id, $missing_source );
		}

		return '';
	}

	dvply_enqueue_frontend_assets_when_needed();

	$accessible_about   = isset( $config['accessibleAbout'] ) ? $config['accessibleAbout'] : '';
	$schema_post_id     = dvply_resolve_schema_post_id( $post_id );
	$accessible_label   = dvply_resolve_accessible_label( $accessible_about, $schema_post_id );
	$autoplay           = ! isset( $config['autoplay'] ) || (bool) $config['autoplay'];
	$use_hls_js         = ! empty( $config['useHlsJs'] );
	$embed_markup       = dvply_build_embed_markup( $video_url, $config['popupWidth'], '', $accessible_label, $autoplay );
	$markup             = dvply_build_video_player( $video_url, $poster_url, $embed_markup, $config, $accessible_label, isset( $config['playIconColor'] ) ? $config['playIconColor'] : '', $autoplay, $use_hls_js );
	$schema             = '';

	--$depth;

	if ( '' === $markup ) {
		if ( current_user_can( 'edit_posts' ) ) {
			return dvply_build_missing_video_message( $missing_meta_key, $post_id, $missing_source );
		}

		return '';
	}

	$figure_label = $accessible_label ? ' aria-label="' . esc_attr( $accessible_label ) . '"' : '';
	$data_attrs   = '';

	if ( 'url' === $video_source ) {
		$data_attrs .= ' data-dvb-video-url="' . esc_attr( $config['videoUrl'] ) . '"';
	} elseif ( ! empty( $config['video'] ) ) {
		$data_attrs .= ' data-dvb-video-key="' . esc_attr( $config['video'] ) . '"';
	}

	$poster_source = isset( $config['posterSource'] ) ? $config['posterSource'] : 'field';

	if ( dvply_poster_source_uses_url( $poster_source ) && ! empty( $config['posterUrl'] ) ) {
		$data_attrs .= ' data-dvb-poster-url="' . esc_attr( $config['posterUrl'] ) . '"';
	} elseif ( 'field' === $poster_source && ! empty( $config['poster'] ) ) {
		$data_attrs .= ' data-dvb-poster-key="' . esc_attr( $config['poster'] ) . '"';
	}

	$source_class = 'url' === $video_source ? 'dvb-from-url' : 'dvb-from-meta';
	$figure_class = $wrapper_class . ' ' . $source_class;

	return sprintf(
		'<figure class="%1$s" role="group"%2$s%3$s>%4$s%5$s</figure>',
		esc_attr( $figure_class ),
		$figure_label,
		$data_attrs,
		$markup,
		$schema
	);
}

/**
 * Replace core/video block output with dynamic video markup.
 *
 * @param string        $block_content Rendered block HTML.
 * @param array         $block         Parsed block.
 * @param WP_Block|null $instance      Block instance.
 * @return string
 */
function dvply_render_video_from_meta( $block_content, $block, $instance = null ) {
	$output = dvply_build_dynamic_output(
		dvply_get_video_block_config( $block ),
		$block,
		$instance,
		'wp-block-video'
	);

	if ( null === $output ) {
		return is_string( $block_content ) ? $block_content : '';
	}

	return $output;
}
add_filter( 'render_block_core/video', 'dvply_render_video_from_meta', 10, 3 );

/**
 * Legacy support: Custom HTML blocks with stored field keys.
 *
 * @param string        $block_content Rendered block HTML.
 * @param array         $block         Parsed block.
 * @param WP_Block|null $instance      Block instance.
 * @return string
 */
function dvply_render_html_from_meta( $block_content, $block, $instance = null ) {
	$output = dvply_build_dynamic_output(
		dvply_get_html_block_config( $block, $block_content ),
		$block,
		$instance,
		'wp-block-html'
	);

	if ( null === $output ) {
		return is_string( $block_content ) ? $block_content : '';
	}

	return $output;
}
add_filter( 'render_block_core/html', 'dvply_render_html_from_meta', 10, 3 );

/**
 * Register dynamic video attributes on core/video.
 *
 * @param array  $args       Block type arguments.
 * @param string $block_name Block name.
 * @return array
 */
function dvply_register_video_block_attributes( $args, $block_name ) {
	if ( 'core/video' !== $block_name ) {
		return $args;
	}

	if ( ! isset( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
		$args['attributes'] = array();
	}

	$args['attributes']['dvbVideoSource'] = array(
		'type'    => 'string',
		'default' => 'url',
	);

	$args['attributes']['dvbVideoKey'] = array(
		'type'    => 'string',
		'default' => '',
	);

	$args['attributes']['dvbVideoUrl'] = array(
		'type'    => 'string',
		'default' => '',
	);

	$args['attributes']['dvbPosterSource'] = array(
		'type'    => 'string',
		'default' => 'default',
	);

	$args['attributes']['dvbPosterKey'] = array(
		'type'    => 'string',
		'default' => '',
	);

	$args['attributes']['dvbPosterUrl'] = array(
		'type'    => 'string',
		'default' => '',
	);

	$args['attributes']['dvbPopupWidth'] = array(
		'type'    => 'number',
		'default' => DVPLY_DEFAULT_POPUP_WIDTH,
	);

	$args['attributes']['dvbPopupWidthTablet'] = array(
		'type'    => 'string',
		'default' => 'inherit',
	);

	$args['attributes']['dvbPopupWidthMobile'] = array(
		'type'    => 'string',
		'default' => 'inherit',
	);

	$args['attributes']['dvbPopupWidthTabletUnit'] = array(
		'type'    => 'string',
		'default' => '%',
	);

	$args['attributes']['dvbPopupWidthMobileUnit'] = array(
		'type'    => 'string',
		'default' => '%',
	);

	$args['attributes']['dvbAccessibleAbout'] = array(
		'type'    => 'string',
		'default' => '',
	);

	$args['attributes']['dvbSchemaDescription'] = array(
		'type'    => 'string',
		'default' => '',
	);

	$args['attributes']['dvbPlayIconColor'] = array(
		'type'    => 'string',
		'default' => DVPLY_DEFAULT_PLAY_ICON_COLOR,
	);

	$args['attributes']['dvbConvertHlsToMp4'] = array(
		'type'    => 'boolean',
		'default' => false,
	);

	$args['attributes']['dvbUseHlsJs'] = array(
		'type'    => 'boolean',
		'default' => false,
	);

	$args['attributes']['dvbAutoplay'] = array(
		'type'    => 'boolean',
		'default' => true,
	);

	$args['attributes']['dvbPosterAspectRatio'] = array(
		'type'    => 'string',
		'default' => '16-9',
	);

	$args['attributes']['dvbPosterBorderRadius'] = array(
		'type'    => 'number',
		'default' => 0,
	);

	$args['attributes']['dvbPosterLogoUrl'] = array(
		'type'    => 'string',
		'default' => '',
	);

	$args['attributes']['dvbPosterLogoMaxWidth'] = array(
		'type'    => 'number',
		'default' => 80,
	);

	$args['attributes']['dvbPosterLogoPosition'] = array(
		'type'    => 'string',
		'default' => 'top-left',
	);

	$args['attributes']['dvbOpenWithClass'] = array(
		'type'    => 'boolean',
		'default' => false,
	);

	$args['attributes']['dvbTriggerClass'] = array(
		'type'    => 'string',
		'default' => '',
	);

	$args['attributes']['dvbAccessibleLabel'] = array(
		'type'    => 'string',
		'default' => '',
	);

	return $args;
}
add_filter( 'register_block_type_args', 'dvply_register_video_block_attributes', 10, 2 );

/**
 * Ensure inserter search keywords are registered for the Insight Video Player.
 *
 * @param array  $args       Block type arguments.
 * @param string $block_name Block name.
 * @return array
 */
function dvply_register_player_block_keywords( $args, $block_name ) {
	if ( 'dynamic-video-block/player' !== $block_name ) {
		return $args;
	}

	$args['keywords'] = array_values(
		array_unique(
			array_merge(
				isset( $args['keywords'] ) && is_array( $args['keywords'] ) ? $args['keywords'] : array(),
				array(
					'video',
					'videos',
					'custom',
					'dynamic',
					'mp4',
					'webm',
					'embed',
					'movie',
					'film',
					'acf',
					'bunny',
					'url',
					'media',
				)
			)
		)
	);

	return $args;
}
add_filter( 'register_block_type_args', 'dvply_register_player_block_keywords', 20, 2 );

/**
 * Ensure block.json metadata includes searchable video keywords.
 *
 * @param array $metadata Block metadata.
 * @return array
 */
function dvply_filter_player_block_metadata( $metadata ) {
	if ( ! is_array( $metadata ) || ( $metadata['name'] ?? '' ) !== 'dynamic-video-block/player' ) {
		return $metadata;
	}

	$metadata['keywords'] = array_values(
		array_unique(
			array_merge(
				isset( $metadata['keywords'] ) && is_array( $metadata['keywords'] ) ? $metadata['keywords'] : array(),
				array( 'video', 'videos', 'mp4', 'embed', 'movie', 'film', 'url', 'media' )
			)
		)
	);

	return $metadata;
}
add_filter( 'block_type_metadata', 'dvply_filter_player_block_metadata', 20 );

/**
 * Register the standalone Insight Video Player.
 */
function dvply_register_blocks() {
	wp_register_style(
		'dynamic-video-block-editor',
		DVPLY_PLUGIN_URL . 'assets/editor.css',
		array(),
		DVPLY_VERSION
	);

	wp_register_script(
		'dynamic-video-block-player-editor',
		DVPLY_PLUGIN_URL . 'assets/block-editor.js',
		array(
			'wp-blocks',
			'wp-element',
			'wp-components',
			'wp-block-editor',
			'wp-i18n',
			'wp-data',
			'wp-hooks',
			'wp-api-fetch',
		),
		DVPLY_VERSION,
		true
	);

	register_block_type( DVPLY_PLUGIN_DIR . 'blocks/dynamic-video' );
}
add_action( 'init', 'dvply_register_blocks' );

/**
 * Register oEmbed providers that WordPress may not know yet.
 *
 * @return void
 */
function dvply_register_oembed_providers() {
	if ( ! function_exists( 'wp_oembed_add_provider' ) ) {
		return;
	}

	wp_oembed_add_provider(
		'#https?://(?:www\.)?livid\.com/watch/.*#i',
		'https://livid.com/oembed',
		true
	);
}
add_action( 'init', 'dvply_register_oembed_providers' );

/**
 * REST API: fetch a remote video poster into the Media Library.
 */
function dvply_register_rest_routes() {
	register_rest_route(
		'dynamic-video-block/v1',
		'/fetch-video-poster',
		array(
			'methods'             => 'POST',
			'callback'            => 'dvply_rest_fetch_video_poster',
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'post_id'   => array(
					'required'          => true,
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
				),
				'video_url' => array(
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'esc_url_raw',
					'default'           => '',
				),
				'field_key' => array(
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'default'           => '',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'dvply_register_rest_routes' );

/**
 * Download a YouTube or Vimeo poster into the Media Library for editor use.
 *
 * @param WP_REST_Request $request Request object.
 * @return WP_REST_Response|WP_Error
 */
function dvply_rest_fetch_video_poster( $request ) {
	$post_id   = (int) $request->get_param( 'post_id' );
	$video_url = trim( (string) $request->get_param( 'video_url' ) );

	if ( $post_id <= 0 ) {
		return new WP_Error(
			'dvply_invalid_post',
			__( 'A valid post ID is required.', 'insight-video-player' ),
			array( 'status' => 400 )
		);
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to import poster images for this post.', 'insight-video-player' ),
			array( 'status' => 403 )
		);
	}

	if ( '' === $video_url ) {
		return new WP_Error(
			'dvply_no_video_url',
			__( 'Configure a video URL before fetching a poster.', 'insight-video-player' ),
			array( 'status' => 400 )
		);
	}

	$result = dvply_fetch_and_store_video_poster( $video_url, $post_id );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	return rest_ensure_response( $result );
}

/**
 * Enqueue block editor assets.
 */
function dvply_enqueue_block_editor_assets() {
	wp_enqueue_style(
		'dynamic-video-block-editor',
		DVPLY_PLUGIN_URL . 'assets/editor.css',
		array(),
		DVPLY_VERSION
	);

	wp_enqueue_script(
		'dynamic-video-block-editor',
		DVPLY_PLUGIN_URL . 'assets/editor.js',
		array(
			'wp-blocks',
			'wp-dom-ready',
			'wp-element',
			'wp-components',
			'wp-block-editor',
			'wp-compose',
			'wp-i18n',
			'wp-hooks',
			'wp-data',
			'wp-api-fetch',
		),
		DVPLY_VERSION,
		true
	);

	if ( ! wp_script_is( 'dynamic-video-block-player-editor', 'registered' ) ) {
		wp_register_script(
			'dynamic-video-block-player-editor',
			DVPLY_PLUGIN_URL . 'assets/block-editor.js',
			array(
				'wp-blocks',
				'wp-element',
				'wp-components',
				'wp-block-editor',
				'wp-i18n',
				'wp-data',
				'wp-hooks',
				'wp-api-fetch',
			),
			DVPLY_VERSION,
			true
		);
	}

	wp_enqueue_script( 'dynamic-video-block-player-editor' );
}
add_action( 'enqueue_block_editor_assets', 'dvply_enqueue_block_editor_assets' );

/**
 * Register front-end handles. Registration does not print the files.
 *
 * @return void
 */
function dvply_register_frontend_assets() {
	if ( wp_style_is( 'dynamic-video-block', 'registered' ) && wp_script_is( 'dynamic-video-block', 'registered' ) ) {
		return;
	}

	wp_register_style(
		'dynamic-video-block',
		DVPLY_PLUGIN_URL . 'assets/frontend.css',
		array(),
		DVPLY_VERSION
	);

	wp_register_script(
		'dynamic-video-block',
		DVPLY_PLUGIN_URL . 'assets/frontend.js',
		array(),
		DVPLY_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', 'dvply_register_frontend_assets', 5 );

/**
 * Print the player stylesheet and script.
 *
 * @return void
 */
function dvply_enqueue_player_assets() {
	dvply_register_frontend_assets();
	wp_enqueue_style( 'dynamic-video-block' );
	wp_enqueue_script( 'dynamic-video-block' );
}

/**
 * Enqueue early only when the queried post contains the player block.
 * Widgets, templates, and other renders enqueue from the render callback.
 *
 * @return void
 */
function dvply_enqueue_frontend_assets() {
	if ( is_admin() ) {
		return;
	}

	$post = get_queried_object();

	if ( ! $post instanceof WP_Post || ! has_block( 'dynamic-video-block/player', $post ) ) {
		return;
	}

	dvply_enqueue_player_assets();
}
add_action( 'wp_enqueue_scripts', 'dvply_enqueue_frontend_assets', 20 );

/**
 * Enqueue when a player is actually rendered, including outside post content.
 *
 * @return void
 */
function dvply_enqueue_frontend_assets_when_needed() {
	if ( is_admin() ) {
		return;
	}

	dvply_enqueue_player_assets();
}

/**
 * Mark the player script so WP Compress Delay JS does not defer it.
 *
 * @param string $tag    Script tag HTML.
 * @param string $handle Script handle.
 * @param string $src    Script URL.
 * @return string
 */
function dvply_script_loader_tag( $tag, $handle, $src ) {
	if ( 'dynamic-video-block' !== $handle ) {
		return $tag;
	}

	// Keep a valid JavaScript MIME type so browsers execute the file on all sites.
	// WP Compress and similar plugins can still skip defer/delay via data attributes.
	if ( false === stripos( $tag, 'type=' ) ) {
		$tag = preg_replace( '/^(\s*<script\s)/i', '$1type="text/javascript" ', $tag, 1 );
	}

	if ( false === stripos( $tag, 'data-wpc-nd' ) ) {
		$tag = preg_replace( '/^(\s*<script\s)/i', '$1data-wpc-nd="" data-no-defer="1" data-cfasync="false" ', $tag, 1 );
	}

	return $tag;
}
add_filter( 'script_loader_tag', 'dvply_script_loader_tag', 10, 3 );

/**
 * Keep player CSS out of delayed/critical-only bundles when possible.
 *
 * @param string $html   Link tag HTML.
 * @param string $handle Style handle.
 * @param string $href   Style URL.
 * @return string
 */
function dvply_style_loader_tag( $html, $handle, $href ) {
	if ( 'dynamic-video-block' !== $handle ) {
		return $html;
	}

	if ( false === stripos( $html, 'data-wpc-nd' ) ) {
		$html = preg_replace( '/^(\s*<link\s)/i', '$1data-wpc-nd="" data-no-defer="1" ', $html, 1 );
	}

	return $html;
}
add_filter( 'style_loader_tag', 'dvply_style_loader_tag', 10, 3 );
