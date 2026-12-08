<?php
/**
 * Plugin Name: EnConvert URL to PDF
 * Description: Add a URL-to-PDF converter to any page or post via shortcode. Visitors paste a URL and download a PDF, with the conversion handled by api.enconvert.com.
 * Version:     1.0.1
 * Author:      EnConvert
 * Author URI:  https://enconvert.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: enconvert-url-to-pdf
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'ENCONVERT_URL_TO_PDF_API_BASE' ) ) {
    define( 'ENCONVERT_URL_TO_PDF_API_BASE', 'https://api.enconvert.com' );
}
if ( ! defined( 'ENCONVERT_URL_TO_PDF_ENDPOINT' ) ) {
    define( 'ENCONVERT_URL_TO_PDF_ENDPOINT', 'url-to-pdf' );
}
if ( ! defined( 'ENCONVERT_URL_TO_PDF_VERSION' ) ) {
    define( 'ENCONVERT_URL_TO_PDF_VERSION', '1.0.1' );
}

/* ----- Settings page ---------------------------------------------- */

add_action( 'admin_menu', 'enconvert_url_to_pdf_admin_menu' );
function enconvert_url_to_pdf_admin_menu() {
    add_options_page(
        esc_html__( 'EnConvert URL to PDF', 'enconvert-url-to-pdf' ),
        esc_html__( 'EnConvert URL to PDF', 'enconvert-url-to-pdf' ),
        'manage_options',
        'enconvert-url-to-pdf',
        'enconvert_url_to_pdf_settings_page'
    );
}

add_action( 'admin_init', 'enconvert_url_to_pdf_admin_init' );
function enconvert_url_to_pdf_admin_init() {
    register_setting( 'enconvert_url_to_pdf_settings', 'enconvert_url_to_pdf_api_key', array(
        'type'              => 'string',
        'sanitize_callback' => 'enconvert_url_to_pdf_sanitize_api_key',
        'default'           => '',
    ) );
    register_setting( 'enconvert_url_to_pdf_settings', 'enconvert_url_to_pdf_show_branding', array(
        'type'              => 'boolean',
        'sanitize_callback' => 'enconvert_url_to_pdf_sanitize_bool',
        'default'           => false,
    ) );

    add_settings_section( 'enconvert_url_to_pdf_main', '', '__return_false', 'enconvert-url-to-pdf' );

    add_settings_field(
        'enconvert_url_to_pdf_api_key_field',
        esc_html__( 'Public API Key', 'enconvert-url-to-pdf' ),
        'enconvert_url_to_pdf_render_api_key_field',
        'enconvert-url-to-pdf',
        'enconvert_url_to_pdf_main'
    );
    add_settings_field(
        'enconvert_url_to_pdf_show_branding_field',
        esc_html__( 'EnConvert branding', 'enconvert-url-to-pdf' ),
        'enconvert_url_to_pdf_render_show_branding_field',
        'enconvert-url-to-pdf',
        'enconvert_url_to_pdf_main'
    );
}

function enconvert_url_to_pdf_sanitize_api_key( $value ) {
    $value = trim( sanitize_text_field( (string) $value ) );
    if ( $value === '' ) {
        return '';
    }
    if ( ! preg_match( '/^pk_[A-Za-z0-9_-]{42,}$/', $value ) ) {
        add_settings_error(
            'enconvert_url_to_pdf_api_key',
            'invalid_api_key',
            esc_html__( 'API key must be a public key starting with "pk_" and at least 45 characters total.', 'enconvert-url-to-pdf' )
        );
        return get_option( 'enconvert_url_to_pdf_api_key', '' );
    }
    return $value;
}

function enconvert_url_to_pdf_render_api_key_field() {
    printf(
        '<input type="text" name="enconvert_url_to_pdf_api_key" value="%s" class="regular-text" placeholder="pk_..." autocomplete="off" spellcheck="false" />',
        esc_attr( get_option( 'enconvert_url_to_pdf_api_key', '' ) )
    );
    echo '<p class="description">' . esc_html__( 'Use a public key (starts with pk_) generated in your EnConvert dashboard. Add this site\'s domain to the key\'s allowed domains list.', 'enconvert-url-to-pdf' ) . '</p>';
}

