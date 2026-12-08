<?php
if (! defined('ABSPATH')) exit;

class FPFHACD_Results
{

    public static function init() {}

    public static function render()
    {
        if (! current_user_can('manage_options')) return;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filter/display parameters for an admin report view, not a state-changing action, so no nonce is needed here.
        $view      = isset($_GET['view']) ? sanitize_text_field(wp_unslash($_GET['view'])) : 'by_page'; // by_page | by_phrase | individual
        $per_page  = 50;
        $page      = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;
        $phrase_f  = isset($_GET['phrase_filter']) ? sanitize_text_field(wp_unslash($_GET['phrase_filter'])) : '';
        $type_f    = isset($_GET['type_filter']) ? sanitize_text_field(wp_unslash($_GET['type_filter'])) : '';
        $show_src  = ! empty($_GET['show_source']);
        // phpcs:enable
        $summary   = FPFHACD_DB::get_summary();
?>
        <div class="wrap cps-wrap">
            <h1><span class="dashicons dashicons-search"></span> <?php echo esc_html(FPFHACD_PLUGIN_NAME); ?></h1>
            <?php FPFHACD_Tabs::render('results'); ?>

            <div class="cps-summary-bar">
                <div class="cps-stat">
                    <span class="cps-stat-num"><?php echo number_format($summary['total_flags']); ?></span>
                    <span class="cps-stat-lbl">Total Flags</span>
                </div>
                <a class="cps-stat cps-stat-link" href="<?php echo esc_url(admin_url('admin.php?page=fpfhacd-results&view=by_page')); ?>" title="View flagged pages">
                    <span class="cps-stat-num"><?php echo number_format($summary['total_posts']); ?></span>
                    <span class="cps-stat-lbl">Flagged Pages &rarr;</span>
                </a>
                <div class="cps-stat">
                    <span class="cps-stat-num"><?php echo $summary['last_scanned'] ? esc_html(human_time_diff($summary['last_scanned'], time())) . ' ago' : 'Never'; ?></span>
                    <span class="cps-stat-lbl">Last Scan</span>
                </div>
                <div class="cps-stat-action">
                    <button id="cps-results-rescan" class="button button-primary">&#9654; Run Full Scan</button>
                </div>
            </div>

            <div id="cps-progress-wrap" style="display:none;">
                <div id="cps-progress-bar">
                    <div id="cps-progress-fill"></div>
                </div>
                <p id="cps-progress-status"></p>
            </div>

            <!-- Report format sub-tabs -->
            <div class="cps-subtabs">
                <?php
                $formats = array(
                    'by_page'    => 'By Page',
                    'by_phrase'  => 'By Phrase',
                    'individual' => 'Individual Matches',
                );
                foreach ($formats as $key => $label) :
                    $url = add_query_arg(array(
                        'page' => 'fpfhacd-results',
                        'view' => $key,
                        'phrase_filter' => $phrase_f ?: null,
                        'type_filter'   => $type_f ?: null,
                        'show_source'   => $show_src ? 1 : null,
                    ), admin_url('admin.php'));
                ?>
                    <a href="<?php echo esc_url($url); ?>" class="cps-subtab <?php echo $view === $key ? 'active' : ''; ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>

                <div class="cps-subtab-right">
                    <?php if ($view === 'individual') :
                        $toggle_url = add_query_arg(array(
                            'page' => 'fpfhacd-results',
                            'view' => $view,
                            'phrase_filter' => $phrase_f ?: null,
                            'type_filter' => $type_f ?: null,
                            'show_source' => $show_src ? null : 1,
                        ), admin_url('admin.php'));
                    ?>
                        <a href="<?php echo esc_url($toggle_url); ?>" class="cps-source-toggle">
                            <?php echo $show_src ? '&#10003; Source column shown' : 'Show source column'; ?>
                        </a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(admin_url('admin-post.php?action=fpfhacd_export_csv&nonce=' . wp_create_nonce('fpfhacd_export'))); ?>" class="button button-small">&#11015; Export CSV</a>
                </div>
            </div>

            <!-- Filters -->
            <form method="get" class="cps-filter-form">
                <input type="hidden" name="page" value="fpfhacd-results">
                <input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
                <?php if ($show_src) : ?><input type="hidden" name="show_source" value="1"><?php endif; ?>
                <input type="text" name="phrase_filter" placeholder="Filter by phrase&hellip;" value="<?php echo esc_attr($phrase_f); ?>">
                <input type="text" name="type_filter" placeholder="Filter by post type&hellip;" value="<?php echo esc_attr($type_f); ?>">
                <button type="submit" class="button">Filter</button>
                <?php if ($phrase_f || $type_f) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=fpfhacd-results&view=' . $view)); ?>" class="button">Clear</a>
                <?php endif; ?>
            </form>

            <?php
            if ($view === 'by_phrase') {
                self::render_by_phrase($phrase_f, $type_f);
            } elseif ($view === 'individual') {
                self::render_individual($page, $per_page, $phrase_f, $type_f, $show_src);
            } else {
                self::render_by_page($page, $per_page, $phrase_f, $type_f);
            }

            FPFHACD_Support::render_box();
            ?>
        </div>
    <?php
    }

