<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_init', function() {
        register_setting( ZEROCOOKIEPC_OPT_GROUP, ZEROCOOKIEPC_OPT_NAME, 'zerocookiepc_sanitize' );

        add_settings_section( 'main', '', null, 'zerocookiepc-widget' );

        add_settings_field( 'message', __( 'Popup message (HTML allowed)', 'zerocookie-privacy-compliance' ), 'zerocookiepc_field_message', 'zerocookiepc-widget', 'main' );
        add_settings_field( 'privacy_url', __( 'Privacy policy URL (optional override)', 'zerocookie-privacy-compliance' ), 'zerocookiepc_field_privacy', 'zerocookiepc-widget', 'main' );
        add_settings_field( 'overlay_rgba', __( 'Background overlay (rgba)', 'zerocookie-privacy-compliance' ), 'zerocookiepc_field_overlay', 'zerocookiepc-widget', 'main' );
        add_settings_field( 'shield_position', __( 'Shield display', 'zerocookie-privacy-compliance' ), 'zerocookiepc_field_shield_position', 'zerocookiepc-widget', 'main' );
} );

function zerocookiepc_register_admin_menus() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        add_menu_page(
                'ZeroCookie.NET™ Privacy',
                'ZeroCookie.NET™ Privacy',
                'manage_options',
                'zerocookiepc-plugin',
                'zerocookiepc_settings_page',
                'dashicons-shield-alt',
                81
        );
}
add_action( 'admin_menu', 'zerocookiepc_register_admin_menus' );

function zerocookiepc_sanitize( $in ) {
        $d = zerocookiepc_defaults();
        $out = array();

        $out['message'] = isset( $in['message'] ) ? wp_kses_post( $in['message'] ) : $d['message'];
        $out['privacy_url'] = isset( $in['privacy_url'] ) ? esc_url_raw( trim( $in['privacy_url'] ) ) : $d['privacy_url'];

        $overlay = isset( $in['overlay_rgba'] ) ? trim( $in['overlay_rgba'] ) : $d['overlay_rgba'];
        if ( '' === $overlay || stripos( $overlay, 'rgba(' ) !== 0 ) {
                $overlay = $d['overlay_rgba'];
        }
        $out['overlay_rgba'] = $overlay;

        $shield_position = isset( $in['shield_position'] ) ? sanitize_key( $in['shield_position'] ) : 'lower_left';
        if ( ! in_array( $shield_position, array( 'lower_left', 'lower_right', 'hidden' ), true ) ) {
                $shield_position = 'lower_left';
        }
        $out['shield_position'] = $shield_position;

        return $out;
}

function zerocookiepc_field_message() {
        $opts = get_option( ZEROCOOKIEPC_OPT_NAME, zerocookiepc_defaults() );
        $val  = isset( $opts['message'] ) ? $opts['message'] : zerocookiepc_defaults()['message'];

        echo '<textarea rows="10" cols="70" class="large-text code" id="zerocookiepc_message" name="' . esc_attr( ZEROCOOKIEPC_OPT_NAME ) . '[message]">' . esc_textarea( $val ) . '</textarea>';
        echo '<p class="description">' . esc_html__( 'Tip: Use %PRIVACY_URL% and %LOGO_PATH% placeholders — they will be replaced automatically.', 'zerocookie-privacy-compliance' ) . '</p>';
}

function zerocookiepc_field_privacy() {
        $opts = get_option( ZEROCOOKIEPC_OPT_NAME, zerocookiepc_defaults() );
        $val  = isset( $opts['privacy_url'] ) ? $opts['privacy_url'] : '';

        echo '<input type="url" class="regular-text" id="zerocookiepc_privacy_url" name="' . esc_attr( ZEROCOOKIEPC_OPT_NAME ) . '[privacy_url]" value="' . esc_attr( $val ) . '" placeholder="https://example.com/privacy-policy/" />';
        echo '<p class="description">' . esc_html__( 'If blank, the plugin uses your site’s Privacy Policy page (if set) or /privacy-policy/.', 'zerocookie-privacy-compliance' ) . '</p>';
}

function zerocookiepc_field_overlay() {
        $opts = get_option( ZEROCOOKIEPC_OPT_NAME, zerocookiepc_defaults() );
        $val  = isset( $opts['overlay_rgba'] ) ? $opts['overlay_rgba'] : zerocookiepc_defaults()['overlay_rgba'];

        echo '<input type="text" class="regular-text" id="zerocookiepc_overlay_rgba" name="' . esc_attr( ZEROCOOKIEPC_OPT_NAME ) . '[overlay_rgba]" value="' . esc_attr( $val ) . '" placeholder="rgba(0,0,0,0.35)" />';
        echo '<p class="description">' . esc_html__( 'RGBA overlay placed over the background image to improve text contrast.', 'zerocookie-privacy-compliance' ) . '</p>';
}


function zerocookiepc_field_shield_position() {
        $opts = get_option( ZEROCOOKIEPC_OPT_NAME, zerocookiepc_defaults() );
        $val  = isset( $opts['shield_position'] ) ? sanitize_key( $opts['shield_position'] ) : 'lower_left';

        if ( ! in_array( $val, array( 'lower_left', 'lower_right', 'hidden' ), true ) ) {
                $val = 'lower_left';
        }

        $name = esc_attr( ZEROCOOKIEPC_OPT_NAME ) . '[shield_position]';
        ?>
        <fieldset>
                <label>
                        <input type="radio" name="<?php echo $name; ?>" value="lower_left" <?php checked( $val, 'lower_left' ); ?> />
                        <?php esc_html_e( 'Lower left (default)', 'zerocookie-privacy-compliance' ); ?>
                </label><br />
                <label>
                        <input type="radio" name="<?php echo $name; ?>" value="lower_right" <?php checked( $val, 'lower_right' ); ?> />
                        <?php esc_html_e( 'Lower right', 'zerocookie-privacy-compliance' ); ?>
                </label><br />
                <label>
                        <input type="radio" name="<?php echo $name; ?>" value="hidden" <?php checked( $val, 'hidden' ); ?> />
                        <?php esc_html_e( 'Hide Shield', 'zerocookie-privacy-compliance' ); ?>
                </label>
                <p class="description"><?php esc_html_e( 'Hiding the Shield only hides the public badge and popup. Scanning, monitoring, remediation, and blocking remain active.', 'zerocookie-privacy-compliance' ); ?></p>
        </fieldset>
        <?php
}

function zerocookiepc_get_plan_labels() {
        return array(
                'basic'        => __( 'Basic', 'zerocookie-privacy-compliance' ),
                'business'     => __( 'Business', 'zerocookie-privacy-compliance' ),
                'commerce'     => __( 'Commerce / Membership', 'zerocookie-privacy-compliance' ),
                'membership'   => __( 'Commerce / Membership', 'zerocookie-privacy-compliance' ),
                'professional' => __( 'Professional', 'zerocookie-privacy-compliance' ),
                'agency'       => __( 'Agency', 'zerocookie-privacy-compliance' ),

                // Legacy values retained so existing records continue to display cleanly.
                'standard'     => __( 'Business', 'zerocookie-privacy-compliance' ),
                'enterprise'   => __( 'Commerce / Membership', 'zerocookie-privacy-compliance' ),
        );
}

function zerocookiepc_get_admin_active_tab() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection; validated against allowed tab names.
        $active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'subscription';

        if ( ! in_array( $active_tab, array( 'subscription', 'scan', 'configuration' ), true ) ) {
                $active_tab = 'subscription';
        }

        return $active_tab;
}

function zerocookiepc_render_admin_header( $active_tab ) {
        $base_url = admin_url( 'admin.php?page=zerocookiepc-plugin' );
        ?>
        <div style="margin: 16px 0 20px;">
                <div style="float: left; margin-top: 4px; margin-right: 12px; max-width: 400px;">
                        <img src="<?php echo esc_url( ZEROCOOKIEPC_PLUGIN_URL . 'images/zerocookienet_retina.png' ); ?>" alt="<?php esc_attr_e( 'ZeroCookie.NET™ Logo', 'zerocookie-privacy-compliance' ); ?>" style="height:32px; width:auto;" />
                </div>
                <nav class="nav-tab-wrapper">
                        <a href="<?php echo esc_url( add_query_arg( 'tab', 'subscription', $base_url ) ); ?>" class="nav-tab <?php echo ( 'subscription' === $active_tab ) ? 'nav-tab-active' : ''; ?>">
                                <?php esc_html_e( 'Subscription', 'zerocookie-privacy-compliance' ); ?>
                        </a>
                        <a href="<?php echo esc_url( add_query_arg( 'tab', 'scan', $base_url ) ); ?>" class="nav-tab <?php echo ( 'scan' === $active_tab ) ? 'nav-tab-active' : ''; ?>">
                                <?php esc_html_e( 'Scan', 'zerocookie-privacy-compliance' ); ?>
                        </a>
                        <a href="<?php echo esc_url( add_query_arg( 'tab', 'configuration', $base_url ) ); ?>" class="nav-tab <?php echo ( 'configuration' === $active_tab ) ? 'nav-tab-active' : ''; ?>">
                                <?php esc_html_e( 'Configuration', 'zerocookie-privacy-compliance' ); ?>
                        </a>
                </nav>
        </div>
        <?php
}

