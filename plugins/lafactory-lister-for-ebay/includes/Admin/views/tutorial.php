<?php
/**
 * Tutorial page.
 *
 * Onboarding-style tutorial covering the first-time setup steps.
 * Distinct from the FAQ-style Help page.
 *
 * The steps below are the FIXED onboarding checklist of this plugin
 * (literal product documentation, not user data), equivalent to a static
 * enum or config, as in most onboarding wizards. The intro line counts them.
 */

defined('ABSPATH') || exit;

$steps = [
    [
        'title'  => __('Connect your eBay account', 'lafactory-lister-for-ebay'),
        'body'   => __('Go to Settings > Accounts and click "Connect eBay Account". eBay asks you to sign in and accept, then sends you back here. Several accounts can be connected.', 'lafactory-lister-for-ebay'),
        'cta'    => __('Open Settings > Accounts', 'lafactory-lister-for-ebay'),
        'url'    => admin_url('admin.php?page=lflister-settings&tab=accounts'),
    ],
    [
        'title'  => __('Create a template', 'lafactory-lister-for-ebay'),
        'body'   => __('Templates bundle pricing rules, shipping, return policy, item specifics, condition and listing options. Each listing comes from one product and one template.', 'lafactory-lister-for-ebay'),
        'cta'    => __('Open Templates', 'lafactory-lister-for-ebay'),
        'url'    => admin_url('admin.php?page=lflister-templates'),
    ],
    [
        'title'  => __('Map WC categories to eBay categories', 'lafactory-lister-for-ebay'),
        'body'   => __('Pick an eBay category in each template. The Category map lists every WooCommerce category with its eBay category, and Tools exports or imports it as CSV.', 'lafactory-lister-for-ebay'),
        'cta'    => __('Open Category map', 'lafactory-lister-for-ebay'),
        'url'    => admin_url('admin.php?page=lflister-category-map'),
    ],
    [
        'title'  => __('Publish your first product', 'lafactory-lister-for-ebay'),
        'body'   => __('From Products, assign a template to one product then click Publish. Once your listings are online, the Grid Editor changes the price and quantity of many of them at once.', 'lafactory-lister-for-ebay'),
        'cta'    => __('Open Products', 'lafactory-lister-for-ebay'),
        'url'    => admin_url('admin.php?page=lflister-products'),
    ],
    [
        'title'  => __('Verify before going live', 'lafactory-lister-for-ebay'),
        'body'   => __('In Listings, the row menu holds Verify on eBay: eBay checks the listing with VerifyAddItem and returns the estimated fees and the validation errors, without publishing anything or charging a fee.', 'lafactory-lister-for-ebay'),
        'cta'    => __('Open Listings', 'lafactory-lister-for-ebay'),
        'url'    => admin_url('admin.php?page=lflister-listings'),
    ],
];
?>
<div class="wrap lflister-admin">
    <h1>
        <?php esc_html_e('Tutorial - Getting started with LaFactory Lister', 'lafactory-lister-for-ebay'); ?>
        <span class="lflister-v2-version-badge">v<?php echo esc_html(LFLISTER_VERSION); ?></span>
    </h1>
    <p style="max-width:780px;color:#555;">
        <?php
        /* translators: %d: number of setup steps */
        echo esc_html(sprintf(_n('Chronological walkthrough of the %d first-time setup step. For ad-hoc questions, see the Help page.', 'Chronological walkthrough of the %d first-time setup steps. For ad-hoc questions, see the Help page.', count($steps), 'lafactory-lister-for-ebay'), count($steps)));
        ?>
    </p>

    <ol style="list-style:none;padding:0;max-width:880px;">
        <?php foreach (array_values($steps) as $lflister_i => $s): ?>
            <li style="margin:0 0 16px 0;padding:18px 22px;background:#fff;border:1px solid #e0e0e0;border-radius:8px;display:flex;align-items:flex-start;gap:18px;">
                <div style="flex:0 0 44px;height:44px;border-radius:50%;background:#2271b1;color:#fff;font-weight:700;font-size:18px;display:flex;align-items:center;justify-content:center;">
                    <?php echo (int)($lflister_i + 1); ?>
                </div>
                <div style="flex:1;">
                    <h2 style="margin:0 0 8px;font-size:18px;"><?php echo esc_html($s['title']); ?></h2>
                    <p style="margin:0 0 12px;color:#555;line-height:1.5;"><?php echo esc_html($s['body']); ?></p>
                    <a href="<?php echo esc_url($s['url']); ?>" class="button button-primary">
                        <?php echo esc_html($s['cta']); ?> &rarr;
                    </a>
                </div>
            </li>
        <?php endforeach; ?>
    </ol>

    <div style="margin-top:24px;padding:18px;background:#fef9e6;border:1px solid #f0c36d;border-radius:8px;max-width:880px;color:#422006;">
        <strong><?php esc_html_e('Stuck?', 'lafactory-lister-for-ebay'); ?></strong>
        <?php
        $help_url = admin_url('admin.php?page=lflister-help');
        echo ' ' . sprintf(
            wp_kses(
                /* translators: %s: help page URL */
                __('Open the <a href="%s">Help page</a> for the FAQ and troubleshooting.', 'lafactory-lister-for-ebay'),
                ['a' => ['href' => []]]
            ),
            esc_url($help_url)
        );
        ?>
    </div>
</div>
