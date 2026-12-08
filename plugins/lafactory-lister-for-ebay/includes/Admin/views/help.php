<?php
/**
 * Help page: Getting started, FAQ, Troubleshooting.
 * Every sentence goes through the text domain; translations come from the catalogue.
 */
defined('ABSPATH') || exit;

$lflister_help_kses = ['strong' => [], 'a' => ['href' => []], 'code' => []];
$tab = LFLISTER_View_Args::key('tab', 'start');
$valid_tabs = ['start', 'faq', 'troubleshooting'];
if (!in_array($tab, $valid_tabs, true)) $tab = 'start';
?>
<div class="wrap lflister-page lflister-help">
    <h1><?php esc_html_e('Help & documentation', 'lafactory-lister-for-ebay'); ?>
        <small style="font-size:11px;color:#888;font-weight:normal;">v<?php echo esc_html(LFLISTER_VERSION); ?></small>
    </h1>

    <nav class="nav-tab-wrapper" style="margin-top:14px;">
        <?php
        $tabs = [
            'start'           => __('Getting started', 'lafactory-lister-for-ebay'),
            'faq'             => __('FAQ', 'lafactory-lister-for-ebay'),
            'troubleshooting' => __('Troubleshooting', 'lafactory-lister-for-ebay'),
        ];
        foreach ($tabs as $key => $label):
            $url = LFLISTER_View_Args::sign(add_query_arg(['page' => 'lflister-help', 'tab' => $key], admin_url('admin.php')));
            $cls = $key === $tab ? 'nav-tab nav-tab-active' : 'nav-tab';
        ?>
        <a href="<?php echo esc_url($url); ?>" class="<?php echo esc_attr($cls); ?>"><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
    </nav>

    <div class="lflister-help-content" style="background:var(--lflister-surface,#fff);border:1px solid var(--lflister-border,#e0e0e0);border-radius:6px;padding:24px;margin-top:0;max-width:920px;line-height:1.6;font-size:14px;">

<?php if ($tab === 'start'): ?>
        <h2><?php esc_html_e('Getting started', 'lafactory-lister-for-ebay'); ?></h2>
        <ol>
            <li><?php echo wp_kses(sprintf(
                /* translators: %s: URL of the Settings screen. */
                __('<strong>Connect your eBay account</strong> in <a href="%s">Settings > Accounts</a>. The "Connect eBay Account" button opens the eBay sign-in, for a production or a sandbox account.', 'lafactory-lister-for-ebay'),
                esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts'))
            ), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>Import eBay categories</strong> in Tools > Maintenance > Sync Categories & Shipping, for the marketplace you target.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(sprintf(
                /* translators: %s: URL of the Templates screen. */
                __('<strong>Create a template</strong> in <a href="%s">Templates</a>. A template = a listing preset (category, shipping, payment, description).', 'lafactory-lister-for-ebay'),
                esc_url(admin_url('admin.php?page=lflister-templates'))
            ), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>Assign a template to your products</strong> via the WC quick-edit (eBay template select) or via bulk actions.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>Publish</strong> with the "eBay: list selected" bulk action of the WooCommerce product list, or from the Products screen. From then on the cron keeps eBay in step with your stock.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
        </ol>
        <h3><?php esc_html_e('Key concepts', 'lafactory-lister-for-ebay'); ?></h3>
        <ul>
            <li><?php echo wp_kses(__('<strong>Template</strong>: the reusable eBay listing configuration. No products here, only rules.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>Listing</strong>: the live eBay listing created from a WC product + a template.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>Sync</strong>: the automated cron that pushes WC stock to eBay and pulls orders.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
        </ul>

<?php elseif ($tab === 'faq'): ?>
        <h2><?php esc_html_e('Frequently asked questions', 'lafactory-lister-for-ebay'); ?></h2>
        <h3><?php esc_html_e('Why aren\'t my listings publishing?', 'lafactory-lister-for-ebay'); ?></h3>
        <p><?php esc_html_e('Check: (1) eBay account connected with valid token (green badge in Settings > Accounts), (2) valid eBay category in the template, (3) required Item Specifics filled, (4) fulfillment/payment/return policies attached if your account uses Managed Payments. eBay\'s exact refusal is shown when you click Publish.', 'lafactory-lister-for-ebay'); ?></p>
        <h3><?php esc_html_e('WooCommerce and eBay stock are out of sync.', 'lafactory-lister-for-ebay'); ?></h3>
        <p><?php esc_html_e('Run Tools > Diagnostics > Stock Consistency to list the differences, then Tools > Developer > Run Cron Now to push the stock. The Stock change log records every quantity sent to eBay.', 'lafactory-lister-for-ebay'); ?></p>
        <h3><?php esc_html_e('How do I list on multiple marketplaces?', 'lafactory-lister-for-ebay'); ?></h3>
        <p><?php esc_html_e('Create one template per marketplace (US/UK/DE/...) and pick the eBay site in each one. The same product can be assigned to several templates at once.', 'lafactory-lister-for-ebay'); ?></p>
        <h3><?php esc_html_e('How do I import an eBay catalog into WooCommerce?', 'lafactory-lister-for-ebay'); ?></h3>
        <p><?php esc_html_e('Go to Import > Products: fetch your active eBay listings into the queue, then process the queue to create the WooCommerce products.', 'lafactory-lister-for-ebay'); ?></p>

<?php elseif ($tab === 'troubleshooting'): ?>
        <h2><?php esc_html_e('Troubleshooting', 'lafactory-lister-for-ebay'); ?></h2>
        <ul>
            <li><?php echo wp_kses(__('<strong>eBay token expired</strong>: Settings > Accounts > "Refresh now". If the refresh token has expired too, click "Connect eBay Account" to sign in on eBay again.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>A listing refused for its Item Specifics</strong>: fill the specifics the category requires in the template. Tools > Developer > Item Specifics conflicts lists the clashes.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>Sandbox 10007</strong>: an eBay server incident, try again later.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>Cron not firing</strong>: Tools > Developer > PHP environment checks confirms WP-Cron is enabled. Otherwise, set a server-side cron pointing at wp-cron.php.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(sprintf(
                /* translators: %s: URL of the API Log screen. */
                __('<strong>API call log</strong>: <a href="%s">API Log</a> has the full trace (callname, status, ms, error).', 'lafactory-lister-for-ebay'),
                esc_url(admin_url('admin.php?page=lflister-api-log'))
            ), $lflister_help_kses); ?></li>
            <li><?php echo wp_kses(__('<strong>Slow plugin</strong>: Tools > Developer > Optimize log tables, then Clean listing archive (90d) to keep tables small.', 'lafactory-lister-for-ebay'), $lflister_help_kses); ?></li>
        </ul>

<?php endif; ?>

    </div>
</div>
