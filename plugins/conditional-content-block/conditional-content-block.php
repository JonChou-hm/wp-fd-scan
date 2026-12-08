<?php
/**
 * Plugin Name: Conditional Content Block - AI Citation Optimizer
 * Description: Smart content visibility plus AI citation optimization for WordPress with Quick Answer, FAQ, and on-demand content analysis.
 * Version: 2.0.1
 * Author: Mainul Kabir Aion
 * Author URI: https://mkaion.com
 * License: GPL2
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: conditional-content-block
 * Domain Path: /languages
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MKAION_CCB_VERSION', '2.0.1' );
define( 'MKAION_CCB_PLUGIN_FILE', __FILE__ );
define( 'MKAION_CCB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MKAION_CCB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once MKAION_CCB_PLUGIN_DIR . 'includes/content-parser.php';
require_once MKAION_CCB_PLUGIN_DIR . 'includes/scoring-engine.php';
require_once MKAION_CCB_PLUGIN_DIR . 'ai/ai-provider-interface.php';
require_once MKAION_CCB_PLUGIN_DIR . 'ai/core-connector-provider.php';
require_once MKAION_CCB_PLUGIN_DIR . 'ai/openai-provider.php';
require_once MKAION_CCB_PLUGIN_DIR . 'ai/anthropic-provider.php';
require_once MKAION_CCB_PLUGIN_DIR . 'ai/gemini-provider.php';
require_once MKAION_CCB_PLUGIN_DIR . 'admin/settings-page.php';
require_once MKAION_CCB_PLUGIN_DIR . 'includes/ajax-handlers.php';

/**
 * Load plugin translations.
 */
