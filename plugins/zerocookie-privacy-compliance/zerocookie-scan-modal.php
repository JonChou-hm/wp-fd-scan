<?php
/**
 * ZeroCookie.NET Scan Progress Modal
 *
 * Presents durable scan progress as a closable/reopenable modal.
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

function zerocookiepc_scan_modal_is_plugin_page() {
        if ( ! is_admin() ) {
                return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] )
                ? sanitize_text_field( wp_unslash( $_GET['page'] ) )
                : '';

        return 'zerocookiepc-plugin' === $page;
}

/*
 * The scan modal replaces the old WordPress scan notice.
 * Checkout/subscription notices remain untouched.
 */
function zerocookiepc_scan_modal_suppress_scan_notice() {
        if ( ! zerocookiepc_scan_modal_is_plugin_page() ) {
                return;
        }

        delete_transient( 'zerocookiepc_scan_notice' );
}
add_action(
        'admin_init',
        'zerocookiepc_scan_modal_suppress_scan_notice',
        1
);

function zerocookiepc_scan_modal_enqueue() {
        if (
                ! current_user_can( 'manage_options' ) ||
                ! zerocookiepc_scan_modal_is_plugin_page()
        ) {
                return;
        }

        $scan_id = get_option( 'zerocookiepc_active_scan_id', '' );

        wp_enqueue_script(
                'zerocookiepc-scan-modal',
                ZEROCOOKIEPC_PLUGIN_URL . 'zerocookie.js',
                array(),
                '1.1.2',
                true
        );

        $report = get_option( 'zerocookiepc_scan_report_local', array() );

        wp_localize_script(
                'zerocookiepc-scan-modal',
                'ZeroCookiePCScan',
                array(
                        'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
                        'nonce'        => wp_create_nonce(
                                'zerocookiepc_scan_poll_action'
                        ),
                        'scanId'       => sanitize_text_field(
                                (string) $scan_id
                        ),
                        'active'       => ! empty( $scan_id ),
                        'autoOpen'     => ! empty( $scan_id ),
                        'initialScanReturnUrl' => ! empty( $scan_id ) && ( ! is_array( $report ) || empty( $report ) )
                                ? admin_url( 'admin.php?page=zerocookiepc-plugin&tab=subscription' )
                                : '',
                        'resultsUrl'   => admin_url(
                                'admin.php?page=zerocookiepc-plugin&tab=scan'
                        ),
                        'pollInterval' => 2000,
                )
        );
}
add_action(
        'admin_enqueue_scripts',
        'zerocookiepc_scan_modal_enqueue',
        100
);

