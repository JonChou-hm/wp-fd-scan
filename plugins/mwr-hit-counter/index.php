<?php
/**
 * Plugin Name: MWR Hit Counter
 * Description: Lightweight WordPress counter with twelve visual styles, display presets, flexible counting behavior, and a Gutenberg block.
 * Version: 1.4.0
 * Author: Daniel Martín Ochoa
 * Author URI: https://miwebrentable.com
 * Requires at least: 5.0
 * Tested up to: 7.1
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * Text Domain: mwr-hit-counter
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MWR_COUNTER_VERSION', '1.4.0' );
define( 'MWR_COUNTER_OPTION_CURRENT', 'mwr_counter_current' );
define( 'MWR_COUNTER_OPTION_STYLE', 'mwr_counter_style' );
define( 'MWR_COUNTER_OPTION_ANIMATION', 'mwr_counter_animation' );
define( 'MWR_COUNTER_OPTION_SIZE', 'mwr_counter_size' );
define( 'MWR_COUNTER_OPTION_COUNT_MODE', 'mwr_counter_count_mode' );
define( 'MWR_COUNTER_OPTION_NUMBER_FORMAT', 'mwr_counter_number_format' );
define( 'MWR_COUNTER_OPTION_COMPACT_PRECISION', 'mwr_counter_compact_precision' );
define( 'MWR_COUNTER_OPTION_EXCLUDE_ADMINS', 'mwr_counter_exclude_admins' );
define( 'MWR_COUNTER_SCHEMA_VERSION', '1.2.0' );

/** Load packaged translations using the active WordPress/user locale. */
function mwrhc_load_textdomain() {
	$domain       = 'mwr-hit-counter';
	$locale       = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
	$language_dir = plugin_dir_path( __FILE__ ) . 'languages/';
	$mofile       = $language_dir . $domain . '-' . $locale . '.mo';

	if ( is_readable( $mofile ) ) {
		load_textdomain( $domain, $mofile );
		return;
	}

	load_plugin_textdomain( $domain, false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'mwrhc_load_textdomain', 0 );

/** Return all supported visual styles. */
function mwrhc_allowed_styles() {
	return array( 'classic', 'digital', 'dot-matrix', 'modern', 'sky-blue', 'neon', 'minimal', 'flip-clock', 'digital-watch', 'compact', 'bubble', 'plain' );
}

/** Return the supported display sizes. */
function mwrhc_allowed_sizes() {
	return array( 'normal', 'small', 'compact' );
}

function mwrhc_allowed_number_formats() {
	return array( 'locale', 'dot', 'comma', 'space', 'none' );
}

/** Return the counter table name. */
function mwrhc_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'mwr_counter';
}

/**
 * Create or upgrade the counter table without running dbDelta on every request.
 *
 * Versions up to 1.2.0 stored the total in the `counter` column. Version 1.3.0
 * introduced `count`, but dbDelta retains old columns; migrate the old value
 * once when the new column is empty so upgrades do not reset existing totals.
 */
function mwrhc_ensure_table() {
	global $wpdb;

	static $checked = false;
	if ( $checked ) {
		return;
	}
	$checked = true;

	$table_name = mwrhc_table_name();
	$like_name  = method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( $table_name ) : $table_name;
	$found      = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like_name ) );
	$table_exists = ( $found === $table_name );
	$legacy_counter_column = false;

	if ( $table_exists ) {
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table_name}" );
		if ( is_array( $columns ) ) {
			$normalized_columns = array_map( 'strtolower', $columns );
			$legacy_counter_column = in_array( 'counter', $normalized_columns, true );
		}
	}

	if ( $table_exists && get_option( 'mwr_counter_db_version' ) === MWR_COUNTER_SCHEMA_VERSION ) {
		return;
	}

	$charset_collate = $wpdb->get_charset_collate();
	$sql = "CREATE TABLE {$table_name} (
		id bigint(20) unsigned NOT NULL,
		count bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (id)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	// Copy only when the current count is empty. Never overwrite a valid modern total.
	if ( $legacy_counter_column ) {
		$migrated = $wpdb->query(
			"UPDATE {$table_name} SET count = counter WHERE id = 0 AND counter > 0 AND (count IS NULL OR count = 0)"
		);
		if ( false === $migrated ) {
			// Leave the schema version unchanged so a later request can retry safely.
			return;
		}
	}

	$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table_name} WHERE id = %d", 0 ) );
	if ( null === $exists ) {
		$inserted = $wpdb->insert( $table_name, array( 'id' => 0, 'count' => 0 ), array( '%d', '%d' ) );
		if ( false === $inserted ) {
			// Do not mark the schema current when its required row could not be created.
			return;
		}
	}

	update_option( 'mwr_counter_db_version', MWR_COUNTER_SCHEMA_VERSION, false );
}

/** Read the stored counter. */
function mwrhc_get_value() {
	global $wpdb;
	mwrhc_ensure_table();
	$value = $wpdb->get_var( $wpdb->prepare( 'SELECT count FROM ' . mwrhc_table_name() . ' WHERE id = %d', 0 ) );
	return null === $value ? 0 : max( 0, (int) $value );
}

/** Persist the counter value. */
function mwrhc_set_value( $value ) {
	global $wpdb;
	mwrhc_ensure_table();
	return $wpdb->update(
		mwrhc_table_name(),
		array( 'count' => absint( $value ) ),
		array( 'id' => 0 ),
		array( '%d' ),
		array( '%d' )
	);
}

/** Set defaults and make sure the existing counter is retained on activation. */
function mwrhc_activate() {
	add_option( MWR_COUNTER_OPTION_CURRENT, 0 );
	add_option( MWR_COUNTER_OPTION_STYLE, 'modern' );
	add_option( MWR_COUNTER_OPTION_ANIMATION, 0 );
	add_option( MWR_COUNTER_OPTION_SIZE, 'normal' );
	add_option( MWR_COUNTER_OPTION_COUNT_MODE, 'visitor' );
	add_option( MWR_COUNTER_OPTION_NUMBER_FORMAT, 'locale' );
	add_option( MWR_COUNTER_OPTION_COMPACT_PRECISION, 2 );
	add_option( MWR_COUNTER_OPTION_EXCLUDE_ADMINS, 0 );
	mwrhc_ensure_table();
	update_option( MWR_COUNTER_OPTION_CURRENT, mwrhc_get_value(), false );
}
register_activation_hook( __FILE__, 'mwrhc_activate' );