function enconvert_url_to_pdf_sanitize_bool( $value ) {
    return ( $value === '1' || $value === 1 || $value === true || $value === 'on' || $value === 'true' );
}

function enconvert_url_to_pdf_render_show_branding_field() {
    $checked = get_option( 'enconvert_url_to_pdf_show_branding', false ) ? 'checked' : '';
    echo '<label><input type="checkbox" name="enconvert_url_to_pdf_show_branding" value="1" ' . esc_attr( $checked ) . ' /> ';
    echo esc_html__( 'Show a "Powered by EnConvert" link in the widget footer.', 'enconvert-url-to-pdf' ) . '</label>';
    echo '<p class="description">' . esc_html__( 'Off by default. Enable this to display a small "Powered by EnConvert" credit in the widget footer.', 'enconvert-url-to-pdf' ) . '</p>';
}

function enconvert_url_to_pdf_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $dashboard_url = 'https://enconvert.com/dashboard';
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__( 'EnConvert URL to PDF', 'enconvert-url-to-pdf' ); ?></h1>
        <p>
            <?php
            $link = '<a href="' . esc_url( $dashboard_url ) . '" target="_blank" rel="noopener" title="' . esc_attr__( 'Open the EnConvert dashboard', 'enconvert-url-to-pdf' ) . '">' . esc_html__( 'your EnConvert dashboard', 'enconvert-url-to-pdf' ) . '</a>';
            /* translators: %s is a link to the EnConvert dashboard */
            echo wp_kses_post( sprintf( __( 'Generate a public API key (pk_*) at %s, add this site\'s domain to its allowed domains, then paste the key below.', 'enconvert-url-to-pdf' ), $link ) );
            ?>
        </p>
        <form method="post" action="options.php">
            <?php
            settings_fields( 'enconvert_url_to_pdf_settings' );
            do_settings_sections( 'enconvert-url-to-pdf' );
            submit_button();
            ?>
        </form>
        <h2><?php echo esc_html__( 'Shortcode', 'enconvert-url-to-pdf' ); ?></h2>
        <p><code>[enconvert_url_to_pdf]</code></p>
    </div>
    <?php
}

/* ----- Plugin action link ----------------------------------------- */

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'enconvert_url_to_pdf_action_links' );
function enconvert_url_to_pdf_action_links( $links ) {
    $url   = esc_url( admin_url( 'options-general.php?page=enconvert-url-to-pdf' ) );
    $label = esc_html__( 'Settings', 'enconvert-url-to-pdf' );
    $title = esc_attr__( 'Open EnConvert URL to PDF settings', 'enconvert-url-to-pdf' );
    array_unshift( $links, '<a href="' . $url . '" title="' . $title . '">' . $label . '</a>' );
    return $links;
}

/* ----- Asset registration ----------------------------------------- */

add_action( 'wp_enqueue_scripts', 'enconvert_url_to_pdf_register_assets' );
function enconvert_url_to_pdf_register_assets() {
    wp_register_style(
        'enconvert-url-to-pdf',
        plugins_url( 'css/enconvert-url-to-pdf.css', __FILE__ ),
        array(),
        ENCONVERT_URL_TO_PDF_VERSION
    );
    wp_register_script(
        'enconvert-url-to-pdf',
        plugins_url( 'js/enconvert-url-to-pdf.js', __FILE__ ),
        array(),
        ENCONVERT_URL_TO_PDF_VERSION,
        true
    );
}

/* ----- Shortcode -------------------------------------------------- */

