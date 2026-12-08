<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

$funnelnode_datetime = static function (string $gmt): string {
    return (string) wp_date(
        get_option('date_format') . ' ' . get_option('time_format'),
        (int) strtotime($gmt . ' UTC')
    );
};

wp_register_script('funnelnode-leads', false, [], FUNNELNODE_VERSION, true);
wp_enqueue_script('funnelnode-leads');
wp_add_inline_script('funnelnode-leads', <<<'FUNNELNODE_JS'
(function () {
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var boxes = form.querySelectorAll('input[name="submission_ids[]"]');
            if (form.dataset.empty && boxes.length && !form.querySelector('input[name="submission_ids[]"]:checked')) {
                event.preventDefault();
                window.alert(form.dataset.empty);
                return;
            }
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
    document.querySelectorAll('input[data-select-all]').forEach(function (all) {
        all.addEventListener('click', function () {
            all.closest('table').querySelectorAll('input[name="submission_ids[]"]').forEach(function (box) {
                box.checked = all.checked;
            });
            all.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
    var form = document.getElementById('wpfb-bulk-form');
    if (!form) { return; }
    var bar = form.querySelector('.fb-bulkbar');
    var count = form.querySelector('.fb-bulkbar__count');
    function update() {
        var n = form.querySelectorAll('input[name="submission_ids[]"]:checked').length;
        bar.classList.toggle('is-visible', n > 0);
        count.textContent = n;
    }
    form.addEventListener('change', update);
    update();
})();
FUNNELNODE_JS
);

global $wpdb;

$funnelnode_table  = \FunnelNode\Migrations::table(\FunnelNode\Migrations::TABLE_SUBMISSIONS);
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$funnelnode_funnel = absint($_GET['funnel'] ?? 0);
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$funnelnode_detail = absint($_GET['submission'] ?? 0);

function funnelnode_dashboard_lead_hint(string $step_data): string
{
    $data = json_decode($step_data, true);
    if (! is_array($data)) {
        return '';
    }
    $fallback = '';
    foreach ($data as $key => $answers) {
        if (! is_array($answers) || str_starts_with((string) $key, '_')) {
            continue;
        }
        foreach ($answers as $value) {
            if (! is_string($value) || '' === trim($value)) {
                continue;
            }
            if (is_email($value)) {
                return $value;
            }
            if ('' === $fallback && ! is_numeric($value)) {
                $fallback = $value;
            }
        }
    }

    return $fallback;
}

function funnelnode_dashboard_initials(string $hint): string
{
    $hint = trim($hint);
    if ('' === $hint) {
        return '#';
    }
    if (is_email($hint)) {
        $local = (string) strstr($hint, '@', true);
        return strtoupper(mb_substr($local, 0, 2));
    }
    $words = preg_split('/\s+/', $hint) ?: [];
    $initials = '';
    foreach (array_slice($words, 0, 2) as $word) {
        $initials .= mb_substr($word, 0, 1);
    }

    return strtoupper($initials ?: mb_substr($hint, 0, 1));
}

$funnelnode_step_icons = (array) apply_filters('funnelnode_step_icons', [
    'welcome'    => 'ti-home',
    'choice'     => 'ti-list-check',
    'input'      => 'ti-input-check',
    'form'       => 'ti-forms',
    'processing' => 'ti-loader-2',
    'result'     => 'ti-flag-check',
    'link'       => 'ti-external-link',
]);

if ($funnelnode_detail) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $funnelnode_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$funnelnode_table} WHERE id = %d", $funnelnode_detail), ARRAY_A);
    $funnelnode_last_step = '';
    if ($funnelnode_row) {
        $funnelnode_last_step = '' !== (string) ($funnelnode_row['last_seen_step'] ?? '')
            ? (string) $funnelnode_row['last_seen_step']
            : (string) $funnelnode_row['current_step'];
    }
    ?>
    <div class="wrap wpfb-wrap">
        <?php ?>
        <hr class="wp-header-end">
    <div class="wpfb-app">
    <div class="fb-shell">
        <?php
        $funnelnode_rail_active = 'submissions';
        require __DIR__ . '/partials/rail.php';
        ?>
        <div class="fb-page__main">
            <header class="fb-toolbar">
                <span class="fb-page__icon"><i class="ti ti-inbox" aria-hidden="true"></i></span>
                <span class="fb-page__title">
                    <?php
                    /* translators: %d: lead id */
                    printf(esc_html__('Lead #%d', 'funnelnode'), (int) $funnelnode_detail);
                    ?>
                </span>
                <span class="fb-page__spacer"></span>
                <?php if ($funnelnode_row ?? null) : ?>
                    <a
                        class="fb-btn-link"
                        href="<?php echo esc_url(add_query_arg('_wpnonce', wp_create_nonce('wp_rest'), rest_url('funnelnode/v1/submissions/' . (int) $funnelnode_detail . '/export'))); ?>"
                    >
                        <i class="ti ti-file-export" aria-hidden="true"></i><?php esc_html_e('Export', 'funnelnode'); ?>
                    </a>
                    <form
                        method="post"
                        action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                        data-confirm="<?php echo esc_attr__('Delete this lead permanently, including all its data?', 'funnelnode'); ?>"
                        style="margin:0;"
                    >
                        <input type="hidden" name="action" value="funnelnode_delete_submission">
                        <input type="hidden" name="submission_id" value="<?php echo (int) $funnelnode_detail; ?>">
                        <?php wp_nonce_field('funnelnode_delete_submission'); ?>
                        <button type="submit" class="fb-btn-link fb-btn-link--danger">
                            <i class="ti ti-trash" aria-hidden="true"></i><?php esc_html_e('Delete', 'funnelnode'); ?>
                        </button>
                    </form>
                <?php endif; ?>
                <a class="fb-btn-link" href="<?php echo esc_url(remove_query_arg('submission')); ?>">
                    <i class="ti ti-arrow-left" aria-hidden="true"></i><?php esc_html_e('Back to list', 'funnelnode'); ?>
                </a>
            </header>

            <div class="fb-page__body">
            <div class="fb-page__inner">

            <?php if (! $funnelnode_row) : ?>
                <p><?php esc_html_e('Lead not found.', 'funnelnode'); ?></p>
            <?php else : ?>

                <?php
                $funnelnode_service   = \FunnelNode\Plugin::instance()->get(\FunnelNode\Submissions::class);
                $funnelnode_answers   = $funnelnode_service ? $funnelnode_service->answer_rows((int) $funnelnode_row['funnel_id'], (string) $funnelnode_row['step_data']) : [];
                $funnelnode_sections  = $funnelnode_service ? $funnelnode_service->lead_sections((int) $funnelnode_row['funnel_id'], (string) $funnelnode_row['step_data']) : [];
                $funnelnode_hint      = funnelnode_dashboard_lead_hint((string) $funnelnode_row['step_data']);
                $funnelnode_status    = \FunnelNode\Submissions::lead_status($funnelnode_row);

                $funnelnode_graph      = json_decode((string) get_post_meta((int) $funnelnode_row['funnel_id'], \FunnelNode\FunnelCpt::META_GRAPH, true), true);
                $funnelnode_node_types = [];
                foreach ((array) ($funnelnode_graph['nodes'] ?? []) as $funnelnode_node) {
                    if (isset($funnelnode_node['id'], $funnelnode_node['type'])) {
                        $funnelnode_node_types[(string) $funnelnode_node['id']] = (string) $funnelnode_node['type'];
                    }
                }

                $funnelnode_grouped = [];
                foreach ($funnelnode_answers as $funnelnode_answer) {
                    $funnelnode_grouped[$funnelnode_answer['step_id']]['step']   = $funnelnode_answer['step'];
                    $funnelnode_grouped[$funnelnode_answer['step_id']]['rows'][] = $funnelnode_answer;
                }

                $funnelnode_enriched_ids = (int) $funnelnode_row['completed']
                    ? array_map('strval', (array) apply_filters('funnelnode_lead_steps_after_completion', [], $funnelnode_row))
                    : [];

                $funnelnode_main_groups   = [];
                $funnelnode_enrich_groups = [];
                foreach ($funnelnode_grouped as $funnelnode_sid => $funnelnode_group) {
                    if (in_array((string) $funnelnode_sid, $funnelnode_enriched_ids, true)) {
                        $funnelnode_enrich_groups[$funnelnode_sid] = $funnelnode_group;
                    } else {
                        $funnelnode_main_groups[$funnelnode_sid] = $funnelnode_group;
                    }
                }
                ?>

                <div class="fb-lead-card">
                    <span class="fb-avatar"><?php echo esc_html(funnelnode_dashboard_initials($funnelnode_hint)); ?></span>
                    <div class="fb-lead-card__body">
                        <div class="fb-lead-card__id">
                            <span><?php echo esc_html($funnelnode_hint ?: sprintf(/* translators: %d: lead id */ __('Lead #%d', 'funnelnode'), (int) $funnelnode_detail)); ?></span>
                            <span class="fb-pill fb-pill--<?php echo esc_attr($funnelnode_status['tone']); ?>"><?php echo esc_html($funnelnode_status['label']); ?></span>
                        </div>
                        <div class="fb-lead-card__meta">
                            <?php
                            $funnelnode_meta_parts = [
                                get_the_title((int) $funnelnode_row['funnel_id']) ?: ('#' . (int) $funnelnode_row['funnel_id']),
                                $funnelnode_datetime((string) $funnelnode_row['created_at']),
                            ];
                            if (null !== $funnelnode_row['completion_time']) {
                                /* translators: %d: seconds from start to completion */
                                $funnelnode_meta_parts[] = sprintf(__('completed after %d s', 'funnelnode'), (int) $funnelnode_row['completion_time']);
                            }
                            echo esc_html(implode(' · ', $funnelnode_meta_parts));
                            ?>
                        </div>
                    </div>
                </div>

                <div class="fb-detail-cols">
                    <div class="fb-detail-main">

                        <h2 style="margin-top:0;"><?php esc_html_e('Answers', 'funnelnode'); ?></h2>
                        <?php if (! $funnelnode_grouped) : ?>
                            <p class="fb-page__lede"><?php esc_html_e('No answers recorded.', 'funnelnode'); ?></p>
                        <?php else : ?>
                            <?php foreach ($funnelnode_main_groups as $funnelnode_step_id => $funnelnode_group) : ?>
                                <?php $funnelnode_icon = $funnelnode_step_icons[$funnelnode_node_types[$funnelnode_step_id] ?? ''] ?? 'ti-message-circle'; ?>
                                <div class="fb-tl-item">
                                    <span class="fb-tl-icon"><i class="ti <?php echo esc_attr($funnelnode_icon); ?>" aria-hidden="true"></i></span>
                                    <div class="fb-tl-card">
                                        <div class="fb-tl-card__step"><?php echo esc_html($funnelnode_group['step']); ?></div>
                                        <?php foreach ($funnelnode_group['rows'] as $funnelnode_answer) : ?>
                                            <div class="fb-tl-card__row">
                                                <?php if ($funnelnode_answer['label'] !== $funnelnode_answer['step']) : ?>
                                                    <div class="fb-tl-card__label"><?php echo esc_html($funnelnode_answer['label']); ?></div>
                                                <?php endif; ?>
                                                <div class="fb-tl-card__value"><?php echo esc_html($funnelnode_answer['value']); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <?php if ((int) $funnelnode_row['completed']) : ?>
                                <div class="fb-tl-item fb-tl-item--end fb-tl-item--done<?php echo $funnelnode_enrich_groups ? ' fb-tl-item--cont' : ''; ?>">
                                    <span class="fb-tl-icon"><i class="ti ti-flag-check" aria-hidden="true"></i></span>
                                    <span class="fb-tl-end-label"><?php esc_html_e('Completed', 'funnelnode'); ?></span>
                                </div>

                                <?php $funnelnode_enrich_i = 0; ?>
                                <?php foreach ($funnelnode_enrich_groups as $funnelnode_step_id => $funnelnode_group) : ?>
                                    <?php
                                    $funnelnode_enrich_i++;
                                    $funnelnode_icon    = $funnelnode_step_icons[$funnelnode_node_types[$funnelnode_step_id] ?? ''] ?? 'ti-message-circle';
                                    $funnelnode_is_last = count($funnelnode_enrich_groups) === $funnelnode_enrich_i;
                                    ?>
                                    <div class="fb-tl-item fb-tl-item--enriched<?php echo $funnelnode_is_last ? ' fb-tl-item--final' : ''; ?>">
                                        <span class="fb-tl-icon"><i class="ti <?php echo esc_attr($funnelnode_icon); ?>" aria-hidden="true"></i></span>
                                        <div class="fb-tl-card">
                                            <div class="fb-tl-card__step">
                                                <?php echo esc_html($funnelnode_group['step']); ?>
                                                <span class="fb-pill fb-pill--neutral"><?php esc_html_e('Added after completion', 'funnelnode'); ?></span>
                                            </div>
                                            <?php foreach ($funnelnode_group['rows'] as $funnelnode_answer) : ?>
                                                <div class="fb-tl-card__row">
                                                    <?php if ($funnelnode_answer['label'] !== $funnelnode_answer['step']) : ?>
                                                        <div class="fb-tl-card__label"><?php echo esc_html($funnelnode_answer['label']); ?></div>
                                                    <?php endif; ?>
                                                    <div class="fb-tl-card__value"><?php echo esc_html($funnelnode_answer['value']); ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <div class="fb-tl-item fb-tl-item--end fb-tl-item--<?php echo 'partial' === $funnelnode_status['key'] ? 'drop' : esc_attr($funnelnode_status['tone']); ?>">
                                    <span class="fb-tl-icon"><i class="ti <?php echo esc_attr($funnelnode_status['icon']); ?>" aria-hidden="true"></i></span>
                                    <span class="fb-tl-end-label">
                                        <?php
                                        printf(
                                            esc_html($funnelnode_status['marker']),
                                            esc_html(
                                                $funnelnode_service
                                                    ? $funnelnode_service->step_label((int) $funnelnode_row['funnel_id'], $funnelnode_last_step)
                                                    : $funnelnode_last_step
                                            )
                                        );
                                        ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php foreach ($funnelnode_sections as $funnelnode_section) : ?>
                            <h2><?php echo esc_html($funnelnode_section['title']); ?></h2>
                            <div class="fb-calc-tiles">
                                <?php foreach ($funnelnode_section['rows'] as $funnelnode_item) : ?>
                                    <div class="fb-calc-tile">
                                        <div class="fb-calc-tile__label"><?php echo esc_html($funnelnode_item['label']); ?></div>
                                        <div class="fb-calc-tile__value"><?php echo esc_html($funnelnode_item['value']); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>

                        <?php do_action('funnelnode_lead_detail_main', $funnelnode_row); ?>

                    </div>

                    <aside class="fb-detail-side">
                        <div class="fb-kv">
                            <h3 class="fb-kv__title"><?php esc_html_e('Details', 'funnelnode'); ?></h3>

                            <div class="fb-kv__row">
                                <div class="fb-kv__label"><?php esc_html_e('Consent', 'funnelnode'); ?></div>
                                <div class="fb-kv__value">
                                    <?php if ((int) $funnelnode_row['consent_given']) : ?>
                                        ✓
                                        <?php
                                        if ('' !== (string) $funnelnode_row['consent_text']) {
                                            echo ' — &bdquo;' . esc_html((string) $funnelnode_row['consent_text']) . '&ldquo;';
                                        }
                                        if ($funnelnode_row['consent_at']) {
                                            echo '<br>' . esc_html($funnelnode_datetime((string) $funnelnode_row['consent_at'])) . ' (v' . esc_html((string) $funnelnode_row['consent_version']) . ')';
                                        }
                                        ?>
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php do_action('funnelnode_lead_detail_meta', $funnelnode_row); ?>

                            <div class="fb-kv__row">
                                <div class="fb-kv__label"><?php esc_html_e('Referrer', 'funnelnode'); ?></div>
                                <div class="fb-kv__value"><?php echo esc_html((string) $funnelnode_row['referrer'] ?: '—'); ?></div>
                            </div>

                            <div class="fb-kv__row">
                                <div class="fb-kv__label"><?php esc_html_e('Page', 'funnelnode'); ?></div>
                                <div class="fb-kv__value">
                                    <?php $funnelnode_page_url = (string) ($funnelnode_row['page_url'] ?? ''); ?>
                                    <?php if ('' !== $funnelnode_page_url) : ?>
                                        <a href="<?php echo esc_url($funnelnode_page_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($funnelnode_page_url); ?></a>
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="fb-kv__row">
                                <div class="fb-kv__label"><?php esc_html_e('Last step', 'funnelnode'); ?></div>
                                <div class="fb-kv__value">
                                    <?php
                                    echo esc_html(
                                        $funnelnode_service
                                            ? $funnelnode_service->step_label((int) $funnelnode_row['funnel_id'], $funnelnode_last_step)
                                            : $funnelnode_last_step
                                    );
                                    ?>
                                </div>
                            </div>

                            <div class="fb-kv__row">
                                <div class="fb-kv__label"><?php esc_html_e('Started', 'funnelnode'); ?></div>
                                <div class="fb-kv__value"><?php echo esc_html($funnelnode_datetime((string) $funnelnode_row['created_at'])); ?></div>
                            </div>

                            <div class="fb-kv__row">
                                <div class="fb-kv__label"><?php esc_html_e('Last update', 'funnelnode'); ?></div>
                                <div class="fb-kv__value"><?php echo esc_html($funnelnode_datetime((string) $funnelnode_row['updated_at'])); ?></div>
                            </div>

                            <div class="fb-kv__row">
                                <div class="fb-kv__label"><?php esc_html_e('IP address', 'funnelnode'); ?></div>
                                <div class="fb-kv__value"><?php echo esc_html((string) $funnelnode_row['ip_address'] ?: '—'); ?></div>
                            </div>

                            <div class="fb-kv__row">
                                <div class="fb-kv__label"><?php esc_html_e('Session', 'funnelnode'); ?></div>
                                <div class="fb-kv__value"><code><?php echo esc_html((string) $funnelnode_row['session_id']); ?></code></div>
                            </div>
                        </div>
                    </aside>
                </div>

            <?php endif; ?>

            </div>
            </div>
        </div>
    </div>
    </div>
    </div>
    <?php
    return;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$funnelnode_from   = sanitize_text_field(wp_unslash((string) ($_GET['from'] ?? '')));
$funnelnode_from   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $funnelnode_from) ? $funnelnode_from : '';
$funnelnode_to     = sanitize_text_field(wp_unslash((string) ($_GET['to'] ?? '')));
$funnelnode_to     = preg_match('/^\d{4}-\d{2}-\d{2}$/', $funnelnode_to) ? $funnelnode_to : '';
// phpcs:enable

$funnelnode_where = [];
$funnelnode_args  = [];

if ($funnelnode_funnel) {
    $funnelnode_where[] = 'funnel_id = %d';
    $funnelnode_args[]  = $funnelnode_funnel;
}
if ($funnelnode_from) {
    $funnelnode_where[] = 'created_at >= %s';
    $funnelnode_args[]  = get_gmt_from_date($funnelnode_from . ' 00:00:00');
}
if ($funnelnode_to) {
    $funnelnode_where[] = 'created_at <= %s';
    $funnelnode_args[]  = get_gmt_from_date($funnelnode_to . ' 23:59:59');
}
foreach ((array) apply_filters('funnelnode_leads_query_conditions', []) as $funnelnode_condition) {
    $funnelnode_where[] = '(' . (string) $funnelnode_condition[0] . ')';
    array_push($funnelnode_args, ...array_values((array) ($funnelnode_condition[1] ?? [])));
}

$funnelnode_sql_where = $funnelnode_where ? ' WHERE ' . implode(' AND ', $funnelnode_where) : '';

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
$funnelnode_total = $funnelnode_args
    ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$funnelnode_table}{$funnelnode_sql_where}", $funnelnode_args))
    : (int) $wpdb->get_var("SELECT COUNT(*) FROM {$funnelnode_table}{$funnelnode_sql_where}");

$funnelnode_per_page = 25;
$funnelnode_pages    = max(1, (int) ceil($funnelnode_total / $funnelnode_per_page));
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$funnelnode_paged    = min(max(1, absint($_GET['paged'] ?? 1)), $funnelnode_pages);
$funnelnode_offset   = ($funnelnode_paged - 1) * $funnelnode_per_page;

$funnelnode_rows = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM {$funnelnode_table}{$funnelnode_sql_where} ORDER BY id DESC LIMIT %d OFFSET %d",
        array_merge($funnelnode_args, [$funnelnode_per_page, $funnelnode_offset])
    ),
    ARRAY_A
) ?: [];

