<?php
/**
 * Tabs shared by the Subscribers, Fields, Tags and Segments pages.
 *
 * @var string $subscriberGroupTab
 */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

$maildroppaTabs = [
    'subscribers' => [__('Subscribers', 'maildroppa'), admin_url('admin.php?page=maildroppa')],
    'fields'      => [__('Fields', 'maildroppa'), admin_url('admin.php?page=maildroppa-fields')],
    'tags'        => [__('Tags', 'maildroppa'), admin_url('admin.php?page=maildroppa-tags')],
    'segments'    => [__('Segments', 'maildroppa'), admin_url('admin.php?page=maildroppa-segments')],
];
$maildroppaActiveTab = $subscriberGroupTab;
include MAILDROPPA_PLUGIN_DIR . 'templates/partials/admin-tabs.php';