    /* ---------- VIEW: BY PAGE ---------- */
    private static function render_by_page($page, $per_page, $phrase_f, $type_f)
    {
        $data  = FPFHACD_DB::get_results_by_page(array(
            'per_page' => $per_page,
            'page' => $page,
            'phrase'   => $phrase_f,
            'post_type' => $type_f,
        ));
        $rows  = $data['rows'];
        $total = $data['total'];

        if (empty($rows)) {
            self::empty_state($phrase_f || $type_f);
            return;
        }

        echo '<p class="cps-result-count">' . number_format($total) . ' page(s) with artifacts &mdash; one row each, all phrases combined.</p>';
    ?>
        <table class="wp-list-table widefat striped cps-results-table">
            <thead>
                <tr>
                    <th>Page / Post</th>
                    <th class="col-url">URL</th>
                    <th class="col-type">Type</th>
                    <th class="col-phrases">Phrases Found</th>
                    <th class="col-count">Total Matches</th>
                    <th class="col-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) :
                    $edit_url = get_edit_post_link($row->post_id);
                    $view_url = $row->post_url ?: get_permalink($row->post_id);
                    $phrases  = explode('||', $row->phrases);
                ?>

                    <tr data-post-id="<?php echo (int) $row->post_id; ?>">
                        <td><strong><?php echo esc_html($row->post_title); ?></strong></td>
                        <td class="col-url"><a href="<?php echo esc_url($view_url); ?>" target="_blank" class="cps-url"><?php echo esc_html(str_replace(array('https://', 'http://'), '', $view_url)); ?></a></td>
                        <td class="col-type"><span class="cps-badge cps-badge-blue"><?php echo esc_html($row->post_type); ?></span></td>
                        <td class="col-phrases">
                            <div class="cps-phrases-scroll">
                                <?php foreach ($phrases as $p) : $sev = self::severity_class($p); ?>
                                    <code class="cps-phrase cps-phrase-<?php echo esc_attr($sev); ?> cps-copy" data-copy="<?php echo esc_attr($p); ?>" title="Click to copy"><?php echo esc_html($p); ?></code>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td class="col-count"><strong><?php echo (int) $row->total_matches; ?></strong></td>
                        <td class="col-actions">
                            <?php if ($edit_url) : ?><a href="<?php echo esc_url($edit_url); ?>" class="button button-small" target="_blank">Edit</a><?php endif; ?>
                            <button class="button button-small cps-rescan-btn" data-post-id="<?php echo (int) $row->post_id; ?>">Rescan</button>
                            <button type="button" class="button button-small" onclick="this.closest('tr').style.display='none';">Hide</button>
                        </td>
                        
                    </tr>

                <?php endforeach; ?>
            </tbody>
        </table>
    <?php
        self::pagination($total, $per_page, $page, 'by_page', $phrase_f, $type_f);
    }