/** Front-end and admin assets. */
function mwrhc_enqueue_frontend_assets() {
	wp_enqueue_style( 'mwr-hit-counter', plugins_url( 'assets/mwr-hit-counter.css', __FILE__ ), array(), MWR_COUNTER_VERSION );
	wp_enqueue_script( 'mwr-hit-counter-flip', plugins_url( 'assets/mwr-hit-counter-flip.js', __FILE__ ), array(), MWR_COUNTER_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'mwrhc_enqueue_frontend_assets' );

function mwrhc_enqueue_admin_assets( $hook_suffix ) {
	$page_slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'settings_page_mwr-hit-counter' !== $hook_suffix && 'mwr-hit-counter' !== $page_slug ) {
		return;
	}

	$css_path = plugin_dir_path( __FILE__ ) . 'assets/mwr-hit-counter.css';
	$js_path  = plugin_dir_path( __FILE__ ) . 'assets/mwr-hit-counter-admin.js';
	$version  = MWR_COUNTER_VERSION . '.' . ( is_readable( $css_path ) ? filemtime( $css_path ) : '0' ) . '.' . ( is_readable( $js_path ) ? filemtime( $js_path ) : '0' );

	wp_enqueue_style( 'mwr-hit-counter-admin', plugins_url( 'assets/mwr-hit-counter.css', __FILE__ ), array(), $version );
	wp_enqueue_script( 'mwr-hit-counter-admin', plugins_url( 'assets/mwr-hit-counter-admin.js', __FILE__ ), array(), $version, true );
	wp_localize_script( 'mwr-hit-counter-admin', 'mwrCounterAdminI18n', array(
		'counterPreview' => __( 'Counter preview: %s', 'mwr-hit-counter' ),
		'copied'          => __( 'Copied!', 'mwr-hit-counter' ),
		'copy'            => __( 'Copy', 'mwr-hit-counter' ),
		'copyShortcode'   => __( 'Copy shortcode:', 'mwr-hit-counter' ),
	) );
}
add_action( 'admin_enqueue_scripts', 'mwrhc_enqueue_admin_assets' );

/** Register a dynamic Gutenberg block; the shortcode remains fully supported. */
function mwrhc_register_counter_block() {
	wp_register_script(
		'mwr-hit-counter-block',
		plugins_url( 'assets/mwr-hit-counter-block.js', __FILE__ ),
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-editor' ),
		MWR_COUNTER_VERSION,
		true
	);

	wp_localize_script( 'mwr-hit-counter-block', 'mwrCounterBlockI18n', array(
		'description'      => __( 'Add MWR Hit Counter to your page and configure this block.', 'mwr-hit-counter' ),
		'globalStyle'      => __( 'Use global style', 'mwr-hit-counter' ),
		'style'             => __( 'Style', 'mwr-hit-counter' ),
		'size'              => __( 'Size', 'mwr-hit-counter' ),
		'animation'         => __( 'Animation', 'mwr-hit-counter' ),
		'numberFormat'      => __( 'Number format', 'mwr-hit-counter' ),
		'compactDecimals'   => __( 'Compact decimals', 'mwr-hit-counter' ),
		'globalSize'       => __( 'Use global size', 'mwr-hit-counter' ),
		'globalSetting'    => __( 'Use global setting', 'mwr-hit-counter' ),
		'enabled'           => __( 'Enabled', 'mwr-hit-counter' ),
		'disabled'          => __( 'Disabled', 'mwr-hit-counter' ),
		'globalFormat'     => __( 'Use global format', 'mwr-hit-counter' ),
		'globalPrecision' => __( 'Use global precision', 'mwr-hit-counter' ),
		'styleLabel'      => __( 'Style: %s', 'mwr-hit-counter' ),
		'publishedHelp'   => __( 'The counter and its total are rendered on the published page. Adjust settings in the sidebar.', 'mwr-hit-counter' ),
		'styles'            => array(
			'classic'      => __( 'Classic', 'mwr-hit-counter' ),
			'digital'      => __( 'Digital', 'mwr-hit-counter' ),
			'dotMatrix'    => __( 'Dot Matrix (Pixel LED)', 'mwr-hit-counter' ),
			'modern'       => __( 'Modern', 'mwr-hit-counter' ),
			'skyBlue'      => __( 'Sky Blue', 'mwr-hit-counter' ),
			'neon'         => __( 'Neon', 'mwr-hit-counter' ),
			'minimal'      => __( 'Minimal', 'mwr-hit-counter' ),
			'flipClock'    => __( 'Flip Clock (Retro)', 'mwr-hit-counter' ),
			'digitalWatch' => __( 'Digital Watch (7-Segment)', 'mwr-hit-counter' ),
			'compact'      => __( 'Compact Counter', 'mwr-hit-counter' ),
			'bubble'       => __( 'Bubble Counter', 'mwr-hit-counter' ),
			'plain'        => __( 'Plain Text', 'mwr-hit-counter' ),
		),
		'sizes'            => array(
			'normal'  => __( 'Normal', 'mwr-hit-counter' ),
			'small'   => __( 'Small', 'mwr-hit-counter' ),
			'compact' => __( 'Compact', 'mwr-hit-counter' ),
		),
		'formats'          => array(
			'locale' => __( 'Use WordPress site language', 'mwr-hit-counter' ),
			'dot'    => __( 'Thousands with dot', 'mwr-hit-counter' ),
			'comma'  => __( 'Thousands with comma', 'mwr-hit-counter' ),
			'space'  => __( 'Thousands with space', 'mwr-hit-counter' ),
			'none'   => __( 'No separator', 'mwr-hit-counter' ),
		),
		'precision'        => array(
			'zero' => __( 'No decimals (1K)', 'mwr-hit-counter' ),
			'one'  => __( 'One decimal (1.2K)', 'mwr-hit-counter' ),
			'two'  => __( 'Up to two decimals (1.25K)', 'mwr-hit-counter' ),
		),
	) );

	register_block_type(
		'mwr-hit-counter/counter',
		array(
			'editor_script'   => 'mwr-hit-counter-block',
			'render_callback' => 'mwrhc_render_block',
			'attributes'      => array(
				'counterStyle' => array( 'type' => 'string' ),
				'size'      => array( 'type' => 'string' ),
				'animation' => array( 'type' => 'string' ),
				'format'    => array( 'type' => 'string' ),
				'precision' => array( 'type' => 'string' ),
			),
		)
	);
}
add_action( 'init', 'mwrhc_register_counter_block' );

function mwrhc_enqueue_block_editor_assets() {
	wp_enqueue_style( 'mwr-hit-counter-block-editor', plugins_url( 'assets/mwr-hit-counter.css', __FILE__ ), array(), MWR_COUNTER_VERSION );
}
add_action( 'enqueue_block_editor_assets', 'mwrhc_enqueue_block_editor_assets' );