function zerocookiepc_first_non_empty_value( $source, $keys, $default = '' ) {
        if ( ! is_array( $source ) ) {
                return $default;
        }

        foreach ( $keys as $key ) {
                if ( isset( $source[ $key ] ) && '' !== $source[ $key ] && null !== $source[ $key ] ) {
                        return $source[ $key ];
                }
        }

        return $default;
}

function zerocookiepc_format_admin_datetime( $value ) {
        if ( empty( $value ) ) {
                return '';
        }

        if ( is_numeric( $value ) ) {
                $timestamp = (int) $value;
                if ( $timestamp > 0 ) {
                        return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
                }
        }

        if ( is_string( $value ) ) {
                $timestamp = strtotime( $value );
                if ( false !== $timestamp ) {
                        return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
                }
        }

        return (string) $value;
}

function zerocookiepc_format_status_label( $value, $fallback = null ) {
        if ( '' === $value || null === $value ) {
                if ( null !== $fallback && '' !== $fallback ) {
                        return esc_html( $fallback );
                }

                return __( 'Unknown', 'zerocookie-privacy-compliance' );
        }

        return ucwords( str_replace( '_', ' ', (string) $value ) );
}

function zerocookiepc_get_remote_state_cache_option_name() {
        return 'zerocookiepc_remote_state_cache_v2_branding';
}

function zerocookiepc_get_remote_state_cache_ttl() {
        return 15 * MINUTE_IN_SECONDS;
}

function zerocookiepc_get_remote_state_cache() {
        $cached = get_option( zerocookiepc_get_remote_state_cache_option_name(), array() );

        return is_array( $cached ) ? $cached : array();
}

function zerocookiepc_get_remote_state_cache_payload() {
        $cached = zerocookiepc_get_remote_state_cache();

        if ( ! isset( $cached['payload'] ) || ! is_array( $cached['payload'] ) ) {
                return array();
        }

        return $cached['payload'];
}

function zerocookiepc_set_remote_state_cache( $payload ) {
        if ( ! is_array( $payload ) || empty( $payload ) ) {
                return;
        }

        update_option(
                zerocookiepc_get_remote_state_cache_option_name(),
                array(
                        'payload'    => $payload,
                        'cached_at'  => time(),
                        'cached_at_iso' => gmdate( 'c' ),
                ),
                false
        );
}

function zerocookiepc_delete_remote_state_cache() {
        delete_option( zerocookiepc_get_remote_state_cache_option_name() );
}

function zerocookiepc_get_remote_state_for_admin( $force_refresh = false ) {
        $cached = zerocookiepc_get_remote_state_cache();
        $cached_payload = zerocookiepc_get_remote_state_cache_payload();
        $cached_at = isset( $cached['cached_at'] ) ? (int) $cached['cached_at'] : 0;
        $cache_is_fresh = $cached_at > 0 && ( time() - $cached_at ) < zerocookiepc_get_remote_state_cache_ttl();

        if ( ! $force_refresh && $cache_is_fresh && ! empty( $cached_payload ) ) {
                return $cached_payload;
        }

        $remote = zerocookiepc_get_remote_state( true );

        if ( is_array( $remote ) && ! empty( $remote ) ) {
                zerocookiepc_set_remote_state_cache( $remote );
                return $remote;
        }

        return $cached_payload;
}

function zerocookiepc_render_activation_card( $domain ) { ?>
        <div style="background:#fff;border:1px solid #dcdcde;padding:22px;">
                <h3><?php esc_html_e( 'Already purchased?', 'zerocookie-privacy-compliance' ); ?></h3>
                <p><?php esc_html_e( 'Enter the activation code provided after purchase.', 'zerocookie-privacy-compliance' ); ?></p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'zerocookiepc_activate_subscription_action', 'zerocookiepc_activate_subscription_nonce' ); ?>
                        <input type="hidden" name="action" value="zerocookiepc_activate_subscription" />
                        <p><code><?php echo esc_html( $domain ); ?></code></p>
                        <p><input type="text" class="regular-text code" name="activation_code" placeholder="ZC-..." autocomplete="off" spellcheck="false" required /></p>
                        <?php submit_button( __( 'Activate Existing Purchase', 'zerocookie-privacy-compliance' ), 'secondary', 'submit', false ); ?>
                </form>
        </div>
<?php }

