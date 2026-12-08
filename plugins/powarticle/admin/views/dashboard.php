<?php
/**
 * Dashboard Page
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get statistics
global $wpdb;
$history_table = $wpdb->prefix . 'powarticle_history';

// Total articles
$total_articles = $wpdb->get_var("SELECT COUNT(*) FROM $history_table"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

// Articles this month
$articles_this_month = $wpdb->get_var(
    "SELECT COUNT(*) FROM $history_table
     WHERE MONTH(generated_at) = MONTH(CURRENT_DATE())
     AND YEAR(generated_at) = YEAR(CURRENT_DATE())" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
);

// Average SEO score
$avg_seo_score = $wpdb->get_var("SELECT AVG(seo_score) FROM $history_table WHERE seo_score > 0"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$avg_seo_score = $avg_seo_score ? round($avg_seo_score) : 0;

// Average word count
$avg_word_count = $wpdb->get_var("SELECT AVG(word_count) FROM $history_table WHERE word_count > 0"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$avg_word_count = $avg_word_count ? round($avg_word_count) : 0;

// Recent articles
$recent_articles = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM $history_table
         ORDER BY generated_at DESC
         LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        20
    )
);

// Check connections
$claude_connected = !empty(PowArticle_Admin::get_encrypted_option('powarticle_claude_api_key'));
$google_connected = !empty(get_option('powarticle_google_access_token'));
?>

<div class="wrap powarticle-dashboard">
    <h1 class="wp-heading-inline">
        <span style="background:#FA600A;color:#fff;padding:4px 14px;border-radius:8px;font-size:14px;font-weight:700;margin-right:10px;">PowArticle</span>
        <?php esc_html_e('Dashboard', 'powarticle'); ?>
    </h1>

    <!-- Plan & usage -->
    <?php
    $plan_usage = PowArticle_Plans::usage();
    $usage_bars = array(
        /* translators: 1: articles generated, 2: monthly quota */
        array('label' => __('%1$d / %2$d articles this month', 'powarticle'), 'data' => $plan_usage['articles']),
    );
    if (!empty($plan_usage['ideas'])) {
        /* translators: 1: idea searches used, 2: monthly quota */
        $usage_bars[] = array('label' => __('%1$d / %2$d idea searches this month', 'powarticle'), 'data' => $plan_usage['ideas']);
    }
    ?>
    <div class="powarticle-plan-usage" style="background: white; padding: 15px 20px; border: 1px solid #ddd; border-radius: 8px; margin: 30px 0 0; display: flex; align-items: center; gap: 24px; flex-wrap: wrap;">
        <div>
            <strong><?php esc_html_e('Plan', 'powarticle'); ?> :</strong>
            <span class="powarticle-plan-badge" style="background: <?php echo powarticle_is_pro() ? '#1DAF61' : '#666'; ?>; color: #fff; padding: 2px 10px; border-radius: 10px; font-size: 12px; font-weight: 600;"><?php echo esc_html(PowArticle_Plans::plan_title()); ?></span>
        </div>
        <?php foreach ($usage_bars as $bar):
            $bar_used = $bar['data']['used'];
            $bar_quota = $bar['data']['quota'];
            // Quota 0 = no limit (Free plan, user's own key): show a plain counter.
            if ($bar_quota <= 0): ?>
        <div style="flex: 1; min-width: 200px; font-size: 12px; color: #666;">
            <?php
            /* translators: %d: articles generated this month */
            echo esc_html(sprintf(__('%d articles generated this month', 'powarticle'), $bar_used));
            ?>
        </div>
            <?php continue; endif;
            $bar_pct = min(100, round($bar_used / $bar_quota * 100));
        ?>
        <div style="flex: 1; min-width: 200px;">
            <div style="display: flex; justify-content: space-between; font-size: 12px; color: #666; margin-bottom: 4px;">
                <span><?php
                /* translators: 1: units used, 2: monthly quota */
                echo esc_html(sprintf($bar['label'], $bar_used, $bar_quota));
                ?></span>
                <span><?php echo esc_html($bar_pct); ?>%</span>
            </div>
            <div style="background: #eee; border-radius: 4px; height: 8px; overflow: hidden;">
                <div style="width: <?php echo esc_attr($bar_pct); ?>%; height: 100%; background: <?php echo $bar_pct >= 100 ? '#d63638' : '#FA600A'; ?>;"></div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php if (!powarticle_is_pro()): ?>
            <a href="<?php echo esc_url(PowArticle_Plans::upgrade_url()); ?>" class="button button-primary"><?php esc_html_e('Upgrade to Pro', 'powarticle'); ?></a>
        <?php endif; ?>
    </div>

    <!-- Quick Actions -->
    <div class="powarticle-quick-actions" style="margin: 30px 0;">
        <a href="<?php echo esc_url(admin_url('admin.php?page=powarticle-generator')); ?>"
           class="button button-primary button-hero">
            ✨ <?php esc_html_e('Generate New Article', 'powarticle'); ?>
        </a>
    </div>

    <!-- Statistics Cards -->
    <div class="powarticle-stats-grid" style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px;
         @media (max-width: 1024px) { grid-template-columns: repeat(2, 1fr); }
         @media (max-width: 600px) { grid-template-columns: 1fr; }">
        <div class="stat-card" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; text-align: center;">
            <div class="stat-number" style="font-size: 36px; font-weight: bold; color: #FA600A;">
                <?php echo esc_html($total_articles); ?>
            </div>
            <div class="stat-label" style="color: #666; margin-top: 5px;"><?php esc_html_e('Total Articles', 'powarticle'); ?></div>
        </div>

        <div class="stat-card" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; text-align: center;">
            <div class="stat-number" style="font-size: 36px; font-weight: bold; color: #3b82f6;">
                <?php echo esc_html($articles_this_month); ?>
            </div>
            <div class="stat-label" style="color: #666; margin-top: 5px;"><?php esc_html_e('This Month', 'powarticle'); ?></div>
        </div>

        <div class="stat-card" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; text-align: center;">
            <div class="stat-number" style="font-size: 36px; font-weight: bold; color: #1DAF61;">
                <?php echo esc_html($avg_seo_score); ?>%
            </div>
            <div class="stat-label" style="color: #666; margin-top: 5px;"><?php esc_html_e('Avg SEO Score', 'powarticle'); ?></div>
        </div>

        <div class="stat-card" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; text-align: center;">
            <div class="stat-number" style="font-size: 36px; font-weight: bold; color: #9333ea;">
                <?php echo esc_html($avg_word_count); ?>
            </div>
            <div class="stat-label" style="color: #666; margin-top: 5px;"><?php esc_html_e('Avg Word Count', 'powarticle'); ?></div>
        </div>
    </div>

    <!-- Recent Articles -->
    <div class="powarticle-recent-articles" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; width: 100%;">
        <h2 style="margin-top: 0;">📝 <?php esc_html_e('Recent Articles', 'powarticle'); ?></h2>

        <?php if ($recent_articles): ?>
            <div style="overflow-x: auto;">
            <table class="wp-list-table widefat fixed striped" style="min-width: 800px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Title', 'powarticle'); ?></th>
                        <th><?php esc_html_e('Keyword', 'powarticle'); ?></th>
                        <th><?php esc_html_e('SEO Score', 'powarticle'); ?></th>
                        <th><?php esc_html_e('Word Count', 'powarticle'); ?></th>
                        <th><?php esc_html_e('Status', 'powarticle'); ?></th>
                        <th><?php esc_html_e('Date', 'powarticle'); ?></th>
                        <th><?php esc_html_e('Actions', 'powarticle'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_articles as $article): ?>
                        <?php
                        $article_title = strlen($article->title) > 50 ? substr($article->title, 0, 50) . '...' : $article->title;
                        $score_bg      = $article->seo_score >= 70 ? '#d4edda' : ($article->seo_score >= 50 ? '#fff3cd' : '#f8d7da');
                        $score_color   = $article->seo_score >= 70 ? '#155724' : ($article->seo_score >= 50 ? '#856404' : '#721c24');
                        $status_bg     = $article->status === 'publish' ? '#d4edda' : ($article->status === 'pending' ? '#cce5ff' : '#f8f9fa');
                        $status_color  = $article->status === 'publish' ? '#155724' : ($article->status === 'pending' ? '#004085' : '#495057');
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
                                <?php if ($article->seo_score > 0): ?>
                                    <span style="
                                        background: <?php echo esc_attr($score_bg); ?>;
                                        color: <?php echo esc_attr($score_color); ?>;
                                        padding: 2px 8px;
                                        border-radius: 3px;
                                        font-weight: bold;
                                    ">
                                        <?php echo esc_html($article->seo_score); ?>%
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($article->word_count); ?></td>
                            <td>
                                <span class="status-badge status-<?php echo esc_attr($article->status); ?>" style="
                                    padding: 2px 8px;
                                    border-radius: 3px;
                                    font-size: 12px;
                                    background: <?php echo esc_attr($status_bg); ?>;
                                    color: <?php echo esc_attr($status_color); ?>;
                                ">
                                    <?php echo esc_html(ucfirst($article->status)); ?>
                                </span>
                            </td>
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
        <?php else: ?>
            <div style="text-align: center; padding: 40px 20px; color: #666;">
                <p style="font-size: 18px; margin-bottom: 20px;"><?php esc_html_e('No articles generated yet', 'powarticle'); ?></p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=powarticle-generator')); ?>"
                   class="button button-primary button-large">
                    <?php esc_html_e('Generate Your First Article', 'powarticle'); ?>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Quick Tips -->
    <div class="powarticle-tips" style="background: #f9f9f9; padding: 20px; border-radius: 8px; margin-top: 30px;">
        <h3 style="margin-top: 0;">💡 <?php esc_html_e('Quick Tips', 'powarticle'); ?></h3>
        <ul style="list-style: none; padding: 0;">
            <li style="padding: 5px 0;">✅ <?php esc_html_e('Connect Google Search Console to get keyword insights from your actual search data', 'powarticle'); ?></li>
            <li style="padding: 5px 0;">✅ <?php esc_html_e('Set your preferred article length and tone in Settings', 'powarticle'); ?></li>
            <li style="padding: 5px 0;">✅ <?php esc_html_e('Review SEO scores to improve your content quality', 'powarticle'); ?></li>
        </ul>
    </div>
</div>