/** Sanitizers: return values only; WordPress saves the sanitized option. */
function mwrhc_sanitize_current( $value ) {
	$value = absint( $value );
	mwrhc_set_value( $value );
	return $value;
}
function mwrhc_sanitize_style( $value ) {
	$value = sanitize_key( $value );
	return in_array( $value, mwrhc_allowed_styles(), true ) ? $value : 'modern';
}
function mwrhc_sanitize_animation( $value ) {
	return empty( $value ) ? 0 : 1;
}
function mwrhc_sanitize_size( $value ) {
	$value = sanitize_key( $value );
	return in_array( $value, mwrhc_allowed_sizes(), true ) ? $value : 'normal';
}
function mwrhc_sanitize_count_mode( $value ) {
	$value = sanitize_key( $value );
	return in_array( $value, array( 'visitor', 'each-load' ), true ) ? $value : 'visitor';
}
function mwrhc_sanitize_number_format( $value ) {
	$value = sanitize_key( $value );
	return in_array( $value, mwrhc_allowed_number_formats(), true ) ? $value : 'locale';
}
function mwrhc_sanitize_compact_precision( $value ) {
	if ( ! is_numeric( $value ) ) {
		return 2;
	}
	$value = (int) $value;
	return in_array( $value, array( 0, 1, 2 ), true ) ? $value : 2;
}
function mwrhc_sanitize_toggle( $value ) {
	return empty( $value ) ? 0 : 1;
}

function mwrhc_register_settings() {
	register_setting( 'mwr_counter_settings', MWR_COUNTER_OPTION_CURRENT, array( 'type' => 'integer', 'sanitize_callback' => 'mwrhc_sanitize_current', 'default' => 0 ) );
	register_setting( 'mwr_counter_settings', MWR_COUNTER_OPTION_STYLE, array( 'type' => 'string', 'sanitize_callback' => 'mwrhc_sanitize_style', 'default' => 'modern' ) );
	register_setting( 'mwr_counter_settings', MWR_COUNTER_OPTION_ANIMATION, array( 'type' => 'integer', 'sanitize_callback' => 'mwrhc_sanitize_animation', 'default' => 0 ) );
	register_setting( 'mwr_counter_settings', MWR_COUNTER_OPTION_SIZE, array( 'type' => 'string', 'sanitize_callback' => 'mwrhc_sanitize_size', 'default' => 'normal' ) );
	register_setting( 'mwr_counter_settings', MWR_COUNTER_OPTION_COUNT_MODE, array( 'type' => 'string', 'sanitize_callback' => 'mwrhc_sanitize_count_mode', 'default' => 'visitor' ) );
	register_setting( 'mwr_counter_settings', MWR_COUNTER_OPTION_NUMBER_FORMAT, array( 'type' => 'string', 'sanitize_callback' => 'mwrhc_sanitize_number_format', 'default' => 'locale' ) );
	register_setting( 'mwr_counter_settings', MWR_COUNTER_OPTION_COMPACT_PRECISION, array( 'type' => 'integer', 'sanitize_callback' => 'mwrhc_sanitize_compact_precision', 'default' => 2 ) );
	register_setting( 'mwr_counter_settings', MWR_COUNTER_OPTION_EXCLUDE_ADMINS, array( 'type' => 'integer', 'sanitize_callback' => 'mwrhc_sanitize_toggle', 'default' => 0 ) );
}
add_action( 'admin_init', 'mwrhc_register_settings' );

