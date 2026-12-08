<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fepo_Gdpr_Scanner_Admin — WP Admin page + AJAX handler.
 *
 * Registers its page below the shared "fepo" admin menu (includes/class-fepo-hub.php),
 * enqueues the admin JS, renders the scan UI, and handles the AJAX scan request.
 */
class Fepo_Gdpr_Scanner_Admin {

    /**
     * Page slug (unchanged since 1.0.0, so admin.php?page=fepo-gdpr-scanner keeps working).
     */
    const PAGE = 'fepo-gdpr-scanner';

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register all hooks.
     */
    public function init() {
        add_filter( 'fepo_hub_register',       array( $this, 'hub_entry' ) );
        add_action( 'admin_enqueue_scripts',   array( $this, 'enqueue_scripts' ) );
        add_action( 'wp_ajax_fepo_gdpr_scan',  array( $this, 'ajax_scan' ) );
    }

    /**
     * Entry for the shared "fepo" menu (filter 'fepo_hub_register', see includes/class-fepo-hub.php).
     *
     * @param array $entries Entries of the other fepo plugins.
     * @return array
     */
    public function hub_entry( $entries ) {
        $entries   = is_array( $entries ) ? $entries : array();
        $entries[] = array(
            'id'         => 'fepo-gdpr-scanner',
            'page'       => self::PAGE,
            'title'      => __( 'fepo — GDPR Cookie Scanner', 'fepo-gdpr-scanner' ),
            'menu_title' => __( 'GDPR Scanner', 'fepo-gdpr-scanner' ),
            'capability' => 'manage_options',
            'callback'   => array( $this, 'render_page' ),
            'order'      => 20,
            'strings'    => self::hub_strings(),
        );
        return $entries;
    }

    /**
     * Translated texts of the hub overview (the shared hub file has no text domain of its own).
     *
     * @return array<string,string>
     */
    public static function hub_strings() {
        return array(
            'overview'                       => __( 'Overview', 'fepo-gdpr-scanner' ),
            'heading'                        => __( 'fepo plugins', 'fepo-gdpr-scanner' ),
            'intro'                          => __( 'All fepo plugins at a glance. Each one works on its own; active plugins appear in this menu.', 'fepo-gdpr-scanner' ),
            'active'                         => __( 'Active', 'fepo-gdpr-scanner' ),
            'inactive'                       => __( 'Installed, not active', 'fepo-gdpr-scanner' ),
            'missing'                        => __( 'Not installed', 'fepo-gdpr-scanner' ),
            'open'                           => __( 'Open', 'fepo-gdpr-scanner' ),
            'activate'                       => __( 'Activate', 'fepo-gdpr-scanner' ),
            'plugins'                        => __( 'Go to Plugins', 'fepo-gdpr-scanner' ),
            'wporg'                          => __( 'View on wordpress.org', 'fepo-gdpr-scanner' ),
            'new_tab'                        => __( '(opens in a new tab)', 'fepo-gdpr-scanner' ),
            'desc_fepo-audit'                => __( 'Audits the performance, AI visibility (GEO) and GDPR compliance of your site, right in the WordPress dashboard.', 'fepo-gdpr-scanner' ),
            'desc_fepo-gdpr-scanner'         => __( 'Checks whether your cookie banner actually works: trackers that load before consent.', 'fepo-gdpr-scanner' ),
            'desc_fepo-image-font-optimizer' => __( 'Compresses images to AVIF/WebP on your own server (unlimited and free with PHP-Imagick) and serves fonts locally.', 'fepo-gdpr-scanner' ),
            'desc_fepo-csp-security-headers' => __( 'Scans your pages, builds one Content-Security-Policy and sends it with the other security headers.', 'fepo-gdpr-scanner' ),
        );
    }

    /**
     * Whether $hook is the scanner page. Matches the end only: below the shared menu the hook
     * is 'fepo_page_fepo-gdpr-scanner', but the prefix comes from the parent menu title.
     *
     * @param string $hook Hook suffix or screen id.
     * @return bool
     */
    public static function is_own_page( $hook ) {
        $end = '_page_' . self::PAGE;
        return is_string( $hook ) && strlen( $hook ) > strlen( $end ) && substr( $hook, -strlen( $end ) ) === $end;
    }

