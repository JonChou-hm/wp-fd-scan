<?php
/**
 * Plugin Name: EnConvert HEIC to SVG
 * Description: Add a HEIC-to-SVG image converter to any WordPress page or post via shortcode. Powered by the EnConvert API.
 * Version:     1.0.0
 * Author:      EnConvert
 * Author URI:  https://enconvert.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: enconvert-heic-to-svg
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'ENCONVERT_HEIC_TO_SVG_API_BASE' ) ) {
    define( 'ENCONVERT_HEIC_TO_SVG_API_BASE', 'https://api.enconvert.com' );
}
if ( ! defined( 'ENCONVERT_HEIC_TO_SVG_ENDPOINT' ) ) {
    define( 'ENCONVERT_HEIC_TO_SVG_ENDPOINT', 'heic-to-svg' );
}
if ( ! defined( 'ENCONVERT_HEIC_TO_SVG_VERSION' ) ) {
    define( 'ENCONVERT_HEIC_TO_SVG_VERSION', '1.0.0' );
}

/* ----- Settings page ---------------------------------------------- */

add_action( 'admin_menu', 'enconvert_heic_to_svg_admin_menu' );
function enconvert_heic_to_svg_admin_menu() {
    add_options_page(
        esc_html__( 'EnConvert HEIC to SVG', 'enconvert-heic-to-svg' ),
        esc_html__( 'EnConvert HEIC to SVG', 'enconvert-heic-to-svg' ),
        'manage_options',
        'enconvert-heic-to-svg',
        'enconvert_heic_to_svg_settings_page'
    );
}

add_action( 'admin_init', 'enconvert_heic_to_svg_admin_init' );
function enconvert_heic_to_svg_admin_init() {
    register_setting( 'enconvert_heic_to_svg_settings', 'enconvert_heic_to_svg_api_key', array(
        'type'              => 'string',
        'sanitize_callback' => 'enconvert_heic_to_svg_sanitize_api_key',
        'default'           => '',
    ) );
    register_setting( 'enconvert_heic_to_svg_settings', 'enconvert_heic_to_svg_max_file_mb', array(
        'type'              => 'integer',
        'sanitize_callback' => 'enconvert_heic_to_svg_sanitize_max_mb',
        'default'           => 5,
    ) );
    register_setting( 'enconvert_heic_to_svg_settings', 'enconvert_heic_to_svg_show_branding', array(
        'type'              => 'boolean',
        'sanitize_callback' => 'enconvert_heic_to_svg_sanitize_bool',
        'default'           => false,
    ) );

    add_settings_section( 'enconvert_heic_to_svg_main', '', '__return_false', 'enconvert-heic-to-svg' );

    add_settings_field(
        'enconvert_heic_to_svg_api_key_field',
        esc_html__( 'Public API Key', 'enconvert-heic-to-svg' ),
        'enconvert_heic_to_svg_render_api_key_field',
        'enconvert-heic-to-svg',
        'enconvert_heic_to_svg_main'
    );
    add_settings_field(
        'enconvert_heic_to_svg_max_file_mb_field',
        esc_html__( 'Max upload size (MB)', 'enconvert-heic-to-svg' ),
        'enconvert_heic_to_svg_render_max_mb_field',
        'enconvert-heic-to-svg',
        'enconvert_heic_to_svg_main'
    );
    add_settings_field(
        'enconvert_heic_to_svg_show_branding_field',
        esc_html__( 'EnConvert branding', 'enconvert-heic-to-svg' ),
        'enconvert_heic_to_svg_render_show_branding_field',
        'enconvert-heic-to-svg',
        'enconvert_heic_to_svg_main'
    );
}

function enconvert_heic_to_svg_sanitize_api_key( $value ) {
    $value = trim( sanitize_text_field( (string) $value ) );
    if ( $value === '' ) {
        return '';
    }
    if ( ! preg_match( '/^pk_[A-Za-z0-9_-]{42,}$/', $value ) ) {
        add_settings_error(
            'enconvert_heic_to_svg_api_key',
            'invalid_api_key',
            esc_html__( 'API key must be a public key starting with "pk_" and at least 45 characters total.', 'enconvert-heic-to-svg' )
        );
        return get_option( 'enconvert_heic_to_svg_api_key', '' );
    }
    return $value;
}

function enconvert_heic_to_svg_sanitize_max_mb( $value ) {
    $value = intval( $value );
    if ( $value < 1 )    $value = 1;
    if ( $value > 100 )  $value = 100;
    return $value;
}

