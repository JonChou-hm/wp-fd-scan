<?php
/**
 * Dashboard View
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Initialize variables with defaults
$sfran_additional_metrics = $sfran_additional_metrics ?? [];
$sfran_time_series = $sfran_time_series ?? [];
$sfran_device_breakdown = $sfran_device_breakdown ?? [];
$sfran_traffic_sources = $sfran_traffic_sources ?? [];
$sfran_geographic_data = $sfran_geographic_data ?? [];
$sfran_table_preferences = $sfran_table_preferences ?? [];
$sfran_filtered_stats = $sfran_filtered_stats ?? [];
$sfran_top_referrers = $sfran_top_referrers ?? [];
$sfran_group_referrers = ! empty( $sfran_group_referrers );
$sfran_all_referrers = ! empty( $sfran_all_referrers );
$sfran_referrer_domain_count = isset( $sfran_referrer_domain_count ) ? (int) $sfran_referrer_domain_count : count( $sfran_top_referrers );
$sfran_group_toggle_url = $sfran_group_referrers ? remove_query_arg( 'group_referrers' ) : add_query_arg( 'group_referrers', '1' );
$sfran_all_toggle_url = $sfran_all_referrers ? remove_query_arg( 'all_referrers' ) : add_query_arg( 'all_referrers', '1' );
?>

<div class="wrap">
    <h1><?php esc_html_e('Analytics Dashboard', 'sfr-analytics'); ?></h1>

    <div class="notice notice-info inline">
        <p>
            <?php esc_html_e('Managing multiple WordPress sites?', 'sfr-analytics'); ?>
            <a href="https://wordpress.org/plugins/sfr-analytics-hub/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get SFR Analytics Hub (free, up to 3 sites).', 'sfr-analytics'); ?></a>
            <a href="https://supportfromrichard.co.uk/sfr-analytics/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Need more than 3 sites?', 'sfr-analytics'); ?></a>
        </p>
    </div>
    
    <div class="sfran-filters">
        <div class="sfran-date-presets">
            <button type="button" class="button sfran-preset-btn" data-preset="today"><?php esc_html_e('Today', 'sfr-analytics'); ?></button>
            <button type="button" class="button sfran-preset-btn" data-preset="last24h"><?php esc_html_e('Last 24 Hours', 'sfr-analytics'); ?></button>
            <button type="button" class="button sfran-preset-btn" data-preset="last7"><?php esc_html_e('Last 7 Days', 'sfr-analytics'); ?></button>
            <button type="button" class="button sfran-preset-btn" data-preset="last30"><?php esc_html_e('Last 30 Days', 'sfr-analytics'); ?></button>
            <button type="button" class="button sfran-preset-btn" data-preset="last90"><?php esc_html_e('Last 90 Days', 'sfr-analytics'); ?></button>
            <button type="button" class="button sfran-preset-btn" data-preset="thismonth"><?php esc_html_e('This Month', 'sfr-analytics'); ?></button>
            <button type="button" class="button sfran-preset-btn" data-preset="lastmonth"><?php esc_html_e('Last Month', 'sfr-analytics'); ?></button>
        </div>
        <div class="sfran-custom-dates">
            <label for="sfran-start-date"><?php esc_html_e('Start Date:', 'sfr-analytics'); ?></label>
            <input type="date" id="sfran-start-date" value="<?php echo esc_attr($start_date); ?>">
            
            <label for="sfran-end-date"><?php esc_html_e('End Date:', 'sfr-analytics'); ?></label>
            <input type="date" id="sfran-end-date" value="<?php echo esc_attr($end_date); ?>">
            
            <button type="button" id="sfran-refresh" class="button button-primary">
                <?php esc_html_e('Refresh', 'sfr-analytics'); ?>
            </button>
        </div>
        <div class="sfran-online-controls">
            <span class="sfran-online-controls-label"><?php esc_html_e('Online Now:', 'sfr-analytics'); ?></span>
            <button type="button" id="sfran-check-online-now" class="button">
                <?php esc_html_e('Check Online Now', 'sfr-analytics'); ?>
            </button>
            <label for="sfran-online-auto-toggle" class="sfran-online-auto-label">
                <input type="checkbox" id="sfran-online-auto-toggle" />
                <?php esc_html_e('Auto-refresh online', 'sfr-analytics'); ?>
            </label>
            <select id="sfran-online-auto-interval" class="sfran-online-auto-interval">
                <option value="15">15s</option>
                <option value="30" selected>30s</option>
                <option value="60">60s</option>
            </select>
            <span id="sfran-online-auto-status" class="sfran-online-auto-status">
                <?php esc_html_e('Online auto-refresh is off', 'sfr-analytics'); ?>
            </span>
        </div>
        <div id="sfran-online-now-result" style="margin-top: 10px; padding: 10px 12px; background: #fff; border: 1px solid #dcdcde; border-radius: 4px; display: none;">
            <div id="sfran-online-now-summary" style="font-weight: 600; margin-bottom: 4px;"></div>
            <div id="sfran-online-now-checked" style="font-size: 12px; color: #646970;"></div>
        </div>
    </div>
    
    <div class="sfran-overview">
        <div class="sfran-stat-card">
            <h3><?php esc_html_e('Views', 'sfr-analytics'); ?></h3>
            <div class="sfran-stat-value"><?php echo number_format($stats['views'] ?? 0); ?></div>
            <?php if (isset($stats['comparison']['views_change'])): ?>
                <div class="sfran-stat-change <?php echo ($stats['comparison']['views_change'] >= 0) ? 'positive' : 'negative'; ?>">
                    <?php echo ($stats['comparison']['views_change'] >= 0) ? '+' : ''; ?>
                    <?php echo number_format($stats['comparison']['views_change'], 1); ?>%
                </div>
            <?php endif; ?>
        </div>
        
        <div class="sfran-stat-card">
            <h3><?php esc_html_e('Visitors', 'sfr-analytics'); ?></h3>
            <div class="sfran-stat-value"><?php echo number_format($stats['visitors'] ?? 0); ?></div>
            <?php if (isset($stats['comparison']['visitors_change'])): ?>
                <div class="sfran-stat-change <?php echo ($stats['comparison']['visitors_change'] >= 0) ? 'positive' : 'negative'; ?>">
                    <?php echo ($stats['comparison']['visitors_change'] >= 0) ? '+' : ''; ?>
                    <?php echo number_format($stats['comparison']['visitors_change'], 1); ?>%
                </div>
            <?php endif; ?>
        </div>
        
        <div class="sfran-stat-card">
            <h3><?php esc_html_e('Sessions', 'sfr-analytics'); ?></h3>
            <div class="sfran-stat-value"><?php echo number_format($stats['sessions'] ?? 0); ?></div>
            <?php if (isset($stats['comparison']['sessions_change'])): ?>
                <div class="sfran-stat-change <?php echo ($stats['comparison']['sessions_change'] >= 0) ? 'positive' : 'negative'; ?>">
                    <?php echo ($stats['comparison']['sessions_change'] >= 0) ? '+' : ''; ?>
                    <?php echo number_format($stats['comparison']['sessions_change'], 1); ?>%
                </div>
            <?php endif; ?>
        </div>
        
        <?php if (!empty($sfran_additional_metrics)): ?>
            <div class="sfran-stat-card">
                <h3><?php esc_html_e('Bounce Rate', 'sfr-analytics'); ?></h3>
                <div class="sfran-stat-value"><?php echo number_format($sfran_additional_metrics['bounce_rate'] ?? 0, 1); ?>%</div>
                <div class="sfran-stat-label"><?php esc_html_e('Single-page sessions', 'sfr-analytics'); ?></div>
            </div>
            
            <div class="sfran-stat-card">
                <h3><?php esc_html_e('Pages/Session', 'sfr-analytics'); ?></h3>
                <div class="sfran-stat-value"><?php echo number_format($sfran_additional_metrics['pages_per_session'] ?? 0, 2); ?></div>
                <div class="sfran-stat-label"><?php esc_html_e('Average pages', 'sfr-analytics'); ?></div>
            </div>
            
            <div class="sfran-stat-card">
                <h3><?php esc_html_e('Views/Visitor', 'sfr-analytics'); ?></h3>
                <div class="sfran-stat-value"><?php echo number_format($sfran_additional_metrics['avg_views_per_visitor'] ?? 0, 2); ?></div>
                <div class="sfran-stat-label"><?php esc_html_e('Average views', 'sfr-analytics'); ?></div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php if (!empty($sfran_filtered_stats) && ($sfran_filtered_stats['total_requests'] ?? 0) > 0): ?>
        <div class="sfran-filtered-info" style="margin: 15px 0; padding: 12px 16px; background: #f0f6fc; border-left: 4px solid #2271b1; border-radius: 3px;">
            <strong><?php esc_html_e('Traffic Filtering:', 'sfr-analytics'); ?></strong>
            <?php
            $sfran_total = $sfran_filtered_stats['total_requests'];
            $sfran_verified = $sfran_filtered_stats['verified_visits'];
            $sfran_bots = $sfran_filtered_stats['bot_requests'];
            $sfran_unverified = $sfran_filtered_stats['unverified_requests'];
            $sfran_pct = $sfran_filtered_stats['filtered_percentage'];
            
            printf(
                /* translators: %1$s = total requests, %2$s = verified visits, %3$s = bot count, %4$s = unverified count, %5$s = filtered percentage */
                esc_html__('%1$s total server requests | %2$s verified human visits | %3$s detected bots | %4$s unverified (%5$s%% filtered)', 'sfr-analytics'),
                '<strong>' . esc_html(number_format($sfran_total)) . '</strong>',
                '<strong>' . esc_html(number_format($sfran_verified)) . '</strong>',
                esc_html(number_format($sfran_bots)),
                esc_html(number_format($sfran_unverified)),
                esc_html($sfran_pct)
            );
            ?>
        </div>
    <?php endif; ?>
    
    <?php if (!empty($sfran_time_series)): ?>
        <div class="sfran-section-wrapper">
            <h2 style="margin-bottom: 10px;">
                <?php esc_html_e('Traffic Over Time', 'sfr-analytics'); ?>
                <button type="button" class="sfran-toggle-section button button-small" data-section="traffic-over-time-section" style="margin-left: 10px;">
                    <span class="sfran-toggle-text"><?php 
                        $sfran_is_hidden = isset($sfran_table_preferences['traffic-over-time-section']) && $sfran_table_preferences['traffic-over-time-section'] === false;
                        echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                    ?></span>
                </button>
            </h2>
            <div id="traffic-over-time-section" class="sfran-content-section" style="<?php 
                $sfran_is_hidden = isset($sfran_table_preferences['traffic-over-time-section']) && $sfran_table_preferences['traffic-over-time-section'] === false;
                echo $sfran_is_hidden ? 'display: none;' : ''; 
            ?>">
                <?php if (empty($sfran_time_series)): ?>
                    <div class="notice notice-info inline">
                        <p><?php esc_html_e('No data available for this period. Analytics data will appear once visitors start viewing your site.', 'sfr-analytics'); ?></p>
                    </div>
                <?php else: ?>
                    <div style="position: relative; height: 300px;">
                        <canvas id="sfran-time-series-chart"></canvas>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
    
    <div class="sfran-charts-row">
        <?php if (!empty($sfran_device_breakdown)): ?>
        <div class="sfran-section-wrapper" style="flex: 1; margin-right: 10px;">
            <h2 style="margin-bottom: 10px;">
                <?php esc_html_e('Device Types', 'sfr-analytics'); ?>
                <button type="button" class="sfran-toggle-section button button-small" data-section="device-types-section" style="margin-left: 10px;">
                    <span class="sfran-toggle-text"><?php 
                        $sfran_is_hidden = isset($sfran_table_preferences['device-types-section']) && $sfran_table_preferences['device-types-section'] === false;
                        echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                    ?></span>
                </button>
            </h2>
            <div id="device-types-section" class="sfran-content-section" style="<?php 
                $sfran_is_hidden = isset($sfran_table_preferences['device-types-section']) && $sfran_table_preferences['device-types-section'] === false;
                echo $sfran_is_hidden ? 'display: none;' : ''; 
            ?>">
                <div style="position: relative; height: 250px;">
                    <canvas id="sfran-device-chart"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($sfran_traffic_sources)): ?>
        <div class="sfran-section-wrapper" style="flex: 1; margin-left: 10px;">
            <h2 style="margin-bottom: 10px;">
                <?php esc_html_e('Traffic Sources', 'sfr-analytics'); ?>
                <button type="button" class="sfran-toggle-section button button-small" data-section="traffic-sources-section" style="margin-left: 10px;">
                    <span class="sfran-toggle-text"><?php 
                        $sfran_is_hidden = isset($sfran_table_preferences['traffic-sources-section']) && $sfran_table_preferences['traffic-sources-section'] === false;
                        echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                    ?></span>
                </button>
            </h2>
            <div id="traffic-sources-section" class="sfran-content-section" style="<?php 
                $sfran_is_hidden = isset($sfran_table_preferences['traffic-sources-section']) && $sfran_table_preferences['traffic-sources-section'] === false;
                echo $sfran_is_hidden ? 'display: none;' : ''; 
            ?>">
            <div style="position: relative; height: 250px;">
                <canvas id="sfran-traffic-chart"></canvas>
            </div>
            <p class="description" style="margin-top: 10px; margin-bottom: 0;"><?php esc_html_e('Direct means the browser sent no referring website (typed URL, bookmark, in-app browser, or a privacy tool that strips the referrer). On-site is clicks between pages on this site. Older on-site clicks were stored without a referrer, so they still appear under Direct.', 'sfr-analytics'); ?></p>
            <div class="sfran-table-container" style="margin-top: 15px;">
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Source Type', 'sfr-analytics'); ?></th>
                            <th><?php esc_html_e('Visits', 'sfr-analytics'); ?></th>
                            <th><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                            <th><?php esc_html_e('Percentage', 'sfr-analytics'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $sfran_total_visits = array_sum(array_column(array_map(function($s) { return ['visits' => $s['visits']]; }, $sfran_traffic_sources), 'visits'));
                        foreach ($sfran_traffic_sources as $sfran_source): 
                            $sfran_percentage = $sfran_total_visits > 0 ? round(($sfran_source['visits'] / $sfran_total_visits) * 100, 1) : 0;
                            $sfran_src_icon = sfran_traffic_source_icon( $sfran_source['type'] );
                        ?>
                            <tr>
                                <td><span class="dashicons <?php echo esc_attr( $sfran_src_icon ); ?>" style="font-size: 16px; width: 16px; height: 16px; margin-right: 6px; vertical-align: middle; color: #2271b1;"></span><strong><?php echo esc_html($sfran_source['type']); ?></strong></td>
                                <td><?php echo number_format($sfran_source['visits']); ?></td>
                                <td><?php echo number_format($sfran_source['visitors']); ?></td>
                                <td><?php echo number_format($sfran_percentage, 1); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Campaign Performance Section -->
    <?php if (!empty($sfran_campaign_stats)): ?>
    <div class="sfran-section-wrapper">
        <h2 style="margin-bottom: 10px;">
            <?php esc_html_e('Campaign Performance', 'sfr-analytics'); ?>
            <button type="button" class="sfran-toggle-section button button-small" data-section="campaign-performance-section" style="margin-left: 10px;">
                <span class="sfran-toggle-text"><?php 
                    $sfran_is_hidden = isset($sfran_table_preferences['campaign-performance-section']) && $sfran_table_preferences['campaign-performance-section'] === false;
                    echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                ?></span>
            </button>
        </h2>
        <div id="campaign-performance-section" class="sfran-content-section" style="<?php 
            $sfran_is_hidden = isset($sfran_table_preferences['campaign-performance-section']) && $sfran_table_preferences['campaign-performance-section'] === false;
            echo $sfran_is_hidden ? 'display: none;' : ''; 
        ?>">
            <p class="description" style="margin-bottom: 10px;"><?php esc_html_e('Performance of your UTM campaigns. Click a row to see source/medium breakdown.', 'sfr-analytics'); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=sfran-campaigns')); ?>"><?php esc_html_e('Manage Campaigns', 'sfr-analytics'); ?> &rarr;</a></p>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 20%;"><?php esc_html_e('Campaign', 'sfr-analytics'); ?></th>
                        <th style="width: 30%;"><?php esc_html_e('Note', 'sfr-analytics'); ?></th>
                        <th style="width: 12%;"><?php esc_html_e('Views', 'sfr-analytics'); ?></th>
                        <th style="width: 12%;"><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                        <th style="width: 12%;"><?php esc_html_e('Sessions', 'sfr-analytics'); ?></th>
                        <th style="width: 14%;"><?php esc_html_e('Details', 'sfr-analytics'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sfran_campaign_stats as $sfran_idx => $sfran_camp): ?>
                        <tr>
                            <td><strong><code><?php echo esc_html($sfran_camp['campaign']); ?></code></strong></td>
                            <td><?php echo esc_html($sfran_camp['note'] ?: '—'); ?></td>
                            <td><?php echo esc_html(number_format($sfran_camp['views'])); ?></td>
                            <td><?php echo esc_html(number_format($sfran_camp['visitors'])); ?></td>
                            <td><?php echo esc_html(number_format($sfran_camp['sessions'])); ?></td>
                            <td>
                                <?php if (!empty($sfran_camp['sources'])): ?>
                                    <button type="button" class="button button-small sfran-campaign-toggle" data-target="sfran-camp-detail-<?php echo esc_attr($sfran_idx); ?>"><?php esc_html_e('Show', 'sfr-analytics'); ?></button>
                                <?php else: ?>
                                    <em><?php esc_html_e('No data', 'sfr-analytics'); ?></em>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if (!empty($sfran_camp['sources'])): ?>
                        <tr id="sfran-camp-detail-<?php echo esc_attr($sfran_idx); ?>" style="display: none;">
                            <td colspan="6" style="padding: 10px 20px; background: #f9f9f9;">
                                <table class="widefat" style="margin: 0;">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e('Source', 'sfr-analytics'); ?></th>
                                            <th><?php esc_html_e('Medium', 'sfr-analytics'); ?></th>
                                            <th><?php esc_html_e('Views', 'sfr-analytics'); ?></th>
                                            <th><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($sfran_camp['sources'] as $sfran_src): ?>
                                        <tr>
                                            <td><?php echo esc_html($sfran_src->utm_source ?: '(not set)'); ?></td>
                                            <td><?php echo esc_html($sfran_src->utm_medium ?: '(not set)'); ?></td>
                                            <td><?php echo esc_html(number_format($sfran_src->views)); ?></td>
                                            <td><?php echo esc_html(number_format($sfran_src->visitors)); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Top Referring Sites Section -->
    <?php if (!empty($sfran_top_referrers)): ?>
    <div class="sfran-section-wrapper">
        <h2 style="margin-bottom: 10px;">
            <?php esc_html_e('Top Referring Sites', 'sfr-analytics'); ?>
            <button type="button" class="sfran-toggle-section button button-small" data-section="top-referrers-section" style="margin-left: 10px;">
                <span class="sfran-toggle-text"><?php 
                    $sfran_is_hidden = isset($sfran_table_preferences['top-referrers-section']) && $sfran_table_preferences['top-referrers-section'] === false;
                    echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                ?></span>
            </button>
        </h2>
        <div id="top-referrers-section" class="sfran-content-section" style="<?php 
            $sfran_is_hidden = isset($sfran_table_preferences['top-referrers-section']) && $sfran_table_preferences['top-referrers-section'] === false;
            echo $sfran_is_hidden ? 'display: none;' : ''; 
        ?>">
            <p class="description" style="margin-bottom: 10px;"><?php esc_html_e('Individual websites that sent traffic to your site. Direct visitors (no referrer) and on-site clicks are not listed here — see Traffic Sources above for the full breakdown.', 'sfr-analytics'); ?></p>
            <p style="margin-bottom: 10px;">
                <a href="<?php echo esc_url( $sfran_group_toggle_url ); ?>" class="button button-small">
                    <?php
                    echo $sfran_group_referrers
                        ? esc_html__( 'Show Facebook, Reddit & Pinterest separately', 'sfr-analytics' )
                        : esc_html__( 'Group Facebook, Reddit & Pinterest', 'sfr-analytics' );
                    ?>
                </a>
                <?php if ( $sfran_referrer_domain_count > 20 ) : ?>
                    <a href="<?php echo esc_url( $sfran_all_toggle_url ); ?>" class="button button-small">
                        <?php
                        echo $sfran_all_referrers
                            ? esc_html__( 'Show top 20', 'sfr-analytics' )
                            : sprintf(
                                /* translators: %d: number of referring domains */
                                esc_html__( 'Show all %d domains', 'sfr-analytics' ),
                                (int) $sfran_referrer_domain_count
                            );
                        ?>
                    </a>
                <?php endif; ?>
            </p>
            <?php if ( $sfran_referrer_domain_count > 20 && ! $sfran_all_referrers ) : ?>
                <p class="description" style="margin-bottom: 10px;">
                    <?php
                    printf(
                        /* translators: 1: number shown, 2: total referring domains */
                        esc_html__( 'Showing top %1$d of %2$d referring domains (verified visits only).', 'sfr-analytics' ),
                        count( $sfran_top_referrers ),
                        (int) $sfran_referrer_domain_count
                    );
                    ?>
                </p>
            <?php endif; ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 35%;"><?php esc_html_e('Referring Domain', 'sfr-analytics'); ?></th>
                        <th style="width: 15%;"><?php esc_html_e('Views', 'sfr-analytics'); ?></th>
                        <th style="width: 15%;"><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                        <th style="width: 15%;"><?php esc_html_e('% of Referral Visitors', 'sfr-analytics'); ?></th>
                        <th style="width: 20%;"><?php esc_html_e('Bar', 'sfr-analytics'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $sfran_max_ref_visitors = !empty($sfran_top_referrers) ? $sfran_top_referrers[0]['visitors'] : 1;
                    foreach ($sfran_top_referrers as $sfran_ref): 
                        $sfran_bar_width = $sfran_max_ref_visitors > 0 ? round(($sfran_ref['visitors'] / $sfran_max_ref_visitors) * 100) : 0;
                        $sfran_ref_icon = function_exists( 'sfran_get_referrer_icon' )
                            ? sfran_get_referrer_icon( $sfran_ref['domain'] )
                            : 'dashicons-admin-site-alt3';
                    ?>
                        <tr>
                            <td><span class="dashicons <?php echo esc_attr( $sfran_ref_icon ); ?>" style="font-size: 16px; width: 16px; height: 16px; margin-right: 6px; vertical-align: middle; color: #2271b1;"></span><strong><?php echo esc_html($sfran_ref['domain']); ?></strong></td>
                            <td><?php echo esc_html(number_format($sfran_ref['views'])); ?></td>
                            <td><?php echo esc_html(number_format($sfran_ref['visitors'])); ?></td>
                            <td><?php echo esc_html(number_format($sfran_ref['percentage'], 1)); ?>%</td>
                            <td>
                                <div style="background: #e8f0fe; border-radius: 3px; height: 20px; width: 100%;">
                                    <div style="background: #2271b1; border-radius: 3px; height: 20px; width: <?php echo esc_attr($sfran_bar_width); ?>%;"></div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if (!empty($sfran_geographic_data)): ?>
    <div class="sfran-section-wrapper">
        <h2 style="margin-bottom: 10px;">
            <?php esc_html_e('Geographic Distribution', 'sfr-analytics'); ?>
            <button type="button" class="sfran-toggle-section button button-small" data-section="geographic-section" style="margin-left: 10px;">
                <span class="sfran-toggle-text"><?php 
                    $sfran_is_hidden = isset($sfran_table_preferences['geographic-section']) && $sfran_table_preferences['geographic-section'] === false;
                    echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                ?></span>
            </button>
        </h2>
        <div id="geographic-section" class="sfran-content-section" style="<?php 
            $sfran_is_hidden = isset($sfran_table_preferences['geographic-section']) && $sfran_table_preferences['geographic-section'] === false;
            echo $sfran_is_hidden ? 'display: none;' : ''; 
        ?>">
        <p><?php esc_html_e('Traffic by country (based on visitor location):', 'sfr-analytics'); ?></p>
        <div style="position: relative; height: 300px; margin-bottom: 20px;">
            <canvas id="sfran-geographic-chart"></canvas>
        </div>
        <div class="sfran-table-container">
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Country', 'sfr-analytics'); ?></th>
                        <th><?php esc_html_e('Views', 'sfr-analytics'); ?></th>
                        <th><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                        <th><?php esc_html_e('Percentage', 'sfr-analytics'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $sfran_total_geo_views = array_sum(array_column($sfran_geographic_data, 'views'));
                    foreach ($sfran_geographic_data as $sfran_geo): 
                        $sfran_percentage = $sfran_total_geo_views > 0 ? round(($sfran_geo->views / $sfran_total_geo_views) * 100, 1) : 0;
                        $sfran_flag = sfran_country_flag_emoji( $sfran_geo->country_code );
                        $sfran_country_label = $sfran_geo->country_code === 'Unknown'
                            ? __('Unknown', 'sfr-analytics')
                            : sfran_country_name( $sfran_geo->country_code );
                    ?>
                        <tr>
                            <td><strong><?php if ( $sfran_flag ) { echo '<span style="font-size: 1.2em; margin-right: 6px;">' . esc_html( $sfran_flag ) . '</span>'; } echo esc_html( $sfran_country_label ); ?></strong></td>
                            <td><?php echo number_format($sfran_geo->views); ?></td>
                            <td><?php echo number_format($sfran_geo->visitors); ?></td>
                            <td><?php echo number_format($sfran_percentage, 1); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (in_array('Unknown', array_column($sfran_geographic_data, 'country_code'))): ?>
            <p style="margin-top: 15px; color: #646970; font-size: 13px;">
                <em><?php esc_html_e('Note: "Unknown" entries indicate visits where country data was not available. Consider implementing GeoIP lookup for more detailed geographic data.', 'sfr-analytics'); ?></em>
            </p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    
    <?php
    // Entry and Exit Pages
    $sfran_entry_pages = $sfran_entry_pages ?? [];
    $sfran_exit_pages = $sfran_exit_pages ?? [];
    ?>
    <div class="sfran-section-wrapper">
        <h2 style="margin-bottom: 10px;">
            <?php esc_html_e('Entry & Exit Pages', 'sfr-analytics'); ?>
            <button type="button" class="sfran-toggle-section button button-small" data-section="entry-exit-pages-section" style="margin-left: 10px;">
                <span class="sfran-toggle-text"><?php 
                    $sfran_is_hidden = isset($sfran_table_preferences['entry-exit-pages-section']) && $sfran_table_preferences['entry-exit-pages-section'] === false;
                    echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                ?></span>
            </button>
        </h2>
        <div id="entry-exit-pages-section" class="sfran-content-section" style="<?php 
            $sfran_is_hidden = isset($sfran_table_preferences['entry-exit-pages-section']) && $sfran_table_preferences['entry-exit-pages-section'] === false;
            echo $sfran_is_hidden ? 'display: none;' : ''; 
        ?>">
            <div class="sfran-charts-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <h3><?php esc_html_e('Top Entry Pages', 'sfr-analytics'); ?></h3>
                    <p><?php esc_html_e('The first page visitors landed on when they arrived at your site:', 'sfr-analytics'); ?></p>
                    <?php if (!empty($sfran_entry_pages)): ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Page', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Entries', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sfran_entry_pages as $page): 
                                $post = get_post($page->post_id);
                                $title = $post ? $post->post_title : __('(Deleted Post)', 'sfr-analytics');
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($title); ?></strong>
                                    <?php if ($post): ?>
                                    <br><a href="<?php echo esc_url(get_permalink($page->post_id)); ?>" target="_blank"><?php echo esc_url(get_permalink($page->post_id)); ?></a>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo number_format($page->entries); ?></td>
                                <td><?php echo number_format($page->unique_visitors); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p style="padding: 15px; background: #f0f0f1; border-left: 4px solid #2271b1;">
                        <?php esc_html_e('No entry page data available yet. Entry pages are tracked for new pageviews after the plugin update.', 'sfr-analytics'); ?>
                    </p>
                    <?php endif; ?>
                </div>
                <div>
                    <h3><?php esc_html_e('Top Exit Pages', 'sfr-analytics'); ?></h3>
                    <p><?php esc_html_e('The last page viewed in a session before the visitor left your site. In single-page visits, the entry and exit page will be the same.', 'sfr-analytics'); ?></p>
                    <?php if (!empty($sfran_exit_pages)): ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Page', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Exits', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sfran_exit_pages as $page): 
                                $post = get_post($page->post_id);
                                $title = $post ? $post->post_title : __('(Deleted Post)', 'sfr-analytics');
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($title); ?></strong>
                                    <?php if ($post): ?>
                                    <br><a href="<?php echo esc_url(get_permalink($page->post_id)); ?>" target="_blank"><?php echo esc_url(get_permalink($page->post_id)); ?></a>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo number_format($page->exits); ?></td>
                                <td><?php echo number_format($page->unique_visitors); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p style="padding: 15px; background: #f0f0f1; border-left: 4px solid #2271b1;">
                        <?php esc_html_e('No exit page data available yet. Exit pages are tracked for new pageviews after the plugin update.', 'sfr-analytics'); ?>
                    </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <?php
    // Browser and OS Breakdown
    $sfran_browser_breakdown = $sfran_browser_breakdown ?? [];
    $sfran_os_breakdown = $sfran_os_breakdown ?? [];
    ?>
    <div class="sfran-section-wrapper">
        <h2 style="margin-bottom: 10px;">
            <?php esc_html_e('Browser & Operating System', 'sfr-analytics'); ?>
            <button type="button" class="sfran-toggle-section button button-small" data-section="browser-os-section" style="margin-left: 10px;">
                <span class="sfran-toggle-text"><?php 
                    $sfran_is_hidden = isset($sfran_table_preferences['browser-os-section']) && $sfran_table_preferences['browser-os-section'] === false;
                    echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                ?></span>
            </button>
        </h2>
        <div id="browser-os-section" class="sfran-content-section" style="<?php 
            $sfran_is_hidden = isset($sfran_table_preferences['browser-os-section']) && $sfran_table_preferences['browser-os-section'] === false;
            echo $sfran_is_hidden ? 'display: none;' : ''; 
        ?>">
            <div class="sfran-charts-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                <div>
                    <h3><?php esc_html_e('Browsers', 'sfr-analytics'); ?></h3>
                    <?php if (!empty($sfran_browser_breakdown)): ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Browser', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Views', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Percentage', 'sfr-analytics'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $sfran_total_browser_views = array_sum(array_column($sfran_browser_breakdown, 'views'));
                            foreach ($sfran_browser_breakdown as $sfran_browser): 
                                $sfran_percentage = $sfran_total_browser_views > 0 ? round(($sfran_browser->views / $sfran_total_browser_views) * 100, 1) : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html($sfran_browser->browser); ?></strong></td>
                                <td><?php echo number_format($sfran_browser->views); ?></td>
                                <td><?php echo number_format($sfran_browser->visitors); ?></td>
                                <td><?php echo number_format($sfran_percentage, 1); ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p style="padding: 15px; background: #f0f0f1; border-left: 4px solid #2271b1;">
                        <?php esc_html_e('No browser data available yet. Browser information is tracked for new pageviews after the plugin update.', 'sfr-analytics'); ?>
                    </p>
                    <?php endif; ?>
                </div>
                <div>
                    <h3><?php esc_html_e('Operating Systems', 'sfr-analytics'); ?></h3>
                    <?php if (!empty($sfran_os_breakdown)): ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('OS', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Views', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                                <th><?php esc_html_e('Percentage', 'sfr-analytics'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $sfran_total_os_views = array_sum(array_column($sfran_os_breakdown, 'views'));
                            foreach ($sfran_os_breakdown as $sfran_os): 
                                $sfran_percentage = $sfran_total_os_views > 0 ? round(($sfran_os->views / $sfran_total_os_views) * 100, 1) : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html($sfran_os->os); ?></strong></td>
                                <td><?php echo number_format($sfran_os->views); ?></td>
                                <td><?php echo number_format($sfran_os->visitors); ?></td>
                                <td><?php echo number_format($sfran_percentage, 1); ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p style="padding: 15px; background: #f0f0f1; border-left: 4px solid #2271b1;">
                        <?php esc_html_e('No OS data available yet. Operating system information is tracked for new pageviews after the plugin update.', 'sfr-analytics'); ?>
                    </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <div class="sfran-section-wrapper">
        <h2 style="margin-bottom: 10px;">
            <?php esc_html_e('Top Content', 'sfr-analytics'); ?>
            <button type="button" class="sfran-toggle-section button button-small" data-section="top-content-section" style="margin-left: 10px;">
                <span class="sfran-toggle-text"><?php 
                    $sfran_is_hidden = isset($sfran_table_preferences['top-content-section']) && $sfran_table_preferences['top-content-section'] === false;
                    echo $sfran_is_hidden ? esc_html__('Show Section', 'sfr-analytics') : esc_html__('Hide Section', 'sfr-analytics'); 
                ?></span>
            </button>
        </h2>
        <div id="top-content-section" class="sfran-content-section" style="<?php 
            $sfran_is_hidden = isset($sfran_table_preferences['top-content-section']) && $sfran_table_preferences['top-content-section'] === false;
            echo $sfran_is_hidden ? 'display: none;' : ''; 
        ?>">
            <div id="sfran-top-content">
            <?php
            // Get top content - variable is scoped to this included file
            $sfran_top_content = [];
            if (function_exists('sfran_get_top_content')) {
                $sfran_top_content = sfran_get_top_content($start_date, $end_date, 10);
            }
            if (!empty($sfran_top_content)):
            ?>
                <div class="sfran-table-container">
                    <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Post', 'sfr-analytics'); ?></th>
                            <th><?php esc_html_e('Views', 'sfr-analytics'); ?></th>
                            <th><?php esc_html_e('Visitors', 'sfr-analytics'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sfran_top_content as $sfran_post): ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($sfran_post->post_title ?: __('(No Title)', 'sfr-analytics')); ?></strong>
                                    <br>
                                    <a href="<?php echo esc_url(get_permalink($sfran_post->post_id)); ?>" target="_blank">
                                        <?php echo esc_html(get_permalink($sfran_post->post_id)); ?>
                                    </a>
                                </td>
                                <td><?php echo number_format($sfran_post->views); ?></td>
                                <td><?php echo number_format($sfran_post->visitors); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p><?php esc_html_e('No data available for this period.', 'sfr-analytics'); ?></p>
            <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
// Pass chart data and section preferences to JavaScript via wp_add_inline_script
$sfran_chart_data_js = 'var sfranChartData = ' . wp_json_encode( array(
    'timeSeries'      => $sfran_time_series,
    'deviceBreakdown' => $sfran_device_breakdown,
    'trafficSources'  => $sfran_traffic_sources,
    'geographicData'  => $sfran_geographic_data,
) ) . ";\n" . 'var sfranSectionPreferences = ' . wp_json_encode( $sfran_table_preferences ) . ';';

wp_add_inline_script( 'sfran-analytics-admin', $sfran_chart_data_js, 'before' );

// Build fallback/diagnostic script (enqueued after admin.js)
$sfran_hide_label = esc_js( __( 'Hide', 'sfr-analytics' ) );
$sfran_show_label = esc_js( __( 'Show', 'sfr-analytics' ) );

$sfran_after_js = 'setTimeout(function() {'
    . 'if (typeof Chart === "undefined") {'
    . 'var charts = ["sfran-time-series-chart", "sfran-device-chart", "sfran-traffic-chart", "sfran-geographic-chart"];'
    . 'charts.forEach(function(id) {'
    . 'var canvas = document.getElementById(id);'
    . 'if (canvas && canvas.parentElement) {'
    . 'canvas.parentElement.innerHTML = \'<div class="notice notice-error inline" style="padding: 15px;"><p><strong>Chart Error:</strong> Chart.js library failed to load. File should be at: assets/vendor/chart-js/chart.min.js. Check browser Network tab (F12) for 404 errors.</p></div>\';'
    . '}'
    . '});'
    . 'return;'
    . '}'
    . 'if (typeof window.sfranAdminExecuted === "undefined" && typeof sfranChartData !== "undefined") {'
    . 'sfranInitializeChartsDirectly();'
    . '}'
    . '}, 3000);'
    . 'function sfranInitializeChartsDirectly() {'
    . 'if (typeof sfranChartData === "undefined" || typeof Chart === "undefined") { return; }'
    . 'if (sfranChartData.timeSeries && sfranChartData.timeSeries.length > 0) {'
    . 'var ctx = document.getElementById("sfran-time-series-chart");'
    . 'if (ctx) { try {'
    . 'var labels = [], views = [], visitors = [], sessions = [];'
    . 'sfranChartData.timeSeries.forEach(function(d) { labels.push(d.date || ""); views.push(parseInt(d.views) || 0); visitors.push(parseInt(d.visitors) || 0); sessions.push(parseInt(d.sessions) || 0); });'
    . 'new Chart(ctx.getContext("2d"), { type: "line", data: { labels: labels, datasets: ['
    . '{ label: "Views", data: views, borderColor: "rgb(75, 192, 192)", backgroundColor: "rgba(75, 192, 192, 0.2)", tension: 0.1 },'
    . '{ label: "Visitors", data: visitors, borderColor: "rgb(255, 99, 132)", backgroundColor: "rgba(255, 99, 132, 0.2)", tension: 0.1 },'
    . '{ label: "Sessions", data: sessions, borderColor: "rgb(54, 162, 235)", backgroundColor: "rgba(54, 162, 235, 0.2)", tension: 0.1 }'
    . ']}, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: "top" } }, scales: { y: { beginAtZero: true } } } });'
    . '} catch(e) { /* silent */ } }'
    . '}'
    . 'if (sfranChartData.deviceBreakdown && sfranChartData.deviceBreakdown.length > 0) {'
    . 'var deviceCtx = document.getElementById("sfran-device-chart");'
    . 'if (deviceCtx) { try {'
    . 'var deviceLabels = [], deviceValues = [];'
    . 'sfranChartData.deviceBreakdown.forEach(function(d) { deviceLabels.push(d.device_type || "Unknown"); deviceValues.push(parseInt(d.views) || 0); });'
    . 'new Chart(deviceCtx.getContext("2d"), { type: "doughnut", data: { labels: deviceLabels, datasets: [{ data: deviceValues, backgroundColor: ["rgba(54,162,235,0.8)","rgba(255,99,132,0.8)","rgba(255,206,86,0.8)","rgba(75,192,192,0.8)"] }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: "bottom" } } } });'
    . '} catch(e) { /* silent */ } }'
    . '}'
    . 'if (sfranChartData.trafficSources && Object.keys(sfranChartData.trafficSources).length > 0) {'
    . 'var trafficCtx = document.getElementById("sfran-traffic-chart");'
    . 'if (trafficCtx) { try {'
    . 'var trafficLabels = [], trafficVisits = [];'
    . 'Object.keys(sfranChartData.trafficSources).forEach(function(key) { var s = sfranChartData.trafficSources[key]; trafficLabels.push(s.type || key); trafficVisits.push(parseInt(s.visits) || 0); });'
    . 'new Chart(trafficCtx.getContext("2d"), { type: "bar", data: { labels: trafficLabels, datasets: [{ label: "Visits", data: trafficVisits, backgroundColor: "rgba(54,162,235,0.8)" }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } } });'
    . '} catch(e) { /* silent */ } }'
    . '}'
    . 'if (sfranChartData.geographicData && sfranChartData.geographicData.length > 0) {'
    . 'var geoCtx = document.getElementById("sfran-geographic-chart");'
    . 'if (geoCtx) { try {'
    . 'var geoLabels = [], geoViews = [];'
    . 'sfranChartData.geographicData.forEach(function(d) { geoLabels.push(d.country_code || "Unknown"); geoViews.push(parseInt(d.views) || 0); });'
    . 'new Chart(geoCtx.getContext("2d"), { type: "bar", data: { labels: geoLabels, datasets: [{ label: "Views", data: geoViews, backgroundColor: "rgba(75,192,192,0.8)" }] }, options: { responsive: true, maintainAspectRatio: false, indexAxis: "y", plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true } } } });'
    . '} catch(e) { /* silent */ } }'
    . '}'
    . '}'
    . 'document.querySelectorAll(".sfran-campaign-toggle").forEach(function(btn) {'
    . 'btn.addEventListener("click", function() {'
    . 'var target = document.getElementById(this.getAttribute("data-target"));'
    . 'if (target) {'
    . 'if (target.style.display === "none") { target.style.display = "table-row"; this.textContent = "' . $sfran_hide_label . '"; }'
    . 'else { target.style.display = "none"; this.textContent = "' . $sfran_show_label . '"; }'
    . '}'
    . '});'
    . '});';

wp_add_inline_script( 'sfran-analytics-admin', $sfran_after_js, 'after' );
?>