add_shortcode( 'enconvert_url_to_pdf', 'enconvert_url_to_pdf_shortcode' );
function enconvert_url_to_pdf_shortcode( $atts ) {
    $atts = shortcode_atts( array(), $atts, 'enconvert_url_to_pdf' );

    $api_key = get_option( 'enconvert_url_to_pdf_api_key', '' );
    if ( ! preg_match( '/^pk_[A-Za-z0-9_-]{42,}$/', $api_key ) ) {
        if ( current_user_can( 'manage_options' ) ) {
            $url   = esc_url( admin_url( 'options-general.php?page=enconvert-url-to-pdf' ) );
            $title = esc_attr__( 'Open plugin settings', 'enconvert-url-to-pdf' );
            return '<p style="color:#a00"><strong>EnConvert:</strong> ' .
                esc_html__( 'Public API key not configured.', 'enconvert-url-to-pdf' ) . ' ' .
                '<a href="' . $url . '" title="' . $title . '">' .
                esc_html__( 'Configure it here.', 'enconvert-url-to-pdf' ) .
                '</a></p>';
        }
        return '';
    }

    wp_enqueue_style( 'enconvert-url-to-pdf' );
    wp_enqueue_script( 'enconvert-url-to-pdf' );

    $show_branding = (bool) get_option( 'enconvert_url_to_pdf_show_branding', false );
    $instance      = wp_unique_id( 'enconvert-url-to-pdf-' );

    $config = array(
        'apiBase'      => ENCONVERT_URL_TO_PDF_API_BASE,
        'apiKey'       => $api_key,
        'endpoint'     => ENCONVERT_URL_TO_PDF_ENDPOINT,
        'outExt'       => 'pdf',
        'i18n'         => array(
            'no_url'   => __( 'Please enter a URL.', 'enconvert-url-to-pdf' ),
            'bad_url'  => __( 'Please enter a valid http(s) URL.', 'enconvert-url-to-pdf' ),
            'working'  => __( 'Converting…', 'enconvert-url-to-pdf' ),
            'failed'   => __( 'Conversion failed.', 'enconvert-url-to-pdf' ),
            'download' => __( 'Download PDF', 'enconvert-url-to-pdf' ),
        ),
    );

    $config_json = wp_json_encode( $config );

    ob_start();
    ?>
    <div class="enconvert-url-to-pdf-wrap" id="<?php echo esc_attr( $instance ); ?>" data-enconvert-config="<?php echo esc_attr( $config_json ); ?>">
        <form class="enconvert-url-to-pdf-form" novalidate>
            <label class="enconvert-url-to-pdf-label" for="<?php echo esc_attr( $instance ); ?>-url">
                <?php esc_html_e( 'Enter a URL to convert', 'enconvert-url-to-pdf' ); ?>
            </label>
            <input type="url" id="<?php echo esc_attr( $instance ); ?>-url" class="enconvert-url-to-pdf-url" name="url" placeholder="https://example.com" required />
            <button type="submit" class="enconvert-url-to-pdf-submit">
                <?php esc_html_e( 'Convert to PDF', 'enconvert-url-to-pdf' ); ?>
            </button>
            <div class="enconvert-url-to-pdf-status" role="status" aria-live="polite"></div>
            <div class="enconvert-url-to-pdf-result"></div>
        </form>
        <?php if ( $show_branding ) : ?>
        <div class="enconvert-url-to-pdf-branding">
            <a href="https://enconvert.com" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Visit EnConvert', 'enconvert-url-to-pdf' ); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" aria-hidden="true" focusable="false"><rect width="256" height="256" rx="56.32" fill="#143459"/><g transform="translate(46.08 46.08)"><path d="M127.79 52.43A45.88 45.88 0 1 0 127.79 111.41" stroke="#fff" stroke-width="11.47" fill="none" stroke-linecap="round"/><path d="M108.13 32.77 131.07 52.43 108.13 72.09" stroke="#fff" stroke-width="11.47" fill="none" stroke-linecap="round" stroke-linejoin="round"/><circle cx="81.92" cy="81.92" r="9.01" fill="#fff"/></g></svg>
                <span><?php esc_html_e( 'Powered by EnConvert', 'enconvert-url-to-pdf' ); ?></span>
            </a>
        </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}
