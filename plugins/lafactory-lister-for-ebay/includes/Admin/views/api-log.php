<?php
/**
 * WPL-07 : API call log viewer.
 * Variables in scope : $list (array), $search (string), $status_filter (string).
 */
defined('ABSPATH') || exit;
$items = $list['items'] ?? [];
$total = (int)($list['total'] ?? 0);
$pages = (int)($list['pages'] ?? 1);
$page  = (int)($list['page'] ?? 1);
?>
<div class="wrap lflister-page lflister-api-log">
    <h1><?php esc_html_e('API call log', 'lafactory-lister-for-ebay'); ?>
        <span class="title-count"><?php echo (int)$total; ?></span>
    </h1>
    <p class="description">
        <?php esc_html_e('Every eBay Trading API call (AddItem, ReviseInventoryStatus, GetOrders, etc.) is recorded here.', 'lafactory-lister-for-ebay'); ?>
    </p>

    <form method="get" style="margin:1em 0;"><?php LFLISTER_View_Args::field(); ?>
        <input type="hidden" name="page" value="lflister-api-log" />
        <select name="status" aria-label="<?php esc_attr_e('Filter API log by status', 'lafactory-lister-for-ebay'); ?>">
            <option value=""><?php esc_html_e('All statuses', 'lafactory-lister-for-ebay'); ?></option>
            <option value="ok" <?php selected($status_filter, 'ok'); ?>><?php esc_html_e('OK', 'lafactory-lister-for-ebay'); ?></option>
            <option value="error" <?php selected($status_filter, 'error'); ?>><?php esc_html_e('Error', 'lafactory-lister-for-ebay'); ?></option>
        </select>
        <input type="search" name="s" aria-label="<?php esc_attr_e('Search API log', 'lafactory-lister-for-ebay'); ?>" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search callname or error…', 'lafactory-lister-for-ebay'); ?>" />
        <button type="submit" class="button"><?php esc_html_e('Filter', 'lafactory-lister-for-ebay'); ?></button>
    </form>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th><?php esc_html_e('When', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Call', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></th>
                <th style="text-align:right;"><?php esc_html_e('ms', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Error / context', 'lafactory-lister-for-ebay'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($items)) : ?>
            <tr><td colspan="5" style="padding:2em;text-align:center;color:#666;">
                <?php esc_html_e('No API call logged yet. Trigger a sync or visit Tools > Test connection.', 'lafactory-lister-for-ebay'); ?>
            </td></tr>
        <?php else : foreach ($items as $r) :
            $color = $r['status'] === 'ok' ? '#0a8a3a' : '#f87171';
        ?>
            <tr>
                <td><?php echo esc_html(wp_date(get_option('date_format') . ' H:i:s', (int)$r['logged_at'])); ?></td>
                <td><code><?php echo esc_html($r['callname']); ?></code></td>
                <td><span style="color:<?php echo esc_attr($color); ?>;font-weight:600;"><?php echo esc_html(strtoupper($r['status'])); ?></span></td>
                <td style="text-align:right;"><?php echo (int)$r['duration_ms']; ?></td>
                <td>
                    <?php echo esc_html(trim($r['error'] . ' ' . $r['context'])); ?>
                    <?php
                    // wpAZ: the raw body, folded away. The last resort when
                    // the formatted pattern is not enough to understand what
                    // happened - which is exactly the "Internal error" case.
                    if (!empty($r['response'])) : ?>
                        <details style="margin-top:4px;">
                            <summary style="cursor:pointer;opacity:.7;font-size:11px;"><?php esc_html_e('Response body', 'lafactory-lister-for-ebay'); ?></summary>
                            <pre style="white-space:pre-wrap;word-break:break-word;margin:4px 0 0;font-size:11px;"><?php echo esc_html($r['response']); ?></pre>
                        </details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>

    <?php if ($pages > 1) : ?>
    <div class="tablenav bottom"><div class="tablenav-pages">
        <?php
        $base = LFLISTER_View_Args::sign(add_query_arg(['page' => 'lflister-api-log', 's' => $search, 'status' => $status_filter], admin_url('admin.php')));
        // A bounded pager: a log of thousands of pages printed every link.
        echo wp_kses_post(paginate_links([
            'base'      => add_query_arg('paged', '%#%', $base),
            'format'    => '',
            'current'   => $page,
            'total'     => $pages,
            'mid_size'  => 2,
        ]));
        ?>
    </div></div>
    <?php endif; ?>
</div>