/** Render the plugin settings page. */
function mwrhc_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$current_value = mwrhc_get_value();
	$style_value   = sanitize_key( get_option( MWR_COUNTER_OPTION_STYLE, 'modern' ) );
	$animation     = absint( get_option( MWR_COUNTER_OPTION_ANIMATION, 0 ) );
	$size_value    = mwrhc_sanitize_size( get_option( MWR_COUNTER_OPTION_SIZE, 'normal' ) );
	$count_mode    = mwrhc_sanitize_count_mode( get_option( MWR_COUNTER_OPTION_COUNT_MODE, 'visitor' ) );
	$number_format = mwrhc_sanitize_number_format( get_option( MWR_COUNTER_OPTION_NUMBER_FORMAT, 'locale' ) );
	$precision     = mwrhc_sanitize_compact_precision( get_option( MWR_COUNTER_OPTION_COMPACT_PRECISION, 2 ) );
	$exclude_admins = absint( get_option( MWR_COUNTER_OPTION_EXCLUDE_ADMINS, 0 ) );
	if ( ! in_array( $style_value, mwrhc_allowed_styles(), true ) ) {
		$style_value = 'modern';
	}
	$labels = array(
		'classic'       => __( 'Classic', 'mwr-hit-counter' ),
		'digital'       => __( 'Digital', 'mwr-hit-counter' ),
		'dot-matrix'    => __( 'Dot Matrix (Pixel LED)', 'mwr-hit-counter' ),
		'sky-blue'      => __( 'Sky Blue', 'mwr-hit-counter' ),
		'modern'        => __( 'Modern', 'mwr-hit-counter' ),
		'neon'          => __( 'Neon', 'mwr-hit-counter' ),
		'minimal'       => __( 'Minimal', 'mwr-hit-counter' ),
		'flip-clock'    => __( 'Flip Clock (Retro)', 'mwr-hit-counter' ),
		'digital-watch' => __( 'Digital Watch (7-Segment)', 'mwr-hit-counter' ),
		'compact'       => __( 'Compact Counter (K/M/B)', 'mwr-hit-counter' ),
		'bubble'        => __( 'Bubble Counter', 'mwr-hit-counter' ),
		'plain'         => __( 'Plain Text (Unstyled)', 'mwr-hit-counter' ),
	);
	?>
	<div class="wrap mwrhc-admin">
		<header class="mwrhc-page-header">
			<div class="mwrhc-brand">
				<span class="mwrhc-brand-mark" aria-hidden="true">MWR</span>
				<div>
					<p class="mwrhc-eyebrow"><?php esc_html_e( 'PLUGIN SETTINGS', 'mwr-hit-counter' ); ?></p>
					<h1><?php esc_html_e( 'MWR Hit Counter', 'mwr-hit-counter' ); ?> <span class="mwrhc-version">v<?php echo esc_html( MWR_COUNTER_VERSION ); ?></span></h1>
					<p class="mwrhc-subtitle"><?php esc_html_e( 'A simple, flexible counter with styles for your WordPress site.', 'mwr-hit-counter' ); ?></p>
				</div>
			</div>
			<nav class="mwrhc-header-actions" aria-label="<?php esc_attr_e( 'Plugin links', 'mwr-hit-counter' ); ?>">
				<!--a class="button mwrhc-secondary-button" href="https://miwebrentable.com/plugins/mwr-hit-counter/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'mwr-hit-counter' ); ?> ↗</a-->
				<a class="button mwrhc-secondary-button" href="https://miwebrentable.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'MiWebRentable', 'mwr-hit-counter' ); ?> ↗</a>
				<a class="button mwrhc-donate-button" href="https://www.paypal.me/miwebrentable" target="_blank" rel="noopener noreferrer">♥ <?php esc_html_e( 'Support development', 'mwr-hit-counter' ); ?></a>
			</nav>
		</header>

		<form method="post" action="options.php" class="mwrhc-settings-form">
			<?php settings_fields( 'mwr_counter_settings' ); ?>
			<div class="mwrhc-main-grid">
				<section class="mwrhc-card mwrhc-settings-card" aria-labelledby="mwrhc-config-title">
					<div class="mwrhc-card-heading"><span class="mwrhc-heading-icon" aria-hidden="true">⚙</span><div><h2 id="mwrhc-config-title"><?php esc_html_e( 'Counter settings', 'mwr-hit-counter' ); ?></h2><p><?php esc_html_e( 'Open a section only when you need to change those options.', 'mwr-hit-counter' ); ?></p></div></div>

					<details class="mwrhc-settings-group" open>
						<summary><span class="mwrhc-group-number">01</span><span class="mwrhc-group-label"><strong><?php esc_html_e( 'Counter basics', 'mwr-hit-counter' ); ?></strong><small><?php esc_html_e( 'Value, visual style and size', 'mwr-hit-counter' ); ?></small></span></summary>
						<div class="mwrhc-settings-group-content">
							<div class="mwrhc-field">
								<label for="<?php echo esc_attr( MWR_COUNTER_OPTION_CURRENT ); ?>"><?php esc_html_e( 'Current counter value', 'mwr-hit-counter' ); ?></label>
								<div class="mwrhc-field-control"><input type="number" min="0" step="1" id="<?php echo esc_attr( MWR_COUNTER_OPTION_CURRENT ); ?>" name="<?php echo esc_attr( MWR_COUNTER_OPTION_CURRENT ); ?>" value="<?php echo esc_attr( $current_value ); ?>" /><p class="description"><?php esc_html_e( 'Set the exact number the counter should show. Changes take effect when you save.', 'mwr-hit-counter' ); ?></p></div>
							</div>
							<div class="mwrhc-field">
								<label for="<?php echo esc_attr( MWR_COUNTER_OPTION_STYLE ); ?>"><?php esc_html_e( 'Counter style', 'mwr-hit-counter' ); ?></label>
								<div class="mwrhc-field-control"><select id="<?php echo esc_attr( MWR_COUNTER_OPTION_STYLE ); ?>" name="<?php echo esc_attr( MWR_COUNTER_OPTION_STYLE ); ?>">
									<?php foreach ( $labels as $style_key => $label ) : ?><option value="<?php echo esc_attr( $style_key ); ?>" <?php selected( $style_value, $style_key ); ?>><?php echo esc_html( $label ); ?><?php echo 'flip-clock' === $style_key ? ' — ' . esc_html__( 'New', 'mwr-hit-counter' ) : ''; ?></option><?php endforeach; ?>
								</select><p class="description"><?php esc_html_e( 'The selected style is used by [mwrcounter]. Plain Text has no decorative styling and can be customized with CSS.', 'mwr-hit-counter' ); ?></p></div>
							</div>
							<div class="mwrhc-field">
								<label for="<?php echo esc_attr( MWR_COUNTER_OPTION_SIZE ); ?>"><?php esc_html_e( 'Counter size', 'mwr-hit-counter' ); ?></label>
								<div class="mwrhc-field-control"><select id="<?php echo esc_attr( MWR_COUNTER_OPTION_SIZE ); ?>" name="<?php echo esc_attr( MWR_COUNTER_OPTION_SIZE ); ?>">
									<option value="normal" <?php selected( $size_value, 'normal' ); ?>><?php esc_html_e( 'Normal', 'mwr-hit-counter' ); ?></option>
									<option value="small" <?php selected( $size_value, 'small' ); ?>><?php esc_html_e( 'Small', 'mwr-hit-counter' ); ?></option>
									<option value="compact" <?php selected( $size_value, 'compact' ); ?>><?php esc_html_e( 'Compact', 'mwr-hit-counter' ); ?></option>
								</select><p class="description"><?php esc_html_e( 'Choose the default size. Override it per shortcode with size="normal", "small", or "compact".', 'mwr-hit-counter' ); ?></p></div>
							</div>
						</div>
					</details>

					<details class="mwrhc-settings-group">
						<summary><span class="mwrhc-group-number">02</span><span class="mwrhc-group-label"><strong><?php esc_html_e( 'Counting behavior', 'mwr-hit-counter' ); ?></strong><small><?php esc_html_e( 'Choose when a visit is recorded', 'mwr-hit-counter' ); ?></small></span></summary>
						<div class="mwrhc-settings-group-content">
							<div class="mwrhc-field">
								<label for="<?php echo esc_attr( MWR_COUNTER_OPTION_COUNT_MODE ); ?>"><?php esc_html_e( 'Counting behavior', 'mwr-hit-counter' ); ?></label>
								<div class="mwrhc-field-control"><select id="<?php echo esc_attr( MWR_COUNTER_OPTION_COUNT_MODE ); ?>" name="<?php echo esc_attr( MWR_COUNTER_OPTION_COUNT_MODE ); ?>"><option value="visitor" <?php selected( $count_mode, 'visitor' ); ?>><?php esc_html_e( 'Once per browser every 30 days', 'mwr-hit-counter' ); ?></option><option value="each-load" <?php selected( $count_mode, 'each-load' ); ?>><?php esc_html_e( 'Every page load', 'mwr-hit-counter' ); ?></option></select><p class="description"><?php esc_html_e( 'Every page load counts repeated reloads. Multiple counters in the same request increment the global total only once.', 'mwr-hit-counter' ); ?></p></div>
							</div>
							<div class="mwrhc-field">
								<label for="<?php echo esc_attr( MWR_COUNTER_OPTION_EXCLUDE_ADMINS ); ?>"><?php esc_html_e( 'Exclude administrators', 'mwr-hit-counter' ); ?></label>
								<div class="mwrhc-field-control"><input type="hidden" name="<?php echo esc_attr( MWR_COUNTER_OPTION_EXCLUDE_ADMINS ); ?>" value="0" /><label class="mwrhc-toggle-label"><input id="<?php echo esc_attr( MWR_COUNTER_OPTION_EXCLUDE_ADMINS ); ?>" type="checkbox" name="<?php echo esc_attr( MWR_COUNTER_OPTION_EXCLUDE_ADMINS ); ?>" value="1" <?php checked( $exclude_admins, 1 ); ?> /><span><?php esc_html_e( 'Do not count logged-in users who can manage site settings', 'mwr-hit-counter' ); ?></span></label><p class="description"><?php esc_html_e( 'Prevents your own visits while you work on the site from increasing the counter.', 'mwr-hit-counter' ); ?></p></div>
							</div>
						</div>
					</details>

					<details class="mwrhc-settings-group">
						<summary><span class="mwrhc-group-number">03</span><span class="mwrhc-group-label"><strong><?php esc_html_e( 'Number formatting', 'mwr-hit-counter' ); ?></strong><small><?php esc_html_e( 'Thousands separators and compact values', 'mwr-hit-counter' ); ?></small></span></summary>
						<div class="mwrhc-settings-group-content">
							<div class="mwrhc-field">
								<label for="<?php echo esc_attr( MWR_COUNTER_OPTION_NUMBER_FORMAT ); ?>"><?php esc_html_e( 'Number format', 'mwr-hit-counter' ); ?></label>
								<div class="mwrhc-field-control"><select id="<?php echo esc_attr( MWR_COUNTER_OPTION_NUMBER_FORMAT ); ?>" name="<?php echo esc_attr( MWR_COUNTER_OPTION_NUMBER_FORMAT ); ?>"><option value="locale" <?php selected( $number_format, 'locale' ); ?>><?php esc_html_e( 'WordPress site language (1.234 or 1,234)', 'mwr-hit-counter' ); ?></option><option value="dot" <?php selected( $number_format, 'dot' ); ?>><?php esc_html_e( 'Dot thousands separator (1.234)', 'mwr-hit-counter' ); ?></option><option value="comma" <?php selected( $number_format, 'comma' ); ?>><?php esc_html_e( 'Comma thousands separator (1,234)', 'mwr-hit-counter' ); ?></option><option value="space" <?php selected( $number_format, 'space' ); ?>><?php esc_html_e( 'Space thousands separator (1 234)', 'mwr-hit-counter' ); ?></option><option value="none" <?php selected( $number_format, 'none' ); ?>><?php esc_html_e( 'No thousands separator (1234)', 'mwr-hit-counter' ); ?></option></select><p class="description"><?php esc_html_e( 'Applies to regular values. Compact Counter uses this choice for its decimal separator.', 'mwr-hit-counter' ); ?></p></div>
							</div>
							<div class="mwrhc-field">
								<label for="<?php echo esc_attr( MWR_COUNTER_OPTION_COMPACT_PRECISION ); ?>"><?php esc_html_e( 'Compact decimals', 'mwr-hit-counter' ); ?></label>
								<div class="mwrhc-field-control"><select id="<?php echo esc_attr( MWR_COUNTER_OPTION_COMPACT_PRECISION ); ?>" name="<?php echo esc_attr( MWR_COUNTER_OPTION_COMPACT_PRECISION ); ?>"><option value="0" <?php selected( $precision, 0 ); ?>><?php esc_html_e( 'No decimals (1K)', 'mwr-hit-counter' ); ?></option><option value="1" <?php selected( $precision, 1 ); ?>><?php esc_html_e( 'One decimal (1.2K)', 'mwr-hit-counter' ); ?></option><option value="2" <?php selected( $precision, 2 ); ?>><?php esc_html_e( 'Up to two decimals (1.25K)', 'mwr-hit-counter' ); ?></option></select><p class="description"><?php esc_html_e( 'Trailing zeroes are removed from compact values.', 'mwr-hit-counter' ); ?></p></div>
							</div>
						</div>
					</details>

					<details class="mwrhc-settings-group">
						<summary><span class="mwrhc-group-number">04</span><span class="mwrhc-group-label"><strong><?php esc_html_e( 'Animation', 'mwr-hit-counter' ); ?></strong><small><?php esc_html_e( 'Optional movement effects', 'mwr-hit-counter' ); ?></small></span></summary>
						<div class="mwrhc-settings-group-content">
							<div class="mwrhc-field mwrhc-animation-field">
								<div><label for="mwrhc-animation-toggle"><?php esc_html_e( 'Animation', 'mwr-hit-counter' ); ?></label><p class="description"><?php esc_html_e( 'Animate supported styles and the Flip Clock when its value changes.', 'mwr-hit-counter' ); ?></p></div>
								<div class="mwrhc-toggle-wrap"><input type="hidden" name="<?php echo esc_attr( MWR_COUNTER_OPTION_ANIMATION ); ?>" value="0" /><label class="mwrhc-toggle-label"><input id="mwrhc-animation-toggle" type="checkbox" name="<?php echo esc_attr( MWR_COUNTER_OPTION_ANIMATION ); ?>" value="1" <?php checked( $animation, 1 ); ?> /><span><?php esc_html_e( 'Enable animation', 'mwr-hit-counter' ); ?></span></label><p class="description"><?php esc_html_e( 'Visitors who prefer reduced motion will not see the animation.', 'mwr-hit-counter' ); ?></p></div>
							</div>
						</div>
					</details>

					<details class="mwrhc-settings-group mwrhc-help-group">
						<summary><span class="mwrhc-group-number">05</span><span class="mwrhc-group-label"><strong><?php esc_html_e( 'Style guide and CSS help', 'mwr-hit-counter' ); ?></strong><small><?php esc_html_e( 'Notes for designers', 'mwr-hit-counter' ); ?></small></span></summary>
						<div class="mwrhc-settings-group-content mwrhc-help-content"><p><?php esc_html_e( 'Flip Clock mimics a mechanical flap display; Digital Watch draws digits from seven LED segments; Dot Matrix builds numerals from a grid of luminous pixels; Sky Blue uses white numerals on a light blue background; Compact abbreviates large values with K/M/B/T; Bubble puts each digit in a circle; Plain Text has no decorative styling and is intended for custom CSS.', 'mwr-hit-counter' ); ?></p><p><?php esc_html_e( 'Designers: target classes such as .mwr-counter-digital, .mwr-counter-bubble .mwr-bubble-digit, or .mwr-counter-plain. The README includes examples for every style and size.', 'mwr-hit-counter' ); ?></p></div>
					</details>

					<div class="mwrhc-save-row"><?php submit_button( __( 'Save settings', 'mwr-hit-counter' ), 'primary mwrhc-save-button', 'submit', false ); ?><span class="mwrhc-save-hint"><?php esc_html_e( 'Your changes apply after saving.', 'mwr-hit-counter' ); ?></span></div>
				</section>
				<div class="mwrhc-right-column">
				<section class="mwrhc-card mwrhc-preview-card" aria-labelledby="mwrhc-preview-title">
					<div class="mwrhc-card-heading"><span class="mwrhc-heading-icon" aria-hidden="true">◉</span><div><h2 id="mwrhc-preview-title"><?php esc_html_e( 'Live preview', 'mwr-hit-counter' ); ?></h2><p><?php esc_html_e( 'See how the counter will look on your website.', 'mwr-hit-counter' ); ?></p></div></div>
					<div id="mwr-counter-preview-area" class="mwr-counter-preview-area"><span id="mwr-counter-preview" class="mwr-hit-counter mwr-counter-<?php echo esc_attr( $style_value ); ?> mwr-counter-size-<?php echo esc_attr( $size_value ); ?><?php echo ( $animation && 'plain' !== $style_value ) ? ' mwr-counter-animated' : ''; ?>" data-mwr-value="<?php echo esc_attr( $current_value ); ?>" aria-label="<?php esc_attr_e( 'Counter preview', 'mwr-hit-counter' ); ?>"><?php echo mwrhc_render_counter_value( $style_value, $current_value, $number_format, $precision ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes each output variant. ?></span></div>
					<div class="mwrhc-preview-caption"><span class="mwrhc-status-dot"></span><?php esc_html_e( 'Preview updates as you change the settings.', 'mwr-hit-counter' ); ?></div>
					<div class="mwrhc-shortcode-note"><strong><?php esc_html_e( 'Ready to use?', 'mwr-hit-counter' ); ?></strong><code>[mwrcounter]</code><span><?php esc_html_e( 'Add this shortcode to any page or post.', 'mwr-hit-counter' ); ?></span><button type="button" class="button mwrhc-copy-shortcode" data-copy="[mwrcounter]"><?php esc_html_e( 'Copy', 'mwr-hit-counter' ); ?></button></div>
				</section>
			<section class="mwrhc-style-gallery" aria-labelledby="mwrhc-styles-title">
				<div class="mwrhc-card-heading"><span class="mwrhc-heading-icon" aria-hidden="true">▦</span><div><h2 id="mwrhc-styles-title"><?php esc_html_e( 'Explore the styles', 'mwr-hit-counter' ); ?></h2><p><?php esc_html_e( 'Choose a look that matches your website.', 'mwr-hit-counter' ); ?></p></div></div>
				<div class="mwrhc-style-grid">
					<?php foreach ( $labels as $style_key => $label ) : ?>
						<button type="button" class="mwrhc-style-option<?php echo $style_value === $style_key ? ' is-selected' : ''; ?>" data-style="<?php echo esc_attr( $style_key ); ?>" aria-pressed="<?php echo $style_value === $style_key ? 'true' : 'false'; ?>">
							<span class="mwrhc-style-sample"><span class="mwr-hit-counter mwr-counter-<?php echo esc_attr( $style_key ); ?>" data-mwr-value="<?php echo 'compact' === $style_key ? '1250' : '405'; ?>"><?php echo mwrhc_render_counter_value( $style_key, 'compact' === $style_key ? 1250 : 405 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes each output variant. ?></span></span>
							<span class="mwrhc-style-name"><?php echo esc_html( $label ); ?><?php echo 'flip-clock' === $style_key ? ' ✦' : ''; ?></span>
						</button>
					<?php endforeach; ?>
				</div>
			</section>
				</div>
			</div>
		</form>

		<section class="mwrhc-pro-promo" aria-labelledby="mwrhc-pro-promo-title">
			<div class="mwrhc-pro-promo-main">
				<span class="mwrhc-pro-promo-icon" aria-hidden="true"><span class="dashicons dashicons-chart-line"></span></span>
				<div class="mwrhc-pro-promo-copy">
					<p class="mwrhc-eyebrow"><?php esc_html_e( 'MWR HIT COUNTER PRO', 'mwr-hit-counter' ); ?></p>
					<h2 id="mwrhc-pro-promo-title"><?php esc_html_e( 'Your counter can do more', 'mwr-hit-counter' ); ?></h2>
					<p><?php esc_html_e( 'Find out which links and buttons visitors click. Track WhatsApp links, calls to action and important destinations from your WordPress dashboard.', 'mwr-hit-counter' ); ?></p>
					<ul class="mwrhc-pro-benefits">
						<li><span aria-hidden="true">✓</span><?php esc_html_e( 'Private click statistics in WordPress', 'mwr-hit-counter' ); ?></li>
						<li><span aria-hidden="true">✓</span><?php esc_html_e( 'Choose what to track with CSS selectors', 'mwr-hit-counter' ); ?></li>
						<li><span aria-hidden="true">✓</span><?php esc_html_e( 'Keep using the free counter and its styles', 'mwr-hit-counter' ); ?></li>
					</ul>
				</div>
			</div>
			<div class="mwrhc-pro-promo-action">
				<a class="button mwrhc-pro-button" href="https://software.miwebrentable.com/plugins/mwr-hit-counter-pro/?utm_source=wordpress&utm_medium=plugin&utm_campaign=mwr_hit_counter_pro&utm_content=admin_dashboard&mwr_ref=free_plugin" target="_blank" rel="noopener noreferrer"><span><?php esc_html_e( 'Discover Pro features', 'mwr-hit-counter' ); ?></span><span aria-hidden="true">↗</span></a>
				<p><?php esc_html_e( 'See the details on MiWebRentable.', 'mwr-hit-counter' ); ?></p>
			</div>
		</section>

		<section class="mwrhc-support-panel">
			<div class="mwrhc-support-copy"><span class="mwrhc-support-heart" aria-hidden="true">♥</span><div><p class="mwrhc-eyebrow"><?php esc_html_e( 'INDEPENDENTLY BUILT', 'mwr-hit-counter' ); ?></p><h2><?php esc_html_e( 'Help keep MWR Hit Counter free', 'mwr-hit-counter' ); ?></h2><p><?php esc_html_e( 'Your support helps fund maintenance, compatibility updates, and new features.', 'mwr-hit-counter' ); ?></p><small><?php esc_html_e( 'Every contribution makes a difference. Thank you!', 'mwr-hit-counter' ); ?></small></div></div>
			<div class="mwrhc-support-actions"><a class="button mwrhc-donate-button" href="https://www.paypal.me/miwebrentable" target="_blank" rel="noopener noreferrer">♥ <?php esc_html_e( 'Support development', 'mwr-hit-counter' ); ?> ↗</a><div class="mwrhc-secondary-actions"><a class="button mwrhc-secondary-button" href="https://wordpress.org/support/plugin/mwr-hit-counter/reviews/#new-post" target="_blank" rel="noopener noreferrer">☆ <?php esc_html_e( 'Rate the plugin', 'mwr-hit-counter' ); ?></a><a class="button mwrhc-secondary-button" href="https://wordpress.org/plugins/mwr-hit-counter/" target="_blank" rel="noopener noreferrer">↗ <?php esc_html_e( 'Plugin website', 'mwr-hit-counter' ); ?></a></div></div>
		</section>
		<p class="mwrhc-footer-note"><?php esc_html_e( 'Made with care by MiWebRentable.', 'mwr-hit-counter' ); ?></p>
	</div>
	<?php
}

function mwrhc_add_settings_page() {
	add_options_page( __( 'MWR Hit Counter', 'mwr-hit-counter' ), __( 'MWR Hit Counter', 'mwr-hit-counter' ), 'manage_options', 'mwr-hit-counter', 'mwrhc_settings_page' );
}
add_action( 'admin_menu', 'mwrhc_add_settings_page' );

/** Render flip-clock digits while keeping the complete value accessible to screen readers. */
function mwrhc_render_flip_value( $formatted_count ) {
	$characters = preg_split( '//u', (string) $formatted_count, -1, PREG_SPLIT_NO_EMPTY );
	$output     = '<span class="mwr-flip-clock" aria-hidden="true">';
	foreach ( $characters as $character ) {
		if ( ctype_digit( $character ) ) {
			$output .= '<span class="mwr-flip-digit" data-digit="' . esc_attr( $character ) . '"><span class="mwr-flip-top" data-digit="' . esc_attr( $character ) . '"></span><span class="mwr-flip-bottom" data-digit="' . esc_attr( $character ) . '"></span><span class="mwr-flip-divider"></span></span>';
		} else {
			$output .= '<span class="mwr-flip-separator">' . esc_html( $character ) . '</span>';
		}
	}
	$output .= '</span>';
	return $output;
}

/** Render a seven-segment display using CSS segments rather than a font glyph. */
function mwrhc_render_seven_segment_value( $formatted_count ) {
	$segments = array(
		'0' => array( 'a', 'b', 'c', 'd', 'e', 'f' ),
		'1' => array( 'b', 'c' ),
		'2' => array( 'a', 'b', 'g', 'e', 'd' ),
		'3' => array( 'a', 'b', 'g', 'c', 'd' ),
		'4' => array( 'f', 'g', 'b', 'c' ),
		'5' => array( 'a', 'f', 'g', 'c', 'd' ),
		'6' => array( 'a', 'f', 'g', 'e', 'c', 'd' ),
		'7' => array( 'a', 'b', 'c' ),
		'8' => array( 'a', 'b', 'c', 'd', 'e', 'f', 'g' ),
		'9' => array( 'a', 'b', 'c', 'd', 'f', 'g' ),
	);
	$characters = preg_split( '//u', (string) $formatted_count, -1, PREG_SPLIT_NO_EMPTY );
	$output = '<span class="mwr-seven-segment" aria-hidden="true">';
	foreach ( $characters as $character ) {
		if ( isset( $segments[ $character ] ) ) {
			$output .= '<span class="mwr-seven-digit" data-digit="' . esc_attr( $character ) . '">';
			foreach ( array( 'a', 'b', 'c', 'd', 'e', 'f', 'g' ) as $segment ) {
				$output .= '<i class="mwr-segment mwr-segment-' . esc_attr( $segment ) . ( in_array( $segment, $segments[ $character ], true ) ? ' is-on' : '' ) . '"></i>';
			}
			$output .= '</span>';
		} else {
			$output .= '<span class="mwr-seven-separator">' . esc_html( $character ) . '</span>';
		}
	}
	$output .= '</span>';
	return $output;
}

/** Format complete values using the chosen locale/separator policy. */
function mwrhc_format_number( $value, $format = 'locale' ) {
	$value  = max( 0, (int) $value );
	$format = mwrhc_sanitize_number_format( $format );
	if ( 'locale' === $format ) {
		return number_format_i18n( $value, 0 );
	}
	$separators = array(
		'dot'   => '.',
		'comma' => ',',
		'space' => ' ',
		'none'  => '',
	);
	return number_format( $value, 0, '.', $separators[ $format ] );
}

/** Get the decimal separator belonging to the configured number style. */
function mwrhc_decimal_separator( $format = 'locale' ) {
	$format = mwrhc_sanitize_number_format( $format );
	if ( 'dot' === $format || 'space' === $format ) {
		return ',';
	}
	if ( 'comma' === $format || 'none' === $format ) {
		return '.';
	}
	global $wp_locale;
	if ( isset( $wp_locale ) && isset( $wp_locale->number_format['decimal_point'] ) ) {
		return (string) $wp_locale->number_format['decimal_point'];
	}
	return '.';
}

/** Format large values in a compact K/M/B/T notation without changing the stored total. */
function mwrhc_compact_value( $value, $precision = 2, $format = 'locale' ) {
	$value     = max( 0, (float) $value );
	$precision = mwrhc_sanitize_compact_precision( $precision );
	if ( $value < 1000 ) {
		return mwrhc_format_number( (int) $value, $format );
	}

	$units = array(
		1000000000000 => 'T',
		1000000000    => 'B',
		1000000       => 'M',
		1000          => 'K',
	);
	foreach ( $units as $threshold => $suffix ) {
		if ( $value >= $threshold ) {
			$formatted = number_format( $value / $threshold, $precision, '.', '' );
			$formatted = rtrim( rtrim( $formatted, '0' ), '.' );
			$formatted = str_replace( '.', mwrhc_decimal_separator( $format ), $formatted );
			return $formatted . $suffix;
		}
	}
	return mwrhc_format_number( (int) $value, $format );
}

/** Render digits as a 5x7 dot-matrix display with accessible text on the outer counter. */
function mwrhc_render_dot_matrix_value( $formatted_count ) {
	$glyphs = array(
		'0' => array( '01110', '10001', '10011', '10101', '11001', '10001', '01110' ),
		'1' => array( '00100', '01100', '00100', '00100', '00100', '00100', '01110' ),
		'2' => array( '01110', '10001', '00001', '00010', '00100', '01000', '11111' ),
		'3' => array( '11110', '00001', '00001', '01110', '00001', '00001', '11110' ),
		'4' => array( '00010', '00110', '01010', '10010', '11111', '00010', '00010' ),
		'5' => array( '11111', '10000', '10000', '11110', '00001', '00001', '11110' ),
		'6' => array( '01110', '10000', '10000', '11110', '10001', '10001', '01110' ),
		'7' => array( '11111', '00001', '00010', '00100', '01000', '01000', '01000' ),
		'8' => array( '01110', '10001', '10001', '01110', '10001', '10001', '01110' ),
		'9' => array( '01110', '10001', '10001', '01111', '00001', '00001', '01110' ),
	);
	$characters = preg_split( '//u', (string) $formatted_count, -1, PREG_SPLIT_NO_EMPTY );
	$output = '<span class="mwr-dot-matrix" aria-hidden="true">';
	foreach ( $characters as $character ) {
		if ( isset( $glyphs[ $character ] ) ) {
			$output .= '<span class="mwr-dot-digit" aria-hidden="true">';
			foreach ( $glyphs[ $character ] as $row ) {
				foreach ( str_split( $row ) as $pixel ) {
					$output .= '<i class="mwr-dot-pixel' . ( '1' === $pixel ? ' is-on' : '' ) . '"></i>';
				}
			}
			$output .= '</span>';
		} elseif ( ' ' === $character ) {
			$output .= '<span class="mwr-dot-space" aria-hidden="true"></span>';
		} else {
			$output .= '<span class="mwr-dot-separator">' . esc_html( $character ) . '</span>';
		}
	}
	$output .= '</span>';
	return $output;
}

/** Render the numeric characters as individual circular bubbles. */
function mwrhc_render_bubble_value( $formatted_count ) {
	$characters = preg_split( '//u', (string) $formatted_count, -1, PREG_SPLIT_NO_EMPTY );
	$output     = '<span class="mwr-bubble-counter" aria-hidden="true">';
	foreach ( $characters as $character ) {
		if ( ctype_digit( $character ) ) {
			$output .= '<span class="mwr-bubble-digit">' . esc_html( $character ) . '</span>';
		} else {
			$output .= '<span class="mwr-bubble-separator">' . esc_html( $character ) . '</span>';
		}
	}
	$output .= '</span>';
	return $output;
}

/** Render a counter value for the selected visual style. Every text output is escaped. */
function mwrhc_render_counter_value( $style, $count, $number_format = 'locale', $precision = 2 ) {
	$formatted = mwrhc_format_number( $count, $number_format );
	switch ( $style ) {
		case 'flip-clock':
			return mwrhc_render_flip_value( $formatted );
		case 'digital-watch':
			return mwrhc_render_seven_segment_value( $formatted );
		case 'dot-matrix':
			return mwrhc_render_dot_matrix_value( $formatted );
		case 'compact':
			return esc_html( mwrhc_compact_value( $count, $precision, $number_format ) );
		case 'bubble':
			return mwrhc_render_bubble_value( $formatted );
		default:
			return esc_html( $formatted );
	}
}

/** Shortcode: [mwrcounter] with optional per-instance appearance overrides. */
function mwrhc_shortcode( $atts ) {
	global $wpdb;
	static $counted_this_request = false;
	mwrhc_ensure_table();

	$atts = shortcode_atts(
		array(
			'start' => null,
			'style' => null,
			'animation' => null,
			'size' => null,
			'format' => null,
			'precision' => null,
		),
		$atts,
		'mwrcounter'
	);

	$count = mwrhc_get_value();
	if ( null !== $atts['start'] && '' !== $atts['start'] && 0 === $count ) {
		$count = absint( $atts['start'] );
		mwrhc_set_value( $count );
		update_option( MWR_COUNTER_OPTION_CURRENT, $count, false );
	}
	$previous_count = $count;

	$count_mode    = mwrhc_sanitize_count_mode( get_option( MWR_COUNTER_OPTION_COUNT_MODE, 'visitor' ) );
	$exclude_admin = absint( get_option( MWR_COUNTER_OPTION_EXCLUDE_ADMINS, 0 ) ) && is_user_logged_in() && current_user_can( 'manage_options' );
	if ( ! $counted_this_request ) {
		if ( ! $exclude_admin ) {
			$should_count = ( 'each-load' === $count_mode ) || ! isset( $_COOKIE['mwrcounter'] );
			if ( $should_count ) {
				$count++;
				mwrhc_set_value( $count );
				update_option( MWR_COUNTER_OPTION_CURRENT, $count, false );
			}
			if ( 'visitor' === $count_mode && ! isset( $_COOKIE['mwrcounter'] ) && ! headers_sent() ) {
				setcookie( 'mwrcounter', '1', time() + ( 30 * DAY_IN_SECONDS ), COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
			}
		}
		$counted_this_request = true;
	}

	$style = ( null !== $atts['style'] && '' !== $atts['style'] ) ? sanitize_key( $atts['style'] ) : sanitize_key( get_option( MWR_COUNTER_OPTION_STYLE, 'modern' ) );
	if ( ! in_array( $style, mwrhc_allowed_styles(), true ) ) {
		$style = 'modern';
	}
	$animation = ( null !== $atts['animation'] && '' !== $atts['animation'] ) ? (bool) absint( $atts['animation'] ) : (bool) get_option( MWR_COUNTER_OPTION_ANIMATION, 0 );
	$size      = ( null !== $atts['size'] && '' !== $atts['size'] ) ? mwrhc_sanitize_size( $atts['size'] ) : mwrhc_sanitize_size( get_option( MWR_COUNTER_OPTION_SIZE, 'normal' ) );
	$format    = ( null !== $atts['format'] && '' !== $atts['format'] ) ? mwrhc_sanitize_number_format( $atts['format'] ) : mwrhc_sanitize_number_format( get_option( MWR_COUNTER_OPTION_NUMBER_FORMAT, 'locale' ) );
	$precision = ( null !== $atts['precision'] && '' !== $atts['precision'] ) ? mwrhc_sanitize_compact_precision( $atts['precision'] ) : mwrhc_sanitize_compact_precision( get_option( MWR_COUNTER_OPTION_COMPACT_PRECISION, 2 ) );

	$formatted          = mwrhc_format_number( $count, $format );
	$previous_formatted = mwrhc_format_number( $previous_count, $format );
	$classes            = 'mwr-hit-counter mwr-counter-' . $style . ' mwr-counter-size-' . $size . ( $animation && 'plain' !== $style ? ' mwr-counter-animated' : '' );
	$visible            = mwrhc_render_counter_value( $style, $count, $format, $precision );
	$aria_value         = $formatted;

	return sprintf(
		'<span class="%1$s" data-mwr-value="%2$s" data-mwr-previous="%3$s" aria-label="%4$s">%5$s</span>',
		esc_attr( $classes ),
		esc_attr( $formatted ),
		esc_attr( $previous_formatted ),
		esc_attr( sprintf( __( 'Hit count: %s', 'mwr-hit-counter' ), $aria_value ) ),
		$visible
	);
}
add_shortcode( 'mwrcounter', 'mwrhc_shortcode' );

/** Dynamic Gutenberg block callback; shares the counter logic with the shortcode. */
function mwrhc_render_block( $attributes ) {
	$attributes = is_array( $attributes ) ? $attributes : array();
	if ( isset( $attributes['counterStyle'] ) ) {
		$attributes['style'] = $attributes['counterStyle'];
		unset( $attributes['counterStyle'] );
	}
	return mwrhc_shortcode( $attributes );
}

/** Dashboard widget. */
function mwrhc_dashboard_widget() {
	wp_add_dashboard_widget( 'mwrhc_dashboard_widget', __( 'MWR Hit Counter', 'mwr-hit-counter' ), 'mwrhc_dashboard_widget_render' );
}
add_action( 'wp_dashboard_setup', 'mwrhc_dashboard_widget' );

function mwrhc_dashboard_widget_render() {
	$count = mwrhc_get_value();
	?>
	<p><strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong> <?php esc_html_e( 'hits recorded.', 'mwr-hit-counter' ); ?></p>
	<p><a href="options-general.php?page=mwr-hit-counter"><?php esc_html_e( 'Configure the counter', 'mwr-hit-counter' ); ?></a></p>
	<?php
}
