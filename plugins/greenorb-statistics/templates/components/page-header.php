<?php
/**
 * Component: Persistent page header
 *
 * Expected $data keys:
 *   brand_name      (string)  Plugin label, e.g. "GreenOrb Statistics"
 *   logo_url        (string)  Optional logo image URL
 *   current_page    (string)  Active WP admin page slug, e.g. "greenorb-reports"
 *   show_datepicker (bool)    Whether to render the date-range picker
 *   range           (string)  Active range key: today|7days|30days|90days|custom
 *   from            (string)  Y-m-d custom range start
 *   to              (string)  Y-m-d custom range end
 *   ajax_url        (string)  wp admin-ajax.php URL
 *   live_nonce      (string)  Nonce for greenorb_statistics_live_visitors
 *   can_manage      (bool)    Current user has greenorb_statistics_manage capability
 *   nav             (array)   Groups from GreenOrbStatistics_View::build_nav()
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$active_slug   = GreenOrbStatistics_View::nav_parent_slug( $data['current_page'] );
$range         = $data['range'];
$from          = $data['from'];
$to            = $data['to'];
$overview_url  = admin_url( 'admin.php?page=greenorb-statistics' );

// Append current range to any nav link URL so the range persists on navigation.
$range_qs = '';
if ( $range ) {
    $range_qs = '&range=' . rawurlencode( $range );
    if ( $range === 'custom' && $from && $to ) {
        $range_qs .= '&from=' . rawurlencode( $from ) . '&to=' . rawurlencode( $to );
    }
}

$overview_url .= $range_qs;

$range_labels = array(
    'today'  => 'Today',
    '7days'  => '7d',
    '30days' => '30d',
    '90days' => '90d',
    'custom' => 'Custom',
);
?>
<?php /* ── Print/PDF-only branded header (hidden on screen, shown when printing / saving as PDF) ── */ ?>
<div class="greenorb-print-header" aria-hidden="true">
    <div class="greenorb-print-brand">
        <?php if ( $data['logo_url'] ) : ?>
            <img src="<?php echo esc_url( $data['logo_url'] ); ?>"
                 alt="<?php echo esc_attr( $data['brand_name'] ); ?>"
                 class="greenorb-print-logo">
        <?php else : ?>
            <span class="greenorb-print-brand-text"><?php echo esc_html( $data['brand_name'] ); ?></span>
        <?php endif; ?>
    </div>
    <div class="greenorb-print-meta">
        <?php
        printf(
            /* translators: %s: date and time the report was generated. */
            esc_html__( 'Report generated %s', 'greenorb-statistics' ),
            esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) )
        );
        ?>
    </div>