function zerocookiepc_render_subscription_tab( $status, $shield_visual, $domain, $trial_end, $trial_days, $plan, $has_payment, $payment_last_verified, $last_scan, $last_scan_result, $billing_management, $agency_name ) {
        $agency_managed = 'agency' === $billing_management;
        $plan_labels = zerocookiepc_get_plan_labels();
        $local_report = get_option( 'zerocookiepc_scan_report_local', array() );
        $local_status = get_option( 'zerocookiepc_scan_status_local', '' );
        $local_last   = (int) get_option( 'zerocookiepc_scan_last_run_local', 0 );
        $has_scan     = is_array( $local_report ) && ! empty( $local_report );

        if ( $local_status ) {
                $last_scan_result = $local_status;
        }
        if ( $local_last ) {
                $last_scan = zerocookiepc_format_admin_datetime( $local_last );
        }

        $display_plan_label = isset( $plan_labels[ $plan ] ) ? $plan_labels[ $plan ] : $plan;

        // Customer-facing state is intentionally simpler than billing/runtime internals.
        $billing_status = strtolower( sanitize_key( (string) $status ) );
        $payment_problem = in_array( $billing_status, array( 'past_due', 'unpaid', 'incomplete', 'incomplete_expired', 'canceled', 'cancelled' ), true );
        $subscription_display = $has_payment
                ? ( $payment_problem ? __( 'Payment Required', 'zerocookie-privacy-compliance' ) : __( 'Active', 'zerocookie-privacy-compliance' ) )
                : zerocookiepc_format_status_label( $status );
        $summary = $has_scan && isset( $local_report['summary'] ) && is_array( $local_report['summary'] ) ? $local_report['summary'] : array();
        $privacy_issues = isset( $summary['privacyIssues'] ) ? (int) $summary['privacyIssues'] : 0;
        $scan_display = ! $has_scan
                ? __( 'Scan Required', 'zerocookie-privacy-compliance' )
                : ( $privacy_issues > 0
                        ? __( 'Privacy Review', 'zerocookie-privacy-compliance' )
                        : __( 'No Privacy Issues Found', 'zerocookie-privacy-compliance' ) );
        $shield_display = $payment_problem
                ? __( 'Payment Required', 'zerocookie-privacy-compliance' )
                : ( ! $has_scan
                        ? __( 'Scan Required', 'zerocookie-privacy-compliance' )
                        : ( $privacy_issues > 0
                                ? __( 'Privacy Review', 'zerocookie-privacy-compliance' )
                                : __( 'Active', 'zerocookie-privacy-compliance' ) ) );

        if ( $has_payment || $agency_managed ) : ?>
                <?php if ( $agency_managed ) : ?>
                        <p><?php
                        if ( '' !== $agency_name ) {
                                /* translators: %s: Agency business name. */
                                echo esc_html( sprintf( __( 'Contact %s for billing.', 'zerocookie-privacy-compliance' ), $agency_name ) );
                        } else {
                                esc_html_e( 'Contact your agency for billing.', 'zerocookie-privacy-compliance' );
                        }
                        ?></p>
                <?php else : ?>
                <p><?php esc_html_e( 'This WordPress site is connected to your ZeroCookie.NET™ subscription.', 'zerocookie-privacy-compliance' ); ?></p>
                <?php endif; ?>
                <table class="form-table" role="presentation">
                        <tr><th scope="row"><?php esc_html_e( 'Subscription Status', 'zerocookie-privacy-compliance' ); ?></th><td><code><?php echo esc_html( $subscription_display ); ?></code></td></tr>
                        <?php if ( $agency_managed ) : ?>
                        <tr><th scope="row"><?php esc_html_e( 'Billing', 'zerocookie-privacy-compliance' ); ?></th><td><?php
                                /* translators: %s: Agency business name. */
                                echo esc_html( '' !== $agency_name
                                        ? sprintf( __( 'Managed by %s', 'zerocookie-privacy-compliance' ), $agency_name )
                                        : __( 'Managed by your agency', 'zerocookie-privacy-compliance' ) );
                        ?></td></tr>
                        <?php endif; ?>
                        <tr><th scope="row"><?php esc_html_e( 'License Domain', 'zerocookie-privacy-compliance' ); ?></th><td><code><?php echo esc_html( $domain ); ?></code></td></tr>
                        <tr><th scope="row"><?php esc_html_e( 'Plan', 'zerocookie-privacy-compliance' ); ?></th><td><code><?php echo esc_html( $display_plan_label ); ?></code></td></tr>
                        <?php if ( 'direct' === $billing_management ) : ?>
                        <tr><th scope="row"><?php esc_html_e( 'Last Payment Verification', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo $payment_last_verified ? esc_html( $payment_last_verified ) : esc_html__( 'No payment verification recorded yet', 'zerocookie-privacy-compliance' ); ?></td></tr>
                        <?php endif; ?>
                        <tr><th scope="row"><?php esc_html_e( 'Privacy Scan', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( $scan_display ); ?></td></tr>
                        <tr><th scope="row"><?php esc_html_e( 'Last Scan', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo $has_scan && $last_scan ? esc_html( $last_scan ) : esc_html__( 'No scan run yet', 'zerocookie-privacy-compliance' ); ?></td></tr>
                        <tr><th scope="row"><?php esc_html_e( 'Shield Status', 'zerocookie-privacy-compliance' ); ?></th><td><code><?php echo esc_html( $shield_display ); ?></code></td></tr>
                </table>
                <?php if ( 'direct' === $billing_management ) : ?>
                <div style="margin:18px 0 4px;">
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" style="display:inline-block;">
                                <?php wp_nonce_field( ZeroCookiePC_Stripe_Checkout::NONCE_ACTION ); ?>
                                <input type="hidden" name="action" value="<?php echo esc_attr( ZeroCookiePC_Stripe_Checkout::ACTION ); ?>" />
                                <input type="hidden" name="plan" value="<?php echo esc_attr( $plan ); ?>" />
                                <input type="hidden" name="manage_payments" value="1" />
                                <?php submit_button( __( 'Manage your Payments', 'zerocookie-privacy-compliance' ), 'secondary', 'submit', false ); ?>
                        </form>
                </div>
                <?php endif; ?>

                <?php if ( ! $has_scan ) : ?>
                        <p><strong><?php esc_html_e( 'Next step: run the initial privacy scan.', 'zerocookie-privacy-compliance' ); ?></strong></p>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <?php wp_nonce_field( 'zerocookiepc_run_scan_action', 'zerocookiepc_run_scan_nonce' ); ?>
                                <input type="hidden" name="action" value="zerocookiepc_run_scan" />
                                <input type="hidden" name="return_tab" value="subscription" />
                                <?php submit_button( __( 'Run Initial Privacy Scan', 'zerocookie-privacy-compliance' ), 'primary', 'zerocookiepc_run_scan_btn', false ); ?>
                        </form>
                <?php endif; ?>
        <?php else : ?>
                <?php
                $summary = $has_scan && isset( $local_report['summary'] ) && is_array( $local_report['summary'] ) ? $local_report['summary'] : array();
                $qualification = $has_scan && isset( $local_report['websiteQualification'] ) && is_array( $local_report['websiteQualification'] )
                        ? $local_report['websiteQualification']
                        : get_option( 'zerocookiepc_website_qualification', array() );
                $recommended_plan = isset( $qualification['level'] ) ? strtolower( sanitize_text_field( (string) $qualification['level'] ) ) : '';
                $recommended_label = isset( $plan_labels[ $recommended_plan ] ) ? $plan_labels[ $recommended_plan ] : ( $recommended_plan ? ucfirst( $recommended_plan ) : '' );
                ?>

                <?php if ( $has_scan ) : ?>
                        <h2><?php esc_html_e( 'Your Privacy Scan', 'zerocookie-privacy-compliance' ); ?></h2>
                        <p><?php esc_html_e( 'ZeroCookie completed the initial browser scan of this website. Review the summary below, then subscribe to activate ongoing privacy monitoring and the ZeroCookie Shield.', 'zerocookie-privacy-compliance' ); ?></p>

                        <table class="form-table" role="presentation">
                                <tr><th scope="row"><?php esc_html_e( 'Privacy Scan', 'zerocookie-privacy-compliance' ); ?></th><td><code><?php echo esc_html( zerocookiepc_format_status_label( $last_scan_result ) ); ?></code></td></tr>
                                <tr><th scope="row"><?php esc_html_e( 'Last Scan', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo $last_scan ? esc_html( $last_scan ) : esc_html__( 'Completed', 'zerocookie-privacy-compliance' ); ?></td></tr>
                                <tr><th scope="row"><?php esc_html_e( 'Technologies Detected', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['technologiesDetected'] ?? 0 ) ); ?></td></tr>
                                <tr><th scope="row"><?php esc_html_e( 'Cookies Observed', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['cookiesObserved'] ?? 0 ) ); ?></td></tr>
                                <tr><th scope="row"><?php esc_html_e( 'Privacy Issues', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['privacyIssues'] ?? 0 ) ); ?></td></tr>
                                <tr><th scope="row"><?php esc_html_e( 'Scripts Observed', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['scriptsObserved'] ?? 0 ) ); ?></td></tr>
                                <tr><th scope="row"><?php esc_html_e( 'Recommended Plan', 'zerocookie-privacy-compliance' ); ?></th><td><strong><?php echo $recommended_label ? esc_html( $recommended_label ) : esc_html__( 'Pending qualification', 'zerocookie-privacy-compliance' ); ?></strong></td></tr>
                        </table>

                        <?php if ( ! empty( $qualification['explanation'] ) ) : ?>
                                <p style="max-width:760px;"><?php echo esc_html( $qualification['explanation'] ); ?></p>
                        <?php endif; ?>

                        <?php if ( $recommended_plan ) : ?>
                                <div class="zc-subscription-card">
                                        <h2><?php echo esc_html( sprintf( __( 'Subscribe to %s', 'zerocookie-privacy-compliance' ), $recommended_label ) ); ?></h2>
                                        <?php if ( ! empty( $qualification['explanation'] ) ) : ?>
                                                <?php if ( 'basic' === $recommended_plan ) : ?>
                                                        <p><strong><?php esc_html_e( 'Why Basic?', 'zerocookie-privacy-compliance' ); ?></strong></p>
                                                        <p><?php esc_html_e( 'Basic is the right service level for this website because the scan identified a straightforward informational or brochure-style site without the complexity that requires a higher ZeroCookie plan.', 'zerocookie-privacy-compliance' ); ?></p>
                                                        <p><?php echo esc_html( $qualification['explanation'] ); ?></p>
                                                <?php else : ?>
                                                        <p><strong><?php echo esc_html( sprintf( __( 'Why %s?', 'zerocookie-privacy-compliance' ), $recommended_label ) ); ?></strong> <?php echo esc_html( $qualification['explanation'] ); ?></p>
                                                <?php endif; ?>
                                        <?php endif; ?>
                                        <p><?php esc_html_e( 'Continue to secure checkout. ZeroCookie will create the subscription record for this website and redirect you to Stripe for payment.', 'zerocookie-privacy-compliance' ); ?></p>
                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                                <?php wp_nonce_field( ZeroCookiePC_Stripe_Checkout::NONCE_ACTION ); ?>
                                                <input type="hidden" name="action" value="<?php echo esc_attr( ZeroCookiePC_Stripe_Checkout::ACTION ); ?>" />
                                                <input type="hidden" name="plan" value="<?php echo esc_attr( $recommended_plan ); ?>" />
                                                <?php submit_button( __( 'Subscribe', 'zerocookie-privacy-compliance' ), 'primary', 'submit', false ); ?>
                                        </form>
                                </div>
                        <?php else : ?>
                                <div class="notice notice-warning inline"><p><?php esc_html_e( 'The scan completed, but ZeroCookie did not return a plan qualification. Subscription checkout is unavailable until a plan is assigned.', 'zerocookie-privacy-compliance' ); ?></p></div>
                        <?php endif; ?>

                        <?php zerocookiepc_render_activation_card( $domain ); ?>

                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px;">
                                <?php wp_nonce_field( 'zerocookiepc_run_scan_action', 'zerocookiepc_run_scan_nonce' ); ?>
                                <input type="hidden" name="action" value="zerocookiepc_run_scan" />
                                <input type="hidden" name="return_tab" value="subscription" />
                                <?php submit_button( __( 'Run Privacy Scan Again', 'zerocookie-privacy-compliance' ), 'secondary', 'zerocookiepc_run_scan_btn', false ); ?>
                        </form>
                <?php else : ?>
                        <h2><?php esc_html_e( 'Welcome to ZeroCookie.NET™', 'zerocookie-privacy-compliance' ); ?></h2>
                        <p><?php esc_html_e( 'Start with a privacy scan so ZeroCookie can evaluate this website and recommend the appropriate service level. If you already purchased ZeroCookie.NET™, use your activation code instead.', 'zerocookie-privacy-compliance' ); ?></p>

                        <div style="display:grid;grid-template-columns:minmax(280px,1fr) minmax(280px,1fr);gap:20px;max-width:900px;margin-top:24px;">
                                <div style="background:#fff;border:1px solid #dcdcde;padding:22px;">
                                        <h3><?php esc_html_e( 'New installation', 'zerocookie-privacy-compliance' ); ?></h3>
                                        <p><?php esc_html_e( 'Scan this website first. ZeroCookie will use the scan result to determine the appropriate plan.', 'zerocookie-privacy-compliance' ); ?></p>
                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                                <?php wp_nonce_field( 'zerocookiepc_run_scan_action', 'zerocookiepc_run_scan_nonce' ); ?>
                                                <input type="hidden" name="action" value="zerocookiepc_run_scan" />
                                                <input type="hidden" name="return_tab" value="subscription" />
                                                <?php submit_button( __( 'Scan My Website', 'zerocookie-privacy-compliance' ), 'primary', 'zerocookiepc_run_scan_btn', false ); ?>
                                        </form>
                                </div>

                                <?php zerocookiepc_render_activation_card( $domain ); ?>
                        </div>
                <?php endif; ?>
        <?php endif;
}