    /* ---------- VIEW: BY PHRASE ---------- */
    private static function render_by_phrase($phrase_f, $type_f)
    {
        $data  = FPFHACD_DB::get_results_by_phrase(array(
            'per_page' => 200,
            'page' => 1,
            'phrase'   => $phrase_f,
            'post_type' => $type_f,
        ));
        $rows  = $data['rows'];

        if (empty($rows)) {
            self::empty_state($phrase_f || $type_f);
            return;
        }

        echo '<p class="cps-result-count">' . number_format($data['total']) . ' distinct phrase(s) found across the site.</p>';
    ?>
        <table class="wp-list-table widefat striped cps-results-table">
            <thead>
                <tr>
                    <th class="col-phrase">Phrase</th>
                    <th class="col-count">Pages Affected</th>
                    <th class="col-count">Total Matches</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) :
                    $sev = self::severity_class($row->phrase);
                    $drill = add_query_arg(array(
                        'page' => 'fpfhacd-results',
                        'view' => 'by_page',
                        'phrase_filter' => $row->phrase,
                    ), admin_url('admin.php'));
                ?>
                    <tr>
                        <td><code class="cps-phrase cps-phrase-<?php echo esc_attr($sev); ?> cps-copy" data-copy="<?php echo esc_attr($row->phrase); ?>" title="Click to copy"><?php echo esc_html($row->phrase); ?></code></td>
                        <td class="col-count"><strong><?php echo (int) $row->page_count; ?></strong></td>
                        <td class="col-count"><?php echo (int) $row->total_matches; ?></td>
                        <td><a href="<?php echo esc_url($drill); ?>" class="button button-small">View pages &rarr;</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php
    }

    /* ---------- VIEW: INDIVIDUAL MATCHES ---------- */
    private static function render_individual($page, $per_page, $phrase_f, $type_f, $show_src)
    {
        $data  = FPFHACD_DB::get_results(array(
            'per_page' => $per_page,
            'page' => $page,
            'phrase'   => $phrase_f,
            'post_type' => $type_f,
        ));
        $rows  = $data['rows'];
        $total = $data['total'];

        if (empty($rows)) {
            self::empty_state($phrase_f || $type_f);
            return;
        }

        echo '<p class="cps-result-count">' . number_format($total) . ' individual match(es) &mdash; one row per phrase occurrence.</p>';
    ?>
        <table class="wp-list-table widefat striped cps-results-table">
            <thead>
                <tr>
                    <th>Page / Post</th>
                    <th class="col-url">URL</th>
                    <th class="col-type">Type</th>
                    <th class="col-status">Status</th>
                    <th class="col-phrase">Phrase</th>
                    <th class="col-count">Matches</th>
                    <?php if ($show_src) : ?><th class="col-source">Source</th><?php endif; ?>
                    <th class="col-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) :
                    $edit_url = get_edit_post_link($row->post_id);
                    $view_url = $row->post_url ?: get_permalink($row->post_id);
                    $severity = self::severity_class($row->phrase);
                ?>
                    <tr class="cps-row-<?php echo esc_attr($severity); ?>" data-post-id="<?php echo (int) $row->post_id; ?>">
                        <td><strong><?php echo esc_html($row->post_title); ?></strong></td>
                        <td class="col-url"><a href="<?php echo esc_url($view_url); ?>" target="_blank" class="cps-url"><?php echo esc_html(str_replace(array('https://', 'http://'), '', $view_url)); ?></a></td>
                        <td class="col-type"><span class="cps-badge cps-badge-blue"><?php echo esc_html($row->post_type); ?></span></td>
                        <td class="col-status"><span class="cps-badge cps-badge-<?php echo $row->post_status === 'publish' ? 'green' : 'grey'; ?>"><?php echo esc_html($row->post_status); ?></span></td>
                        <td class="col-phrase"><code class="cps-phrase cps-phrase-<?php echo esc_attr($severity); ?> cps-copy" data-copy="<?php echo esc_attr($row->phrase); ?>" title="Click to copy"><?php echo esc_html($row->phrase); ?></code></td>
                        <td class="col-count"><strong><?php echo (int) $row->match_count; ?></strong></td>
                        <?php if ($show_src) : ?><td class="col-source"><code class="cps-source"><?php echo esc_html($row->source); ?></code></td><?php endif; ?>
                        <td class="col-actions">
                            <?php if ($edit_url) : ?><a href="<?php echo esc_url($edit_url); ?>" class="button button-small" target="_blank">Edit</a><?php endif; ?>
                            <button class="button button-small cps-rescan-btn" data-post-id="<?php echo (int) $row->post_id; ?>">Rescan</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
<?php
        self::pagination($total, $per_page, $page, 'individual', $phrase_f, $type_f);
    }

    /* ---------- HELPERS ---------- */
    private static function empty_state($filtered)
    {
        echo '<div class="cps-empty"><span class="dashicons dashicons-yes-alt"></span><p>No results found' . ($filtered ? ' for your filters.' : '. Run a scan to begin.') . '</p></div>';
    }

    private static function pagination($total, $per_page, $page, $view, $phrase_f, $type_f)
    {
        $pages = (int) ceil($total / $per_page);
        if ($pages <= 1) return;
        echo '<div class="cps-pagination">';
        for ($i = 1; $i <= $pages; $i++) {
            $url = add_query_arg(array(
                'page' => 'fpfhacd-results',
                'view' => $view,
                'paged' => $i,
                'phrase_filter' => $phrase_f ?: null,
                'type_filter' => $type_f ?: null,
            ), admin_url('admin.php'));
            printf('<a href="%s" class="button %s">%d</a>', esc_url($url), $i === $page ? 'button-primary' : '', absint($i));
        }
        echo '</div>';
    }

    private static function severity_class($phrase)
    {
        $high = array('data-testid', 'data-turn-id', 'data-message-model-slug', 'conversation-turn', 'gpt-4', 'gpt-5', 'text-token-text-primary', 'markdown prose', 'font-claude-response', 'font-claude-message', 'standard-markdown', 'aria-label="Message actions"');
        foreach ($high as $h) {
            if (stripos($phrase, $h) !== false) return 'high';
        }
        return 'med';
    }
}

// CSV export
add_action('admin_post_fpfhacd_export_csv', function () {
    check_admin_referer('fpfhacd_export', 'nonce');
    if (! current_user_can('manage_options')) wp_die();

    $data = FPFHACD_DB::get_results(array('per_page' => 99999));
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="phrase-scan-' . gmdate('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, array('Title', 'URL', 'Post Type', 'Status', 'Phrase', 'Matches', 'Source', 'Scanned At'));
    foreach ($data['rows'] as $row) {
        fputcsv($out, array($row->post_title, $row->post_url, $row->post_type, $row->post_status, $row->phrase, $row->match_count, $row->source, $row->scanned_at));
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing a php://output stream handle for a CSV download response, not a real file on disk; WP_Filesystem has no equivalent for output streams.
    fclose($out);
    exit;
});
