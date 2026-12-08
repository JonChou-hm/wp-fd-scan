<?php
/**
 * Sites page.
 *
 * Lists every eBay marketplace this plugin knows about. Distinct from the
 * accounts settings : Sites shows the marketplace catalog, Accounts shows
 * the connected OAuth tokens.
 *
 * lflister_sites only has site_id + site varchar(64), and the accounts table only
 * has account_id/seller_id/label/is_default: the view reads those columns.
 *
 * Args injected by LFLISTER_Admin::page_sites() :
 *   $sites           (array) - lflister_sites rows : {site_id, site}.
 *   $accounts        (array) - {account_id, seller_id, label, is_default}.
 *   $default_site_id (int)   - from get_option('lflister_site_id', 0).
 */

defined('ABSPATH') || exit;
?>
<div class="wrap lflister-admin">
    <h1>
        <?php esc_html_e('eBay Sites', 'lafactory-lister-for-ebay'); ?>
        <span class="lflister-v2-version-badge">v<?php echo esc_html(LFLISTER_VERSION); ?></span>
    </h1>
    <p style="max-width:780px;color:#555;">
        <?php esc_html_e('All eBay marketplaces this plugin knows about. The current default site (used by accounts that don\'t override it) is highlighted.', 'lafactory-lister-for-ebay'); ?>
    </p>

    <?php if (empty($sites)): ?>
        <p style="padding:18px;color:#888;text-align:center;"><?php esc_html_e('No eBay sites seeded yet. Visit Settings to bootstrap.', 'lafactory-lister-for-ebay'); ?></p>
    <?php else: ?>
        <table class="widefat striped" style="margin-top:12px;">
            <thead>
                <tr>
                    <th style="width:80px;"><?php esc_html_e('Site ID', 'lafactory-lister-for-ebay'); ?></th>
                    <th><?php esc_html_e('Marketplace', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:120px;"><?php esc_html_e('Default', 'lafactory-lister-for-ebay'); ?></th>
                    <th><?php esc_html_e('Connected accounts', 'lafactory-lister-for-ebay'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sites as $site):
                    $sid = (int)$site['site_id'];
                    $is_default_site = ($sid === (int)$default_site_id);
                ?>
                    <tr<?php echo $is_default_site ? ' style="background:rgba(34,197,94,.12);"' : ''; ?>>
                        <td><code><?php echo (int)$sid; ?></code></td>
                        <td><strong><?php echo esc_html((string)($site['site'] ?? '')); ?></strong></td>
                        <td>
                            <?php if ($is_default_site): ?>
                                <span style="display:inline-block;padding:2px 8px;border-radius:10px;background:#0a8a3a;color:#fff;font-size:11px;">
                                    <?php esc_html_e('DEFAULT', 'lafactory-lister-for-ebay'); ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($is_default_site && !empty($accounts)): ?>
                                <?php foreach ($accounts as $acc):
                                    $is_default_acc = (($acc['is_default'] ?? 'N') === 'Y');
                                ?>
                                    <span style="display:inline-block;padding:2px 8px;margin:1px;border-radius:10px;background:<?php echo $is_default_acc ? '#c8e6c9' : '#eee'; ?>;color:<?php echo $is_default_acc ? '#14532d' : '#334155'; ?>;font-size:11px;">
                                        <?php echo esc_html(($acc['label'] ?: $acc['seller_id']) ?: ('#' . (int)$acc['account_id'])); ?>
                                        <?php if ($is_default_acc): ?><small><?php esc_html_e('(default)', 'lafactory-lister-for-ebay'); ?></small><?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <em style="color:#888;font-size:12px;"><?php esc_html_e('-', 'lafactory-lister-for-ebay'); ?></em>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <p style="margin-top:12px;color:#666;font-size:12px;">
            <?php
            $settings_url = admin_url('admin.php?page=lflister-settings&tab=accounts');
            echo sprintf(
                wp_kses(
                    /* translators: %s: Settings URL */
                    __('To switch the default marketplace go to <a href="%s">Settings > Accounts</a>.', 'lafactory-lister-for-ebay'),
                    ['a' => ['href' => []]]
                ),
                esc_url($settings_url)
            );
            ?>
        </p>
    <?php endif; ?>
</div>
