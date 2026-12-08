<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// Display-only examples. No premium handlers, form submissions, live data or remote requests.
( static function ( $sitepilot_tab, $sitepilot_url ) {
    $sitepilot_examples = array(
        'smartfix' => array( 'Smart Fix', 'Review supported repairs and choose whether to restore missing monitoring schedules automatically.', array(
            array( 'Automatic repairs', 'Save preferences', array(), array( array( 'Auto Fix', 'Off · Administrator opt-in' ), array( 'Restore missing monitoring schedules', 'Available with Premium' ) ) ),
            array( 'Detected issues', 'Fix', array( array( 'Missing monitoring schedule', 'Example: restore enabled tasks' ), array( 'Public error display', 'Example: review configuration' ) ), array() ),
            array( 'Repair history', 'Undo', array( array( 'Configuration recovery point', 'Example: private backup retained' ) ), array() ),
        ) ),
        'issues' => array( 'Action center', 'Review recorded issues in priority order.', array(
            array( 'Needs attention', 'Review and fix', array( array( 'Missing important element', 'Example: /contact/ · Contact form' ), array( 'Broken internal link', 'Example: /old-page/ · HTTP 404' ) ), array() ),
        ) ),
        'repairs' => array( 'Link repairs', 'Preview a replacement, approve it and keep the original for undo.', array(
            array( 'Repair a broken internal link', 'Preview repair', array(), array( array( 'Recorded broken link', '/old-page/' ), array( 'Replace with published page', '/new-page/' ) ) ),
            array( 'Repair history & undo', 'Undo this repair', array( array( 'Example repair', '/old-page/ → /new-page/' ) ), array() ),
        ) ),
        'monitors' => array( 'Important elements', 'Know when an expected form, button, element ID or text disappears.', array(
            array( 'Add an element monitor', 'Save monitor', array(), array( array( 'Public page URL', 'https://example.com/contact/' ), array( 'What must be present?', 'Element with this ID' ), array( 'Element ID or text', 'contact-form' ) ) ),
            array( 'Your monitors', 'Run monitors now', array( array( 'Contact form', 'Example: /contact/ · Found' ), array( 'Purchase button', 'Example: /shop/ · Missing' ) ), array() ),
        ) ),
        'updates' => array( 'After-update checks', 'Review expected elements after supported plugin and theme updates.', array(
            array( 'After-update comparison', 'Run monitors now', array( array( 'Contact form', 'Example: Before update · Found / After update · Found' ) ), array() ),
            array( 'Backup & rollback', 'Save protection settings', array(), array( array( 'Protection mode', 'Backup before updates' ) ) ),
            array( 'Recovery points', 'Restore files', array( array( 'Example plugin recovery point', 'Plugin files only · Before update' ) ), array() ),
        ) ),
        'visual' => array( 'Visual tests', 'Compare desktop and mobile screenshots with a saved baseline. Requires a configured browser worker.', array(
            array( 'Visual targets', 'Run desktop comparison', array( array( 'Example homepage', 'Desktop · Mobile · Baseline preview' ) ), array() ),
            array( 'Visual history', 'Reset baseline', array( array( 'Example comparison', 'Desktop · Change detected' ) ), array() ),
        ) ),
        'advanced' => array( 'Advanced monitors', 'Keep your website healthy with targeted diagnostics.', array(
            array( 'SSL certificate', 'Run check', array( array( 'Certificate expiry', 'Example: 65 days remaining' ) ), array() ),
            array( 'Performance', 'Run check', array( array( 'HTTP response time', 'Example: 320 ms' ) ), array() ),
            array( 'Broken images', 'Run check', array( array( 'Image references', 'Example: 1 missing image' ) ), array() ),
            array( 'WooCommerce checkout', 'Run check', array( array( 'Payment methods', 'Example: Configured methods detected' ) ), array() ),
        ) ),
        'settings' => array( '', '', array(
            array( 'Scan Schedule', 'Save schedule', array(), array( array( 'Automatic monitoring', 'Daily · 09:00' ), array( 'Advanced monitoring', 'Every hour' ), array( 'Weekly report', 'Monday · 09:00' ) ) ),
            array( 'Notifications & diagnostics', 'Save notifications', array(), array( array( 'Alert email address', 'admin@example.com' ), array( 'Send alert emails', 'Enabled' ), array( 'Frontend error monitoring', 'Enabled' ) ) ),
            array( 'Visual regression worker', 'Save worker settings', array(), array( array( 'Visual pages', 'https://example.com/' ), array( 'Worker HTTPS endpoint', 'https://worker.example.com/capture' ), array( 'Visual change alert threshold (%)', '8' ) ) ),
        ) ),
        'forms' => array( '', '', array( array( 'Test your outgoing email transport', 'Send test email', array(), array( array( 'Alert address', 'admin@example.com' ) ) ) ) ),
        'reports' => array( '', '', array( array( 'Weekly report by email', 'Save report schedule', array( array( 'Example report', 'Checks completed · Issues detected · Website health' ) ), array( array( 'Report day', 'Monday' ) ) ) ) ),
        'events' => array( '', '', array( array( 'PHP & browser error monitoring', 'Enable error monitoring', array( array( 'Example PHP error', 'Plugin file · Diagnostic detail' ), array( 'Example JavaScript error', '/contact/ · Browser error' ) ), array() ) ) ),
    );
    if ( ! isset( $sitepilot_examples[ $sitepilot_tab ] ) ) { return; }
    $sitepilot_example = $sitepilot_examples[ $sitepilot_tab ];
    ?>
    <?php if ( $sitepilot_example[0] ) : ?>
    <section class="sp-page-heading"><div><span class="sp-kicker"><?php esc_html_e( 'PREMIUM', 'secherit-site-health-monitor' ); ?></span><h1><?php echo esc_html( $sitepilot_example[0] ); ?></h1><p><?php echo esc_html( $sitepilot_example[1] ); ?></p></div></section>
    <?php endif; ?>
    <div class="sp-preview" aria-label="Premium feature example">
        <div class="sp-preview-notice">
            <div class="sp-preview-notice__icon" aria-hidden="true"><span class="dashicons dashicons-lock"></span></div>
            <div class="sp-preview-notice__copy"><div class="sp-preview-title"><strong><?php esc_html_e( 'Unlock this feature with Premium', 'secherit-site-health-monitor' ); ?></strong><span class="sp-tier sp-tier--pro"><?php esc_html_e( 'Preview', 'secherit-site-health-monitor' ); ?></span></div><p><?php esc_html_e( 'Explore the example below. Activate the separate Premium add-on with a valid license to use these tools. No checks run or settings are saved in this preview.', 'secherit-site-health-monitor' ); ?></p></div>
            <a class="sp-btn sp-btn--primary" href="<?php echo esc_url( $sitepilot_url ); ?>">View plans &amp; license <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>
        </div>
        <div class="sp-preview-grid<?php echo 'advanced' === $sitepilot_tab ? ' sp-preview-grid--two' : ''; ?>">
        <?php foreach ( $sitepilot_example[2] as $sitepilot_card ) : ?>
        <section class="sp-panel sp-preview-panel">
            <div class="sp-panel__head"><div><h3><?php echo esc_html( $sitepilot_card[0] ); ?></h3><p><?php esc_html_e( 'Illustrative example', 'secherit-site-health-monitor' ); ?></p></div><span class="sp-preview-lock"><span class="dashicons dashicons-lock" aria-hidden="true"></span> <?php esc_html_e( 'Locked', 'secherit-site-health-monitor' ); ?></span></div>
            <div class="sp-preview-body">
                <?php if ( $sitepilot_card[3] ) : ?>
                <div class="sp-preview-fields">
                    <?php foreach ( $sitepilot_card[3] as $sitepilot_field ) : ?>
                    <label class="sp-preview-field"><span><?php echo esc_html( $sitepilot_field[0] ); ?></span><input type="text" value="<?php echo esc_attr( $sitepilot_field[1] ); ?>" disabled></label>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if ( $sitepilot_card[2] ) : ?>
                <div class="sp-preview-rows">
                    <div class="sp-preview-rows__head"><span><?php esc_html_e( 'Item', 'secherit-site-health-monitor' ); ?></span><span><?php esc_html_e( 'Example result', 'secherit-site-health-monitor' ); ?></span></div>
                    <?php foreach ( $sitepilot_card[2] as $sitepilot_row ) : ?>
                    <div class="sp-preview-row"><strong><?php echo esc_html( $sitepilot_row[0] ); ?></strong><small><?php echo esc_html( $sitepilot_row[1] ); ?></small></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="sp-preview-actions"><span><?php esc_html_e( 'Available with Premium', 'secherit-site-health-monitor' ); ?></span><button type="button" class="sp-btn sp-btn--outline" disabled><span class="dashicons dashicons-lock" aria-hidden="true"></span> <?php echo esc_html( $sitepilot_card[1] ); ?></button></div>
        </section>
        <?php endforeach; ?>
        </div>
    </div>
    <?php
} )( $tab, $tab_url( 'license' ) );