function zerocookiepc_handle_activation_code() {
        if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Unauthorized', 'zerocookie-privacy-compliance' ) );
        }

        check_admin_referer( 'zerocookiepc_activate_subscription_action', 'zerocookiepc_activate_subscription_nonce' );

        $activation_code = isset( $_POST['activation_code'] )
                ? sanitize_text_field( wp_unslash( $_POST['activation_code'] ) )
                : '';

        $activation_code = trim( $activation_code );
        $domain          = zerocookiepc_get_license_domain();
        $api_base        = zerocookiepc_get_api_base_url();

        if ( empty( $activation_code ) || empty( $domain ) || empty( $api_base ) ) {
                set_transient(
                        'zerocookiepc_checkout_notice',
                        array(
                                'type'    => 'error',
                                'message' => __( 'Activation could not be completed because the activation code, website domain, or ZeroCookie API configuration is missing.', 'zerocookie-privacy-compliance' ),
                        ),
                        60
                );

                wp_safe_redirect( admin_url( 'admin.php?page=zerocookiepc-plugin&tab=subscription' ) );
                exit;
        }

        // Portal codes use four groups of four hex digits. Direct purchase keys
        // use the existing subscription lookup and comparison below.
        $is_portal_code = 1 === preg_match( '/\AZC-(?:[A-F0-9]{4}-){3}[A-F0-9]{4}\z/i', $activation_code );
        $request_body   = array( 'domain' => $domain );
        $endpoint       = '/plugin-state';

        if ( $is_portal_code ) {
                $endpoint                        = '/portal-activate';
                $request_body['activation_code'] = strtoupper( $activation_code );
        }

        $response = wp_remote_post(
                rtrim( $api_base, '/' ) . $endpoint,
                array(
                        'headers' => array( 'Content-Type' => 'application/json' ),
                        'body'    => wp_json_encode( $request_body ),
                        'timeout' => 20,
                )
        );

        if ( is_wp_error( $response ) ) {
                set_transient(
                        'zerocookiepc_checkout_notice',
                        array(
                                'type'    => 'error',
                                'message' => sprintf(
                                        /* translators: %s: WordPress HTTP error message. */
                                        __( 'ZeroCookie activation request failed: %s', 'zerocookie-privacy-compliance' ),
                                        $response->get_error_message()
                                ),
                        ),
                        60
                );

                wp_safe_redirect( admin_url( 'admin.php?page=zerocookiepc-plugin&tab=subscription' ) );
                exit;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $raw  = wp_remote_retrieve_body( $response );
        $data = json_decode( $raw, true );

        $remote_key = is_array( $data ) && ! empty( $data['key'] )
                ? sanitize_text_field( (string) $data['key'] )
                : '';

        $billing_secret = is_array( $data ) && ! empty( $data['billing_secret'] )
                ? sanitize_text_field( (string) $data['billing_secret'] )
                : '';

        if (
                200 !== (int) $code ||
                ! is_array( $data ) ||
                empty( $data['ok'] ) ||
                empty( $remote_key ) ||
                empty( $billing_secret )
        ) {
                set_transient(
                        'zerocookiepc_checkout_notice',
                        array(
                                'type'    => 'error',
                                'message' => $is_portal_code
                                        ? ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] )
                                                ? sanitize_text_field( $data['error'] )
                                                : sprintf(
                                                        /* translators: %d: HTTP response status. */
                                                        __( 'Agency activation failed (HTTP %d).', 'zerocookie-privacy-compliance' ),
                                                        (int) $code
                                                ) )
                                        : __( 'ZeroCookie could not find an active subscription for this website domain.', 'zerocookie-privacy-compliance' ),
                        ),
                        60
                );

                wp_safe_redirect( admin_url( 'admin.php?page=zerocookiepc-plugin&tab=subscription' ) );
                exit;
        }

        if ( ! $is_portal_code && ! hash_equals( $remote_key, $activation_code ) ) {
                set_transient(
                        'zerocookiepc_checkout_notice',
                        array(
                                'type'    => 'error',
                                'message' => __( 'The activation code does not match the ZeroCookie subscription registered to this website.', 'zerocookie-privacy-compliance' ),
                        ),
                        60
                );

                wp_safe_redirect( admin_url( 'admin.php?page=zerocookiepc-plugin&tab=scan' ) );
                exit;
        }

        update_option( 'zerocookiepc_key', $remote_key );
        update_option( 'zerocookiepc_billing_secret', $billing_secret );

        if ( ! empty( $data['plan'] ) ) {
                update_option( 'zerocookiepc_plan', sanitize_text_field( (string) $data['plan'] ) );
        }

        $management = $data['billing_management'] ?? '';
        $confirmed_portal_link = 'active' === ( $data['activation_status'] ?? '' ) &&
                ! empty( $data['portal_account_id'] ) && ! empty( $data['portal_site_id'] );

        if ( $is_portal_code && ( 'agency' === $management ||
                ( '' === $management && $confirmed_portal_link ) ) ) {
                $data['billing_management'] = 'agency';
                update_option( 'zerocookiepc_agency_activation', array(
                        'domain' => $domain,
                        'api_base' => rtrim( $api_base, '/' ),
                        'license_key' => $remote_key,
                ), false );
        } else {
                delete_option( 'zerocookiepc_agency_activation' );
        }

        delete_transient( 'zerocookiepc_remote_state' );
        zerocookiepc_delete_remote_state_cache();

        $remote = zerocookiepc_get_remote_state( true );
        if ( true === ( $remote['ok'] ?? false ) ) {
                zerocookiepc_set_remote_state_cache( $remote );
        } elseif ( empty( $remote ) && 'agency' === ( $data['billing_management'] ?? '' ) ) {
                // Keep the verified activation response if the first refresh cannot reach Commerce.
                unset( $data['billing_secret'] );
                zerocookiepc_set_remote_state_cache( $data );
        }

        if ( empty( $remote ) ) {
                set_transient(
                        'zerocookiepc_checkout_notice',
                        array(
                                'type'    => 'warning',
                                'message' => __( 'The activation code was accepted, but ZeroCookie could not immediately refresh the subscription state. Please reload this page.', 'zerocookie-privacy-compliance' ),
                        ),
                        60
                );
        } else {
                set_transient(
                        'zerocookiepc_checkout_notice',
                        array(
                                'type'    => 'success',
                                'message' => __( 'ZeroCookie.NET™ has been activated for this website.', 'zerocookie-privacy-compliance' ),
                        ),
                        60
                );
        }

        wp_safe_redirect( admin_url( 'admin.php?page=zerocookiepc-plugin&tab=scan' ) );
        exit;
}
add_action( 'admin_post_zerocookiepc_activate_subscription', 'zerocookiepc_handle_activation_code' );


