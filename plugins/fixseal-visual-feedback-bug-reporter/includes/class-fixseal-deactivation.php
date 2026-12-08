<?php
/**
 * FixSeal — Deactivation feedback modal
 *
 * Shown on plugins.php when the user clicks "Deactivate" for this plugin.
 * Captures a reason, optionally deletes all saved plugin data, then proceeds
 * with the normal WordPress deactivation flow.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FixSeal_Deactivation {

    public function __construct() {
        add_action( 'admin_enqueue_scripts', [ $this, 'maybe_enqueue' ] );
        add_action( 'wp_ajax_fixseal_deactivation_feedback', [ $this, 'handle_ajax' ] );
        add_action( 'wp_ajax_fixseal_delete_all_data',        [ $this, 'handle_delete_data' ] );
    }

    /** Only output on plugins.php */
    public function maybe_enqueue( $hook ) {
        if ( 'plugins.php' !== $hook ) {
            return;
        }
        add_action( 'admin_footer', [ $this, 'render' ] );

        $deact_data = [
            'pluginBasename' => plugin_basename( FIXSEAL_PLUGIN_DIR . 'fixseal.php' ),
            'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
            'nonce'          => wp_create_nonce( 'fixseal_deactivation' ),
        ];

        wp_enqueue_style( 'fixseal-deactivation', FIXSEAL_PLUGIN_URL . 'assets/css/deactivation.css', [], FIXSEAL_VERSION );
        wp_enqueue_script( 'fixseal-deactivation', FIXSEAL_PLUGIN_URL . 'assets/js/deactivation.js', [], FIXSEAL_VERSION, true );
        wp_localize_script( 'fixseal-deactivation', 'fixsealDeactivationData', $deact_data );
    }

    // ─── AJAX: save feedback ─────────────────────────────────────────────────

    public function handle_ajax() {
        check_ajax_referer( 'fixseal_deactivation', 'nonce' );
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $reason  = sanitize_text_field( wp_unslash( $_POST['reason']  ?? '' ) );
        $details = sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) );

        // Store feedback for potential future analytics export
        update_option( 'fixseal_deactivation_feedback', [
            'reason'  => $reason,
            'details' => $details,
            'time'    => time(),
            'site'    => get_bloginfo( 'url' ),
        ], false );

        wp_send_json_success();
    }

    // ─── AJAX: delete all plugin data ────────────────────────────────────────

    public function handle_delete_data() {
        check_ajax_referer( 'fixseal_deactivation', 'nonce' );
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        global $wpdb;

        $options = [
            'fixseal_settings',
            'fixseal_backend_url',
            'fixseal_site_token',
            'fixseal_connection_id',
            'fixseal_redirects',
            'fixseal_form_health',
            'fixseal_last_snapshot',
            'fixseal_last_check_ts',
            'fixseal_pending_alert',
            'fixseal_mail_log',
            'fixseal_integrations',
            'fixseal_setup_completed',
            'fixseal_wizard_done',
            'fixseal_speed_baseline',
            'fixseal_speed_history',
            'fixseal_ssl_expiry',
            'fixseal_referral_count',
            'fixseal_deactivation_feedback',
        ];
        foreach ( $options as $option ) {
            delete_option( $option );
            delete_site_option( $option );
        }

        delete_transient( 'fixseal_do_setup_redirect' );
        delete_site_transient( 'fixseal_do_setup_redirect' );

        // Remove all fix-request posts
        $post_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'fixseal_lead'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        foreach ( $post_ids as $id ) {
            wp_delete_post( (int) $id, true );
        }

        // Drop 404 log table
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fixseal_404_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery

        wp_send_json_success();
    }

    // ─── Modal HTML + CSS + JS ───────────────────────────────────────────────

    public function render() {
        ?>
        <!-- FixSeal deactivation modal -->
        <div id="ss-deact-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="ss-deact-title">
            <div id="ss-deact-backdrop"></div>
            <div id="ss-deact-modal">

                <!-- Header -->
                <div id="ss-deact-header">
                    <span id="ss-deact-logo">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="18" height="18" fill="#fff" aria-hidden="true">
                            <ellipse cx="10" cy="12.5" rx="5.5" ry="5"/>
                            <circle cx="10" cy="5.5" r="3.8"/>
                            <path d="M4.5 13 Q2 11 2.5 9 Q4 12 5.5 12Z"/>
                            <path d="M15.5 13 Q18 11 17.5 9 Q16 12 14.5 12Z"/>
                            <path d="M7 17.5 Q5.5 19.5 3.5 18.5 Q6.5 16.5 10 18 Q13.5 16.5 16.5 18.5 Q14.5 19.5 13 17.5Z"/>
                        </svg>
                        <span>FixSeal</span>
                    </span>
                    <button id="ss-deact-close" aria-label="Cancel">&times;</button>
                </div>

                <!-- Body -->
                <div id="ss-deact-body">
                    <h2 id="ss-deact-title">Before you go&hellip;</h2>
                    <p id="ss-deact-sub">We&rsquo;d love to know why you&rsquo;re deactivating. Your feedback helps us improve&nbsp;FixSeal.</p>

                    <div id="ss-deact-reasons">
                        <?php
                        $reasons = [
                            'better_plugin'    => 'I found a better plugin',
                            'not_working'      => 'The plugin didn\'t work as expected',
                            'caused_issues'    => 'It caused issues on my site',
                            'temporary'        => 'I only needed it temporarily',
                            'missing_features' => 'Missing features I need',
                            'too_complex'      => 'Too complex / hard to set up',
                            'client_project'   => 'Finished a client project',
                            'other'            => 'Other reason',
                        ];
                        foreach ( $reasons as $value => $label ) :
                        ?>
                        <label class="ss-reason-row">
                            <input type="radio" name="ss_reason" value="<?php echo esc_attr( $value ); ?>">
                            <span class="ss-reason-label"><?php echo esc_html( $label ); ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <div id="ss-deact-other-wrap" style="display:none">
                        <textarea id="ss-deact-other" placeholder="Please tell us more…" rows="3"></textarea>
                    </div>

                    <!-- Delete data option -->
                    <div id="ss-deact-delete-wrap">
                        <label id="ss-deact-delete-label">
                            <input type="checkbox" id="ss-deact-delete-check">
                            <span>
                                <strong>Delete all saved FixSeal data</strong><br>
                                <small>Removes all settings, fix requests, and logs from your database. This cannot be undone.</small>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- Footer -->
                <div id="ss-deact-footer">
                    <button id="ss-deact-skip" type="button">Skip &amp; Deactivate</button>
                    <button id="ss-deact-submit" type="button">
                        <span id="ss-deact-submit-text">Submit &amp; Deactivate</span>
                        <span id="ss-deact-spinner" style="display:none">&#9679;&#9679;&#9679;</span>
                    </button>
                </div>

            </div>
        </div>
        <?php
    }
}