function zerocookiepc_scan_modal_render() {
        if (
                ! current_user_can( 'manage_options' ) ||
                ! zerocookiepc_scan_modal_is_plugin_page()
        ) {
                return;
        }

        $scan_id = get_option( 'zerocookiepc_active_scan_id', '' );
        ?>
        <style>
                #zerocookiepc-scan-launcher {
                        display: <?php echo empty( $scan_id ) ? 'none' : 'inline-flex'; ?>;
                        align-items: center;
                        gap: 8px;
                        position: fixed;
                        right: 24px;
                        bottom: 24px;
                        z-index: 99990;
                        padding: 11px 17px;
                        border: 0;
                        border-radius: 24px;
                        background: #18384a;
                        color: #fff;
                        font-size: 13px;
                        font-weight: 600;
                        line-height: 1;
                        cursor: pointer;
                        box-shadow: 0 5px 18px rgba(0, 0, 0, .18);
                }

                #zerocookiepc-scan-launcher:hover,
                #zerocookiepc-scan-launcher:focus {
                        background: #21526b;
                        color: #fff;
                }

                #zerocookiepc-scan-launcher .zc-launch-dot {
                        width: 9px;
                        height: 9px;
                        border-radius: 50%;
                        background: #39c5cf;
                        box-shadow: 0 0 0 4px rgba(57,197,207,.15);
                }

                #zerocookiepc-scan-modal-overlay {
                        display: none;
                        position: fixed;
                        inset: 0;
                        z-index: 100000;
                        background: rgba(13, 26, 36, .68);
                        align-items: center;
                        justify-content: center;
                        padding: 24px;
                        box-sizing: border-box;
                }

                #zerocookiepc-scan-modal-overlay.zc-open {
                        display: flex;
                }

                #zerocookiepc-scan-modal {
                        position: relative;
                        width: min(680px, 100%);
                        max-height: calc(100vh - 24px);
                        overflow-y: auto;
                        background: #fff;
                        border-radius: 16px;
                        box-shadow: 0 22px 70px rgba(0,0,0,.30);
                }

                .zc-scan-modal-accent {
                        height: 5px;
                        background: linear-gradient(
                                90deg,
                                #19a9b8 0%,
                                #287bc1 50%,
                                #7458c7 100%
                        );
                }

                .zc-scan-modal-body {
                        padding: 18px 28px 18px;
                }

                .zc-scan-modal-close {
                        position: absolute;
                        right: 15px;
                        top: 17px;
                        width: 34px;
                        height: 34px;
                        border: 0;
                        background: transparent;
                        color: #647681;
                        font-size: 27px;
                        font-weight: 300;
                        line-height: 30px;
                        cursor: pointer;
                        border-radius: 50%;
                }

                .zc-scan-modal-close:hover {
                        background: #f0f4f6;
                        color: #18384a;
                }

                .zc-scan-brand {
                        margin-bottom: 10px;
                }

                .zc-scan-brand img {
                        height: 31px;
                        width: auto;
                        display: block;
                }

                .zc-scan-heading {
                        margin-bottom: 12px;
                }

                .zc-scan-title {
                        margin: 0 0 7px;
                        color: #162f3d;
                        font-size: 22px;
                        font-weight: 650;
                        line-height: 1.25;
                }

                .zc-scan-message {
                        margin: 0;
                        color: #4a5e69;
                        font-size: 15px;
                        line-height: 1.55;
                }

                /* ---------------------------------------------------------
                 * REAL SCAN STAGES
                 * ------------------------------------------------------ */

                .zc-scan-stages {
                        display: grid;
                        grid-template-columns: 3.5fr 1.35fr .9fr;
                        position: relative;
                        margin: 16px 0 6px;
                }

                .zc-scan-stages::before {
                        content: "";
                        position: absolute;
                        left: 10%;
                        right: 10%;
                        top: 17px;
                        height: 2px;
                        background: #dce5e9;
                        z-index: 0;
                }

                .zc-scan-stage {
                        position: relative;
                        z-index: 1;
                        min-width: 0;
                        text-align: center;
                }

                .zc-scan-stage-dot {
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        width: 34px;
                        height: 34px;
                        margin: 0 auto 8px;
                        border: 2px solid #d5e0e4;
                        border-radius: 50%;
                        background: #fff;
                        color: #8b9aa2;
                        font-size: 13px;
                        font-weight: 700;
                        box-sizing: border-box;
                        transition:
                                background .2s ease,
                                border-color .2s ease,
                                color .2s ease;
                }

                .zc-scan-stage-label {
                        display: block;
                        color: #84939b;
                        font-size: 11px;
                        font-weight: 650;
                        line-height: 1.2;
                        letter-spacing: .02em;
                }

                .zc-scan-stage.zc-done .zc-scan-stage-dot {
                        border-color: #19a9b8;
                        background: #19a9b8;
                        color: #fff;
                }

                .zc-scan-stage.zc-done .zc-scan-stage-dot::after {
                        content: "\2713";
                        font-size: 16px;
                }

                .zc-scan-stage.zc-done .zc-scan-stage-number {
                        display: none;
                }

                .zc-scan-stage.zc-done .zc-scan-stage-label {
                        color: #3f6874;
                }

                .zc-scan-stage.zc-current .zc-scan-stage-dot {
                        border-color: #287bc1;
                        background: #fff;
                        color: #287bc1;
                        box-shadow: 0 0 0 5px rgba(40,123,193,.11);
                        animation: zcStagePulse 1.6s ease-in-out infinite;
                }

                .zc-scan-stage.zc-current .zc-scan-stage-label {
                        color: #18384a;
                        font-weight: 700;
                }

                .zc-scan-stage.zc-done::before {
                        content: "";
                        position: absolute;
                        top: 17px;
                        left: 0;
                        width: 50%;
                        height: 2px;
                        background: #19a9b8;
                        transform: translateX(-50%);
                        z-index: -1;
                }

                .zc-scan-stage:first-child::before {
                        display: none;
                }

                .zc-scan-stage-detail {
                        min-height: 43px;
                        margin: 12px 0 0;
                        padding: 9px 13px;
                        border-radius: 8px;
                        background: #f6f9fa;
                        border: 1px solid #e4ecef;
                        color: #536873;
                        font-size: 13px;
                        line-height: 1.45;
                        box-sizing: border-box;
                }

                .zc-scan-stage-detail strong {
                        color: #18384a;
                }

                /* ---------------------------------------------------------
                 * REAL COUNTS
                 * Hidden until actual evidence exists.
                 * ------------------------------------------------------ */

                .zc-scan-counts {
                        display: none;
                        grid-template-columns: repeat(3, 1fr);
                        gap: 10px;
                        margin-top: 10px;
                }

                .zc-scan-counts.zc-visible {
                        display: grid;
                }

                .zc-scan-count {
                        padding: 9px 8px;
                        background: #f6f9fa;
                        border: 1px solid #e4ecef;
                        border-radius: 8px;
                        text-align: center;
                }

                .zc-scan-count-value {
                        display: block;
                        color: #18384a;
                        font-size: 20px;
                        font-weight: 700;
                        line-height: 1.2;
                }

                .zc-scan-count-label {
                        display: block;
                        margin-top: 3px;
                        color: #72838c;
                        font-size: 11px;
                        text-transform: uppercase;
                        letter-spacing: .04em;
                }

                .zc-scan-background-note {
                        margin: 20px 0 0;
                        padding-top: 10px;
                        border-top: 1px solid #e5ebee;
                        color: #71818a;
                        font-size: 13px;
                        line-height: 1.5;
                }

                .zc-scan-modal-actions {
                        display: flex;
                        align-items: center;
                        justify-content: flex-end;
                        flex-wrap: wrap;
                        gap: 10px;
                        margin-top: 12px;
                }

                .zc-scan-modal-button {
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        min-height: 38px;
                        padding: 0 17px;
                        border-radius: 6px;
                        border: 1px solid #c7d2d8;
                        background: #fff;
                        color: #264657;
                        font-weight: 600;
                        text-decoration: none;
                        cursor: pointer;
                        box-sizing: border-box;
                }

                .zc-scan-modal-button:hover {
                        background: #f4f7f8;
                        color: #18384a;
                }

                .zc-scan-modal-button.zc-primary {
                        border-color: #177f99;
                        background: #177f99;
                        color: #fff;
                }

                .zc-scan-modal-button.zc-primary:hover {
                        background: #126b81;
                        color: #fff;
                }

                .zc-scan-modal-button.zc-report {
                        border-color: #624cb5;
                        background: #624cb5;
                        color: #fff;
                }

                .zc-scan-modal-button.zc-report:hover {
                        background: #503d9c;
                        color: #fff;
                }

                /* ---------------------------------------------------------
                 * COMPLETE
                 * ------------------------------------------------------ */

                #zerocookiepc-scan-modal.zc-complete
                .zc-scan-stage .zc-scan-stage-dot {
                        border-color: #19a9b8;
                        background: #19a9b8;
                        color: #fff;
                        box-shadow: none;
                        animation: none;
                }

                #zerocookiepc-scan-modal.zc-complete
                .zc-scan-stage .zc-scan-stage-dot::after {
                        content: "\2713";
                        font-size: 16px;
                }

                #zerocookiepc-scan-modal.zc-complete
                .zc-scan-stage-number {
                        display: none;
                }

                #zerocookiepc-scan-modal.zc-complete
                .zc-scan-stage-label {
                        color: #315d68;
                }

                /* ---------------------------------------------------------
                 * FAILURE
                 * ------------------------------------------------------ */

                #zerocookiepc-scan-modal.zc-failed
                .zc-scan-stage.zc-current .zc-scan-stage-dot {
                        border-color: #a63a3a;
                        background: #f8e8e8;
                        color: #a63a3a;
                        box-shadow: none;
                        animation: none;
                }

                @keyframes zcStagePulse {
                        0%,
                        100% {
                                box-shadow: 0 0 0 4px rgba(40,123,193,.08);
                        }

                        50% {
                                box-shadow: 0 0 0 7px rgba(40,123,193,.16);
                        }
                }

                @media (max-width: 600px) {
                        #zerocookiepc-scan-modal-overlay {
                                padding: 12px;
                        }

                        .zc-scan-modal-body {
                                padding: 24px 20px 21px;
                        }

                        .zc-scan-stages {
                                grid-template-columns: 1fr;
                                gap: 0;
                                margin-top: 22px;
                        }

                        .zc-scan-stages::before {
                                display: none;
                        }

                        .zc-scan-stage {
                                display: flex;
                                align-items: center;
                                gap: 10px;
                                min-height: 38px;
                                text-align: left;
                        }

                        .zc-scan-stage-dot {
                                width: 28px;
                                height: 28px;
                                flex: 0 0 28px;
                                margin: 0;
                        }

                        .zc-scan-stage-label {
                                font-size: 12px;
                        }

                        .zc-scan-stage.zc-done::before {
                                display: none;
                        }

                        .zc-scan-counts {
                                grid-template-columns: repeat(3, 1fr);
                        }

                        .zc-scan-modal-actions {
                                justify-content: stretch;
                        }

                        .zc-scan-modal-button {
                                flex: 1 1 auto;
                        }

                        #zerocookiepc-scan-launcher {
                                right: 14px;
                                bottom: 14px;
                        }
                }

                @media (max-width: 420px) {
                        .zc-scan-counts {
                                grid-template-columns: 1fr;
                        }
                }

                @media (prefers-reduced-motion: reduce) {
                        .zc-scan-stage.zc-current .zc-scan-stage-dot {
                                animation: none;
                        }
                }
        </style>

        <button
                type="button"
                id="zerocookiepc-scan-launcher"
                aria-controls="zerocookiepc-scan-modal-overlay"
        >
                <span class="zc-launch-dot" aria-hidden="true"></span>
                <span>View Scan Progress</span>
        </button>

        <div
                id="zerocookiepc-scan-modal-overlay"
                role="dialog"
                aria-modal="true"
                aria-labelledby="zerocookiepc-scan-modal-title"
        >
                <div id="zerocookiepc-scan-modal">
                        <div class="zc-scan-modal-accent"></div>

                        <button
                                type="button"
                                class="zc-scan-modal-close"
                                aria-label="<?php esc_attr_e(
                                        'Close scan progress',
                                        'zerocookie-privacy-compliance'
                                ); ?>"
                        >&times;</button>

                        <div class="zc-scan-modal-body">

                                <div class="zc-scan-brand">
                                        <img
                                                src="<?php echo esc_url(
                                                        ZEROCOOKIEPC_PLUGIN_URL .
                                                        'images/zerocookienet_retina.png'
                                                ); ?>"
                                                alt="<?php esc_attr_e(
                                                        'ZeroCookie.NET',
                                                        'zerocookie-privacy-compliance'
                                                ); ?>"
                                        />
                                </div>

                                <div class="zc-scan-heading">
                                        <h2
                                                id="zerocookiepc-scan-modal-title"
                                                class="zc-scan-title"
                                        >
                                                <?php esc_html_e(
                                                        'Privacy Scan in Progress',
                                                        'zerocookie-privacy-compliance'
                                                ); ?>
                                        </h2>

                                        <p
                                                class="zc-scan-message"
                                                data-zc-scan-message
                                                aria-live="polite"
                                        >
                                                <?php esc_html_e(
                                                        'ZeroCookie is beginning browser discovery. This is the longest part of the scan and may take a few minutes.',
                                                        'zerocookie-privacy-compliance'
                                                ); ?>
                                        </p>
                                </div>

                                <div
                                        class="zc-scan-stages"
                                        data-zc-scan-stages
                                        aria-label="<?php esc_attr_e(
                                                'Privacy scan progress',
                                                'zerocookie-privacy-compliance'
                                        ); ?>"
                                >
                                        <div class="zc-scan-stage" data-zc-stage="discover">
                                                <span class="zc-scan-stage-dot"><span class="zc-scan-stage-number">1</span></span>
                                                <span class="zc-scan-stage-label">Discover</span>
                                        </div>

                                        <div class="zc-scan-stage" data-zc-stage="assess">
                                                <span class="zc-scan-stage-dot"><span class="zc-scan-stage-number">2</span></span>
                                                <span class="zc-scan-stage-label">Assess</span>
                                        </div>

                                        <div class="zc-scan-stage" data-zc-stage="results">
                                                <span class="zc-scan-stage-dot"><span class="zc-scan-stage-number">3</span></span>
                                                <span class="zc-scan-stage-label">Results</span>
                                        </div>
                                </div>

                                <div class="zc-scan-progress-track" aria-hidden="true" style="height:8px;background:#e7eef1;border-radius:999px;overflow:hidden;margin:18px 0 0;">
                                        <div data-zc-progress-bar style="height:100%;width:3%;background:linear-gradient(90deg,#19a9b8,#287bc1,#7458c7);border-radius:999px;transition:width .7s ease;"></div>
                                </div>

                                <div
                                        class="zc-scan-stage-detail"
                                        data-zc-stage-detail
                                        aria-live="polite"
                                >
                                        <strong>Discover</strong> — observing your website in a real browser. This is the longest part of the scan and may take a few minutes.
                                </div>

                                <div
                                        class="zc-scan-counts"
                                        data-zc-scan-counts
                                >
                                        <div class="zc-scan-count">
                                                <span
                                                        class="zc-scan-count-value"
                                                        data-zc-pages
                                                >—</span>
                                                <span class="zc-scan-count-label">
                                                        Pages
                                                </span>
                                        </div>

                                        <div class="zc-scan-count">
                                                <span
                                                        class="zc-scan-count-value"
                                                        data-zc-requests
                                                >—</span>
                                                <span class="zc-scan-count-label">
                                                        Requests
                                                </span>
                                        </div>

                                        <div class="zc-scan-count">
                                                <span
                                                        class="zc-scan-count-value"
                                                        data-zc-scripts
                                                >—</span>
                                                <span class="zc-scan-count-label">
                                                        Scripts
                                                </span>
                                        </div>
                                </div>

                                <p
                                        class="zc-scan-background-note"
                                        data-zc-background-note
                                >
                                        <?php esc_html_e(
                                                'You can close this window or leave this page. The scan will continue in the background.',
                                                'zerocookie-privacy-compliance'
                                        ); ?>
                                </p>

                                <div class="zc-scan-modal-actions">
                                        <button
                                                type="button"
                                                class="zc-scan-modal-button"
                                                data-zc-close
                                        >
                                                <?php esc_html_e(
                                                        'Close',
                                                        'zerocookie-privacy-compliance'
                                                ); ?>
                                        </button>

                                        <a
                                                href="#"
                                                class="zc-scan-modal-button zc-report"
                                                data-zc-report
                                                style="display:none;"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                        >
                                                <?php esc_html_e(
                                                        'View Full Report',
                                                        'zerocookie-privacy-compliance'
                                                ); ?>
                                        </a>

                                        <a
                                                href="<?php echo esc_url(
                                                        admin_url(
                                                                'admin.php?page=zerocookiepc-plugin&tab=scan'
                                                        )
                                                ); ?>"
                                                class="zc-scan-modal-button zc-primary"
                                                data-zc-results
                                                style="display:none;"
                                        >
                                                <?php esc_html_e(
                                                        'View Results',
                                                        'zerocookie-privacy-compliance'
                                                ); ?>
                                        </a>
                                </div>

                        </div>
                </div>
        </div>
        <?php
}
add_action(
        'admin_footer',
        'zerocookiepc_scan_modal_render',
        100
);
