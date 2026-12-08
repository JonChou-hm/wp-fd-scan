<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

( static function () {
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only navigation and notice selection.
$sp = Secherit_SitePilot::instance();
$s = $sp->get_settings();
$stats = $sp->stats();
$current = method_exists( $sp, 'current_stats' ) ? $sp->current_stats() : $stats;
$current_checks = static function ( $limit, $kind = '' ) use ( $sp ) {
    return method_exists( $sp, 'current_checks' ) ? $sp->current_checks( $limit, $kind ) : $sp->recent_checks( $limit, $kind );
};
$current_note = method_exists( $sp, 'current_checks' ) ? 'Latest observation per check from up to 5,000 records in the past 7 days. Timestamps change only when the same check runs again.' : 'Update Free to the latest release for current-status grouping; these are historical records.';
$last = (array) get_option( 'sitepilot_last_scan', array() );
$storage_notices = array_filter( array( get_option( 'sitepilot_scan_error' ), get_option( 'sitepilot_history_error' ), get_option( 'sitepilot_event_error' ) ) );
$page = sanitize_key( wp_unslash( $_GET['page'] ?? 'sitepilot' ) );
$tab = 'sitepilot' === $page ? sanitize_key( wp_unslash( $_GET['tab'] ?? 'overview' ) ) : substr( $page, strlen( 'sitepilot-' ) );
$tabs = $sp->admin_tabs();
if ( ! isset( $tabs[ $tab ] ) ) { $tab = 'overview'; }
$tab_url = static function ( $slug ) {
    return admin_url( 'admin.php?page=sitepilot' . ( 'overview' === $slug ? '' : '-' . $slug ) );
};
$upgrade_url = Secherit_SitePilot::UPGRADE_URL;
$time_label = static function ( $timestamp ) {
    if ( ! $timestamp ) { return 'Never'; }
    return human_time_diff( (int) $timestamp, time() ) . ' ago';
};
$last_results = (array) ( $last['results'] ?? array() );
$status_label = static function ( $status, $kind ) {
    $names = array( 'pass' => 'Passed', 'fail' => 'Problem found', 'warning' => 'Needs review', 'info' => 'Info', 'critical' => 'Critical', 'ignored' => 'Ignored' );
    if ( 'warning' === $status && in_array( $kind, array( 'page', 'link', 'form', 'button' ), true ) ) { $names['warning'] = 'Not verified'; }
    return '<span class="sp-status sp-status--' . esc_attr( $status ) . '"><span class="sp-status__dot"></span>' . esc_html( $names[ $status ] ?? ucfirst( $status ) ) . '</span>';
};
$render_next_step = static function ( $row ) {
    if ( ! in_array( $row->status, array( 'warning', 'fail', 'critical' ), true ) ) { return; }
    $details = (array) json_decode( $row->details ?? '', true );
    $check = $details['check'] ?? '';
    $code = (int) ( $details['code'] ?? 0 );
    $message = '';
    $explain = array();
    $url = '';
    $label = '';
    if ( 'link' === $row->kind && in_array( $code, array( 404, 410 ), true ) ) {
        $message = 'Find this link on the referring page, replace it with the correct destination or remove it, then run another scan.';
        $source = $details['source_url'] ?? '';
        $post_id = $source ? url_to_postid( $source ) : 0;
        $url = $post_id ? get_edit_post_link( $post_id, 'raw' ) : '';
        $label = 'Edit referring page';
        if ( $source ) { $message .= ' Found on: ' . ( wp_parse_url( $source, PHP_URL_PATH ) ?: '/' ); }
    } elseif ( 'page' === $row->kind && in_array( $code, array( 404, 410 ), true ) ) {
        $message = 'Check whether the page was moved or deleted. Update the monitored URL in Settings if it moved, or restore the page if the old address should still work.';
        $url = admin_url( 'admin.php?page=sitepilot-settings' );
        $label = 'Open monitoring settings';
    } elseif ( 'page' === $row->kind && $code >= 500 ) {
        $message = 'Check your hosting error log around the time of this scan. If the error began after an update, reproduce it on a staging site before changing the live site.';
    } elseif ( in_array( $row->kind, array( 'page', 'link' ), true ) && method_exists( 'Secherit_SitePilot', 'issue_help' ) ) {
        $help = Secherit_SitePilot::issue_help( $row );
        $message = $help['message'];
    } elseif ( 'health' === $row->kind && method_exists( 'Secherit_SitePilot', 'health_explanations' ) && isset( Secherit_SitePilot::health_explanations()[ $check ] ) ) {
        $explain = Secherit_SitePilot::health_explanations()[ $check ];
    }
    if ( 'health' === $row->kind && ! $message ) {
        if ( ! $explain && ( 'https' === $check || 'HTTPS is not configured.' === $row->summary ) ) {
            $message = 'Check that your host has a valid TLS certificate for this domain. Confirm the HTTPS address works before updating the WordPress site URL.';
        } elseif ( ! $explain && ( 'debug_display' === $check || 'WP_DEBUG_DISPLAY is enabled.' === $row->summary ) ) {
            $message = 'Ask your host or developer to turn off public error display in wp-config.php. Use a private error log for diagnosis.';
        } elseif ( 'plugin_updates' === $check || isset( $details['count'] ) ) {
            $help = method_exists( 'Secherit_SitePilot', 'issue_help' ) ? Secherit_SitePilot::issue_help( $row ) : array( 'message' => '' );
            $message = $help['message'] ?: 'Back up your site and test the pending updates on staging first.';
            $url = admin_url( 'plugins.php?plugin_status=upgrade' );
            $label = 'Show plugins with updates';
        } elseif ( ! $explain && ( 'php_dom' === $check || 0 === strpos( $row->summary, 'PHP DOM extension missing' ) ) ) {
            $message = 'Ask your host to enable the PHP DOM extension, then scan again to include link and form checks.';
        }
    }
    if ( ! $message && ! $explain && method_exists( 'Secherit_SitePilot', 'issue_help' ) ) {
        $help = Secherit_SitePilot::issue_help( $row );
        $message = $help['message'];
        $url = $url ?: $help['url'];
        $label = $label ?: $help['label'];
    }
    if ( ! $message && ! $explain ) { return; }
    echo '<details class="sp-next-step"' . ( 'warning' === $row->status ? ' open' : '' ) . '><summary>' . esc_html__( 'Why and what to do', 'secherit-site-health-monitor' ) . '</summary>';
    if ( $explain ) {
        echo '<dl class="sp-explain"><dt>' . esc_html__( 'What is wrong', 'secherit-site-health-monitor' ) . '</dt><dd>' . esc_html( $explain['what'] ) . '</dd><dt>' . esc_html__( 'Why it matters', 'secherit-site-health-monitor' ) . '</dt><dd>' . esc_html( $explain['why'] ) . '</dd><dt>' . esc_html__( 'How to fix it', 'secherit-site-health-monitor' ) . '</dt><dd>' . esc_html( $explain['fix'] ) . ( $message ? ' ' . esc_html( $message ) : '' ) . '</dd></dl>';
    } else {
        echo '<p>' . esc_html( $message ) . '</p>';
    }
    if ( $url ) { echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>'; }
    echo '</details>';
};
$render_table = static function ( $rows, $empty = 'No checks yet. Run your first scan to see results.' ) use ( $status_label, $render_next_step ) {
    if ( ! $rows ) { echo '<div class="sp-empty"><span class="dashicons dashicons-analytics"></span><strong>Nothing to show yet</strong><p>' . esc_html( $empty ) . '</p></div>'; return; }
    echo '<div class="sp-table-wrap"><table class="sp-table"><thead><tr><th>Check</th><th>Target / Detail</th><th>Status</th><th>When</th></tr></thead><tbody>';
    foreach ( $rows as $r ) {
        $display = wp_parse_url( $r->target, PHP_URL_PATH ) ?: '/';
        echo '<tr><td><span class="sp-kind">' . esc_html( ucfirst( str_replace( array( 'advanced_', '_' ), array( '', ' ' ), $r->kind ) ) ) . '</span></td><td class="sp-table-primary"><strong>' . esc_html( $r->summary ) . '</strong><span>' . esc_html( $display ) . '</span>';
        $render_next_step( $r );
        echo '</td><td>' . wp_kses( $status_label( $r->status, $r->kind ), array( 'span' => array( 'class' => true ) ) ) . ( method_exists( 'Secherit_SitePilot', 'ignore_button' ) ? Secherit_SitePilot::ignore_button( $r ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ignore_button() escapes every value it outputs.
        echo '<td class="sp-muted">' . esc_html( get_date_from_gmt( $r->created_at, 'M j, H:i' ) ) . '</td></tr>';
    }
    echo '</tbody></table></div>';
};
?>
<div class="wrap sp-wrap">
  <div class="sp-app">
    <header class="sp-header">
      <div class="sp-brand"><div class="sp-brand__mark"><span class="dashicons dashicons-shield-alt"></span></div><div><strong><?php esc_html_e( 'Site Health Monitor', 'secherit-site-health-monitor' ); ?><span class="sp-brand__dot">.</span></strong><small><?php esc_html_e( 'by Secherit', 'secherit-site-health-monitor' ); ?></small></div></div>
      <div class="sp-header__right"><span class="sp-header__site"><span class="dashicons dashicons-admin-site-alt3"></span><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span><span class="sp-plan"><?php echo $sp->can_optimize() ? esc_html__( 'Premium', 'secherit-site-health-monitor' ) : esc_html__( 'Free', 'secherit-site-health-monitor' ); ?></span></div>
    </header>
    <?php $sp->render_navigation( $tab ); ?>
    <main class="sp-main">
    <?php do_action( 'sitepilot_dashboard_notices', $tab ); ?>
    <?php if ( isset( $_GET['notice'] ) ) : $notice = sanitize_key( wp_unslash( $_GET['notice'] ) ); ?>
<div class="sp-alert" role="status"><?php echo esc_html( array( 'saved' => __( 'Settings saved successfully.', 'secherit-site-health-monitor' ), 'repaired' => __( 'Selected safe repair completed.', 'secherit-site-health-monitor' ), 'update_check_done' => __( 'Checks finished. Your results after the update are below.', 'secherit-site-health-monitor' ), 'update_check_failed' => __( 'The checks could not finish. Try Run checks again in a moment.', 'secherit-site-health-monitor' ) )[ $notice ] ?? 'Action completed.' ); ?></div>
    <?php endif; ?>
    <div class="sp-toast" id="sp-toast" role="status" aria-live="polite" hidden></div>
    <?php if ( 'overview' === $tab ) : ?>
      <div class="sp-overview-layout sp-overview-layout--premium">
        <div class="sp-overview-content">
      <?php $show_first_scan = empty( $last['at'] ) && method_exists( $sp, 'render_first_scan' ); ?>
      <section class="sp-dashboard-heading"><div><h1><?php esc_html_e( 'Website overview', 'secherit-site-health-monitor' ); ?></h1><p>Last scan: <?php echo esc_html( $time_label( $last['at'] ?? 0 ) ); ?></p></div><div class="sp-dashboard-actions"><?php if ( ! $show_first_scan ) : ?><button class="sp-btn sp-btn--primary" data-sp-action="scan"><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Run checks', 'secherit-site-health-monitor' ); ?></button><?php endif; ?><a class="sp-btn sp-btn--outline" href="<?php echo esc_url( $tab_url( 'settings' ) ); ?>"><?php esc_html_e( 'Settings', 'secherit-site-health-monitor' ); ?></a></div></section>
      <?php if ( $show_first_scan ) : $sp->render_first_scan(); endif; ?>
      <?php foreach ( $storage_notices as $storage_notice ) : ?><div class="sp-alert" role="alert"><?php echo esc_html( $storage_notice ); ?></div><?php endforeach; ?>
      <?php if ( ! empty( $last['at'] ) && ! $stats['checks'] && time() - (int) $last['at'] < 7 * DAY_IN_SECONDS ) : ?><div class="sp-alert" role="alert"><?php esc_html_e( 'The last scan has no saved history. Run checks again to rebuild your dashboard.', 'secherit-site-health-monitor' ); ?></div><?php endif; ?>
      <?php if ( ! $show_first_scan ) : ?>
      <details class="sp-panel sp-disclosure"<?php if ( empty( $last['at'] ) ) : ?> open<?php endif; ?>><summary>Setup &amp; next steps</summary><div class="sp-panel__head"><div><h3><?php esc_html_e( 'Your next steps', 'secherit-site-health-monitor' ); ?></h3><p><?php esc_html_e( 'Start with your important pages and review the scan results.', 'secherit-site-health-monitor' ); ?></p></div></div><ol class="sp-launch-steps">
        <li><a href="<?php echo esc_url( $tab_url( 'settings' ) ); ?>"><?php esc_html_e( 'Choose pages to monitor', 'secherit-site-health-monitor' ); ?></a> — <?php echo (int) count( $s['watch_urls'] ); ?> configured. Include your contact and purchase pages.</li>
        <li><?php echo empty( $last['at'] ) ? 'Run your first check using Run checks above.' : 'Review the latest checks and open How to fix for any issues.'; ?> Passive checks detect forms and buttons; they do not submit a form or test a payment.</li>
      </ol></details>
      <div class="sp-section-heading"><div><span class="sp-kicker"><?php esc_html_e( 'YOUR PERFORMANCE', 'secherit-site-health-monitor' ); ?></span><h2><?php esc_html_e( 'Website at a glance', 'secherit-site-health-monitor' ); ?></h2></div><span class="sp-subdued">Last scan: <?php echo esc_html( $time_label( $last['at'] ?? 0 ) ); ?></span></div>
      <div class="sp-metrics">
        <div class="sp-metric"><div class="sp-metric__icon sp-metric__icon--blue"><span class="dashicons dashicons-yes-alt"></span></div><span><?php esc_html_e( 'Health score', 'secherit-site-health-monitor' ); ?> <span title="Weighted share of passing checks: pages count most, then forms, site health and buttons; each link counts least. A failing page caps the score at 60%. Unverified and informational checks are excluded." class="dashicons dashicons-editor-help"></span></span><strong><?php echo null === $current['score'] ? '—' : esc_html( $current['score'] . '%' ); ?></strong><small><?php esc_html_e( 'Latest observed status', 'secherit-site-health-monitor' ); ?></small></div>
        <div class="sp-metric"><div class="sp-metric__icon sp-metric__icon--green"><span class="dashicons dashicons-chart-bar"></span></div><span><?php esc_html_e( 'Checks completed', 'secherit-site-health-monitor' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['checks'] ) ); ?></strong><small><?php esc_html_e( 'Over the last 7 days', 'secherit-site-health-monitor' ); ?></small></div>
        <div class="sp-metric"><div class="sp-metric__icon sp-metric__icon--rose"><span class="dashicons dashicons-warning"></span></div><span><?php esc_html_e( 'Current issues', 'secherit-site-health-monitor' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['issues'] ) ); ?></strong><small><?php esc_html_e( 'Failed checks in 7 days', 'secherit-site-health-monitor' ); ?></small></div>
        <div class="sp-metric"><div class="sp-metric__icon sp-metric__icon--violet"><span class="dashicons dashicons-performance"></span></div><span><?php esc_html_e( 'Server response', 'secherit-site-health-monitor' ); ?></span><strong><?php echo null === $stats['latency'] ? '—' : esc_html( round( $stats['latency'] ) . 'ms' ); ?></strong><small><?php esc_html_e( 'Average server-side fetch', 'secherit-site-health-monitor' ); ?></small></div>
      </div>
      <?php
      $opt_open = class_exists( 'Secherit_SitePilot_Optimizer' ) ? Secherit_SitePilot_Optimizer::open_items( $stats['latency'] ) : array();
      $opt_reason = ( null !== $stats['latency'] && $stats['latency'] > 800 ) ? sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ __( 'Your server needs %d ms to answer. Aim for under 600 ms.', 'secherit-site-health-monitor' ), (int) $stats['latency'] ) : ( ( null !== ( $current['score'] ?? null ) && $current['score'] < 85 ) ? __( 'Your health score can be improved.', 'secherit-site-health-monitor' ) : '' );
      if ( $opt_open && ( $opt_reason || array_filter( $opt_open, static function ( $i ) { return 'high' === $i['impact']; } ) ) ) : ?>
      <section class="sp-panel sp-opt-card">
        <div class="sp-panel__head"><div><h3><span class="dashicons dashicons-performance"></span> <?php esc_html_e( 'What to optimize', 'secherit-site-health-monitor' ); ?></h3><p><?php echo esc_html( $opt_reason ?: __( 'Improvements that make your website faster and safer.', 'secherit-site-health-monitor' ) ); ?></p></div><a class="sp-btn sp-btn--primary sp-btn--small" href="<?php echo esc_url( $tab_url( 'optimize' ) ); ?>"><?php echo $sp->can_optimize() ? esc_html__( 'Optimize my website', 'secherit-site-health-monitor' ) : esc_html__( 'See all improvements', 'secherit-site-health-monitor' ); ?></a></div>
        <ul class="sp-opt-card__list"><?php foreach ( array_slice( $opt_open, 0, 3 ) as $opt_item ) : ?><li><span class="sp-opt__badge sp-opt__badge--<?php echo esc_attr( $opt_item['impact'] ); ?>"><?php echo esc_html( array( 'high' => __( 'High impact', 'secherit-site-health-monitor' ), 'medium' => __( 'Medium impact', 'secherit-site-health-monitor' ), 'low' => __( 'Small gain', 'secherit-site-health-monitor' ) )[ $opt_item['impact'] ] ); ?></span><div><strong><?php echo esc_html( $opt_item['title'] ); ?></strong><small><?php echo esc_html( $opt_item['found'] ); ?></small></div></li><?php endforeach; ?></ul>
      </section>
      <?php endif; ?>
      <div class="sp-two-column">
        <section class="sp-panel"><div class="sp-panel__head"><div><h3><?php esc_html_e( 'Latest check status', 'secherit-site-health-monitor' ); ?></h3><p><?php echo esc_html( $current_note ); ?></p></div><a href="<?php echo esc_url( $tab_url( 'pages' ) ); ?>" class="sp-small-link"><?php esc_html_e( 'View all', 'secherit-site-health-monitor' ); ?> <span class="dashicons dashicons-arrow-right-alt2"></span></a></div><?php $render_table( $current_checks( 7 ) ); ?></section>
        <section class="sp-panel"><div class="sp-panel__head"><div><h3><?php esc_html_e( 'Monitoring status', 'secherit-site-health-monitor' ); ?></h3><p><?php esc_html_e( 'Your Site Health Monitor configuration', 'secherit-site-health-monitor' ); ?></p></div></div>
<div class="sp-status-list"><div><span class="sp-icon-circle sp-icon-circle--blue"><span class="dashicons dashicons-admin-links"></span></span><span><strong><?php esc_html_e( 'Priority pages', 'secherit-site-health-monitor' ); ?></strong><small><?php echo (int) count( $s['watch_urls'] ); ?> configured URLs</small></span><span class="sp-tick">✓</span></div><div><span class="sp-icon-circle sp-icon-circle--green"><span class="dashicons dashicons-clock"></span></span><span><strong><?php esc_html_e( 'Manual monitoring', 'secherit-site-health-monitor' ); ?></strong><small><?php esc_html_e( 'Run checks whenever needed', 'secherit-site-health-monitor' ); ?></small></span></div></div>
        </section>
      </div>
      <?php endif; ?>
        </div>
      </div>
    <?php elseif ( 'pages' === $tab ) : ?>
      <section class="sp-page-heading"><div><span class="sp-kicker"><?php esc_html_e( 'WEBSITE MONITORING', 'secherit-site-health-monitor' ); ?></span><h1><?php esc_html_e( 'Page & link checks', 'secherit-site-health-monitor' ); ?></h1><p><?php esc_html_e( 'Monitor response times and HTTP status codes on priority pages and their internal links.', 'secherit-site-health-monitor' ); ?></p></div><button class="sp-btn sp-btn--primary" data-sp-action="scan"><span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Scan now', 'secherit-site-health-monitor' ); ?></button></section>
      <?php if ( empty( $last['at'] ) ) : ?>
      <div class="sp-info-strip"><span class="dashicons dashicons-info" aria-hidden="true"></span> <?php esc_html_e( 'Start with your homepage and key pages.', 'secherit-site-health-monitor' ); ?> <a href="<?php echo esc_url( $tab_url( 'settings' ) ); ?>"><?php esc_html_e( 'Choose pages in Settings', 'secherit-site-health-monitor' ); ?></a><?php esc_html_e( ', then select Scan now.', 'secherit-site-health-monitor' ); ?></div>
      <?php elseif ( isset( $last_results['discovered_links'] ) ) : ?>
      <div class="sp-info-strip"><span class="dashicons dashicons-info" aria-hidden="true"></span> Last scan: <?php echo esc_html( sprintf(
          '%d of %d configured pages attempted (%d unverified) · %d of %d discovered links attempted (%d not found, %d unverified).',
          $last_results['pages'], $last_results['target_pages'], $last_results['unverified_pages'], $last_results['checked_links'], $last_results['discovered_links'], $last_results['broken'], $last_results['unverified_links']
      ) ); ?></div>
      <?php endif; ?>
      <?php if ( ! empty( $last['at'] ) ) : ?>
      <div class="sp-info-strip"><span class="dashicons dashicons-info"></span> You can configure up to <?php echo esc_html( $sp->page_limit() ); ?> pages. Each scan checks a rotating, time-limited batch of pages and unique internal links. Link checks only cover selected pages' rendered HTML. External links, action/query URLs (except plain WordPress permalinks), and JavaScript-generated navigation are not tested.</div>
      <?php endif; ?>
      <section class="sp-panel"><div class="sp-panel__head"><div><h3><?php esc_html_e( 'Page availability', 'secherit-site-health-monitor' ); ?></h3><p><?php echo esc_html( $current_note ); ?></p></div></div><?php $render_table( $current_checks( 45, 'page' ) ); ?></section><section class="sp-panel"><div class="sp-panel__head"><div><h3><?php esc_html_e( 'Internal links', 'secherit-site-health-monitor' ); ?></h3><p><?php esc_html_e( 'Not found means HTTP 404 or 410. A timeout, rate limit or blocked request is shown as unverified.', 'secherit-site-health-monitor' ); ?></p></div></div><?php $render_table( $current_checks( 60, 'link' ) ); ?></section>
    <?php elseif ( 'forms' === $tab ) : ?>
      <section class="sp-page-heading"><div><span class="sp-kicker"><?php esc_html_e( 'USER EXPERIENCE', 'secherit-site-health-monitor' ); ?></span><h1><?php esc_html_e( 'Forms & interactive elements', 'secherit-site-health-monitor' ); ?></h1><p><?php esc_html_e( 'Know whether forms and HTML buttons appear on the pages you monitor.', 'secherit-site-health-monitor' ); ?></p></div><button class="sp-btn sp-btn--primary" data-sp-action="scan"><?php esc_html_e( 'Inspect pages', 'secherit-site-health-monitor' ); ?></button></section>
      <div class="sp-info-strip"><span class="dashicons dashicons-info"></span> <?php esc_html_e( 'Passive checks verify rendered form/button presence, not successful submissions, JavaScript clicks or email delivery. Live form submission is intentionally not attempted because it can create real inquiries, orders or spam.', 'secherit-site-health-monitor' ); ?></div>
      <div class="sp-two-column"><section class="sp-panel"><div class="sp-panel__head"><h3><?php esc_html_e( 'Rendered forms', 'secherit-site-health-monitor' ); ?></h3></div><?php $render_table( $current_checks( 30, 'form' ) ); ?></section><section class="sp-panel"><div class="sp-panel__head"><h3><?php esc_html_e( 'HTML buttons', 'secherit-site-health-monitor' ); ?></h3></div><?php $render_table( $current_checks( 30, 'button' ) ); ?></section></div>
      <?php require SITEPILOT_DIR . 'includes/premium-preview.php'; ?>
    <?php elseif ( 'events' === $tab ) : ?>
      <section class="sp-page-heading"><div><span class="sp-kicker"><?php esc_html_e( 'ERROR INTELLIGENCE', 'secherit-site-health-monitor' ); ?></span><h1><?php esc_html_e( 'Error activity', 'secherit-site-health-monitor' ); ?></h1><p><?php esc_html_e( 'Review recorded scan and maintenance events.', 'secherit-site-health-monitor' ); ?></p></div></section>
      <section class="sp-panel"><div class="sp-panel__head"><h3><?php esc_html_e( 'Activity log', 'secherit-site-health-monitor' ); ?></h3><p><?php esc_html_e( 'Automatically retained for 90 days', 'secherit-site-health-monitor' ); ?></p></div>
        <?php $ev = $sp->recent_events( 80 ); if ( ! $ev ) : ?><div class="sp-empty"><span class="dashicons dashicons-shield"></span><strong><?php esc_html_e( 'All quiet', 'secherit-site-health-monitor' ); ?></strong><p><?php esc_html_e( 'Events will appear here after checks and monitored errors.', 'secherit-site-health-monitor' ); ?></p></div><?php else : ?><div class="sp-activity-list"><?php foreach ( $ev as $r ) : ?><div class="sp-activity"><span class="sp-activity__icon sp-activity__icon--<?php echo esc_attr( $r->severity ); ?>"><span class="dashicons <?php echo 'critical' === $r->severity ? 'dashicons-warning' : 'dashicons-info-outline'; ?>"></span></span><span><strong><?php echo esc_html( $r->message ); ?></strong><small><?php echo esc_html( ucfirst( $r->source ) ); ?> · <?php echo esc_html( get_date_from_gmt( $r->created_at, 'M j, H:i' ) ); ?></small><?php
          $help = array(
              'php' => 'Check the file and line below with your developer or host. Reproduce the failure on staging and review recent plugin or theme changes before changing the live site.',
              'js_error' => 'Open the affected page and check the browser console. Test recent script, plugin or theme changes on staging, then verify the same action again.',
              'promise_error' => 'Open the affected page and inspect failed network requests and the browser console. Check the related service and reproduce the action after fixing it.',
              'mail' => 'Check your WordPress SMTP configuration, then use Send test email under Forms & buttons and confirm that it arrives in your inbox.',
              'visual' => 'Check the worker endpoint, matching secret and allowed domain. Run a new visual test after correcting the connection.',
          );
          if ( isset( $help[ $r->source ] ) && in_array( $r->severity, array( 'warning', 'critical', 'error' ), true ) ) :
              $context = (array) json_decode( $r->context ?? '', true ); ?>
              <details class="sp-next-step"><summary><?php esc_html_e( 'How to fix', 'secherit-site-health-monitor' ); ?></summary><p><?php echo esc_html( $help[ $r->source ] ); ?></p><?php if ( ! empty( $context['file'] ) ) : ?><p>File: <?php echo esc_html( $context['file'] ); ?> · Line: <?php echo (int) ( $context['line'] ?? 0 ); ?></p><?php endif; ?><?php if ( ! empty( $context['path'] ) ) : ?><p>Page: <?php echo esc_html( $context['path'] ); ?></p><?php endif; ?></details>
          <?php endif; ?></span></div><?php endforeach; ?></div><?php endif; ?>
      </section>
      <?php require SITEPILOT_DIR . 'includes/premium-preview.php'; ?>
    <?php elseif ( 'reports' === $tab ) : ?>
      <section class="sp-page-heading"><div><span class="sp-kicker"><?php esc_html_e( 'YOUR WEBSITE DATA', 'secherit-site-health-monitor' ); ?></span><h1><?php esc_html_e( 'Reports & exports', 'secherit-site-health-monitor' ); ?></h1><p><?php esc_html_e( 'Download check history and review what Site Health Monitor has measured.', 'secherit-site-health-monitor' ); ?></p></div><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="sitepilot_export"><?php wp_nonce_field( 'sitepilot_export' ); ?><button class="sp-btn sp-btn--primary"><span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Export CSV', 'secherit-site-health-monitor' ); ?></button></form></section>
      <div class="sp-metrics sp-metrics--three"><div class="sp-metric"><span><?php esc_html_e( 'Checks (7 days)', 'secherit-site-health-monitor' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['checks'] ) ); ?></strong><small><?php esc_html_e( 'All scan results', 'secherit-site-health-monitor' ); ?></small></div><div class="sp-metric"><span><?php esc_html_e( 'Passing', 'secherit-site-health-monitor' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['passing'] ) ); ?></strong><small><?php esc_html_e( 'Healthy responses', 'secherit-site-health-monitor' ); ?></small></div><div class="sp-metric"><span><?php esc_html_e( 'Historical failures (7 days)', 'secherit-site-health-monitor' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['issues'] ) ); ?></strong><small><?php esc_html_e( 'Detected failures', 'secherit-site-health-monitor' ); ?></small></div></div>


      <section class="sp-panel"><div class="sp-panel__head"><h3><?php esc_html_e( 'Check history', 'secherit-site-health-monitor' ); ?></h3><p><?php esc_html_e( 'Historical observations, including resolved issues. Original timestamps are retained.', 'secherit-site-health-monitor' ); ?></p></div><?php $render_table( $sp->recent_checks( 60 ) ); ?></section>
      <?php require SITEPILOT_DIR . 'includes/premium-preview.php'; ?>
    <?php elseif ( 'settings' === $tab ) : ?>
      <section class="sp-page-heading"><div><span class="sp-kicker"><?php esc_html_e( 'YOUR WORKSPACE', 'secherit-site-health-monitor' ); ?></span><h1><?php esc_html_e( 'Settings', 'secherit-site-health-monitor' ); ?></h1><p><?php esc_html_e( 'Configure your monitored pages.', 'secherit-site-health-monitor' ); ?></p></div></section>
      <form class="sp-settings" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="sitepilot_settings"><?php wp_nonce_field( 'sitepilot_settings' ); ?>
      <section class="sp-panel sp-pages-setup"><div class="sp-panel__head"><div><h3><?php esc_html_e( 'Pages to check', 'secherit-site-health-monitor' ); ?></h3><p><?php esc_html_e( 'Choose the pages that would cost you visitors, customers or sales if they broke.', 'secherit-site-health-monitor' ); ?></p></div></div>
        <div class="sp-pages-setup__explain">
          <p><strong><?php esc_html_e( 'What happens to these pages', 'secherit-site-health-monitor' ); ?></strong></p>
          <ul>
            <li><?php esc_html_e( 'Each check opens them like a visitor and makes sure they load.', 'secherit-site-health-monitor' ); ?></li>
            <li><?php esc_html_e( 'Every link on them to the rest of your site is tested for errors.', 'secherit-site-health-monitor' ); ?></li>
            <li><?php esc_html_e( 'Forms and buttons are looked for, so you notice when one disappears.', 'secherit-site-health-monitor' ); ?></li>
            <li><?php esc_html_e( 'Google visibility, page title, meta description and insecure files are checked.', 'secherit-site-health-monitor' ); ?></li>
          </ul>
          <p><strong><?php esc_html_e( 'Good pages to add:', 'secherit-site-health-monitor' ); ?></strong> <?php esc_html_e( 'your home page, contact page, pricing or main product page, checkout, and the page most visitors land on.', 'secherit-site-health-monitor' ); ?></p>
        </div>
        <?php $sitepilot_suggestions = array_diff( $sp->suggested_pages(), (array) $s['watch_urls'] ); ?>
        <?php if ( $sitepilot_suggestions ) : ?>
        <div class="sp-pages-setup__suggest"><span><?php esc_html_e( 'Suggested from your site:', 'secherit-site-health-monitor' ); ?></span>
          <?php foreach ( $sitepilot_suggestions as $sitepilot_label => $sitepilot_url ) : ?>
            <button type="button" class="sp-chip" data-sp-add-url="<?php echo esc_attr( $sitepilot_url ); ?>" title="<?php echo esc_attr( $sitepilot_url ); ?>">+ <?php echo esc_html( $sitepilot_label ); ?></button>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <label for="sp-watch"><?php esc_html_e( 'Pages to check (one per line)', 'secherit-site-health-monitor' ); ?></label>
        <textarea id="sp-watch" name="watch_urls" rows="5" data-sp-limit="<?php echo esc_attr( $sp->page_limit() ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) . "\n" . home_url( '/contact/' ) . "\n/pricing/" ); ?>"><?php echo esc_textarea( implode( "\n", $s['watch_urls'] ) ); ?></textarea>
        <small class="sp-help"><?php
            echo esc_html( sprintf(
                /* translators: 1: maximum number of pages, 2: example address. */
                __( 'Up to %1$d pages on this website. Paste the full address (for example %2$s) or just the part after the domain (/contact/). Click a suggestion above to add it, then Save settings.', 'secherit-site-health-monitor' ),
                $sp->page_limit(),
                home_url( '/contact/' )
            ) );
        ?></small>
      </section>
      <section class="sp-panel"><div class="sp-panel__head"><div><h3><?php esc_html_e( 'Data on removal', 'secherit-site-health-monitor' ); ?></h3><p><?php esc_html_e( 'By default your history and settings are kept, so a reinstall starts where you left off.', 'secherit-site-health-monitor' ); ?></p></div></div><input type="hidden" name="sitepilot_uninstall_field" value="1"><label class="sp-toggle-row"><span><strong><?php esc_html_e( 'Delete all data when the plugin is deleted', 'secherit-site-health-monitor' ); ?></strong><small><?php esc_html_e( 'Removes check history, settings and scheduled tasks. Kept automatically while the Premium add-on is installed.', 'secherit-site-health-monitor' ); ?></small></span><input type="checkbox" name="sitepilot_delete_data" value="1" <?php checked( '1', get_option( 'sitepilot_delete_data_on_uninstall' ) ); ?>></label></section>
      <div class="sp-form-footer"><button type="submit" class="sp-btn sp-btn--primary"><span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save settings', 'secherit-site-health-monitor' ); ?></button></div></form>
      <?php require SITEPILOT_DIR . 'includes/premium-preview.php'; ?>
    <?php elseif ( 'optimize' === $tab ) : ?>
      <?php require SITEPILOT_DIR . 'includes/optimize-view.php'; ?>
    <?php elseif ( 'maintenance' === $tab ) : ?>
      <section class="sp-page-heading"><div><h1><?php esc_html_e( 'Maintenance', 'secherit-site-health-monitor' ); ?></h1><p><?php esc_html_e( 'Manage safe maintenance actions.', 'secherit-site-health-monitor' ); ?></p></div></section>
      <section class="sp-panel"><div class="sp-panel__head"><div><h3><?php esc_html_e( 'Safe repairs', 'secherit-site-health-monitor' ); ?></h3><p>Only deliberate, reversible maintenance actions; no automatic code changes</p></div></div><div class="sp-repairs"><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="sitepilot_repair"><input type="hidden" name="repair" value="permalinks"><?php wp_nonce_field( 'sitepilot_repair' ); ?><div><strong><?php esc_html_e( 'Refresh rewrite rules', 'secherit-site-health-monitor' ); ?></strong><small><?php esc_html_e( 'Regenerate WordPress rewrite rules without writing .htaccess.', 'secherit-site-health-monitor' ); ?></small></div><button class="sp-btn sp-btn--outline"><?php esc_html_e( 'Refresh', 'secherit-site-health-monitor' ); ?></button></form></div></section>
    <?php elseif ( in_array( $tab, array( 'issues', 'repairs', 'monitors', 'updates', 'visual', 'advanced', 'smartfix' ), true ) ) : ?>
      <?php require SITEPILOT_DIR . 'includes/premium-preview.php'; ?>
    <?php elseif ( 'license' === $tab ) : ?>