function zerocookiepc_render_scan_tab( $scan_status, $scan_last_run, $scan_trackers, $scan_cookies, $scan_issues ) {
        $report = get_option( 'zerocookiepc_scan_report_local', array() );
        $local_status = get_option( 'zerocookiepc_scan_status_local', '' );
        $local_last = (int) get_option( 'zerocookiepc_scan_last_run_local', 0 );
        $has_report = is_array( $report ) && ! empty( $report );

        if ( $local_status ) $scan_status = $local_status;
        if ( $local_last ) $scan_last_run = zerocookiepc_format_admin_datetime( $local_last );

        $summary = $has_report && isset( $report['summary'] ) && is_array( $report['summary'] ) ? $report['summary'] : array();
        if ( $has_report && in_array( strtolower( sanitize_key( (string) $scan_status ) ), array( 'processing', 'queued', 'running' ), true ) ) {
                $scan_status = (int) ( $summary['privacyIssues'] ?? 0 ) > 0 ? 'fail' : 'pass';
                update_option( 'zerocookiepc_scan_status_local', $scan_status, false );
                delete_option( 'zerocookiepc_active_scan_id' );
                delete_option( 'zerocookiepc_active_scan_started_at' );
        }
        $qualification = $has_report && isset( $report['websiteQualification'] ) && is_array( $report['websiteQualification'] )
                ? $report['websiteQualification']
                : get_option( 'zerocookiepc_website_qualification', array() );

        $plan_labels = zerocookiepc_get_plan_labels();
        $recommended_plan = isset( $qualification['level'] ) ? strtolower( sanitize_text_field( (string) $qualification['level'] ) ) : '';
        $recommended_label = isset( $plan_labels[ $recommended_plan ] ) ? $plan_labels[ $recommended_plan ] : '';
        $billing_secret = get_option( 'zerocookiepc_billing_secret', '' );
        $completed_state = zerocookiepc_get_completed_scan_state();
        $report_id = isset( $completed_state['reportId'] ) ? sanitize_text_field( (string) $completed_state['reportId'] ) : '';
        $report_url = zerocookiepc_get_report_view_url(
                $report_id,
                isset( $completed_state['reportUrl'] ) ? (string) $completed_state['reportUrl'] : ''
        );
        ?>
        <h2><?php esc_html_e( 'Privacy Scan', 'zerocookie-privacy-compliance' ); ?></h2>
        <p><?php echo $has_report ? esc_html__( 'This result is based on the latest completed browser scan of this website.', 'zerocookie-privacy-compliance' ) : esc_html__( 'Run the initial scan before a Shield status is assigned.', 'zerocookie-privacy-compliance' ); ?></p>

        <table class="form-table" role="presentation">
                <tr><th scope="row"><?php esc_html_e( 'Scan Status', 'zerocookie-privacy-compliance' ); ?></th><td><code><?php echo esc_html( $has_report ? zerocookiepc_format_status_label( $scan_status ) : __( 'Not scanned', 'zerocookie-privacy-compliance' ) ); ?></code></td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Last Scan', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo $has_report && $scan_last_run ? esc_html( $scan_last_run ) : esc_html__( 'No scan run yet', 'zerocookie-privacy-compliance' ); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Pages Observed', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['pagesObserved'] ?? 0 ) ); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Requests Observed', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['requestsObserved'] ?? 0 ) ); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Technologies Detected', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['technologiesDetected'] ?? 0 ) ); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Cookies Observed', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['cookiesObserved'] ?? 0 ) ); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Privacy Issues', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['privacyIssues'] ?? 0 ) ); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Scripts Observed', 'zerocookie-privacy-compliance' ); ?></th><td><?php echo esc_html( (string) (int) ( $summary['scriptsObserved'] ?? 0 ) ); ?></td></tr>
                <?php if ( $report_url ) : ?>
                <tr><th scope="row"><?php esc_html_e( 'Privacy Report', 'zerocookie-privacy-compliance' ); ?></th><td><a class="button button-primary" href="<?php echo esc_url( $report_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View Privacy Report', 'zerocookie-privacy-compliance' ); ?></a></td></tr>
                <?php endif; ?>
        </table>

        <?php if ( $has_report && ! empty( $recommended_plan ) && empty( $billing_secret ) ) : ?>
                <div style="max-width:760px;background:#fff;border:1px solid #dcdcde;padding:22px;margin:20px 0;">
                        <h2><?php echo esc_html( sprintf( __( 'Recommended Plan: %s', 'zerocookie-privacy-compliance' ), $recommended_label ?: ucfirst( $recommended_plan ) ) ); ?></h2>
                        <?php if ( ! empty( $qualification['explanation'] ) ) : ?>
                                <p><?php echo esc_html( $qualification['explanation'] ); ?></p>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <?php wp_nonce_field( ZeroCookiePC_Stripe_Checkout::NONCE_ACTION ); ?>
                                <input type="hidden" name="action" value="<?php echo esc_attr( ZeroCookiePC_Stripe_Checkout::ACTION ); ?>" />
                                <input type="hidden" name="plan" value="<?php echo esc_attr( $recommended_plan ); ?>" />
                                <?php submit_button( sprintf( __( 'Choose %s', 'zerocookie-privacy-compliance' ), $recommended_label ?: ucfirst( $recommended_plan ) ), 'primary', 'submit', false ); ?>
                        </form>
                </div>
        <?php elseif ( $has_report && empty( $recommended_plan ) && empty( $billing_secret ) ) : ?>
                <div class="notice notice-warning inline"><p><?php esc_html_e( 'The scan completed, but the report did not contain a website plan qualification. No purchase will be offered until ZeroCookie returns a qualification.', 'zerocookie-privacy-compliance' ); ?></p></div>
        <?php endif; ?>

        <?php
        $findings = $has_report && isset( $report['findings'] ) && is_array( $report['findings'] ) ? $report['findings'] : array();
        $privacy_issues = isset( $summary['privacyIssues'] ) ? (int) $summary['privacyIssues'] : 0;
        $needs_remediation = $privacy_issues > 0;
        ?>

        <?php if ( $has_report && $needs_remediation ) : ?>
                <div id="zerocookiepc-remediation-report" style="max-width:900px;background:#fff;border:1px solid #dcdcde;padding:22px;margin:22px 0;">
                        <h2><?php esc_html_e( 'Findings & Remediation Report', 'zerocookie-privacy-compliance' ); ?></h2>
                        <p><?php esc_html_e( 'These findings are retained with the latest completed scan so you can return to them after closing the scan window or refreshing WordPress.', 'zerocookie-privacy-compliance' ); ?></p>

                        <?php if ( empty( $findings ) ) : ?>
                                <p><?php esc_html_e( 'This scan requires review, but no detailed remediation items were included in the stored report.', 'zerocookie-privacy-compliance' ); ?></p>
                        <?php else : ?>
                                <?php foreach ( $findings as $finding ) : ?>
                                        <?php
                                        if ( ! is_array( $finding ) ) continue;
                                        $finding_name = zerocookiepc_first_non_empty_value( $finding, array( 'displayName', 'technologyName', 'technology', 'name', 'vendor' ), __( 'Detected technology', 'zerocookie-privacy-compliance' ) );
                                        $finding_status = zerocookiepc_first_non_empty_value( $finding, array( 'status', 'outcome', 'classification', 'privacyStatus' ), '' );
                                        $finding_reason = zerocookiepc_first_non_empty_value( $finding, array( 'privacyImpact', 'reason', 'explanation', 'description' ), '' );
                                        $finding_remediation = zerocookiepc_first_non_empty_value( $finding, array( 'remediation', 'remediationAction', 'recommendation', 'recommendedAction' ), '' );
                                        if ( is_array( $finding_remediation ) ) {
                                                $finding_remediation = implode( ' ', array_filter( array_map( 'sanitize_text_field', $finding_remediation ) ) );
                                        }
                                        ?>
                                        <div style="border-top:1px solid #e2e4e7;padding:16px 0;">
                                                <h3 style="margin:0 0 8px;"><?php echo esc_html( (string) $finding_name ); ?></h3>
                                                <?php if ( '' !== $finding_status ) : ?><p><strong><?php esc_html_e( 'Status:', 'zerocookie-privacy-compliance' ); ?></strong> <?php echo esc_html( zerocookiepc_format_status_label( $finding_status ) ); ?></p><?php endif; ?>
                                                <?php if ( '' !== $finding_reason ) : ?><p><?php echo esc_html( (string) $finding_reason ); ?></p><?php endif; ?>
                                                <?php if ( '' !== $finding_remediation ) : ?><p><strong><?php esc_html_e( 'Recommended action:', 'zerocookie-privacy-compliance' ); ?></strong> <?php echo esc_html( (string) $finding_remediation ); ?></p><?php endif; ?>
                                        </div>
                                <?php endforeach; ?>
                        <?php endif; ?>
                </div>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'zerocookiepc_run_scan_action', 'zerocookiepc_run_scan_nonce' ); ?>
                <input type="hidden" name="action" value="zerocookiepc_run_scan" />
                <input type="hidden" name="return_tab" value="scan" />
                <?php submit_button( $has_report ? __( 'Run Privacy Scan Again', 'zerocookie-privacy-compliance' ) : __( 'Run Privacy Scan Now', 'zerocookie-privacy-compliance' ), 'secondary', 'zerocookiepc_run_scan_btn' ); ?>
        </form>
        <?php
}

function zerocookiepc_render_configuration_tab() {
        ?>
        <form method="post" action="options.php">
                <?php
                settings_fields( ZEROCOOKIEPC_OPT_GROUP );
                do_settings_sections( 'zerocookiepc-widget' );
                submit_button( __( 'Save Configuration', 'zerocookie-privacy-compliance' ) );
                ?>
        </form>
        <?php
}

function zerocookiepc_get_report_view_url( $report_id, $report_url = '' ) {
        $report_id = sanitize_text_field( (string) $report_id );
        if ( $report_id ) {
                $api_base = zerocookiepc_get_intelligence_api_base_url();
                if ( $api_base ) {
                        return esc_url_raw( rtrim( $api_base, '/' ) . '/report/' . rawurlencode( $report_id ) );
                }
        }
        return esc_url_raw( (string) $report_url );
}

function zerocookiepc_persist_completed_scan_payload( $payload, $progress = array() ) {
        if ( ! is_array( $payload ) ) {
                return array();
        }

        $payload = zerocookiepc_merge_completed_progress_into_payload( $payload, $progress );
        $report  = isset( $payload['report'] ) && is_array( $payload['report'] ) ? $payload['report'] : $payload;

        if ( ! is_array( $report ) || empty( $report ) ) {
                return array();
        }

        $summary      = isset( $report['summary'] ) && is_array( $report['summary'] ) ? $report['summary'] : array();
        $observations = isset( $report['observations'] ) && is_array( $report['observations'] ) ? $report['observations'] : array();

        $observation_map = array(
                'pagesObserved'    => 'pages',
                'requestsObserved' => 'requests',
                'scriptsObserved'  => 'scripts',
                'cookiesObserved'  => 'cookies',
        );

        foreach ( $observation_map as $summary_key => $observation_key ) {
                if ( isset( $observations[ $observation_key ] ) && is_numeric( $observations[ $observation_key ] ) ) {
                        $summary[ $summary_key ] = (int) $observations[ $observation_key ];
                }
        }

        $report['summary'] = $summary;

        $status_code = '';
        if ( isset( $report['status'] ) && is_array( $report['status'] ) && ! empty( $report['status']['code'] ) ) {
                $status_code = strtolower( sanitize_key( (string) $report['status']['code'] ) );
        }

        if ( in_array( $status_code, array( 'clean', 'pass', 'passed' ), true ) ) {
                $local_status = 'pass';
        } elseif (
                (int) ( $summary['actionNeeded'] ?? 0 ) > 0 ||
                (int) ( $summary['privacyIssues'] ?? 0 ) > 0 ||
                in_array( $status_code, array( 'fail', 'failing', 'not_clean', 'action_needed' ), true )
        ) {
                $local_status = 'fail';
        } else {
                $local_status = 'pass';
        }

        $completed_at = time();
        foreach ( array( 'generatedAt', 'generated_at', 'completedAt', 'completed_at' ) as $time_key ) {
                if ( ! empty( $report[ $time_key ] ) ) {
                        $parsed = strtotime( (string) $report[ $time_key ] );
                        if ( false !== $parsed ) {
                                $completed_at = $parsed;
                                break;
                        }
                }
        }

        update_option( 'zerocookiepc_scan_report_local', $report, false );
        update_option( 'zerocookiepc_scan_status_local', $local_status, false );
        update_option( 'zerocookiepc_scan_last_run_local', $completed_at, false );

        if ( isset( $report['websiteQualification'] ) && is_array( $report['websiteQualification'] ) ) {
                update_option( 'zerocookiepc_website_qualification', $report['websiteQualification'], false );
        }

        return $report;
}