function mkaion_ccb_load_textdomain() {
	load_plugin_textdomain( 'conditional-content-block', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'mkaion_ccb_load_textdomain' );

/**
 * Set activation redirect flag.
 */
function mkaion_ccb_on_activate() {
	add_option( 'mkaion_ccb_do_activation_redirect', 1 );
}
register_activation_hook( __FILE__, 'mkaion_ccb_on_activate' );

/**
 * Redirect to settings page after activation.
 */
function mkaion_ccb_maybe_redirect_to_settings() {
	if ( ! get_option( 'mkaion_ccb_do_activation_redirect' ) ) {
		return;
	}

	delete_option( 'mkaion_ccb_do_activation_redirect' );

	if ( wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	wp_safe_redirect( admin_url( 'options-general.php?page=conditional-content-block' ) );
	exit;
}
add_action( 'admin_init', 'mkaion_ccb_maybe_redirect_to_settings' );

/**
 * Return plugin settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function mkaion_ccb_get_settings() {
	$defaults = array(
		'ai_source'   => 'auto',
		'ai_provider' => '',
		'api_key'     => '',
		'model_name'  => '',
		'temperature' => 0.2,
		'max_tokens'  => 800,
	);

	$settings = get_option( 'mkaion_ccb_settings', array() );

	return wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
}

/**
 * Return provider-specific model presets.
 *
 * @return array<string, array<string, string>>
 */
function mkaion_ccb_get_provider_model_options() {
	return array(
		'openai'    => array(
			'gpt-4o-mini' => __( 'gpt-4o-mini', 'conditional-content-block' ),
			'gpt-4.1-mini' => __( 'gpt-4.1-mini', 'conditional-content-block' ),
			'gpt-4.1'    => __( 'gpt-4.1', 'conditional-content-block' ),
		),
		'gemini'    => array(
			'gemini-2.5-flash' => __( 'gemini-2.5-flash', 'conditional-content-block' ),
			'gemini-2.5-pro' => __( 'gemini-2.5-pro', 'conditional-content-block' ),
		),
		'anthropic' => array(
			'claude-3-5-sonnet-latest' => __( 'claude-3-5-sonnet-latest', 'conditional-content-block' ),
			'claude-3-7-sonnet-latest' => __( 'claude-3-7-sonnet-latest', 'conditional-content-block' ),
			'claude-3-5-haiku-latest'  => __( 'claude-3-5-haiku-latest', 'conditional-content-block' ),
		),
	);
}

/**
 * Return a safe default model for a provider.
 *
 * @param string $provider Provider slug.
 * @return string
 */
function mkaion_ccb_get_default_model_for_provider( $provider ) {
	$defaults = array(
		'openai'    => 'gpt-4o-mini',
		'gemini'    => 'gemini-2.5-flash',
		'anthropic' => 'claude-3-5-sonnet-latest',
	);

	return isset( $defaults[ $provider ] ) ? $defaults[ $provider ] : '';
}

/**
 * Register legacy conditional block and new AI blocks.
 */
function mkaion_ccb_init() {
	$roles    = array();
	$wp_roles = wp_roles();

	if ( $wp_roles && ! empty( $wp_roles->roles ) ) {
		foreach ( $wp_roles->roles as $role_key => $role ) {
			$roles[] = array(
				'value' => $role_key,
				'label' => $role['name'],
			);
		}
	}

	wp_register_script(
		'mkaion-ccb-editor-script',
		MKAION_CCB_PLUGIN_URL . 'block.js',
		array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-date', 'wp-i18n' ),
		filemtime( MKAION_CCB_PLUGIN_DIR . 'block.js' ),
		true
	);

	wp_localize_script(
		'mkaion-ccb-editor-script',
		'conditionalContentBlock',
		array(
			'roles'      => $roles,
			'timezone'   => wp_timezone_string(),
			'locale'     => get_locale(),
			'dateFormat' => get_option( 'date_format' ),
			'timeFormat' => get_option( 'time_format' ),
		)
	);

	wp_register_script(
		'mkaion-ccb-quick-answer-script',
		MKAION_CCB_PLUGIN_URL . 'blocks/quick-answer-block/index.js',
		array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-data' ),
		filemtime( MKAION_CCB_PLUGIN_DIR . 'blocks/quick-answer-block/index.js' ),
		true
	);

	wp_register_script(
		'mkaion-ccb-faq-script',
		MKAION_CCB_PLUGIN_URL . 'blocks/faq-block/index.js',
		array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-data' ),
		filemtime( MKAION_CCB_PLUGIN_DIR . 'blocks/faq-block/index.js' ),
		true
	);

	register_block_type(
		'conditional-content-block/main',
		array(
			'editor_script'   => 'mkaion-ccb-editor-script',
			'render_callback' => 'mkaion_ccb_render_conditional_block',
			'attributes'      => array(
				'visibility'     => array(
					'type'    => 'string',
					'default' => 'all',
				),
				'fallbackText'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'roles'          => array(
					'type'    => 'array',
					'default' => array(),
				),
				'deviceTypes'    => array(
					'type'    => 'array',
					'default' => array(),
				),
				'startDateTime'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'endDateTime'    => array(
					'type'    => 'string',
					'default' => '',
				),
				'enableSchedule' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			),
		)
	);

	register_block_type(
		'conditional-content-block/ai-quick-answer',
		array(
			'editor_script' => 'mkaion-ccb-quick-answer-script',
			'style'         => 'mkaion-ccb-styles',
			'attributes'    => array(
				'question' => array(
					'type'    => 'string',
					'default' => '',
				),
				'answer'   => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		)
	);

	register_block_type(
		'conditional-content-block/ai-faq',
		array(
			'editor_script' => 'mkaion-ccb-faq-script',
			'style'         => 'mkaion-ccb-styles',
			'attributes'    => array(
				'items' => array(
					'type'    => 'array',
					'default' => array(),
				),
				'title' => array(
					'type'    => 'string',
					'default' => __( 'Frequently Asked Questions', 'conditional-content-block' ),
				),
			),
		)
	);
}
add_action( 'init', 'mkaion_ccb_init' );

/**
 * Register editor assets.
 */
function mkaion_ccb_register_admin_assets() {
	wp_register_style(
		'mkaion-ccb-admin-style',
		MKAION_CCB_PLUGIN_URL . 'assets/admin.css',
		array(),
		filemtime( MKAION_CCB_PLUGIN_DIR . 'assets/admin.css' )
	);

	wp_register_style(
		'mkaion-ccb-styles',
		MKAION_CCB_PLUGIN_URL . 'style.css',
		array(),
		filemtime( MKAION_CCB_PLUGIN_DIR . 'style.css' )
	);

	wp_register_script(
		'mkaion-ccb-admin-script',
		MKAION_CCB_PLUGIN_URL . 'assets/admin.js',
		array(
			'wp-components',
			'wp-compose',
			'wp-data',
			'wp-edit-post',
			'wp-element',
			'wp-i18n',
			'wp-plugins',
			'wp-blocks',
			'wp-api-fetch',
		),
		filemtime( MKAION_CCB_PLUGIN_DIR . 'assets/admin.js' ),
		true
	);

	$settings = mkaion_ccb_get_settings();

	wp_localize_script(
		'mkaion-ccb-admin-script',
		'mkaionCCBAdmin',
		array(
			'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
			'nonce'         => wp_create_nonce( 'mkaion_ccb_nonce' ),
			'provider'      => mkaion_ccb_get_active_ai_provider_slug(),
			'isConfigured'  => mkaion_ccb_has_any_ai_provider_available(),
			'aiSource'      => mkaion_ccb_get_ai_source_mode(),
			'coreAvailable' => mkaion_ccb_is_core_ai_connector_available(),
			'defaultModel'  => $settings['model_name'],
			'strings'       => array(
				'analyze'      => __( 'Analyze Content', 'conditional-content-block' ),
				'insertQuick'  => __( 'Insert AI Quick Answer', 'conditional-content-block' ),
				'insertFaq'    => __( 'Insert AI FAQ', 'conditional-content-block' ),
				'notConfigured'=> __( 'Configure an AI provider in Settings > Conditional Content Block, or use WordPress core connectors when available, to enable AI-assisted analysis and generation.', 'conditional-content-block' ),
			),
		)
	);
}
add_action( 'init', 'mkaion_ccb_register_admin_assets' );

/**
 * Enqueue editor plugin assets.
 */
function mkaion_ccb_enqueue_block_editor_assets() {
	wp_enqueue_script( 'mkaion-ccb-admin-script' );
	wp_enqueue_style( 'mkaion-ccb-admin-style' );
	wp_enqueue_style( 'mkaion-ccb-styles' );
}
add_action( 'enqueue_block_editor_assets', 'mkaion_ccb_enqueue_block_editor_assets' );

/**
 * Enqueue front-end styles.
 */
function mkaion_ccb_enqueue_styles() {
	wp_enqueue_style( 'mkaion-ccb-styles' );
}
add_action( 'wp_enqueue_scripts', 'mkaion_ccb_enqueue_styles' );

/**
 * Render the original conditional content block.
 *
 * @param array<string, mixed> $attributes Block attributes.
 * @param string               $content    Block content.
 * @return string
 */
function mkaion_ccb_render_conditional_block( $attributes, $content ) {
	if ( ! isset( $attributes['visibility'] ) && isset( $attributes['showLoggedIn'] ) ) {
		$attributes['visibility'] = $attributes['showLoggedIn'] ? 'logged_in' : 'logged_out';
	}

	$defaults = array(
		'visibility'     => 'all',
		'fallbackText'   => '',
		'roles'          => array(),
		'deviceTypes'    => array(),
		'startDateTime'  => '',
		'endDateTime'    => '',
		'enableSchedule' => false,
	);

	$attributes   = wp_parse_args( $attributes, $defaults );
	$show_content = true;
	$user         = wp_get_current_user();

	switch ( $attributes['visibility'] ) {
		case 'logged_in':
			if ( ! is_user_logged_in() ) {
				$show_content = false;
			} elseif ( ! empty( $attributes['roles'] ) ) {
				$show_content = (bool) array_intersect( $attributes['roles'], $user->roles );
			}
			break;
		case 'logged_out':
			$show_content = ! is_user_logged_in();
			break;
	}

	if ( ! empty( $attributes['deviceTypes'] ) && $show_content ) {
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$is_mobile  = wp_is_mobile();
		$is_tablet  = ( false !== strpos( $user_agent, 'iPad' ) ) || ( false !== strpos( $user_agent, 'Android' ) && ! $is_mobile );

		$device_match = false;

		if ( $is_mobile && in_array( 'mobile', $attributes['deviceTypes'], true ) ) {
			$device_match = true;
		}

		if ( $is_tablet && in_array( 'tablet', $attributes['deviceTypes'], true ) ) {
			$device_match = true;
		}

		if ( ! $is_mobile && ! $is_tablet && in_array( 'desktop', $attributes['deviceTypes'], true ) ) {
			$device_match = true;
		}

		$show_content = $device_match;
	}

	if ( ! empty( $attributes['enableSchedule'] ) && $show_content ) {
		try {
			$timezone = new DateTimeZone( wp_timezone_string() );
			$now      = new DateTime( 'now', $timezone );

			if ( ! empty( $attributes['startDateTime'] ) ) {
				$start = new DateTime( $attributes['startDateTime'], $timezone );
				if ( $now < $start ) {
					$show_content = false;
				}
			}

			if ( ! empty( $attributes['endDateTime'] ) ) {
				$end = new DateTime( $attributes['endDateTime'], $timezone );
				if ( $now > $end ) {
					$show_content = false;
				}
			}
		} catch ( Exception $exception ) {
			$show_content = true;
		}
	}

	if ( $show_content ) {
		return $content;
	}

	if ( empty( $attributes['fallbackText'] ) ) {
		return '';
	}

	return '<div class="conditional-fallback">' . esc_html( $attributes['fallbackText'] ) . '</div>';
}