    /**
     * Enqueue admin JS and CSS only on our own page.
     *
     * @param string $hook_suffix Current admin page hook suffix.
     */
    public function enqueue_scripts( $hook_suffix ) {
        if ( ! self::is_own_page( $hook_suffix ) ) {
            return;
        }

        wp_enqueue_style(
            'fepo-gdpr-scanner-admin',
            FEPO_GDPR_PLUGIN_URL . 'admin/css/scanner.css',
            array(),
            FEPO_GDPR_VERSION
        );

        wp_enqueue_script(
            'fepo-gdpr-scanner-admin',
            FEPO_GDPR_PLUGIN_URL . 'admin/js/scanner.js',
            array(),
            FEPO_GDPR_VERSION,
            true
        );

        // Pass AJAX URL, nonce, and i18n strings to JS via wp_localize_script.
        wp_localize_script(
            'fepo-gdpr-scanner-admin',
            'fepoGdprScanner',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'fepo_gdpr_scan' ),
                'siteUrl' => esc_url( get_site_url() ),
                'i18n'    => array(
                    // General
                    'scanning'              => __( 'Scanning…', 'fepo-gdpr-scanner' ),
                    'scan_fail'             => __( 'Scan failed. Please try again.', 'fepo-gdpr-scanner' ),
                    'scan_result'           => __( 'Scan result', 'fepo-gdpr-scanner' ),
                    // Status-level banners
                    'status_green'          => __( '&#10003; No trackers found in the source code', 'fepo-gdpr-scanner' ),
                    /* translators: %1$d: number of trackers found, %2$s: detected cookie banner / CMP name */
                    'status_yellow_prefix'  => __( '&#9888; %1$d tracker(s) found in the source code — cookie banner detected (%2$s), but only the full scan shows whether it actually blocks them BEFORE consent.', 'fepo-gdpr-scanner' ),
                    /* translators: %d: number of trackers found */
                    'status_red_no_cmp'     => __( '&#9888; %d tracker(s) found in the source code — NO cookie banner detected. These trackers very likely load without consent.', 'fepo-gdpr-scanner' ),
                    // CMP section
                    'cmp_detected_prefix'   => __( 'Cookie banner:', 'fepo-gdpr-scanner' ),
                    'cmp_not_detected'      => __( 'No cookie banner detected', 'fepo-gdpr-scanner' ),
                    // Tracker list
                    'tracker_list_title'    => __( 'Trackers found', 'fepo-gdpr-scanner' ),
                    'tracker_col_name'      => __( 'Name', 'fepo-gdpr-scanner' ),
                    'tracker_col_category'  => __( 'Category', 'fepo-gdpr-scanner' ),
                    'tracker_col_severity'  => __( 'Severity', 'fepo-gdpr-scanner' ),
                    // Probable source
                    'probable_source_label' => __( 'These trackers probably originate from:', 'fepo-gdpr-scanner' ),
                    // Note / disclaimer
                    'note_label'            => __( 'Note:', 'fepo-gdpr-scanner' ),
                    // Upsell CTA
                    'upsell_btn'            => __( 'Run three-phase scan (free)', 'fepo-gdpr-scanner' ),
                    'upsell_note'           => __( 'Also checks JS trackers and whether they actually load before consent.', 'fepo-gdpr-scanner' ),
                    'upsell_external'       => __( 'Opens dsgvochecker.de, a free external service by fepo. Optional — this plugin works fully without it.', 'fepo-gdpr-scanner' ),
                ),
            )
        );
    }

    /**
     * Render the admin page HTML.
     */
    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $site_url = get_site_url();
        ?>
        <div class="wrap fepo-gdpr-wrap">
            <h1 class="fepo-gdpr-title">
                <span class="fepo-gdpr-logo">fe<span style="color:#ff4900">po</span></span>
                <?php esc_html_e( 'GDPR Cookie Scanner', 'fepo-gdpr-scanner' ); ?>
            </h1>
            <div class="fepo-gdpr-card">

            <p class="description"><?php esc_html_e( 'Checks whether your website\'s cookie banner is effective — i.e. whether trackers load before visitors consent.', 'fepo-gdpr-scanner' ); ?></p>
            <p class="description"><?php esc_html_e( 'The check runs locally on your server and transmits no visitor data.', 'fepo-gdpr-scanner' ); ?></p>

            <div class="fepo-gdpr-scan-box">
                <p class="fepo-gdpr-url">
                    <span class="fepo-gdpr-url-label"><?php esc_html_e( 'URL to check:', 'fepo-gdpr-scanner' ); ?></span>
                    <strong><?php echo esc_url( $site_url ); ?></strong>
                </p>

                <p>
                    <button type="button" id="fepo-gdpr-scan-btn" class="button button-primary">
                        <?php esc_html_e( 'Check now', 'fepo-gdpr-scanner' ); ?>
                    </button>
                    <span id="fepo-gdpr-scan-status" style="display:none;margin-left:10px"></span>
                </p>
            </div>

            <div id="fepo-gdpr-results" style="margin-top:24px;max-width:700px">
                <?php // Results are injected here by scanner.js after a successful AJAX call. ?>
            </div>

            </div><!-- /fepo-gdpr-card -->
            <p class="fepo-gdpr-plugin-version">fepo GDPR Scanner v<?php echo esc_html( FEPO_GDPR_VERSION ); ?></p>
        </div><!-- /wrap -->
        <?php
    }

    /**
     * AJAX handler — wp_ajax_fepo_gdpr_scan.
     *
     * Verifies nonce + capability, calls the engine, returns JSON.
     */
    public function ajax_scan() {
        // Capability check.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'fepo-gdpr-scanner' ), 403 );
        }

        // Nonce verification.
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'fepo_gdpr_scan' ) ) {
            wp_send_json_error( __( 'Security check failed.', 'fepo-gdpr-scanner' ), 403 );
        }

        $url    = get_site_url();
        $engine = new Fepo_Gdpr_Scanner_Engine();
        $result = $engine->scan( $url );

        wp_send_json_success( $result );
    }
}