function zerocookiepc_reconcile_scan_state() {
        $active_scan_id = sanitize_text_field( (string) get_option( 'zerocookiepc_active_scan_id', '' ) );
        $local_status   = strtolower( sanitize_key( (string) get_option( 'zerocookiepc_scan_status_local', '' ) ) );
        $completed      = get_option( 'zerocookiepc_completed_scan_state', array() );
        $report         = get_option( 'zerocookiepc_scan_report_local', array() );

        if (
                empty( $active_scan_id ) ||
                ! in_array( $local_status, array( 'processing', 'queued', 'running' ), true ) ||
                ! is_array( $completed ) ||
                empty( $completed['scanId'] ) ||
                ! hash_equals( $active_scan_id, sanitize_text_field( (string) $completed['scanId'] ) ) ||
                ! is_array( $report ) ||
                empty( $report )
        ) {
                return;
        }

        $summary = isset( $report['summary'] ) && is_array( $report['summary'] )
                ? $report['summary']
                : array();

        $shield_status = '';
        if ( ! empty( $report['shieldStatus'] ) ) {
                $shield_status = strtolower( sanitize_key( (string) $report['shieldStatus'] ) );
        } elseif ( ! empty( $report['shield_status'] ) ) {
                $shield_status = strtolower( sanitize_key( (string) $report['shield_status'] ) );
        }

        if (
                in_array( $shield_status, array( 'not_clean', 'fail', 'failing', 'action_needed' ), true ) ||
                (int) ( $summary['privacyIssues'] ?? 0 ) > 0
        ) {
                $resolved_status = 'fail';
        } else {
                $resolved_status = 'pass';
        }

        update_option( 'zerocookiepc_scan_status_local', $resolved_status );
        update_option( 'zerocookiepc_scan_last_run_local', time(), false );

        if ( ! empty( $completed['reportId'] ) ) {
                $completed['reportUrl'] = zerocookiepc_get_report_view_url(
                        $completed['reportId'],
                        isset( $completed['reportUrl'] ) ? $completed['reportUrl'] : ''
                );
                update_option( 'zerocookiepc_completed_scan_state', $completed, false );
        }

        delete_option( 'zerocookiepc_active_scan_id' );
        delete_option( 'zerocookiepc_active_scan_started_at' );
}