$funnelnode_sql_done  = $funnelnode_sql_where ? "{$funnelnode_sql_where} AND completed = 1" : ' WHERE completed = 1';
$funnelnode_completed = ($funnelnode_args
    ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$funnelnode_table}{$funnelnode_sql_done}", $funnelnode_args))
    : (int) $wpdb->get_var("SELECT COUNT(*) FROM {$funnelnode_table}{$funnelnode_sql_done}"));
// phpcs:enable

$funnelnode_rate = $funnelnode_total > 0 ? (int) round($funnelnode_completed / $funnelnode_total * 100) : 0;

$funnelnode_filter_active = $funnelnode_funnel || '' !== $funnelnode_from || '' !== $funnelnode_to
    || (bool) apply_filters('funnelnode_leads_filter_active', false);

$funnelnode_funnel_choices = get_posts([
    'post_type'   => \FunnelNode\FunnelCpt::POST_TYPE,
    'post_status' => ['publish', 'draft'],
    'numberposts' => -1,
    'orderby'     => 'title',
    'order'       => 'ASC',
]);
?>
<div class="wrap wpfb-wrap">
    <?php ?>
    <hr class="wp-header-end">
<div class="wpfb-app">
<div class="fb-shell">
    <?php
    $funnelnode_rail_active = 'submissions';
    require __DIR__ . '/partials/rail.php';
    ?>
    <div class="fb-page__main">
        <header class="fb-toolbar">
            <span class="fb-page__icon"><i class="ti ti-inbox" aria-hidden="true"></i></span>
            <span class="fb-page__title"><?php esc_html_e('Leads', 'funnelnode'); ?></span>
            <span class="fb-page__spacer"></span>
        </header>

        <div class="fb-page__body">
        <div class="fb-page__inner">

        <?php do_action('funnelnode_leads_notices'); ?>

        <?php
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $funnelnode_deleted = isset($_GET['deleted']) ? absint($_GET['deleted']) : 0;
        if ($funnelnode_deleted > 0) :
            ?>
            <p class="fb-notice-success">
                <i class="ti ti-circle-check" aria-hidden="true"></i>
                <?php
                if (1 === $funnelnode_deleted) {
                    esc_html_e('Lead deleted — including all its data.', 'funnelnode');
                } else {
                    /* translators: %s: number of deleted submissions */
                    printf(esc_html__('%s leads deleted — including all their data.', 'funnelnode'), (int) $funnelnode_deleted);
                }
                ?>
            </p>
        <?php endif; ?>

        <form method="get" class="fb-filterbar">
            <input type="hidden" name="page" value="<?php echo esc_attr(\FunnelNode\Admin::PAGE_DASHBOARD); ?>">

            <div class="fb-filterbar__field">
                <label for="wpfb-f-funnel"><?php esc_html_e('Funnel', 'funnelnode'); ?></label>
                <select id="wpfb-f-funnel" name="funnel">
                    <option value=""><?php esc_html_e('All funnels', 'funnelnode'); ?></option>
                    <?php foreach ($funnelnode_funnel_choices as $funnelnode_choice) : ?>
                        <option value="<?php echo (int) $funnelnode_choice->ID; ?>" <?php selected($funnelnode_funnel, $funnelnode_choice->ID); ?>>
                            <?php echo esc_html($funnelnode_choice->post_title ?: ('#' . $funnelnode_choice->ID)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php do_action('funnelnode_leads_filter_status'); ?>

            <div class="fb-filterbar__field">
                <label for="wpfb-f-from"><?php esc_html_e('From', 'funnelnode'); ?></label>
                <input id="wpfb-f-from" type="date" name="from" value="<?php echo esc_attr($funnelnode_from); ?>">
            </div>

            <div class="fb-filterbar__field">
                <label for="wpfb-f-to"><?php esc_html_e('To', 'funnelnode'); ?></label>
                <input id="wpfb-f-to" type="date" name="to" value="<?php echo esc_attr($funnelnode_to); ?>">
            </div>

            <?php do_action('funnelnode_leads_filter_fields'); ?>

            <div class="fb-filterbar__actions">
                <button type="submit" class="fb-btn-link fb-btn-link--primary">
                    <i class="ti ti-filter" aria-hidden="true"></i><?php esc_html_e('Filter', 'funnelnode'); ?>
                </button>
                <?php if ($funnelnode_filter_active) : ?>
                    <a class="fb-btn-link" href="<?php echo esc_url(admin_url('admin.php?page=' . \FunnelNode\Admin::PAGE_DASHBOARD)); ?>">
                        <i class="ti ti-filter-off" aria-hidden="true"></i><?php esc_html_e('Reset', 'funnelnode'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <div class="fb-stats">
            <div class="fb-stat">
                <div class="fb-stat__label"><?php esc_html_e('Participants', 'funnelnode'); ?></div>
                <div class="fb-stat__value"><?php echo (int) $funnelnode_total; ?></div>
            </div>
            <div class="fb-stat">
                <div class="fb-stat__label"><?php esc_html_e('Completed', 'funnelnode'); ?></div>
                <div class="fb-stat__value"><?php echo (int) $funnelnode_completed; ?></div>
            </div>
            <div class="fb-stat">
                <div class="fb-stat__label"><?php esc_html_e('Completion rate', 'funnelnode'); ?></div>
                <div class="fb-stat__value"><?php echo (int) $funnelnode_rate; ?>&nbsp;%</div>
            </div>
        </div>

        <?php if (! $funnelnode_rows) : ?>
            <p class="fb-funnel-cards__empty">
                <?php
                echo esc_html(
                    $funnelnode_filter_active
                        ? __('No leads match the current filters.', 'funnelnode')
                        : __('No leads yet. They appear here as soon as a published funnel is used.', 'funnelnode')
                );
                ?>
            </p>
        <?php else : ?>
            <form
                id="wpfb-bulk-form"
                method="post"
                action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                data-empty="<?php echo esc_attr__('Please select at least one lead.', 'funnelnode'); ?>"
                data-confirm="<?php echo esc_attr__('Delete the selected leads permanently, including all their data?', 'funnelnode'); ?>"
            >
                <input type="hidden" name="action" value="funnelnode_bulk_delete_submissions">
                <?php wp_nonce_field('funnelnode_bulk_delete_submissions'); ?>

                <!-- Contextual: hidden until at least one row is selected. -->
                <div class="fb-bulkbar">
                    <button type="submit" class="fb-btn-link fb-btn-link--danger">
                        <i class="ti ti-trash" aria-hidden="true"></i><?php esc_html_e('Delete selected', 'funnelnode'); ?>
                        (<span class="fb-bulkbar__count">0</span>)
                    </button>
                </div>

            <div class="fb-page__card">
                <table class="fb-table">
                    <thead>
                        <tr>
                            <th class="fb-table__check">
                                <input
                                    type="checkbox"
                                    aria-label="<?php esc_attr_e('Select all', 'funnelnode'); ?>"
                                    data-select-all
                                >
                            </th>
                            <th><?php esc_html_e('Lead', 'funnelnode'); ?></th>
                            <th><?php esc_html_e('Status', 'funnelnode'); ?></th>
                            <th><?php esc_html_e('Consent', 'funnelnode'); ?></th>
                            <th><?php esc_html_e('Date', 'funnelnode'); ?></th>
                            <?php do_action('funnelnode_leads_head_cells'); ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($funnelnode_rows as $funnelnode_row) : ?>
                            <?php $funnelnode_detail_url = esc_url(add_query_arg('submission', (int) $funnelnode_row['id'])); ?>
                            <tr>
                                <td class="fb-table__check">
                                    <input
                                        type="checkbox"
                                        name="submission_ids[]"
                                        value="<?php echo (int) $funnelnode_row['id']; ?>"
                                        aria-label="<?php esc_attr_e('Select', 'funnelnode'); ?>"
                                    >
                                </td>
                                <td>
                                    <a class="fb-rowlink" href="<?php echo $funnelnode_detail_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
                                        <strong><?php echo esc_html(funnelnode_dashboard_lead_hint((string) $funnelnode_row['step_data']) ?: __('View details', 'funnelnode')); ?></strong>
                                    </a>
                                    <div class="fb-cell-sub">
                                        <a href="<?php echo esc_url(add_query_arg('funnel', (int) $funnelnode_row['funnel_id'])); ?>">
                                            <?php echo esc_html(get_the_title((int) $funnelnode_row['funnel_id']) ?: ('#' . (int) $funnelnode_row['funnel_id'])); ?>
                                        </a>
                                    </div>
                                </td>
                                <td>
                                    <a class="fb-rowlink" href="<?php echo $funnelnode_detail_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
                                        <?php $funnelnode_status = \FunnelNode\Submissions::lead_status($funnelnode_row); ?>
                                        <span class="fb-pill fb-pill--<?php echo esc_attr($funnelnode_status['tone']); ?>"><?php echo esc_html($funnelnode_status['label']); ?></span>
                                    </a>
                                </td>
                                <td>
                                    <a class="fb-rowlink" href="<?php echo $funnelnode_detail_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
                                        <?php echo (int) $funnelnode_row['consent_given'] ? '✓' : '—'; ?>
                                    </a>
                                </td>
                                <td>
                                    <a class="fb-rowlink" href="<?php echo $funnelnode_detail_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
                                        <?php echo esc_html($funnelnode_datetime((string) $funnelnode_row['created_at'])); ?>
                                    </a>
                                </td>
                                <?php do_action('funnelnode_leads_row_cells', $funnelnode_row, $funnelnode_detail_url); ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            </form>

            <?php if ($funnelnode_pages > 1) : ?>
                <nav class="fb-pagination" aria-label="<?php esc_attr_e('Pagination', 'funnelnode'); ?>">
                    <span class="fb-pagination__info">
                        <?php
                        printf(
                            /* translators: 1: first row number on this page, 2: last row number, 3: total rows */
                            esc_html__('%1$s–%2$s of %3$s', 'funnelnode'),
                            (int) ($funnelnode_offset + 1),
                            (int) min($funnelnode_offset + $funnelnode_per_page, $funnelnode_total),
                            (int) $funnelnode_total
                        );
                        ?>
                    </span>
                    <span class="fb-pagination__controls">
                        <?php if ($funnelnode_paged > 1) : ?>
                            <a class="fb-btn-link" href="<?php echo esc_url(add_query_arg('paged', $funnelnode_paged - 1)); ?>">
                                <i class="ti ti-chevron-left" aria-hidden="true"></i><?php esc_html_e('Previous', 'funnelnode'); ?>
                            </a>
                        <?php endif; ?>
                        <span class="fb-pagination__page">
                            <?php
                            printf(
                                /* translators: 1: current page, 2: total pages */
                                esc_html__('Page %1$s of %2$s', 'funnelnode'),
                                (int) $funnelnode_paged,
                                (int) $funnelnode_pages
                            );
                            ?>
                        </span>
                        <?php if ($funnelnode_paged < $funnelnode_pages) : ?>
                            <a class="fb-btn-link" href="<?php echo esc_url(add_query_arg('paged', $funnelnode_paged + 1)); ?>">
                                <?php esc_html_e('Next', 'funnelnode'); ?><i class="ti ti-chevron-right" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    </span>
                </nav>
            <?php endif; ?>

        <?php endif; ?>

        </div>
        </div>
    </div>
</div>
</div>
</div>