function enconvert_heic_to_svg_sanitize_bool( $value ) {
    return ( $value === '1' || $value === 1 || $value === true || $value === 'on' || $value === 'true' );
}

function enconvert_heic_to_svg_render_api_key_field() {
    printf(
        '<input type="text" name="enconvert_heic_to_svg_api_key" value="%s" class="regular-text" placeholder="pk_..." autocomplete="off" spellcheck="false" />',
        esc_attr( get_option( 'enconvert_heic_to_svg_api_key', '' ) )
    );
    echo '<p class="description">' . esc_html__( 'Use a public key (starts with pk_) generated in your EnConvert dashboard. Add this site\'s domain to the key\'s allowed domains list.', 'enconvert-heic-to-svg' ) . '</p>';
}

function enconvert_heic_to_svg_render_max_mb_field() {
    printf(
        '<input type="number" name="enconvert_heic_to_svg_max_file_mb" value="%d" min="1" max="100" step="1" />',
        intval( get_option( 'enconvert_heic_to_svg_max_file_mb', 5 ) )
    );
}

function enconvert_heic_to_svg_render_show_branding_field() {
    $checked = get_option( 'enconvert_heic_to_svg_show_branding', false ) ? 'checked' : '';
    echo '<label><input type="checkbox" name="enconvert_heic_to_svg_show_branding" value="1" ' . esc_attr( $checked ) . ' /> ';
    echo esc_html__( 'Show a "Powered by EnConvert" link in the widget footer.', 'enconvert-heic-to-svg' ) . '</label>';
    echo '<p class="description">' . esc_html__( 'Off by default. Enable this to display a small "Powered by EnConvert" credit in the widget footer.', 'enconvert-heic-to-svg' ) . '</p>';
}

function enconvert_heic_to_svg_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $dashboard_url = 'https://enconvert.com/dashboard';
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__( 'EnConvert HEIC to SVG', 'enconvert-heic-to-svg' ); ?></h1>
        <p>
            <?php
            $link = '<a href="' . esc_url( $dashboard_url ) . '" target="_blank" rel="noopener" title="' . esc_attr__( 'Open the EnConvert dashboard', 'enconvert-heic-to-svg' ) . '">' . esc_html__( 'your EnConvert dashboard', 'enconvert-heic-to-svg' ) . '</a>';
            /* translators: %s is a link to the EnConvert dashboard */
            echo wp_kses_post( sprintf( __( 'Generate a public API key (pk_*) at %s, add this site\'s domain to its allowed domains, then paste the key below.', 'enconvert-heic-to-svg' ), $link ) );
            ?>
        </p>
        <form method="post" action="options.php">
            <?php
            settings_fields( 'enconvert_heic_to_svg_settings' );
            do_settings_sections( 'enconvert-heic-to-svg' );
            submit_button();
            ?>
        </form>
        <h2><?php echo esc_html__( 'Shortcode', 'enconvert-heic-to-svg' ); ?></h2>
        <p><code>[enconvert_heic_to_svg]</code></p>
    </div>
    <?php
}

/* ----- Plugin action link ----------------------------------------- */

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'enconvert_heic_to_svg_action_links' );
function enconvert_heic_to_svg_action_links( $links ) {
    $url   = esc_url( admin_url( 'options-general.php?page=enconvert-heic-to-svg' ) );
    $label = esc_html__( 'Settings', 'enconvert-heic-to-svg' );
    $title = esc_attr__( 'Open EnConvert HEIC to SVG settings', 'enconvert-heic-to-svg' );
    array_unshift( $links, '<a href="' . $url . '" title="' . $title . '">' . $label . '</a>' );
    return $links;
}

/* ----- Asset registration ----------------------------------------- */

add_action( 'wp_enqueue_scripts', 'enconvert_heic_to_svg_register_assets' );
function enconvert_heic_to_svg_register_assets() {
    wp_register_style(
        'enconvert-heic-to-svg',
        plugins_url( 'css/enconvert-heic-to-svg.css', __FILE__ ),
        array(),
        ENCONVERT_HEIC_TO_SVG_VERSION
    );
    wp_register_script(
        'enconvert-heic-to-svg',
        plugins_url( 'js/enconvert-heic-to-svg.js', __FILE__ ),
        array(),
        ENCONVERT_HEIC_TO_SVG_VERSION,
        true
    );
}

/* ----- Shortcode -------------------------------------------------- */