function zerocookiepc_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Unauthorized', 'zerocookie-privacy-compliance' ) );
        }

        $checkout_notice = get_transient( 'zerocookiepc_checkout_notice' );
        if ( $checkout_notice && is_array( $checkout_notice ) ) {
                delete_transient( 'zerocookiepc_checkout_notice' );

                $type    = isset( $checkout_notice['type'] ) ? $checkout_notice['type'] : 'info';
                $message = isset( $checkout_notice['message'] ) ? $checkout_notice['message'] : __( 'ZeroCookie checkout message.', 'zerocookie-privacy-compliance' );

                $notice_class = 'notice-info';
                if ( 'success' === $type ) {
                        $notice_class = 'notice-success';
                } elseif ( 'warning' === $type ) {
                        $notice_class = 'notice-warning';
                } elseif ( 'error' === $type ) {
                        $notice_class = 'notice-error';
                }

                echo '<div class="notice ' . esc_attr( $notice_class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
        }

        zerocookiepc_reconcile_scan_state();

        /*
         * A successful checkout return must render from authoritative billing
         * state rather than a pre-checkout admin cache.
         */
        $force_billing_refresh = (
                ! empty( $checkout_notice ) &&
                is_array( $checkout_notice ) &&
                isset( $checkout_notice['type'] ) &&
                'success' === $checkout_notice['type']
        );

        $remote = zerocookiepc_get_remote_state_for_admin( $force_billing_refresh );

        $status = isset( $remote['billing_status'] ) ? $remote['billing_status'] : ( isset( $remote['zerocookiepc_billing_status'] ) ? $remote['zerocookiepc_billing_status'] : ( get_option( 'zerocookiepc_billing_secret' ) ? 'unknown' : 'not_registered' ) );
        $domain = zerocookiepc_get_license_domain();
        $trial_days = isset( $remote['trial_days_remaining'] ) ? (int) $remote['trial_days_remaining'] : 0;
        $trial_end = zerocookiepc_format_admin_datetime( isset( $remote['trial_end'] ) ? $remote['trial_end'] : '' );
        $plan = isset( $remote['plan'] ) ? $remote['plan'] : get_option( 'zerocookiepc_plan', 'basic' );
        $scan_status = get_option( 'zerocookiepc_scan_status_local', isset( $remote['scanStatus'] ) ? $remote['scanStatus'] : 'unknown' );
        $local_scan_last_run = (int) get_option( 'zerocookiepc_scan_last_run_local', 0 );
        $scan_last_run = $local_scan_last_run ? zerocookiepc_format_admin_datetime( $local_scan_last_run ) : zerocookiepc_format_admin_datetime( zerocookiepc_first_non_empty_value( $remote, array( 'lastScanAt', 'last_scan_at', 'scan_last_run', 'scanLastRun' ), '' ) );
        $scan_trackers = isset( $remote['scanTrackers'] ) ? (int) $remote['scanTrackers'] : 0;
        $scan_cookies = isset( $remote['scanCookies'] ) ? (int) $remote['scanCookies'] : 0;
        $scan_issues = isset( $remote['scanIssues'] ) && is_array( $remote['scanIssues'] ) ? $remote['scanIssues'] : array();
        $shield_visual = zerocookiepc_get_shield_visual_state();
        $payment_last_verified = zerocookiepc_format_admin_datetime( zerocookiepc_first_non_empty_value( $remote, array( 'lastPaymentVerificationAt', 'last_payment_verification_at', 'paymentLastVerifiedAt', 'payment_checked_at', 'lastBillingCheckAt', 'last_verified' ), '' ) );
        $subscription_state = zerocookiepc_first_non_empty_value( $remote, array( 'subscription_status', 'subscriptionStatus', 'billing_status', 'status' ), $status );
        $last_scan_result = get_option( 'zerocookiepc_scan_status_local', zerocookiepc_first_non_empty_value( $remote, array( 'lastScanResult', 'last_scan_result', 'scanStatus', 'scan_status' ), $scan_status ) );

        /*
         * Payment UI must be driven by actual payment verification, not by a
         * generic remote account status such as "active".
         */
        $has_payment = ! empty( $payment_last_verified );

        $active_tab = zerocookiepc_get_admin_active_tab();
        ?>
        <div class="wrap zerocookiepc-admin-shell">

<style id="zerocookiepc-admin-polish">
/* ZeroCookie admin presentation only — Subscription + Scan tabs */
.zerocookiepc-admin-shell{
        --zc-ink:#18384a;
        --zc-muted:#667985;
        --zc-border:#dfe7eb;
        --zc-soft:#f5f9fa;
        --zc-teal:#177f99;
        --zc-teal-dark:#126b81;
        --zc-success:#16816f;
}
.zerocookiepc-admin-shell > h1{
        color:var(--zc-ink);
        letter-spacing:-.02em;
}
.zerocookiepc-admin-shell .nav-tab-wrapper{
        border-bottom:1px solid var(--zc-border);
        margin-bottom:22px;
}
.zerocookiepc-admin-shell .nav-tab{
        border:0;
        background:transparent;
        color:#5f727d;
        padding:10px 15px;
}
.zerocookiepc-admin-shell .nav-tab-active,
.zerocookiepc-admin-shell .nav-tab-active:hover{
        background:#fff;
        color:var(--zc-ink);
        border:1px solid var(--zc-border);
        border-bottom-color:#fff;
        border-radius:8px 8px 0 0;
}
.zerocookiepc-admin-shell .form-table{
        width:min(100%,900px);
        margin:18px 0 22px;
        background:#fff;
        border:1px solid var(--zc-border);
        border-radius:10px;
        border-collapse:separate;
        border-spacing:0;
        overflow:hidden;
        box-shadow:0 3px 12px rgba(24,56,74,.04);
}
.zerocookiepc-admin-shell .form-table tr:not(:last-child) th,
.zerocookiepc-admin-shell .form-table tr:not(:last-child) td{
        border-bottom:1px solid #edf1f3;
}
.zerocookiepc-admin-shell .form-table th{
        width:210px;
        padding:14px 18px;
        color:#617580;
        font-weight:600;
        background:#f8fafb;
}
.zerocookiepc-admin-shell .form-table td{
        padding:14px 18px;
        color:var(--zc-ink);
        font-size:14px;
}
.zerocookiepc-admin-shell .form-table code{
        padding:4px 9px;
        border-radius:999px;
        background:#e8f6f2;
        color:var(--zc-success);
        font-weight:700;
        text-transform:capitalize;
}
.zerocookiepc-admin-shell h2{
        color:var(--zc-ink);
        margin-top:24px;
}
.zerocookiepc-admin-shell p{
        color:#536a76;
        line-height:1.65;
}
.zerocookiepc-admin-shell .zc-subscription-card{
        width:min(100%,900px);
        box-sizing:border-box;
        margin:22px 0;
        padding:24px 26px;
        background:linear-gradient(135deg,#fff 0%,#f7fbfc 100%);
        border:1px solid #d8e5e9;
        border-left:4px solid var(--zc-teal);
        border-radius:11px;
        box-shadow:0 4px 16px rgba(24,56,74,.06);
}
.zerocookiepc-admin-shell .zc-subscription-card h2{
        margin:0 0 13px;
        font-size:21px;
}
.zerocookiepc-admin-shell .zc-subscription-card strong{
        color:var(--zc-ink);
}
.zerocookiepc-admin-shell .button.button-primary,
.zerocookiepc-admin-shell .button-primary{
        min-height:38px;
        padding:4px 18px;
        border-color:var(--zc-teal);
        background:var(--zc-teal);
        border-radius:7px;
        font-weight:600;
}
.zerocookiepc-admin-shell .button.button-primary:hover,
.zerocookiepc-admin-shell .button-primary:hover{
        border-color:var(--zc-teal-dark);
        background:var(--zc-teal-dark);
}
.zerocookiepc-admin-shell .button.button-secondary,
.zerocookiepc-admin-shell .button-secondary{
        min-height:38px;
        padding:4px 17px;
        border-color:#c9d6dc;
        border-radius:7px;
        color:#294c5e;
        background:#fff;
        font-weight:600;
}
.zerocookiepc-admin-shell .notice.inline{
        width:min(100%,900px);
        box-sizing:border-box;
        border-radius:8px;
}
@media (max-width:782px){
        .zerocookiepc-admin-shell .form-table,
        .zerocookiepc-admin-shell .form-table tbody,
        .zerocookiepc-admin-shell .form-table tr,
        .zerocookiepc-admin-shell .form-table th,
        .zerocookiepc-admin-shell .form-table td{
                display:block;
                width:100%;
                box-sizing:border-box;
        }
        .zerocookiepc-admin-shell .form-table th{
                padding-bottom:5px;
                border-bottom:0!important;
        }
        .zerocookiepc-admin-shell .form-table td{
                padding-top:5px;
        }
}
</style>

                <?php zerocookiepc_render_admin_header( $active_tab ); ?>

                <?php if ( 'subscription' === $active_tab ) : ?>
                        <?php zerocookiepc_render_subscription_tab( $subscription_state, $shield_visual, $domain, $trial_end, $trial_days, $plan, $has_payment, $payment_last_verified, $scan_last_run, $last_scan_result, zerocookiepc_get_billing_management( $remote ), is_string( $remote['agency_name'] ?? null ) ? sanitize_text_field( $remote['agency_name'] ) : '' ); ?>
                <?php elseif ( 'scan' === $active_tab ) : ?>
                        <?php zerocookiepc_render_scan_tab( $scan_status, $scan_last_run, $scan_trackers, $scan_cookies, $scan_issues ); ?>
                <?php else : ?>
                        <?php zerocookiepc_render_configuration_tab(); ?>
                <?php endif; ?>
        </div>
        <?php
}

function zerocookiepc_handle_run_scan_now() {
        if ( ! current_user_can( 'manage_options' ) ) {
                wp_die(
                        esc_html__(
                                'Unauthorized',
                                'zerocookie-privacy-compliance'
                        )
                );
        }

        check_admin_referer(
                'zerocookiepc_run_scan_action',
                'zerocookiepc_run_scan_nonce'
        );

        $return_tab = isset( $_POST['return_tab'] )
                ? sanitize_key( wp_unslash( $_POST['return_tab'] ) )
                : 'scan';

        if ( ! in_array( $return_tab, array( 'subscription', 'scan' ), true ) ) {
                $return_tab = 'scan';
        }

        $return_url = admin_url(
                'admin.php?page=zerocookiepc-plugin&tab=' . $return_tab
        );

        $start = zerocookiepc_run_scan( 'manual' );

        if ( is_wp_error( $start ) ) {
                set_transient(
                        'zerocookiepc_scan_notice',
                        array(
                                'type'    => 'error',
                                'message' => $start->get_error_message(),
                        ),
                        60
                );

                wp_safe_redirect( $return_url );
                exit;
        }

        set_transient(
                'zerocookiepc_scan_notice',
                array(
                        'type'    => 'info',
                        'message' => __(
                                'ZeroCookie has started the privacy scan. This page will update as the scan progresses.',
                                'zerocookie-privacy-compliance'
                        ),
                ),
                60
        );

        wp_safe_redirect( $return_url );
        exit;
}
add_action(
        'admin_post_zerocookiepc_run_scan',
        'zerocookiepc_handle_run_scan_now'
);
function zerocookiepc_get_completed_scan_state() {
        $state = get_option( 'zerocookiepc_completed_scan_state', array() );
        return is_array( $state ) ? $state : array();
}

function zerocookiepc_extract_completed_scan_payload( $job ) {
        if ( isset( $job['result'] ) && is_array( $job['result'] ) ) {
                return $job['result'];
        }
        return is_array( $job ) ? $job : array();
}

function zerocookiepc_merge_completed_progress_into_payload( $payload, $progress ) {
        if ( ! is_array( $payload ) ) $payload = array();
        if ( ! is_array( $progress ) ) $progress = array();

        $target =& $payload;
        if ( isset( $payload['report'] ) && is_array( $payload['report'] ) ) {
                $target =& $payload['report'];
        }

        if ( ! isset( $target['summary'] ) || ! is_array( $target['summary'] ) ) {
                $target['summary'] = array();
        }

        /*
         * Intelligence preserves the authoritative browser evidence under
         * report.observations.  Use those values first so the completed Scan
         * tab cannot lose scripts/requests simply because a later job-progress
         * update contains a zero or omits a field.
         */
        $observations = isset( $target['observations'] ) && is_array( $target['observations'] )
                ? $target['observations']
                : array();

        $observation_map = array(
                'pagesObserved'    => 'pages',
                'requestsObserved' => 'requests',
                'scriptsObserved'  => 'scripts',
                'cookiesObserved'  => 'cookies',
        );

        foreach ( $observation_map as $summary_key => $observation_key ) {
                if ( array_key_exists( $observation_key, $observations ) && is_numeric( $observations[ $observation_key ] ) ) {
                        $target['summary'][ $summary_key ] = (int) $observations[ $observation_key ];
                }
        }

        foreach ( array( 'pagesObserved', 'requestsObserved', 'scriptsObserved', 'cookiesObserved', 'technologiesDetected' ) as $key ) {
                if ( ! array_key_exists( $key, $progress ) || ! is_numeric( $progress[ $key ] ) ) continue;

                $progress_value = (int) $progress[ $key ];

                if ( ! array_key_exists( $key, $target['summary'] ) ) {
                        $target['summary'][ $key ] = $progress_value;
                        continue;
                }

                /* For cumulative observation counts, never replace real evidence with a lower value. */
                if ( in_array( $key, array( 'pagesObserved', 'requestsObserved', 'scriptsObserved', 'cookiesObserved' ), true ) ) {
                        $target['summary'][ $key ] = max( (int) $target['summary'][ $key ], $progress_value );
                } else {
                        $target['summary'][ $key ] = $progress_value;
                }
        }

        return $payload;
}

function zerocookiepc_completed_progress_from_payload( $payload, $progress = array() ) {
        if ( ! is_array( $progress ) ) $progress = array();
        if ( ! is_array( $payload ) ) return $progress;

        $report = isset( $payload['report'] ) && is_array( $payload['report'] ) ? $payload['report'] : $payload;
        $observations = isset( $report['observations'] ) && is_array( $report['observations'] ) ? $report['observations'] : array();
        $summary = isset( $report['summary'] ) && is_array( $report['summary'] ) ? $report['summary'] : array();

        $sources = array(
                'pagesObserved'           => array( $observations['pages'] ?? null, $summary['pagesObserved'] ?? null ),
                'requestsObserved'        => array( $observations['requests'] ?? null, $summary['requestsObserved'] ?? null ),
                'scriptsObserved'         => array( $observations['scripts'] ?? null, $summary['scriptsObserved'] ?? null ),
                'cookiesObserved'         => array( $observations['cookies'] ?? null, $summary['cookiesObserved'] ?? null ),
                'technologiesDetected'    => array( $summary['technologiesDetected'] ?? null ),
        );

        foreach ( $sources as $key => $values ) {
                foreach ( $values as $value ) {
                        if ( null === $value || ! is_numeric( $value ) ) continue;
                        $numeric = (int) $value;
                        if ( ! isset( $progress[ $key ] ) || ! is_numeric( $progress[ $key ] ) ) {
                                $progress[ $key ] = $numeric;
                        } elseif ( in_array( $key, array( 'pagesObserved', 'requestsObserved', 'scriptsObserved', 'cookiesObserved' ), true ) ) {
                                $progress[ $key ] = max( (int) $progress[ $key ], $numeric );
                        }
                        break;
                }
        }

        return $progress;
}

function zerocookiepc_first_report_value( $sources, $keys, $default = '' ) {
        foreach ( $sources as $source ) {
                if ( ! is_array( $source ) ) continue;
                foreach ( $keys as $key ) {
                        if ( isset( $source[ $key ] ) && '' !== $source[ $key ] && null !== $source[ $key ] ) {
                                return $source[ $key ];
                        }
                }
        }
        return $default;
}

function zerocookiepc_build_completed_scan_state( $job, $progress = array() ) {
        $payload = zerocookiepc_extract_completed_scan_payload( $job );
        $progress = zerocookiepc_completed_progress_from_payload( $payload, $progress );
        $report  = isset( $payload['report'] ) && is_array( $payload['report'] ) ? $payload['report'] : $payload;
        $summary = isset( $report['summary'] ) && is_array( $report['summary'] ) ? $report['summary'] : array();

        $privacy_issues = isset( $summary['privacyIssues'] ) ? (int) $summary['privacyIssues'] : 0;
        $shield_status = strtolower( (string) zerocookiepc_first_report_value(
                array( $report, $payload, $job ),
                array( 'shieldStatus', 'shield_status' ),
                ''
        ) );

        if ( in_array( $shield_status, array( 'not_clean', 'fail', 'failing', 'action_needed' ), true ) || $privacy_issues > 0 ) {
                $assessment = 'action_needed';
                $action_label = __( 'View Remediation Report', 'zerocookie-privacy-compliance' );
        } else {
                $assessment = 'clean';
                $action_label = '';
        }

        $report_id = sanitize_text_field( (string) zerocookiepc_first_report_value(
                array( $report, $payload, $job ),
                array( 'reportId', 'report_id' ),
                ''
        ) );
        $report_url = esc_url_raw( (string) zerocookiepc_first_report_value(
                array( $report, $payload, $job ),
                array( 'reportUrl', 'report_url', 'pdf_storage_url', 'pdfStorageUrl' ),
                ''
        ) );
        $report_url = zerocookiepc_get_report_view_url( $report_id, $report_url );
        if ( $report_url && '' === $action_label ) {
                $action_label = __( 'View Privacy Report', 'zerocookie-privacy-compliance' );
        }
        $scan_id = sanitize_text_field( (string) zerocookiepc_first_report_value(
                array( $job, $payload, $report ),
                array( 'scanId', 'scan_id' ),
                get_option( 'zerocookiepc_active_scan_id', '' )
        ) );

        return array(
                'scanId'      => $scan_id,
                'reportId'    => $report_id,
                'reportUrl'   => $report_url,
                'assessment'  => $assessment,
                'actionLabel' => $action_label,
                'resultsUrl'  => admin_url( 'admin.php?page=zerocookiepc-plugin&tab=scan' ),
                'progress'    => is_array( $progress ) ? $progress : array(),
                'completedAt' => time(),
        );
}

function zerocookiepc_ajax_scan_status() {
        if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'zerocookie-privacy-compliance' ) ), 403 );
        }

        check_ajax_referer( 'zerocookiepc_scan_poll_action', 'nonce' );
        $scan_id = get_option( 'zerocookiepc_active_scan_id', '' );

        if ( empty( $scan_id ) ) {
                $completed = zerocookiepc_get_completed_scan_state();
                if ( ! empty( $completed ) ) {
                        wp_send_json_success( array_merge( $completed, array(
                                'active' => false,
                                'complete' => true,
                                'status' => 'completed',
                                'stage' => 'complete',
                                'message' => __( 'Privacy assessment complete.', 'zerocookie-privacy-compliance' ),
                        ) ) );
                }
                wp_send_json_success( array( 'active' => false, 'status' => 'idle' ) );
        }

        $result = zerocookiepc_get_scan_result( $scan_id );
        if ( is_wp_error( $result ) ) {
                wp_send_json_error( array( 'message' => $result->get_error_message() ), 502 );
        }

        $status = isset( $result['status'] ) ? strtolower( sanitize_key( (string) $result['status'] ) ) : 'processing';
        $stage = isset( $result['stage'] ) ? sanitize_key( (string) $result['stage'] ) : '';
        $message = isset( $result['message'] ) ? sanitize_text_field( (string) $result['message'] ) : '';
        $progress = isset( $result['progress'] ) && is_array( $result['progress'] ) ? $result['progress'] : array();

        if ( 'completed' === $status ) {
                $payload = zerocookiepc_extract_completed_scan_payload( $result );
                $payload = zerocookiepc_merge_completed_progress_into_payload( $payload, $progress );
                zerocookiepc_store_scan_report( $payload );
                zerocookiepc_persist_completed_scan_payload( $payload, $progress );
                $completed = zerocookiepc_build_completed_scan_state( $result, $progress );
                update_option( 'zerocookiepc_completed_scan_state', $completed, false );
                delete_option( 'zerocookiepc_active_scan_id' );
                delete_option( 'zerocookiepc_active_scan_started_at' );
                delete_transient( 'zerocookiepc_remote_state' );
                zerocookiepc_delete_remote_state_cache();

                wp_send_json_success( array_merge( $completed, array(
                        'active' => false,
                        'complete' => true,
                        'status' => 'completed',
                        'stage' => 'complete',
                        'message' => __( 'Privacy assessment complete.', 'zerocookie-privacy-compliance' ),
                ) ) );
        }

        if ( in_array( $status, array( 'failed', 'error' ), true ) ) {
                delete_option( 'zerocookiepc_active_scan_id' );
                delete_option( 'zerocookiepc_active_scan_started_at' );
                $error_message = __( 'The ZeroCookie privacy scan did not complete successfully.', 'zerocookie-privacy-compliance' );
                if ( isset( $result['error']['message'] ) && '' !== $result['error']['message'] ) {
                        $error_message = sanitize_text_field( (string) $result['error']['message'] );
                }
                wp_send_json_success( array(
                        'active' => false,
                        'failed' => true,
                        'status' => $status,
                        'stage' => $stage,
                        'message' => $error_message,
                ) );
        }

        wp_send_json_success( array(
                'active' => true,
                'complete' => false,
                'status' => $status,
                'stage' => $stage,
                'message' => $message,
                'progress' => $progress,
        ) );
}
add_action( 'wp_ajax_zerocookiepc_scan_status', 'zerocookiepc_ajax_scan_status' );

