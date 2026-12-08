<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap olm-wrap">
    <h1 class="wp-heading-inline">
        <?php echo esc_html( get_admin_page_title() ); ?>
        <a href="https://seopilote.fr/addons/addons/content-pruning" target="_blank" class="page-title-action"><?php esc_html_e( 'Help', 'rc2i-content-pruning' ); ?></a>
    </h1>

    <hr class="wp-header-end">

    <?php
    $wpcp_active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'outbound';
    $wpcp_page_name = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : 'rc2i-content-pruning';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- per_page is a display preference.
    $wpcp_per_page = isset( $_GET['per_page'] ) ? intval( $_GET['per_page'] ) : 20;
    if ( ! in_array( $wpcp_per_page, array( 20, 50, 100 ), true ) ) {
        $wpcp_per_page = 20;
    }
    ?>

    <h2 class="nav-tab-wrapper">
        <a href="?page=<?php echo esc_attr( $wpcp_page_name ); ?>&tab=outbound" class="nav-tab <?php echo $wpcp_active_tab == 'outbound' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Outbound Links', 'rc2i-content-pruning' ); ?>
        </a>
        <a href="?page=<?php echo esc_attr( $wpcp_page_name ); ?>&tab=internal" class="nav-tab <?php echo $wpcp_active_tab == 'internal' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Outgoing Links', 'rc2i-content-pruning' ); ?>
        </a>
        <a href="?page=<?php echo esc_attr( $wpcp_page_name ); ?>&tab=incoming" class="nav-tab <?php echo $wpcp_active_tab == 'incoming' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Incoming Links', 'rc2i-content-pruning' ); ?>
        </a>
        <a href="?page=<?php echo esc_attr( $wpcp_page_name ); ?>&tab=traffic" class="nav-tab <?php echo $wpcp_active_tab == 'traffic' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Page Traffic', 'rc2i-content-pruning' ); ?>
        </a>
        <a href="?page=<?php echo esc_attr( $wpcp_page_name ); ?>&tab=pruning" class="nav-tab <?php echo $wpcp_active_tab == 'pruning' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Content Pruning', 'rc2i-content-pruning' ); ?>
        </a>
        <a href="?page=<?php echo esc_attr( $wpcp_page_name ); ?>&tab=settings" class="nav-tab <?php echo $wpcp_active_tab == 'settings' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Settings', 'rc2i-content-pruning' ); ?>
        </a>
        <a href="https://seopilote.fr/addons/content-pruning-pro" target="_blank" rel="noopener noreferrer" class="nav-tab olm-tab-pro">
            <?php esc_html_e( 'Content Pruning Pro', 'rc2i-content-pruning' ); ?>
        </a>
    </h2>

    <?php
    // Display bulk delete messages
    if ( isset( $_GET['bulk_delete_success'] ) ) {
        $wpcp_success_count = intval( $_GET['bulk_delete_success'] );
        $wpcp_error_count = isset( $_GET['bulk_delete_error'] ) ? intval( $_GET['bulk_delete_error'] ) : 0;

        if ( $wpcp_success_count > 0 ) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            /* translators: %d: number of links deleted */
            echo esc_html( sprintf( __( '%d link(s) deleted successfully.', 'rc2i-content-pruning' ), $wpcp_success_count ) );
            echo '</p></div>';
        }

        if ( $wpcp_error_count > 0 ) {
            echo '<div class="notice notice-error is-dismissible"><p>';
            /* translators: %d: number of errors */
            echo esc_html( sprintf( __( '%d error(s) during deletion.', 'rc2i-content-pruning' ), $wpcp_error_count ) );
            echo '</p></div>';
        }
    }
    ?>

    <!-- Statistics -->
    <div class="olm-stats-wrapper">
        <?php if ( $wpcp_active_tab == 'outbound' ): ?>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $stats['total_outbound_links'] ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Outbound links found', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $stats['posts_with_outbound'] ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pages with outbound links', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $stats['unique_outbound_urls'] ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Unique external domains', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-gray"><?php echo esc_html( number_format_i18n( $stats['total_posts_site'] ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Total site pages/posts', 'rc2i-content-pruning' ); ?></div>
            </div>
        <?php elseif ( $wpcp_active_tab == 'traffic' ): ?>
            <?php
            $wpcp_traffic_total = isset( $stats['traffic_total_pages'] ) ? $stats['traffic_total_pages'] : 0;
            $wpcp_traffic_with = isset( $stats['traffic_pages_with_impressions'] ) ? $stats['traffic_pages_with_impressions'] : 0;
            $wpcp_traffic_without = isset( $stats['traffic_pages_without_impressions'] ) ? $stats['traffic_pages_without_impressions'] : 0;
            $wpcp_traffic_clicks = isset( $stats['traffic_total_clicks'] ) ? $stats['traffic_total_clicks'] : 0;
            $wpcp_traffic_impressions = isset( $stats['traffic_total_impressions'] ) ? $stats['traffic_total_impressions'] : 0;
            $wpcp_pct_with = $wpcp_traffic_total > 0 ? round( ( $wpcp_traffic_with / $wpcp_traffic_total ) * 100, 1 ) : 0;
            $wpcp_pct_without = $wpcp_traffic_total > 0 ? round( ( $wpcp_traffic_without / $wpcp_traffic_total ) * 100, 1 ) : 0;
            ?>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $wpcp_traffic_total ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pages in Search Console', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-green"><?php echo esc_html( number_format_i18n( $wpcp_traffic_with ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pages with impressions', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-red"><?php echo esc_html( number_format_i18n( $wpcp_traffic_without ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pages without impressions', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $wpcp_traffic_clicks ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Total clicks', 'rc2i-content-pruning' ); ?></div>
            </div>
        <?php elseif ( $wpcp_active_tab == 'pruning' ): ?>
            <?php
            $wpcp_pruning_without = isset( $stats['pruning_without_impressions'] ) ? $stats['pruning_without_impressions'] : 0;
            $wpcp_pruning_no_clicks = isset( $stats['pruning_without_clicks'] ) ? $stats['pruning_without_clicks'] : 0;
            $wpcp_pruning_total_candidates = $wpcp_pruning_without + $wpcp_pruning_no_clicks;
            $wpcp_pruning_total = isset( $stats['traffic_total_pages'] ) ? $stats['traffic_total_pages'] : 0;
            $wpcp_pruning_pct = $wpcp_pruning_total > 0 ? round( ( $wpcp_pruning_total_candidates / $wpcp_pruning_total ) * 100, 1 ) : 0;
            ?>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-red"><?php echo esc_html( number_format_i18n( $wpcp_pruning_total_candidates ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pruning candidates', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-red"><?php echo esc_html( number_format_i18n( $wpcp_pruning_without ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Without impressions', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-orange"><?php echo esc_html( number_format_i18n( $wpcp_pruning_no_clicks ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Without clicks', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $wpcp_pruning_total ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Total pages in GSC', 'rc2i-content-pruning' ); ?></div>
            </div>
        <?php elseif ( $wpcp_active_tab == 'incoming' ): ?>
            <?php
            $wpcp_inc_total = isset( $stats['incoming_total_pages'] ) ? $stats['incoming_total_pages'] : 0;
            $wpcp_inc_with = isset( $stats['incoming_pages_with'] ) ? $stats['incoming_pages_with'] : 0;
            $wpcp_inc_without = isset( $stats['incoming_pages_without'] ) ? $stats['incoming_pages_without'] : 0;
            $wpcp_inc_total_links = isset( $stats['incoming_total_links'] ) ? $stats['incoming_total_links'] : 0;
            $wpcp_inc_pct_with = $wpcp_inc_total > 0 ? round( ( $wpcp_inc_with / $wpcp_inc_total ) * 100, 1 ) : 0;
            $wpcp_inc_pct_without = $wpcp_inc_total > 0 ? round( ( $wpcp_inc_without / $wpcp_inc_total ) * 100, 1 ) : 0;
            ?>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $wpcp_inc_total ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pages analyzed', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-green"><?php echo esc_html( number_format_i18n( $wpcp_inc_with ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pages with incoming links', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-red"><?php echo esc_html( number_format_i18n( $wpcp_inc_without ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Orphan pages (0 incoming)', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $wpcp_inc_total_links ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Total incoming links', 'rc2i-content-pruning' ); ?></div>
            </div>
        <?php else: ?>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $stats['total_internal_links'] ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Outgoing links found', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-blue"><?php echo esc_html( number_format_i18n( $stats['posts_scanned_internal'] ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pages/posts scanned', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-red"><?php echo esc_html( number_format_i18n( $stats['posts_without_internal'] ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Pages without outgoing links', 'rc2i-content-pruning' ); ?></div>
            </div>
            <div class="olm-stat-box">
                <div class="olm-stat-number olm-stat-number-gray"><?php echo esc_html( number_format_i18n( $stats['total_posts_site'] ) ); ?></div>
                <div class="olm-stat-label"><?php esc_html_e( 'Total site pages/posts', 'rc2i-content-pruning' ); ?></div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ( $wpcp_active_tab == 'traffic' && isset( $wpcp_traffic_total ) && $wpcp_traffic_total > 0 ): ?>
    <!-- Impressions Chart -->
    <div class="olm-chart-block">
        <h3 class="olm-chart-title"><?php esc_html_e( 'Pages distribution by impressions', 'rc2i-content-pruning' ); ?></h3>
        <div class="olm-chart-row">
            <!-- Horizontal bar -->
            <div class="olm-chart-bar-wrap">
                <div class="olm-chart-bar-outer">
                    <?php if ( $wpcp_pct_with > 0 ): ?>
                    <div style="width: <?php echo esc_attr( $wpcp_pct_with ); ?>%; background: #46b450; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 600; font-size: 12px; min-width: 35px;">
                        <?php echo esc_html( $wpcp_pct_with ); ?>%
                    </div>
                    <?php endif; ?>
                    <?php if ( $wpcp_pct_without > 0 ): ?>
                    <div style="width: <?php echo esc_attr( $wpcp_pct_without ); ?>%; background: #dc3232; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 600; font-size: 12px; min-width: 35px;">
                        <?php echo esc_html( $wpcp_pct_without ); ?>%
                    </div>
                    <?php endif; ?>
                </div>
                <!-- Legend -->
                <div class="olm-chart-legend">
                    <div class="olm-chart-legend-item">
                        <span class="olm-chart-legend-swatch olm-chart-swatch-green"></span>
                        <?php
						/* translators: %s: number of pages with impressions */
						echo esc_html( sprintf( __( 'With impressions (%s)', 'rc2i-content-pruning' ), number_format_i18n( $wpcp_traffic_with ) ) ); ?>
                    </div>
                    <div class="olm-chart-legend-item">
                        <span class="olm-chart-legend-swatch olm-chart-swatch-red"></span>
                        <?php
						/* translators: %s: number of pages without impressions */
						echo esc_html( sprintf( __( 'Without impressions (%s)', 'rc2i-content-pruning' ), number_format_i18n( $wpcp_traffic_without ) ) ); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ( $wpcp_active_tab == 'incoming' && isset( $wpcp_inc_total ) && $wpcp_inc_total > 0 ): ?>
    <!-- Incoming Links Chart -->
    <div class="olm-chart-block">
        <h3 class="olm-chart-title"><?php esc_html_e( 'Pages distribution by incoming links', 'rc2i-content-pruning' ); ?></h3>
        <div class="olm-chart-row">
            <div class="olm-chart-bar-wrap">
                <div class="olm-chart-bar-outer">
                    <?php if ( $wpcp_inc_pct_with > 0 ): ?>
                    <div style="width: <?php echo esc_attr( $wpcp_inc_pct_with ); ?>%; background: #46b450; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 600; font-size: 12px; min-width: 35px;">
                        <?php echo esc_html( $wpcp_inc_pct_with ); ?>%
                    </div>
                    <?php endif; ?>
                    <?php if ( $wpcp_inc_pct_without > 0 ): ?>
                    <div style="width: <?php echo esc_attr( $wpcp_inc_pct_without ); ?>%; background: #dc3232; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 600; font-size: 12px; min-width: 35px;">
                        <?php echo esc_html( $wpcp_inc_pct_without ); ?>%
                    </div>
                    <?php endif; ?>
                </div>
                <!-- Legend -->
                <div class="olm-chart-legend">
                    <div class="olm-chart-legend-item">
                        <span class="olm-chart-legend-swatch olm-chart-swatch-green"></span>
                        <?php
						/* translators: %s: number of pages with incoming links */
						echo esc_html( sprintf( __( 'With incoming links (%s)', 'rc2i-content-pruning' ), number_format_i18n( $wpcp_inc_with ) ) ); ?>
                    </div>
                    <div class="olm-chart-legend-item">
                        <span class="olm-chart-legend-swatch olm-chart-swatch-red"></span>
                        <?php
						/* translators: %s: number of orphan pages */
						echo esc_html( sprintf( __( 'Orphan pages (%s)', 'rc2i-content-pruning' ), number_format_i18n( $wpcp_inc_without ) ) ); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ( $wpcp_active_tab == 'outbound' ): ?>
        <div class="olm-tab-actions">
            <button id="olm-start-scan" class="button button-primary"><?php esc_html_e( 'Start new outbound links scan', 'rc2i-content-pruning' ); ?></button>
            <button id="olm-purge-and-scan" class="button olm-btn-ml10"><?php esc_html_e( 'Purge and rescan', 'rc2i-content-pruning' ); ?></button>
            <button id="olm-check-links" class="button button-secondary olm-btn-ml10">
                <span class="dashicons dashicons-admin-links" class="olm-dashicon-inline"></span>
                <?php esc_html_e( 'Check HTTP status', 'rc2i-content-pruning' ); ?>
            </button>
            <button id="olm-delete-404-301" class="button olm-btn-ml10 olm-btn-delete-broken">
                <span class="dashicons dashicons-trash" class="olm-dashicon-inline"></span>
                <?php esc_html_e( 'Delete broken links', 'rc2i-content-pruning' ); ?>
            </button>
            <p class="description olm-desc-mt5">
                <strong><?php esc_html_e( 'Purge and rescan', 'rc2i-content-pruning' ); ?></strong> : <?php esc_html_e( 'Deletes all links from the database and runs a complete rescan.', 'rc2i-content-pruning' ); ?><br>
                <strong><?php esc_html_e( 'Check HTTP status', 'rc2i-content-pruning' ); ?></strong> : <?php esc_html_e( 'Checks the HTTP status of each link (200, 301, 404, etc.).', 'rc2i-content-pruning' ); ?><br>
                <strong><?php esc_html_e( 'Delete broken links', 'rc2i-content-pruning' ); ?></strong> : <?php esc_html_e( 'Deletes all error links (301, 400, 403, 404, 410, 500+).', 'rc2i-content-pruning' ); ?>
            </p>
            <div class="olm-scan-progress-bar">
                <div class="olm-scan-progress-value"></div>
            </div>
            <div class="olm-check-progress-bar">
                <div class="olm-check-progress-value"></div>
            </div>
        </div>

        <div id="olm-results">
            <div class="contpr-per-page-wrap">
                <label for="contpr-per-page"><?php esc_html_e( 'Items per page:', 'rc2i-content-pruning' ); ?></label>
                <select id="contpr-per-page" class="contpr-per-page-select" data-tab="outbound">
                    <option value="20" <?php selected( $wpcp_per_page, 20 ); ?>>20</option>
                    <option value="50" <?php selected( $wpcp_per_page, 50 ); ?>>50</option>
                    <option value="100" <?php selected( $wpcp_per_page, 100 ); ?>>100</option>
                </select>

            </div>
            <form method="post">
                <?php
                // The list table instance is passed from class-admin.php
                if ( isset( $contpr_list_table ) ) {
                    $contpr_list_table->search_box( esc_html__( 'Search', 'rc2i-content-pruning' ), 'search_id' );
                    echo '<p class="description olm-desc-search-box">';
                    echo esc_html__( 'Search by: link URL, anchor text, page title or URL', 'rc2i-content-pruning' );
                    echo '</p>';
                    $contpr_list_table->display();
                }
                ?>
            </form>
        </div>
    <?php elseif ( $wpcp_active_tab == 'internal' ): ?>
        <div class="olm-tab-actions">
            <h2><?php esc_html_e( 'Internal links (outgoing)', 'rc2i-content-pruning' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Lists internal links each page sends to other pages on your site. A page without outgoing links does not distribute "SEO juice" to the rest of the site.', 'rc2i-content-pruning' ); ?></p>
            <button id="olm-start-internal-scan" class="button button-primary"><?php esc_html_e( 'Start new outgoing links scan', 'rc2i-content-pruning' ); ?></button>
            <div class="olm-internal-scan-progress-bar">
                <div class="olm-internal-scan-progress-value"></div>
            </div>
        </div>

        <div id="olm-internal-results">
            <div class="contpr-per-page-wrap">
                <label for="contpr-per-page-internal"><?php esc_html_e( 'Items per page:', 'rc2i-content-pruning' ); ?></label>
                <select id="contpr-per-page-internal" class="contpr-per-page-select" data-tab="internal">
                    <option value="20" <?php selected( $wpcp_per_page, 20 ); ?>>20</option>
                    <option value="50" <?php selected( $wpcp_per_page, 50 ); ?>>50</option>
                    <option value="100" <?php selected( $wpcp_per_page, 100 ); ?>>100</option>
                </select>
            </div>
            <form method="get">
                <input type="hidden" name="page" value="rc2i-content-pruning" />
                <input type="hidden" name="tab" value="internal" />
                <?php
                // The internal list table instance is passed from class-admin.php
                if ( isset( $contpr_internal_list_table ) ) {
                    $contpr_internal_list_table->search_box( esc_html__( 'Search', 'rc2i-content-pruning' ), 'search_id' );
                    echo '<p class="description olm-desc-search-box">';
                    echo esc_html__( 'Search by: page title or URL', 'rc2i-content-pruning' );
                    echo '</p>';
                    $contpr_internal_list_table->display();
                }
                ?>
            </form>
        </div>
    <?php elseif ( $wpcp_active_tab == 'incoming' ): ?>
        <div class="olm-tab-actions">
            <h2><?php esc_html_e( 'Incoming links', 'rc2i-content-pruning' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Identify orphan pages (without any internal links pointing to them). These pages are hard to find for search engines and visitors.', 'rc2i-content-pruning' ); ?></p>
            <p class="description olm-desc-mt5">
                <strong><?php esc_html_e( 'Note:', 'rc2i-content-pruning' ); ?></strong> <?php esc_html_e( 'Data comes from the internal links scan. Run a new scan from the "Outgoing Links" tab to update.', 'rc2i-content-pruning' ); ?>
            </p>

            <div class="olm-legend" style="background:#f0f0f1;border-left:4px solid #2271b1;padding:10px 15px;margin:15px 0;">
                <strong><?php esc_html_e( 'What is an incoming link?', 'rc2i-content-pruning' ); ?></strong>
                <p style="margin:5px 0 0 0;">
                    <?php esc_html_e( 'An incoming link is a link from another page on your site that points to this page. A page with 0 incoming links is called "orphan": it is not accessible to search engines or visitors through internal navigation.', 'rc2i-content-pruning' ); ?>
                </p>
            </div>

            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $wpcp_filter_incoming = isset( $_GET['filter_incoming'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_incoming'] ) ) : '';
            $wpcp_is_orphan_filter = ( $wpcp_filter_incoming === 'without' );
            ?>
            <div style="margin: 15px 0;">
                <a href="?page=<?php echo esc_attr( $wpcp_page_name ); ?>&tab=incoming&filter_incoming=without"
                   class="button <?php echo $wpcp_is_orphan_filter ? 'button-primary' : ''; ?>"
                   style="<?php echo $wpcp_is_orphan_filter ? '' : 'background:#d63638;border-color:#d63638;color:#fff;'; ?>">
                    <?php
                    /* translators: %d: number of orphan pages */
                    printf( esc_html__( 'Orphan pages (%d)', 'rc2i-content-pruning' ), $wpcp_inc_without );
                    ?>
                </a>
                <?php if ( $wpcp_is_orphan_filter ) : ?>
                    <a href="?page=<?php echo esc_attr( $wpcp_page_name ); ?>&tab=incoming" class="button">
                        <?php esc_html_e( 'All pages', 'rc2i-content-pruning' ); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div id="olm-incoming-results">
            <div class="contpr-per-page-wrap">
                <label for="contpr-per-page-incoming"><?php esc_html_e( 'Items per page:', 'rc2i-content-pruning' ); ?></label>
                <select id="contpr-per-page-incoming" class="contpr-per-page-select" data-tab="incoming">
                    <option value="20" <?php selected( $wpcp_per_page, 20 ); ?>>20</option>
                    <option value="50" <?php selected( $wpcp_per_page, 50 ); ?>>50</option>
                    <option value="100" <?php selected( $wpcp_per_page, 100 ); ?>>100</option>
                </select>
            </div>
            <form method="get">
                <input type="hidden" name="page" value="rc2i-content-pruning" />
                <input type="hidden" name="tab" value="incoming" />
                <?php
                if ( isset( $contpr_incoming_list_table ) ) {
                    $contpr_incoming_list_table->search_box( esc_html__( 'Search', 'rc2i-content-pruning' ), 'search_id' );
                    echo '<p class="description olm-desc-search-box">';
                    echo esc_html__( 'Search by: page title or URL', 'rc2i-content-pruning' );
                    echo '</p>';
                    $contpr_incoming_list_table->display();
                }
                ?>
            </form>
        </div>
    <?php elseif ( $wpcp_active_tab == 'traffic' ): ?>
        <div class="olm-tab-actions">
            <h2><?php esc_html_e( 'Page Traffic', 'rc2i-content-pruning' ); ?></h2>
            <p class="description"><?php esc_html_e( 'View traffic statistics for your pages (Impressions, Clicks, CTR, Position).', 'rc2i-content-pruning' ); ?></p>

            <button id="olm-sync-traffic" class="button button-primary"><?php esc_html_e( 'Sync traffic', 'rc2i-content-pruning' ); ?></button>
            <p class="description olm-desc-mt5">
                <strong><?php esc_html_e( 'Sync', 'rc2i-content-pruning' ); ?></strong> : <?php esc_html_e( 'Retrieves data from Google Search Console.', 'rc2i-content-pruning' ); ?>
            </p>
            <div class="olm-traffic-sync-progress-bar">
                <div class="olm-traffic-sync-progress-value"></div>
            </div>
        </div>

        <div id="olm-traffic-results">
            <div class="contpr-per-page-wrap">
                <label for="contpr-per-page-traffic"><?php esc_html_e( 'Items per page:', 'rc2i-content-pruning' ); ?></label>
                <select id="contpr-per-page-traffic" class="contpr-per-page-select" data-tab="traffic">
                    <option value="20" <?php selected( $wpcp_per_page, 20 ); ?>>20</option>
                    <option value="50" <?php selected( $wpcp_per_page, 50 ); ?>>50</option>
                    <option value="100" <?php selected( $wpcp_per_page, 100 ); ?>>100</option>
                </select>
            </div>
            <form method="get">
                <input type="hidden" name="page" value="rc2i-content-pruning" />
                <input type="hidden" name="tab" value="traffic" />
                <?php
                // The traffic list table instance is passed from class-admin.php
                if ( isset( $contpr_traffic_list_table ) ) {
                    $contpr_traffic_list_table->search_box( esc_html__( 'Search', 'rc2i-content-pruning' ), 'search_id' );
                    echo '<p class="description olm-desc-search-box">';
                    echo esc_html__( 'Search by URL or page ID', 'rc2i-content-pruning' );
                    echo '</p>';
                    $contpr_traffic_list_table->display();
                }
                ?>
            </form>
        </div>

        <!-- Delete confirmation modal -->
        <div id="olm-confirm-delete-modal" class="olm-confirm-modal-overlay">
            <div class="olm-confirm-modal-box">
                <div class="olm-confirm-modal-icon">
                    <span class="dashicons dashicons-warning"></span>
                </div>
                <h3 class="olm-confirm-modal-title"><?php esc_html_e( 'Delete this page?', 'rc2i-content-pruning' ); ?></h3>
                <p class="olm-confirm-modal-desc">
                    <?php
                    echo wp_kses(
                        __( 'This action will <strong>move the WordPress page to trash</strong> and create a <strong>301 redirect</strong> to the URL below.', 'rc2i-content-pruning' ),
                        array( 'strong' => array() )
                    );
                    ?>
                </p>
                <div class="olm-confirm-modal-redirect">
                    <label for="olm-redirect-url">
                        <span class="dashicons dashicons-randomize"></span>
                        <?php esc_html_e( 'Redirect to:', 'rc2i-content-pruning' ); ?>
                    </label>
                    <input type="url" id="olm-redirect-url" value="<?php echo esc_url( home_url( '/' ) ); ?>" placeholder="<?php echo esc_url( home_url( '/' ) ); ?>" />
                    <p><?php esc_html_e( 'Default: homepage. You can enter a custom URL.', 'rc2i-content-pruning' ); ?></p>
                </div>
                <div class="olm-confirm-modal-buttons">
                    <button id="olm-confirm-delete-cancel" class="button button-large"><?php esc_html_e( 'Cancel', 'rc2i-content-pruning' ); ?></button>
                    <button id="olm-confirm-delete-ok" class="button button-large olm-btn-confirm-delete"><?php esc_html_e( 'Delete', 'rc2i-content-pruning' ); ?></button>
                </div>
            </div>
        </div>

    <?php elseif ( $wpcp_active_tab == 'pruning' ): ?>
        <div class="olm-tab-actions">
            <h2><?php esc_html_e( 'Content Pruning', 'rc2i-content-pruning' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Pages without impressions or without clicks are potential candidates for deletion, merging or improvement.', 'rc2i-content-pruning' ); ?></p>

            <div class="olm-legend" style="background:#f0f0f1;border-left:4px solid #2271b1;padding:10px 15px;margin:15px 0;">
                <strong><?php esc_html_e( 'Column legend:', 'rc2i-content-pruning' ); ?></strong>
                <ul style="margin:5px 0 0 15px;list-style:disc;">
                    <li><strong style="color:#d63638;"><?php esc_html_e( 'Impressions = 0', 'rc2i-content-pruning' ); ?></strong> — <?php esc_html_e( 'Page is not visible in Google search results at all.', 'rc2i-content-pruning' ); ?></li>
                    <li><strong style="color:#dba617;"><?php esc_html_e( 'Impressions > 0, Clicks = 0', 'rc2i-content-pruning' ); ?></strong> — <?php esc_html_e( 'Page appears in search results but nobody clicks on it.', 'rc2i-content-pruning' ); ?></li>
                    <li><strong><?php esc_html_e( 'Incoming', 'rc2i-content-pruning' ); ?></strong> — <?php esc_html_e( 'Number of pages on your site linking to this page. 0 = orphan page.', 'rc2i-content-pruning' ); ?></li>
                    <li><strong><?php esc_html_e( 'Outgoing', 'rc2i-content-pruning' ); ?></strong> — <?php esc_html_e( 'Number of internal links this page sends to other pages on your site.', 'rc2i-content-pruning' ); ?></li>
                    <li><strong><?php esc_html_e( 'Outbound', 'rc2i-content-pruning' ); ?></strong> — <?php esc_html_e( 'Number of links to external websites (outgoing backlinks).', 'rc2i-content-pruning' ); ?></li>
                </ul>
            </div>

            <?php
            $wpcp_pruning_date_range = intval( get_option( 'contpr_traffic_date_range', '28' ) );
            ?>
            <div class="notice notice-warning inline" style="margin: 15px 0;">
                <p>
                    <strong><?php esc_html_e( 'Important:', 'rc2i-content-pruning' ); ?></strong>
                    <?php esc_html_e( 'To reliably identify pages without traffic, make sure to import Google Search Console data over a sufficiently wide period (90 days minimum recommended).', 'rc2i-content-pruning' ); ?>
                    <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: bold text "Settings > Analysis period" */
                            __( 'You can change this period in %s.', 'rc2i-content-pruning' ),
                            '<strong>' . esc_html__( 'Settings > Analysis period', 'rc2i-content-pruning' ) . '</strong>'
                        ),
                        array( 'strong' => array() )
                    );
                    ?>
                </p>
                <p>
                    <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %d: number of days currently configured */
                            __( 'Currently configured period: <strong>%d days</strong>', 'rc2i-content-pruning' ),
                            $wpcp_pruning_date_range
                        ),
                        array( 'strong' => array() )
                    );
                    ?>
                </p>
            </div>

            <button id="olm-sync-traffic" class="button button-primary"><?php esc_html_e( 'Sync traffic', 'rc2i-content-pruning' ); ?></button>
            <p class="description olm-desc-mt5">
                <strong><?php esc_html_e( 'Sync', 'rc2i-content-pruning' ); ?></strong> : <?php esc_html_e( 'Retrieves data from Google Search Console.', 'rc2i-content-pruning' ); ?>
            </p>
            <div class="olm-traffic-sync-progress-bar">
                <div class="olm-traffic-sync-progress-value"></div>
            </div>
        </div>

        <div id="olm-traffic-results">
            <div class="contpr-per-page-wrap">
                <label for="contpr-per-page-pruning"><?php esc_html_e( 'Items per page:', 'rc2i-content-pruning' ); ?></label>
                <select id="contpr-per-page-pruning" class="contpr-per-page-select" data-tab="pruning">
                    <option value="20" <?php selected( $wpcp_per_page, 20 ); ?>>20</option>
                    <option value="50" <?php selected( $wpcp_per_page, 50 ); ?>>50</option>
                    <option value="100" <?php selected( $wpcp_per_page, 100 ); ?>>100</option>
                </select>
            </div>
            <form method="get">
                <input type="hidden" name="page" value="rc2i-content-pruning" />
                <input type="hidden" name="tab" value="pruning" />
                <?php
                if ( isset( $contpr_pruning_list_table ) ) {
                    $contpr_pruning_list_table->search_box( esc_html__( 'Search', 'rc2i-content-pruning' ), 'search_id' );
                    echo '<p class="description olm-desc-search-box">';
                    echo esc_html__( 'Search by URL', 'rc2i-content-pruning' );
                    echo '</p>';
                    $contpr_pruning_list_table->display();
                }
                ?>
            </form>
        </div>

        <!-- Delete confirmation modal -->
        <div id="olm-confirm-delete-modal" class="olm-confirm-modal-overlay">
            <div class="olm-confirm-modal-box">
                <div class="olm-confirm-modal-icon">
                    <span class="dashicons dashicons-warning"></span>
                </div>
                <h3 class="olm-confirm-modal-title"><?php esc_html_e( 'Delete this page?', 'rc2i-content-pruning' ); ?></h3>
                <p class="olm-confirm-modal-desc">
                    <?php
                    echo wp_kses(
                        __( 'This action will <strong>move the WordPress page to trash</strong> and create a <strong>301 redirect</strong> to the URL below.', 'rc2i-content-pruning' ),
                        array( 'strong' => array() )
                    );
                    ?>
                </p>
                <div class="olm-confirm-modal-redirect">
                    <label for="olm-redirect-url">
                        <span class="dashicons dashicons-randomize"></span>
                        <?php esc_html_e( 'Redirect to:', 'rc2i-content-pruning' ); ?>
                    </label>
                    <input type="url" id="olm-redirect-url" value="<?php echo esc_url( home_url( '/' ) ); ?>" placeholder="<?php echo esc_url( home_url( '/' ) ); ?>" />
                    <p><?php esc_html_e( 'Default: homepage. You can enter a custom URL.', 'rc2i-content-pruning' ); ?></p>
                </div>
                <div class="olm-confirm-modal-buttons">
                    <button id="olm-confirm-delete-cancel" class="button button-large"><?php esc_html_e( 'Cancel', 'rc2i-content-pruning' ); ?></button>
                    <button id="olm-confirm-delete-ok" class="button button-large olm-btn-confirm-delete"><?php esc_html_e( 'Delete', 'rc2i-content-pruning' ); ?></button>
                </div>
            </div>
        </div>

    <?php elseif ( $wpcp_active_tab == 'settings' ): ?>
        <div class="olm-tab-actions">
            <h2><?php esc_html_e( 'Scanner settings', 'rc2i-content-pruning' ); ?></h2>

            <?php
            // Display confirmation message
            if ( isset( $_GET['settings-updated'] ) ) {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved successfully.', 'rc2i-content-pruning' ) . '</p></div>';
            }

            // Google Auth messages
            if ( isset( $_GET['google_auth'] ) ) {
                $wpcp_google_auth = sanitize_text_field( wp_unslash( $_GET['google_auth'] ) );
                if ( $wpcp_google_auth === 'success' ) {
                    echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Google connection successful!', 'rc2i-content-pruning' ) . '</strong> ' . esc_html__( 'You can now sync your data in the Traffic tab.', 'rc2i-content-pruning' ) . '</p></div>';
                } elseif ( $wpcp_google_auth === 'error' ) {
                    $wpcp_error_msg = isset( $_GET['error_message'] ) ? sanitize_text_field( wp_unslash( $_GET['error_message'] ) ) : __( 'Unknown error', 'rc2i-content-pruning' );
                    echo '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html__( 'Google connection error:', 'rc2i-content-pruning' ) . '</strong> ' . esc_html( $wpcp_error_msg ) . '</p></div>';
                }
            }
            ?>

            <form method="post" action="">
                <?php wp_nonce_field( 'contpr_save_settings', 'contpr_settings_nonce' ); ?>

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="contpr_excluded_domains"><?php esc_html_e( 'Excluded domains', 'rc2i-content-pruning' ); ?></label>
                        </th>
                        <td>
                            <?php
                            $excluded_domains = get_option( 'contpr_excluded_domains', "youtube.com\nyoutu.be" );
                            ?>
                            <textarea id="contpr_excluded_domains" name="contpr_excluded_domains" rows="10" class="large-text code" placeholder="youtube.com&#10;facebook.com&#10;twitter.com"><?php echo esc_textarea( $excluded_domains ); ?></textarea>
                            <p class="description">
                                <?php esc_html_e( 'Enter one domain per line. Links to these domains will not be saved during the scan.', 'rc2i-content-pruning' ); ?><br>
                                <strong><?php esc_html_e( 'Example:', 'rc2i-content-pruning' ); ?></strong> youtube.com, facebook.com, twitter.com, etc.<br>
                                <strong><?php esc_html_e( 'Note:', 'rc2i-content-pruning' ); ?></strong> <?php esc_html_e( 'You must run a new scan after changing these settings.', 'rc2i-content-pruning' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <h3 class="olm-settings-h3-mt"><?php esc_html_e( 'Excluded URL paths', 'rc2i-content-pruning' ); ?></h3>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="contpr_excluded_paths"><?php esc_html_e( 'Excluded paths', 'rc2i-content-pruning' ); ?></label>
                        </th>
                        <td>
                            <?php
                            $excluded_paths = get_option( 'contpr_excluded_paths', '' );
                            ?>
                            <textarea id="contpr_excluded_paths" name="contpr_excluded_paths" rows="8" class="large-text code" placeholder="/tag/&#10;/category/&#10;/2025/"><?php echo esc_textarea( $excluded_paths ); ?></textarea>
                            <p class="description">
                                <?php esc_html_e( 'Enter one path per line. Pages whose URL contains one of these paths will be excluded from all tabs (outbound, internal, incoming).', 'rc2i-content-pruning' ); ?><br>
                                <strong><?php esc_html_e( 'Example:', 'rc2i-content-pruning' ); ?></strong> /tag/, /category/, /2025/, /author/<br>
                                <strong><?php esc_html_e( 'Note:', 'rc2i-content-pruning' ); ?></strong> <?php esc_html_e( 'Changes take effect immediately on all tabs without needing a new scan.', 'rc2i-content-pruning' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <h3 class="olm-settings-h3-mt"><?php esc_html_e( 'Meta fields containing URLs', 'rc2i-content-pruning' ); ?></h3>
                <p class="description">
                    <?php esc_html_e( 'The scanner analyzes post content AND custom fields (wp_postmeta) to find links.', 'rc2i-content-pruning' ); ?><br>
                    <?php esc_html_e( 'Some fields may contain URLs from old themes or plugins that are no longer displayed on the site.', 'rc2i-content-pruning' ); ?><br>
                    <strong><?php esc_html_e( 'Only fields containing at least one URL are shown below.', 'rc2i-content-pruning' ); ?></strong>
                </p>

                <div id="contpr-meta-keys-container" style="margin: 15px 0;">
                    <button type="button" class="button" id="contpr-load-meta-keys">
                        <?php esc_html_e( 'Load custom fields', 'rc2i-content-pruning' ); ?>
                    </button>
                    <div id="contpr-meta-keys-list" style="display:none; margin-top: 10px;">
                        <table class="widefat striped" style="max-width: 600px;">
                            <thead>
                                <tr>
                                    <th style="width: 30px;"><input type="checkbox" id="contpr-meta-keys-check-all" /></th>
                                    <th><?php esc_html_e( 'Meta key', 'rc2i-content-pruning' ); ?></th>
                                    <th style="width: 80px;"><?php esc_html_e( 'Occurrences', 'rc2i-content-pruning' ); ?></th>
                                    <th style="width: 80px;"><?php esc_html_e( 'Status', 'rc2i-content-pruning' ); ?></th>
                                </tr>
                            </thead>
                            <tbody id="contpr-meta-keys-tbody"></tbody>
                        </table>
                        <p style="margin-top: 10px;">
                            <button type="button" class="button button-primary" id="contpr-save-meta-exclusions">
                                <?php esc_html_e( 'Exclude selection from scan', 'rc2i-content-pruning' ); ?>
                            </button>
                            <button type="button" class="button" id="contpr-delete-meta-keys" style="color: #b32d2e; margin-left: 5px;">
                                <?php esc_html_e( 'Delete selection from database', 'rc2i-content-pruning' ); ?>
                            </button>
                        </p>
                        <div id="contpr-meta-keys-message" style="display:none; margin-top: 10px;" class="notice inline"></div>
                    </div>
                </div>

                <h3 class="olm-settings-h3-mt"><?php esc_html_e( 'Google API connection', 'rc2i-content-pruning' ); ?></h3>
                <p class="description"><?php esc_html_e( 'Connect your Google account to retrieve Search Console data. No Google Cloud project needed.', 'rc2i-content-pruning' ); ?></p>

                <?php
                require_once plugin_dir_path( dirname( dirname( __FILE__ ) ) ) . 'includes/class-google-api.php';
                $google_api = new Outbound_Links_Manager_Google_API();
                ?>

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <?php esc_html_e( 'Google account', 'rc2i-content-pruning' ); ?>
                        </th>
                        <td>
                            <?php
                            if ( $google_api->is_authenticated() ) {
                                echo '<span class="olm-status-connected">' . esc_html__( 'Connected to Google', 'rc2i-content-pruning' ) . '</span><br>';
                                echo '<button type="button" id="olm-google-disconnect" class="button olm-google-btn-mt olm-google-btn-mr">' . esc_html__( 'Disconnect', 'rc2i-content-pruning' ) . '</button>';
                                echo '<button type="button" id="olm-test-google-api" class="button button-secondary olm-google-btn-mt">' . esc_html__( 'Test API connection', 'rc2i-content-pruning' ) . '</button>';
                            } else {
                                echo '<a href="' . esc_url( $google_api->get_auth_url() ) . '" class="button button-primary">' . esc_html__( 'Connect to Google', 'rc2i-content-pruning' ) . '</a>';
                                echo '<p class="description olm-google-btn-mt">' . esc_html__( 'Click to authorize access to your Search Console data.', 'rc2i-content-pruning' ) . '</p>';
                            }
                            ?>
                            <div id="olm-api-test-results" class="olm-api-test-results">
                                <h4><?php esc_html_e( 'API test results', 'rc2i-content-pruning' ); ?></h4>
                                <div id="olm-api-test-content"></div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="contpr_google_search_console_url"><?php esc_html_e( 'Search Console URL', 'rc2i-content-pruning' ); ?></label>
                        </th>
                        <td>
                            <?php $search_console_url = get_option( 'contpr_google_search_console_url', '' ); ?>
                            <input type="text" id="contpr_google_search_console_url" name="contpr_google_search_console_url" value="<?php echo esc_attr( $search_console_url ); ?>" class="regular-text" placeholder="https://www.example.com" />
                            <p class="description">
                                <?php esc_html_e( 'Exact URL of your Search Console property (must match exactly)', 'rc2i-content-pruning' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="contpr_traffic_date_range"><?php esc_html_e( 'Analysis period', 'rc2i-content-pruning' ); ?></label>
                        </th>
                        <td>
                            <?php $traffic_date_range = get_option( 'contpr_traffic_date_range', '28' ); ?>
                            <select id="contpr_traffic_date_range" name="contpr_traffic_date_range">
                                <option value="7" <?php selected( $traffic_date_range, '7' ); ?>><?php esc_html_e( 'Last 7 days', 'rc2i-content-pruning' ); ?></option>
                                <option value="14" <?php selected( $traffic_date_range, '14' ); ?>><?php esc_html_e( 'Last 14 days', 'rc2i-content-pruning' ); ?></option>
                                <option value="28" <?php selected( $traffic_date_range, '28' ); ?>><?php esc_html_e( 'Last 28 days', 'rc2i-content-pruning' ); ?></option>
                                <option value="90" <?php selected( $traffic_date_range, '90' ); ?>><?php esc_html_e( 'Last 90 days', 'rc2i-content-pruning' ); ?></option>
                                <option value="180" <?php selected( $traffic_date_range, '180' ); ?>><?php esc_html_e( 'Last 6 months', 'rc2i-content-pruning' ); ?></option>
                                <option value="365" <?php selected( $traffic_date_range, '365' ); ?>><?php esc_html_e( 'Last 12 months', 'rc2i-content-pruning' ); ?></option>
                            </select>
                        </td>
                    </tr>
                </table>

                <p class="submit">
                    <input type="submit" name="contpr_save_settings" class="button button-primary" value="<?php echo esc_attr__( 'Save settings', 'rc2i-content-pruning' ); ?>" />
                </p>
            </form>

            <hr class="olm-settings-hr">

            <h3><?php esc_html_e( 'Information', 'rc2i-content-pruning' ); ?></h3>
            <p><?php esc_html_e( 'Excluded domains will not be detected as outbound links. This feature is useful for:', 'rc2i-content-pruning' ); ?></p>
            <ul class="olm-settings-list">
                <li><?php esc_html_e( 'Excluding video platforms (YouTube, Vimeo, Dailymotion)', 'rc2i-content-pruning' ); ?></li>
                <li><?php esc_html_e( 'Excluding social networks (Facebook, Twitter, LinkedIn)', 'rc2i-content-pruning' ); ?></li>
                <li><?php esc_html_e( 'Excluding any other domain you do not wish to track', 'rc2i-content-pruning' ); ?></li>
            </ul>

            <hr class="olm-settings-hr">

            <h3><?php esc_html_e( 'Post debug', 'rc2i-content-pruning' ); ?></h3>
            <p><?php esc_html_e( 'Analyze a post in detail to see all detected links (outbound, excluded and internal).', 'rc2i-content-pruning' ); ?></p>
            <div class="olm-tab-actions">
                <label for="olm-debug-post-id" class="olm-debug-label"><?php esc_html_e( 'Post ID:', 'rc2i-content-pruning' ); ?></label>
                <input type="number" id="olm-debug-post-id" placeholder="ID" class="olm-debug-post-id-input" />
                <button id="olm-debug-scan" class="button button-secondary olm-btn-ml10"><?php esc_html_e( 'Analyze this post', 'rc2i-content-pruning' ); ?></button>
                <p class="description olm-desc-mt10">
                    <?php esc_html_e( 'Enter a post ID to see all detected links and their classification (outbound, internal, excluded).', 'rc2i-content-pruning' ); ?>
                </p>
            </div>

            <!-- Debug Results -->
            <div id="olm-debug-results" class="olm-debug-results">
                <h3><?php esc_html_e( 'Debug results', 'rc2i-content-pruning' ); ?></h3>
                <div id="olm-debug-content"></div>
            </div>

            <hr class="olm-settings-hr">

            <h3><?php esc_html_e( 'Comments management', 'rc2i-content-pruning' ); ?></h3>
            <p><?php esc_html_e( 'Delete all comments from your WordPress site in one click.', 'rc2i-content-pruning' ); ?></p>
            <div class="olm-settings-warning-box">
                <p>
                    <?php
                    echo wp_kses(
                        __( '<strong>WARNING:</strong> This action is <strong>irreversible</strong>. All comments and their metadata will be permanently deleted from the database.', 'rc2i-content-pruning' ),
                        array( 'strong' => array() )
                    );
                    ?>
                </p>
                <button id="olm-delete-all-comments" class="button button-secondary olm-btn-delete-comments">
                    <span class="dashicons dashicons-trash" class="olm-dashicon-inline"></span>
                    <?php esc_html_e( 'Delete all comments', 'rc2i-content-pruning' ); ?>
                </button>
            </div>

            <hr class="olm-settings-hr">

            <div class="olm-promo-box">
                <div class="olm-promo-content">
                    <h3 class="olm-promo-title"><?php esc_html_e( 'Go further with SEO Pilote', 'rc2i-content-pruning' ); ?></h3>
                    <p><?php esc_html_e( 'Track your Google rankings. Find the right keywords. A desktop SEO tool for agencies and freelancers. All your ranking data in one software, connected to Google Search Console.', 'rc2i-content-pruning' ); ?></p>
                    <a href="https://seopilote.fr/" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'Discover SEO Pilote', 'rc2i-content-pruning' ); ?></a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Edit Modal -->
    <div id="olm-edit-modal" class="olm-edit-modal-overlay">
        <div class="olm-edit-modal-box">
            <h2><?php esc_html_e( 'Edit link', 'rc2i-content-pruning' ); ?></h2>
            <form id="olm-edit-form">
                <input type="hidden" id="olm-edit-id" name="id" />
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e( 'URL', 'rc2i-content-pruning' ); ?></th>
                        <td><input type="text" id="olm-edit-url" name="url" class="regular-text" required /></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Anchor', 'rc2i-content-pruning' ); ?></th>
                        <td><input type="text" id="olm-edit-anchor" name="anchor" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Target', 'rc2i-content-pruning' ); ?></th>
                        <td>
                            <select id="olm-edit-target" name="target">
                                <option value=""><?php esc_html_e( 'Default (_self)', 'rc2i-content-pruning' ); ?></option>
                                <option value="_blank"><?php esc_html_e( 'New tab (_blank)', 'rc2i-content-pruning' ); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Rel attributes', 'rc2i-content-pruning' ); ?></th>
                        <td>
                            <label><input type="checkbox" id="olm-edit-nofollow" name="nofollow" value="true" /> nofollow</label>
                            <!-- Add other checkboxes as needed -->
                        </td>
                    </tr>
                </table>
                <div class="olm-edit-modal-footer">
                    <button type="button" class="button" id="olm-modal-cancel"><?php esc_html_e( 'Cancel', 'rc2i-content-pruning' ); ?></button>
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'rc2i-content-pruning' ); ?></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Internal Links Modal -->
    <div id="olm-internal-links-modal" class="olm-modal">
        <div class="olm-modal-content">
            <div class="olm-modal-header">
                <h2 id="olm-internal-links-title"><?php esc_html_e( 'Outgoing links', 'rc2i-content-pruning' ); ?></h2>
                <button type="button" class="olm-modal-close" id="olm-internal-modal-close">&times;</button>
            </div>
            <div class="olm-modal-body">
                <div id="olm-internal-links-loading" class="olm-modal-loading">
                    <span class="spinner is-active"></span>
                    <?php esc_html_e( 'Loading...', 'rc2i-content-pruning' ); ?>
                </div>
                <table id="olm-internal-links-table" class="widefat striped olm-modal-table-hidden">
                    <thead>
                        <tr>
                            <th class="olm-modal-col-num">#</th>
                            <th><?php esc_html_e( 'Destination URL', 'rc2i-content-pruning' ); ?></th>
                            <th><?php esc_html_e( 'Anchor text', 'rc2i-content-pruning' ); ?></th>
                        </tr>
                    </thead>
                    <tbody id="olm-internal-links-list">
                    </tbody>
                </table>
                <div id="olm-internal-links-empty" class="olm-modal-empty">
                    <?php esc_html_e( 'No outgoing links found.', 'rc2i-content-pruning' ); ?>
                </div>
            </div>
            <div class="olm-modal-footer">
                <button type="button" class="button" id="olm-internal-modal-close-btn"><?php esc_html_e( 'Close', 'rc2i-content-pruning' ); ?></button>
            </div>
        </div>
    </div>

    <!-- Incoming Links Modal -->
    <div id="olm-incoming-links-modal" class="olm-modal">
        <div class="olm-modal-content">
            <div class="olm-modal-header">
                <h2 id="olm-incoming-links-title"><?php esc_html_e( 'Incoming links', 'rc2i-content-pruning' ); ?></h2>
                <button type="button" class="olm-modal-close" id="olm-incoming-modal-close">&times;</button>
            </div>
            <div class="olm-modal-body">
                <div id="olm-incoming-links-loading" class="olm-modal-loading">
                    <span class="spinner is-active"></span>
                    <?php esc_html_e( 'Loading...', 'rc2i-content-pruning' ); ?>
                </div>
                <table id="olm-incoming-links-table" class="widefat striped olm-modal-table-hidden">
                    <thead>
                        <tr>
                            <th class="olm-modal-col-num">#</th>
                            <th><?php esc_html_e( 'Source page', 'rc2i-content-pruning' ); ?></th>
                            <th><?php esc_html_e( 'Anchor text', 'rc2i-content-pruning' ); ?></th>
                        </tr>
                    </thead>
                    <tbody id="olm-incoming-links-list">
                    </tbody>
                </table>
                <div id="olm-incoming-links-empty" class="olm-modal-empty">
                    <?php esc_html_e( 'No incoming links found (orphan page).', 'rc2i-content-pruning' ); ?>
                </div>
            </div>
            <div class="olm-modal-footer">
                <button type="button" class="button" id="olm-incoming-modal-close-btn"><?php esc_html_e( 'Close', 'rc2i-content-pruning' ); ?></button>
            </div>
        </div>
    </div>
</div>
