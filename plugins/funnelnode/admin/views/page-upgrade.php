<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

$funnelnode_upgrade_url = \FunnelNode\Edition::upgrade_url();

$funnelnode_rows = [
    __('Funnel building', 'funnelnode') => [
        [__('Visual canvas with branching by answer option', 'funnelnode'), true, true],
        [__('Unlimited funnels, steps and leads', 'funnelnode'), true, true],
        [__('Templates (English and German)', 'funnelnode'), true, true],
        [__('Calculations with formula editor — price and quote calculators', 'funnelnode'), false, true],
        [__('Conditional paths with rules and conditional fields', 'funnelnode'), false, true],
        [__('Mapping step and A/B tests with winner adoption', 'funnelnode'), false, true],
        [__('Phone field with country picker and file uploads', 'funnelnode'), false, true],
        [__('Videos, trust bar, calendar embed and more result blocks', 'funnelnode'), false, true],
    ],
    __('Leads', 'funnelnode') => [
        [__('Lead inbox in your own database', 'funnelnode'), true, true],
        [__('Email notification for every new lead', 'funnelnode'), true, true],
        [__('Partial leads — keep visitors who drop out', 'funnelnode'), false, true],
        [__('Two-stage funnels (conversion point + enrichment)', 'funnelnode'), false, true],
        [__('UTM / campaign tracking and CSV export', 'funnelnode'), false, true],
        [__('Confirmation email, own email template and built-in SMTP', 'funnelnode'), false, true],
    ],
    __('Marketing & analytics', 'funnelnode') => [
        [__('Views, leads, completion rate and duration', 'funnelnode'), true, true],
        [__('Drop-off per step, answer distribution and A/B evaluation', 'funnelnode'), false, true],
        [__('Webhooks for Zapier, Make, n8n or your CRM', 'funnelnode'), false, true],
        [__('Tracking events for Google Tag Manager, GA4 and Meta Pixel', 'funnelnode'), false, true],
        [__('Cloudflare Turnstile spam protection', 'funnelnode'), false, true],
        [__('Email support', 'funnelnode'), false, true],
    ],
];

?>
<div class="wrap wpfb-wrap">
    <hr class="wp-header-end">
<div class="wpfb-app">
<div class="fb-shell">
    <?php
    $funnelnode_rail_active = '';
    require __DIR__ . '/partials/rail.php';
    ?>
    <div class="fb-page__main">
        <header class="fb-toolbar">
            <span class="fb-page__icon"><i class="ti ti-sparkles" aria-hidden="true"></i></span>
            <span class="fb-page__title"><?php esc_html_e('FunnelNode Pro', 'funnelnode'); ?></span>
            <span class="fb-page__spacer"></span>
            <a class="fb-compare__cta fb-compare__cta--small" href="<?php echo esc_url($funnelnode_upgrade_url); ?>">
                <?php esc_html_e('Upgrade to Pro', 'funnelnode'); ?>
            </a>
        </header>

        <div class="fb-page__body">
        <div class="fb-page__inner">

            <section class="fb-compare__hero">
                <h2><?php esc_html_e('Turn more visitors into customers', 'funnelnode'); ?></h2>
                <p>
                    <?php esc_html_e('FunnelNode Free already gives you everything for solid lead funnels. Pro adds calculators, conditional logic, A/B tests, integrations and deeper analytics — for funnels that earn money.', 'funnelnode'); ?>
                </p>
                <a class="fb-compare__cta" href="<?php echo esc_url($funnelnode_upgrade_url); ?>">
                    <i class="ti ti-sparkles" aria-hidden="true"></i><?php esc_html_e('See plans and pricing', 'funnelnode'); ?>
                </a>
                <p class="fb-compare__note">
                    <?php esc_html_e('Try Pro free for 7 days — no payment method needed. Your funnels, leads and settings stay as they are.', 'funnelnode'); ?>
                </p>
            </section>

            <div class="fb-page__card fb-compare">
                <table class="fb-table fb-compare__table">
                    <thead>
                        <tr>
                            <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Feature', 'funnelnode'); ?></span></th>
                            <th scope="col" class="fb-compare__col"><?php esc_html_e('Free', 'funnelnode'); ?></th>
                            <th scope="col" class="fb-compare__col fb-compare__col--pro"><?php esc_html_e('Pro', 'funnelnode'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($funnelnode_rows as $funnelnode_group => $funnelnode_items) : ?>
                            <tr class="fb-compare__group"><th colspan="3" scope="colgroup"><?php echo esc_html($funnelnode_group); ?></th></tr>
                            <?php foreach ($funnelnode_items as [$funnelnode_label, $funnelnode_free, $funnelnode_pro]) : ?>
                                <tr>
                                    <th scope="row"><?php echo esc_html($funnelnode_label); ?></th>
                                    <td class="fb-compare__col">
                                        <?php if ($funnelnode_free) : ?>
                                            <i class="ti ti-circle-check fb-compare__yes" aria-hidden="true"></i><span class="screen-reader-text"><?php esc_html_e('Included', 'funnelnode'); ?></span>
                                        <?php else : ?>
                                            <i class="ti ti-minus fb-compare__no" aria-hidden="true"></i><span class="screen-reader-text"><?php esc_html_e('Not included', 'funnelnode'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fb-compare__col fb-compare__col--pro">
                                        <?php if ($funnelnode_pro) : ?>
                                            <i class="ti ti-circle-check fb-compare__yes" aria-hidden="true"></i><span class="screen-reader-text"><?php esc_html_e('Included', 'funnelnode'); ?></span>
                                        <?php else : ?>
                                            <i class="ti ti-minus fb-compare__no" aria-hidden="true"></i><span class="screen-reader-text"><?php esc_html_e('Not included', 'funnelnode'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p class="fb-compare__foot">
                <a class="fb-compare__cta" href="<?php echo esc_url($funnelnode_upgrade_url); ?>">
                    <?php esc_html_e('Upgrade to Pro', 'funnelnode'); ?>
                </a>
            </p>

        </div>
        </div>
    </div>
</div>
</div>
</div>