function zerocookiepc_enqueue_scan_polling() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'zerocookiepc-plugin' !== $page ) return;

        $scan_id = get_option( 'zerocookiepc_active_scan_id', '' );
        $completed = zerocookiepc_get_completed_scan_state();
        $has_completed = ! empty( $completed );

        if ( empty( $scan_id ) && ! $has_completed ) return;

        wp_enqueue_script(
                'zerocookiepc-scan-poll',
                ZEROCOOKIEPC_PLUGIN_URL . 'zerocookie.js',
                array(),
                '1.0.3',
                true
        );

        wp_localize_script( 'zerocookiepc-scan-poll', 'ZeroCookiePCScan', array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( 'zerocookiepc_scan_poll_action' ),
                'scanId' => sanitize_text_field( (string) $scan_id ),
                'active' => ! empty( $scan_id ),
                'complete' => empty( $scan_id ) && $has_completed,
                'completedState' => $has_completed ? $completed : array(),
                'autoOpen' => ! empty( $scan_id ),
                'pollInterval' => 2000,
        ) );
}
// Scan modal component owns enqueue/localization for zerocookie.js.

function zerocookiepc_hide_third_party_admin_notices() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing check.
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'zerocookiepc-plugin' !== $page ) return;

        /*
         * WordPress has no first-class namespace for another plugin's notices.
         * On the ZeroCookie app page, suppress callbacks registered after this
         * point. ZeroCookie's own notice remains registered at priority 10.
         */
        global $wp_filter;
        if ( empty( $wp_filter['admin_notices'] ) || ! ( $wp_filter['admin_notices'] instanceof WP_Hook ) ) {
                return;
        }

        foreach ( $wp_filter['admin_notices']->callbacks as $priority => $callbacks ) {
                foreach ( $callbacks as $id => $callback ) {
                        if (
                                isset( $callback['function'] ) &&
                                is_string( $callback['function'] ) &&
                                'zerocookiepc_scan_result_notice' === $callback['function']
                        ) {
                                continue;
                        }

                        unset( $wp_filter['admin_notices']->callbacks[ $priority ][ $id ] );
                }

                if ( empty( $wp_filter['admin_notices']->callbacks[ $priority ] ) ) {
                        unset( $wp_filter['admin_notices']->callbacks[ $priority ] );
                }
        }
}
add_action( 'in_admin_header', 'zerocookiepc_hide_third_party_admin_notices', 1 );

function zerocookiepc_scan_result_notice() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page check before displaying notice.
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'zerocookiepc-plugin' !== $page ) return;

        $notice = get_transient( 'zerocookiepc_scan_notice' );
        if ( ! $notice || ! is_array( $notice ) ) return;
        delete_transient( 'zerocookiepc_scan_notice' );

        $class = ( isset( $notice['type'] ) && 'success' === $notice['type'] ) ? 'notice-success' : 'notice-error';
        $message = isset( $notice['message'] ) ? $notice['message'] : __( 'Unknown ZeroCookie.NET™ message.', 'zerocookie-privacy-compliance' );
        ?>
        <div class="notice <?php echo esc_attr( $class ); ?> is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
        <?php
}
add_action( 'admin_notices', 'zerocookiepc_scan_result_notice' );

/*
 * Recovered scan progress modal: Discover → Analyze → Identify → Assess → Report.
 * Loaded here so the existing environment-routing bootstrap does not need to change.
 */
$zerocookiepc_scan_modal_file = ZEROCOOKIEPC_PLUGIN_DIR . 'zerocookie-scan-modal.php';
if ( file_exists( $zerocookiepc_scan_modal_file ) ) {
        require_once $zerocookiepc_scan_modal_file;
}
