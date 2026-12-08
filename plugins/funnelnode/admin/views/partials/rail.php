<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

$funnelnode_rail_active = $funnelnode_rail_active ?? '';

$funnelnode_rail_items = [
    'funnels'     => [
        'url'   => admin_url('admin.php?page=' . \FunnelNode\Admin::MENU_SLUG),
        'icon'  => 'ti-list-details',
        'label' => __('Funnels', 'funnelnode'),
    ],
    'submissions' => [
        'url'   => admin_url('admin.php?page=' . \FunnelNode\Admin::PAGE_DASHBOARD),
        'icon'  => 'ti-inbox',
        'label' => __('Leads', 'funnelnode'),
    ],
    'settings'    => [
        'url'   => admin_url('admin.php?page=' . \FunnelNode\Admin::PAGE_SETTINGS),
        'icon'  => 'ti-settings',
        'label' => __('Settings', 'funnelnode'),
    ],
];
?>
<aside class="fb-rail">
    <div class="fb-rail__brand">
        <img
            class="fb-rail__logo"
            src="<?php echo esc_url(FUNNELNODE_URL . 'assets/brand/funnelnode-logo.svg'); ?>"
            alt="FunnelNode"
        />
        <?php do_action('funnelnode_rail_brand'); ?>
    </div>

    <?php foreach ($funnelnode_rail_items as $funnelnode_rail_key => $funnelnode_rail_item) : ?>
        <a
            class="fb-rail__item<?php echo $funnelnode_rail_key === $funnelnode_rail_active ? ' is-active' : ''; ?>"
            href="<?php echo esc_url($funnelnode_rail_item['url']); ?>"
        >
            <i class="ti <?php echo esc_attr($funnelnode_rail_item['icon']); ?>" aria-hidden="true"></i><?php echo esc_html($funnelnode_rail_item['label']); ?>
        </a>
    <?php endforeach; ?>

    <span class="fb-rail__spacer"></span>

    <a class="fb-rail__item" href="<?php echo esc_url(\FunnelNode\Admin::docs_url()); ?>" target="_blank" rel="noopener">
        <i class="ti ti-book-2" aria-hidden="true"></i><?php esc_html_e('Help & docs', 'funnelnode'); ?>
        <i class="ti ti-external-link fb-rail__ext" aria-hidden="true"></i>
    </a>

    <div class="fb-rail__version">
        <?php
        /* translators: %s: plugin version number */
        printf(esc_html__('Version %s', 'funnelnode'), esc_html(FUNNELNODE_VERSION));
        ?>
    </div>
</aside>