</div>
<div class="greenorb-top-bar" id="greenorb-top-bar">
    <div class="greenorb-top-bar-inner">

        <?php /* ── Brand ──────────────────────────────────────────────── */ ?>
        <a class="greenorb-top-brand" href="<?php echo esc_url( $overview_url ); ?>">
            <?php if ( $data['logo_url'] ) : ?>
                <img src="<?php echo esc_url( $data['logo_url'] ); ?>"
                     alt="<?php echo esc_attr( $data['brand_name'] ); ?>"
                     class="greenorb-top-brand-logo">
            <?php else : ?>
                <span class="greenorb-top-brand-text"><?php echo esc_html( $data['brand_name'] ); ?></span>
            <?php endif; ?>
        </a>

        <?php /* ── Desktop nav ─────────────────────────────────────────── */ ?>
        <nav class="greenorb-top-nav" aria-label="<?php echo esc_attr( $data['brand_name'] ); ?>">

            <a href="<?php echo esc_url( $overview_url ); ?>"
               class="greenorb-top-nav-home<?php echo $data['current_page'] === 'greenorb-statistics' ? ' is-active' : ''; ?>">
                Overview
            </a>

            <?php foreach ( $data['nav'] as $group_key => $group ) :
                // Direct top-level link (no dropdown) — rendered like Overview.
                if ( isset( $group['link'] ) ) :
                    $link_url = admin_url( 'admin.php?page=' . rawurlencode( $group['link'] ) ) . $range_qs;
            ?>
            <a href="<?php echo esc_url( $link_url ); ?>"
               class="greenorb-top-nav-home<?php echo $group['link'] === $active_slug ? ' is-active' : ''; ?>">
                <?php echo esc_html( $group['label'] ); ?>
            </a>
            <?php continue; endif;
                $group_active = false;
                foreach ( $group['items'] as $item ) {
                    if ( $item['slug'] === $active_slug ) {
                        $group_active = true;
                        break;
                    }
                }
            ?>
            <div class="greenorb-top-nav-group<?php echo $group_active ? ' is-active' : ''; ?>"
                 data-group="<?php echo esc_attr( $group_key ); ?>">
                <button class="greenorb-top-nav-group-btn"
                        aria-expanded="false"
                        aria-haspopup="true">
                    <?php echo esc_html( $group['label'] ); ?>
                    <svg class="greenorb-top-chevron" width="10" height="6" viewBox="0 0 10 6" aria-hidden="true">
                        <path d="M1 1l4 4 4-4" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
                <div class="greenorb-top-nav-dropdown" role="menu">
                    <?php foreach ( $group['items'] as $item ) :
                        $item_url = admin_url( 'admin.php?page=' . rawurlencode( $item['slug'] ) ) . $range_qs;
                    ?>
                    <a href="<?php echo esc_url( $item_url ); ?>"
                       class="greenorb-top-nav-dropdown-item<?php echo $item['slug'] === $active_slug ? ' is-active' : ''; ?>"
                       role="menuitem">
                        <?php echo wp_kses_post( $item['label'] ); ?>
                        <?php
                        ?>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>

        </nav>

        <?php /* ── Right side ───────────────────────────────────────────── */ ?>
        <div class="greenorb-top-bar-right">

            <?php /* Live visitor badge */ ?>
            <a class="greenorb-top-live" id="greenorb-top-live"
               href="<?php echo esc_url( admin_url( 'admin.php?page=greenorb-statistics' ) . '#greenorb-live-panel' ); ?>"
               data-nonce="<?php echo esc_attr( $data['live_nonce'] ); ?>"
               data-ajax="<?php echo esc_url( $data['ajax_url'] ); ?>"
               aria-label="Live visitors — open the Live Visitors panel"
               title="Visitors active in the last 5 minutes">
                <span class="greenorb-top-live-dot" aria-hidden="true"></span>
                <span class="greenorb-top-live-count" id="greenorb-top-live-count">--</span>
                <span class="greenorb-top-live-label">live</span>
            </a>

            <?php /* Print / Save-as-PDF */ ?>
            <button type="button" class="greenorb-top-pdf" id="greenorb-print-btn"
                    aria-label="<?php esc_attr_e( 'Download this report as a PDF', 'greenorb-statistics' ); ?>"
                    title="<?php esc_attr_e( 'Download as PDF — opens the print dialog, then choose “Save as PDF”', 'greenorb-statistics' ); ?>">
                <span aria-hidden="true">📄</span> <?php esc_html_e( 'PDF', 'greenorb-statistics' ); ?>
            </button>

            <?php /* Mobile hamburger */ ?>
            <button class="greenorb-top-hamburger"
                    id="greenorb-top-hamburger"
                    aria-expanded="false"
                    aria-controls="greenorb-mobile-drawer"
                    aria-label="Open navigation menu">
                <span></span><span></span><span></span>
            </button>

        </div>
    </div>

    <?php /* ── Mobile drawer ─────────────────────────────────────────── */ ?>
    <div class="greenorb-mobile-drawer" id="greenorb-mobile-drawer" hidden>
        <nav aria-label="<?php echo esc_attr( $data['brand_name'] ); ?> mobile navigation">

            <a href="<?php echo esc_url( $overview_url ); ?>"
               class="greenorb-mobile-home<?php echo $data['current_page'] === 'greenorb-statistics' ? ' is-active' : ''; ?>">
                Overview
            </a>

            <?php foreach ( $data['nav'] as $group_key => $group ) :
                // Direct top-level link (no dropdown) — rendered like Overview.
                if ( isset( $group['link'] ) ) :
                    $link_url = admin_url( 'admin.php?page=' . rawurlencode( $group['link'] ) ) . $range_qs;
            ?>
            <a href="<?php echo esc_url( $link_url ); ?>"
               class="greenorb-mobile-home<?php echo $group['link'] === $active_slug ? ' is-active' : ''; ?>">
                <?php echo esc_html( $group['label'] ); ?>
            </a>
            <?php continue; endif;
                $group_active = false;
                foreach ( $group['items'] as $item ) {
                    if ( $item['slug'] === $active_slug ) {
                        $group_active = true;
                        break;
                    }
                }
            ?>
            <div class="greenorb-mobile-group<?php echo $group_active ? ' is-open' : ''; ?>"
                 data-group="<?php echo esc_attr( $group_key ); ?>">
                <button class="greenorb-mobile-group-btn"
                        aria-expanded="<?php echo $group_active ? 'true' : 'false'; ?>">
                    <?php echo esc_html( $group['label'] ); ?>
                    <svg class="greenorb-mobile-chevron" width="10" height="6" viewBox="0 0 10 6" aria-hidden="true">
                        <path d="M1 1l4 4 4-4" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
                <div class="greenorb-mobile-group-items">
                    <?php foreach ( $group['items'] as $item ) :
                        $item_url = admin_url( 'admin.php?page=' . rawurlencode( $item['slug'] ) ) . $range_qs;
                    ?>
                    <a href="<?php echo esc_url( $item_url ); ?>"
                       class="greenorb-mobile-item<?php echo $item['slug'] === $active_slug ? ' is-active' : ''; ?>">
                        <?php echo $item['label']; // phpcs:ignore ?>
                        <?php
                        ?>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>

        </nav>

    </div>
</div>
<?php
// Notice anchor: WordPress core (wp-admin/js/common.js) moves all admin notices
// to immediately after the first .wp-header-end element. Placing it here — right
// below the persistent top bar and above each page's content — keeps third-party
// and core notices at the top of the page instead of breaking up the header.
?>
<hr class="wp-header-end">