add_shortcode( 'enconvert_heic_to_svg', 'enconvert_heic_to_svg_shortcode' );
function enconvert_heic_to_svg_shortcode( $atts ) {
    $atts = shortcode_atts( array(), $atts, 'enconvert_heic_to_svg' );

    $api_key = get_option( 'enconvert_heic_to_svg_api_key', '' );
    if ( ! preg_match( '/^pk_[A-Za-z0-9_-]{42,}$/', $api_key ) ) {
        if ( current_user_can( 'manage_options' ) ) {
            $url   = esc_url( admin_url( 'options-general.php?page=enconvert-heic-to-svg' ) );
            $title = esc_attr__( 'Open plugin settings', 'enconvert-heic-to-svg' );
            return '<p style="color:#a00"><strong>EnConvert:</strong> ' .
                esc_html__( 'Public API key not configured.', 'enconvert-heic-to-svg' ) . ' ' .
                '<a href="' . $url . '" title="' . $title . '">' .
                esc_html__( 'Configure it here.', 'enconvert-heic-to-svg' ) .
                '</a></p>';
        }
        return '';
    }

    wp_enqueue_style( 'enconvert-heic-to-svg' );
    wp_enqueue_script( 'enconvert-heic-to-svg' );

    $max_mb        = intval( get_option( 'enconvert_heic_to_svg_max_file_mb', 5 ) );
    $max_bytes     = $max_mb * 1024 * 1024;
    $show_branding = (bool) get_option( 'enconvert_heic_to_svg_show_branding', false );
    $instance      = wp_unique_id( 'enconvert-heic-to-svg-' );

    $config = array(
        'apiBase'       => ENCONVERT_HEIC_TO_SVG_API_BASE,
        'apiKey'        => $api_key,
        'endpoint'      => ENCONVERT_HEIC_TO_SVG_ENDPOINT,
        'maxBytes'      => $max_bytes,
        'outExt'        => 'svg',
        'i18n'          => array(
            'no_file'  => __( 'Please choose a file.', 'enconvert-heic-to-svg' ),
            /* translators: %d is the maximum upload size in megabytes */
            'too_big'  => __( 'File is too large. Max size is %d MB.', 'enconvert-heic-to-svg' ),
            'working'  => __( 'Converting…', 'enconvert-heic-to-svg' ),
            'failed'   => __( 'Conversion failed.', 'enconvert-heic-to-svg' ),
            'download' => __( 'Download SVG', 'enconvert-heic-to-svg' ),
        ),
    );

    $config_json = wp_json_encode( $config );

    ob_start();
    ?>
    <div class="enconvert-heic-to-svg-wrap" id="<?php echo esc_attr( $instance ); ?>" data-enconvert-config="<?php echo esc_attr( $config_json ); ?>">
        <form class="enconvert-heic-to-svg-form" enctype="multipart/form-data" novalidate>
            <label class="enconvert-heic-to-svg-label" for="<?php echo esc_attr( $instance ); ?>-file">
                <?php esc_html_e( 'Choose a file (.heic, .heif)', 'enconvert-heic-to-svg' ); ?>
            </label>
            <input type="file" id="<?php echo esc_attr( $instance ); ?>-file" class="enconvert-heic-to-svg-file" name="file" accept=".heic,.heif,image/heic,image/heif" required />
            <button type="submit" class="enconvert-heic-to-svg-submit">
                <?php esc_html_e( 'Convert to SVG', 'enconvert-heic-to-svg' ); ?>
            </button>
            <div class="enconvert-heic-to-svg-status" role="status" aria-live="polite"></div>
            <div class="enconvert-heic-to-svg-result"></div>
        </form>
        <?php if ( $show_branding ) : ?>
        <div class="enconvert-heic-to-svg-branding">
            <a href="https://enconvert.com" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Visit EnConvert', 'enconvert-heic-to-svg' ); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" aria-hidden="true" focusable="false"><rect width="256" height="256" rx="56.32" fill="#143459"/><g transform="translate(46.08 46.08)"><path d="M127.79 52.43A45.88 45.88 0 1 0 127.79 111.41" stroke="#fff" stroke-width="11.47" fill="none" stroke-linecap="round"/><path d="M108.13 32.77 131.07 52.43 108.13 72.09" stroke="#fff" stroke-width="11.47" fill="none" stroke-linecap="round" stroke-linejoin="round"/><circle cx="81.92" cy="81.92" r="9.01" fill="#fff"/></g></svg>
                <span><?php esc_html_e( 'Powered by EnConvert', 'enconvert-heic-to-svg' ); ?></span>
            </a>
        </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}
