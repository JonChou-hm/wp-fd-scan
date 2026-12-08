<?php
/**
 * Performance Page
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get performance data from the admin function
global $wpdb;
$history_table = $wpdb->prefix . 'powarticle_history';
$google_connected = !empty(get_option('powarticle_google_access_token'));

// Get more detailed statistics
$stats_by_month = $wpdb->get_results(
    "SELECT
        DATE_FORMAT(generated_at, '%Y-%m') as month,
        COUNT(*) as count
    FROM $history_table
    WHERE generated_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(generated_at, '%Y-%m')
    ORDER BY month ASC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
);

// Get top performing articles
$top_articles = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM $history_table
         WHERE seo_score > 0
         ORDER BY seo_score DESC
         LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        10
    )
);

// Get performance by keyword
$keyword_performance = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT
            keyword,
            COUNT(*) as article_count,
            AVG(seo_score) as avg_score,
            AVG(word_count) as avg_words
        FROM $history_table
        WHERE keyword != '' AND keyword IS NOT NULL
        GROUP BY keyword
        ORDER BY avg_score DESC
        LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        15
    )
);
?>

<div class="wrap powarticle-performance">
    <h1 class="wp-heading-inline">
        <span style="background:#FA600A;color:#fff;padding:4px 14px;border-radius:8px;font-size:14px;font-weight:700;margin-right:10px;">PowArticle</span>
        <?php esc_html_e('Performance', 'powarticle'); ?>
    </h1>

    <?php if (isset($_GET['google_connected'])): // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Google Search Console connected successfully.', 'powarticle'); ?></p></div>
    <?php elseif (isset($_GET['google_error'])): // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
        <div class="notice notice-error is-dismissible"><p>
            <?php
            /* translators: %s: error message returned by Google */
            echo esc_html(sprintf(__('Google connection failed: %s', 'powarticle'), sanitize_text_field(wp_unslash($_GET['google_error'])))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            ?>
        </p></div>
    <?php endif; ?>

    <!-- Google Search Console -->
    <div id="powarticle-gsc" class="powarticle-gsc-panel" data-connected="<?php echo $google_connected ? '1' : '0'; ?>" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; margin: 30px 0;">
        <h3 style="margin-top: 0;">🔍 <?php esc_html_e('Google Search Console', 'powarticle'); ?></h3>
        <?php if (!$google_connected): ?>
            <p><?php esc_html_e('Connect your Google account to import real search data from Search Console.', 'powarticle'); ?></p>
            <button type="button" id="gsc-connect-btn" class="button button-primary"><?php esc_html_e('Connect Google Search Console', 'powarticle'); ?></button>
            <span id="gsc-status" style="margin-left: 8px;"></span>
        <?php else: ?>
            <p>
                <?php
                /* translators: %s: Google account email address */
                echo esc_html(sprintf(__('Connected as %s', 'powarticle'), get_option('powarticle_google_email', '')));
                ?>
            </p>
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <select id="gsc-property-select" style="min-width: 300px;">
                    <option value=""><?php esc_html_e('Loading properties…', 'powarticle'); ?></option>
                </select>
                <button type="button" id="gsc-fetch-btn" class="button button-primary" disabled><?php esc_html_e('Fetch data (last 28 days)', 'powarticle'); ?></button>
                <span id="gsc-status" style="color: #666;"></span>
                <button type="button" id="gsc-disconnect-btn" class="button-link-delete" style="margin-left: auto;"><?php esc_html_e('Disconnect', 'powarticle'); ?></button>
            </div>
            <div id="gsc-results" style="margin-top: 20px; display: none;">
                <p id="gsc-summary" style="font-weight: bold;"></p>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Query', 'powarticle'); ?></th>
                            <th><?php esc_html_e('Clicks', 'powarticle'); ?></th>
                            <th><?php esc_html_e('Impressions', 'powarticle'); ?></th>
                            <th><?php esc_html_e('CTR', 'powarticle'); ?></th>
                            <th><?php esc_html_e('Position', 'powarticle'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="gsc-keywords"></tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Performance Overview -->
    <div class="powarticle-stats-grid" style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin: 30px 0;">
        <div class="stat-card" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; text-align: center;">
            <div class="stat-number" style="font-size: 36px; font-weight: bold; color: #FA600A;">
                <?php echo esc_html($total_articles); ?>
            </div>
            <div class="stat-label" style="color: #666; margin-top: 5px;"><?php esc_html_e('Total Articles', 'powarticle'); ?></div>
        </div>

        <div class="stat-card" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; text-align: center;">
            <div class="stat-number" style="font-size: 36px; font-weight: bold; color: #3b82f6;">
                <?php echo esc_html($this_month); ?>
            </div>
            <div class="stat-label" style="color: #666; margin-top: 5px;"><?php esc_html_e('This Month', 'powarticle'); ?></div>
        </div>

        <div class="stat-card" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; text-align: center;">
            <div class="stat-number" style="font-size: 36px; font-weight: bold; color: #1DAF61;">
                <?php echo esc_html($this_week); ?>
            </div>
            <div class="stat-label" style="color: #666; margin-top: 5px;"><?php esc_html_e('This Week', 'powarticle'); ?></div>
        </div>

        <div class="stat-card" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; text-align: center;">
            <div class="stat-number" style="font-size: 36px; font-weight: bold; color: #9333ea;">
                <?php
                $avg_daily = $total_articles > 0 ? round($total_articles / max(1, (time() - strtotime('30 days ago')) / (24 * 60 * 60)), 1) : 0;
                echo esc_html($avg_daily);
                ?>
            </div>
            <div class="stat-label" style="color: #666; margin-top: 5px;"><?php esc_html_e('Avg/Day (30d)', 'powarticle'); ?></div>
        </div>
    </div>

    <!-- Charts Container -->
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
        <!-- Monthly Activity Chart -->
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px;">
            <h3 style="margin-top: 0;">📈 <?php esc_html_e('Monthly Activity', 'powarticle'); ?></h3>
            <?php if (!empty($stats_by_month)): ?>
                <div style="height: 300px; display: flex; align-items: end; gap: 10px; padding: 20px;">
                    <?php
                    $max_count = max(array_column($stats_by_month, 'count'));
                    foreach ($stats_by_month as $stat):
                        $height = $max_count > 0 ? ($stat->count / $max_count) * 250 : 0;
                        $date = new DateTime($stat->month . '-01');
                    ?>
                        <div style="display: flex; flex-direction: column; align-items: center; flex: 1;">
                            <div style="
                                background: #FA600A;
                                width: 100%;
                                height: <?php echo esc_attr($height); ?>px;
                                border-radius: 4px 4px 0 0;
                                position: relative;
                                display: flex;
                                align-items: start;
                                justify-content: center;
                                color: white;
                                font-weight: bold;
                                font-size: 12px;
                                padding-top: 5px;
                            ">
                                <?php if ($height > 20): ?>
                                    <?php echo (int) $stat->count; ?>
                                <?php endif; ?>
                            </div>
                            <div style="font-size: 11px; margin-top: 5px; transform: rotate(-45deg); white-space: nowrap;">
                                <?php echo esc_html($date->format('M Y')); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p style="text-align: center; color: #666; padding: 50px;"><?php esc_html_e('No data available yet', 'powarticle'); ?></p>
            <?php endif; ?>
        </div>

        <!-- Top Keywords -->
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px;">
            <h3 style="margin-top: 0;">🎯 <?php esc_html_e('Top Performing Keywords', 'powarticle'); ?></h3>
            <?php if (!empty($keyword_performance)): ?>
                <div style="max-height: 300px; overflow-y: auto;">
                    <?php foreach (array_slice($keyword_performance, 0, 8) as $kw): ?>
                        <div style="display: flex; justify-content: between; align-items: center; padding: 10px 0; border-bottom: 1px solid #eee;">
                            <div style="flex: 1;">
                                <strong><?php echo esc_html($kw->keyword); ?></strong>
                                <div style="font-size: 12px; color: #666;">
                                    <?php
                                    /* translators: %s: number of articles */
                                    echo esc_html(sprintf(_n('%s article', '%s articles', (int) $kw->article_count, 'powarticle'), number_format_i18n((int) $kw->article_count)));
                                    ?> •
                                    <?php
                                    /* translators: %s: average word count */
                                    echo esc_html(sprintf(__('%s words avg', 'powarticle'), number_format_i18n(round($kw->avg_words))));
                                    ?>
                                </div>
                            </div>
                            <div style="font-weight: bold; color: #FA600A;">
                                <?php echo esc_html(round($kw->avg_score)); ?>%
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p style="text-align: center; color: #666; padding: 50px;"><?php esc_html_e('No keyword data available yet', 'powarticle'); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Top Performing Articles -->
    <?php if (!empty($top_articles)): ?>
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px;">
            <h3 style="margin-top: 0;">🏆 <?php esc_html_e('Top Performing Articles', 'powarticle'); ?></h3>
            <div style="overflow-x: auto;">
                <table class="wp-list-table widefat fixed striped" style="min-width: 800px;">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Title', 'powarticle'); ?></th>
                            <th><?php esc_html_e('Keyword', 'powarticle'); ?></th>
                            <th><?php esc_html_e('SEO Score', 'powarticle'); ?></th>
                            <th><?php esc_html_e('Word Count', 'powarticle'); ?></th>
                            <th><?php esc_html_e('Date', 'powarticle'); ?></th>
                            <th><?php esc_html_e('Actions', 'powarticle'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_articles as $article): ?>
                            <?php
                            $article_title = strlen($article->title) > 40 ? substr($article->title, 0, 40) . '...' : $article->title;
                            $score_bg      = $article->seo_score >= 80 ? '#d4edda' : ($article->seo_score >= 60 ? '#fff3cd' : '#f8d7da');
                            $score_color   = $article->seo_score >= 80 ? '#155724' : ($article->seo_score >= 60 ? '#856404' : '#721c24');
                            ?>
                            <tr>
                                <td>
                                    <strong>
                                        <?php if ($article->post_id): ?>
                                            <a href="<?php echo esc_url(get_permalink($article->post_id)); ?>" target="_blank" style="text-decoration: none;">
                                                <?php echo esc_html($article_title); ?>
                                            </a>
                                        <?php else: ?>
                                            <?php echo esc_html($article_title); ?>
                                        <?php endif; ?>
                                    </strong>
                                </td>
                                <td><?php echo esc_html($article->keyword); ?></td>
                                <td>
                                    <span style="
                                        background: <?php echo esc_attr($score_bg); ?>;
                                        color: <?php echo esc_attr($score_color); ?>;
                                        padding: 2px 8px;
                                        border-radius: 3px;
                                        font-weight: bold;
                                    ">
                                        <?php echo esc_html($article->seo_score); ?>%
                                    </span>
                                </td>
                                <td><?php echo esc_html($article->word_count); ?></td>
                                <td>
                                    <?php
                                    /* translators: %s: human-readable time difference (e.g. "2 hours") */
                                    echo esc_html(sprintf(__('%s ago', 'powarticle'), human_time_diff(strtotime($article->generated_at), current_time('timestamp'))));
                                    ?>
                                </td>
                                <td>
                                    <?php if ($article->post_id): ?>
                                        <a href="<?php echo esc_url(get_permalink($article->post_id)); ?>" target="_blank" class="button-link"><?php esc_html_e('View', 'powarticle'); ?></a>
                                        |
                                        <a href="<?php echo esc_url(admin_url('post.php?post=' . absint($article->post_id) . '&action=edit')); ?>" class="button-link"><?php esc_html_e('Edit', 'powarticle'); ?></a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