<section class="sp-page-heading"><div><span class="sp-kicker"><?php esc_html_e( 'PLANS', 'secherit-site-health-monitor' ); ?></span><h1>Plans &amp; license</h1><p><?php esc_html_e( 'Compare the plans and learn how to activate the separate Premium add-on.', 'secherit-site-health-monitor' ); ?></p></div></section>
<div class="sp-plan-options">
<section class="sp-plan-option"><div class="sp-plan-option__labels"><span class="sp-tier sp-tier--free"><?php esc_html_e( 'Free', 'secherit-site-health-monitor' ); ?></span><span class="sp-current-plan"><?php esc_html_e( 'Current plan', 'secherit-site-health-monitor' ); ?></span></div><h2><?php esc_html_e( 'Site Health Monitor Free', 'secherit-site-health-monitor' ); ?></h2><p><?php esc_html_e( 'Run checks on demand. No account or license required.', 'secherit-site-health-monitor' ); ?></p><ul class="sp-plan-list"><li><?php esc_html_e( 'Monitor up to 5 selected pages', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Manual HTTP and internal link checks', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Detect rendered forms and buttons', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Check history and CSV export', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Website optimization audit', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Google visibility, mixed content, SEO basics and redirect checks', 'secherit-site-health-monitor' ); ?></li></ul></section>
<section class="sp-plan-option sp-plan-option--pro"><div class="sp-plan-option__labels"><span class="sp-tier sp-tier--pro"><?php esc_html_e( 'Premium', 'secherit-site-health-monitor' ); ?></span></div><h2><?php esc_html_e( 'Site Health Monitor Premium', 'secherit-site-health-monitor' ); ?></h2><p><?php esc_html_e( 'All Free features plus automated monitoring and advanced tools.', 'secherit-site-health-monitor' ); ?></p><ul class="sp-plan-list"><li><?php esc_html_e( 'Scheduled monitoring for up to 20 pages', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Email alerts and weekly reports', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'PHP and JavaScript error monitoring', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Important element monitoring and after-update checks', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Internal link repair, preview and undo', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'SSL expiry, response time and broken image checks', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'WooCommerce payment-method availability checks', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Optional update file backups and recovery', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Visual comparisons with a configured browser worker', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'One-click Optimize for speed, database and security', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Action center', 'secherit-site-health-monitor' ); ?></li><li><?php esc_html_e( 'Smart Fix with supported repairs and opt-in schedule recovery', 'secherit-site-health-monitor' ); ?></li></ul><a class="sp-upgrade-button" href="<?php echo esc_url( $upgrade_url ); ?>"><?php esc_html_e( 'Learn about Premium', 'secherit-site-health-monitor' ); ?> <span aria-hidden="true">↗</span></a></section>
</div>
<section class="sp-panel sp-license-install"><div class="sp-panel__head"><div><h3>Already have Premium?</h3><p><?php esc_html_e( 'Open your Secherit account to manage your subscription and download the separate Premium add-on. Install and activate it alongside Free to enable license activation on this page.', 'secherit-site-health-monitor' ); ?></p></div><a class="sp-btn sp-btn--outline" href="https://secherit.dk/my-account/licenses/"><?php esc_html_e( 'Open my account', 'secherit-site-health-monitor' ); ?> <span aria-hidden="true">↗</span></a></div></section>
    <?php endif; ?>
    </main>
    <footer class="sp-footer"><span>© <?php echo esc_html( gmdate( 'Y' ) ); ?> Secherit · Site Health Monitor v<?php echo esc_html( SITEPILOT_VERSION ); ?></span><span><?php esc_html_e( 'Monitoring powered by your WordPress site ·', 'secherit-site-health-monitor' ); ?> <a href="https://secherit.dk/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Secherit', 'secherit-site-health-monitor' ); ?></a></span></footer>
  </div>
</div>

<?php
} )();
