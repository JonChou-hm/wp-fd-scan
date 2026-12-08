<?php
/*
Plugin Name: Review Widgets for Szallas.hu
Plugin Title: Review Widgets for Szallas.hu Plugin
Plugin URI: https://wordpress.org/plugins/review-widgets-for-szallas-hu/
Description: Szállás.hu review widgets. Show your szallas.hu reviews on your WordPress website to build trust and increase your SEO.
Tags: szallas.hu, hotels, reviews, ratings, recommendations
Author: Trustindex.io <support@trustindex.io>
Author URI: https://www.trustindex.io/
Contributors: trustindex
License: GPLv2 or later
Version: 15.1
Requires at least: 6.2
Requires PHP: 7.2
Text Domain: review-widgets-for-szallas-hu
Domain Path: /languages
Donate link: https://www.trustindex.io/prices/
*/
/*
Copyright 2019 Trustindex Kft (email: support@trustindex.io)
*/
defined( 'ABSPATH' ) or die( 'No script kiddies please!' );
require_once plugin_dir_path(__FILE__) . 'include' . DIRECTORY_SEPARATOR . 'cache-plugin-filters.php';
require_once plugin_dir_path(__FILE__) . 'trustindex-plugin.class.php';
$trustindex_pm_szallashu = new TrustindexPlugin_szallashu("szallashu", __FILE__, "15.1", "Review Widgets for Szallas.hu", "Szállás.hu");
$pluginManager = 'TrustindexPlugin_szallashu';
$pluginManagerInstance = $trustindex_pm_szallashu;
add_action('admin_init', function() { ob_start(); });
register_activation_hook(__FILE__, [ $pluginManagerInstance, 'activate' ]);
register_deactivation_hook(__FILE__, [ $pluginManagerInstance, 'deactivate' ]);
add_action('plugins_loaded', [ $pluginManagerInstance, 'load' ]);
add_action('wp_head', function() use($pluginManagerInstance) {
$url = isset($_SERVER['REQUEST_URI']) ? sanitize_url(wp_unslash($_SERVER['REQUEST_URI'])) : '';
echo '<meta name="ti-site-data" content="'.esc_attr(base64_encode(json_encode([
'r' =>
'1:'.$pluginManagerInstance->getRegistrationCount(1) .
'!7:'.$pluginManagerInstance->getRegistrationCount(7) .
'!30:'.$pluginManagerInstance->getRegistrationCount(30),
'o' => wp_nonce_url(get_site_url() .'?'.http_build_query([
'ti-online-users-'.$pluginManagerInstance->getShortName() => 1,
'p' => esc_html($url),
]), 'ti-online-users-'.$pluginManagerInstance->getShortName()),
]))).'" />';
if (current_user_can('manage_options') && !$pluginManagerInstance->isNoticeDismissed('script-embed')) {
echo '<meta name="ti-notice-script-tag" content="'.esc_attr($pluginManagerInstance->get_shortcode_name()).'" />';
echo '<meta name="ti-notice-dismiss-url" content="'.esc_url($pluginManagerInstance->getNoticeDismissUrl('script-embed')).'" />';
}
});
add_action('init', function() use($pluginManagerInstance) {
$dismissNoticeParam = 'ti-dismiss-notice-'.$pluginManagerInstance->getShortName();
if (isset($_GET[ $dismissNoticeParam ])) {
check_admin_referer($dismissNoticeParam);
if (!current_user_can('manage_options')) {
wp_send_json_error(null, 403);
}
wp_send_json_success($pluginManagerInstance->dismissNotice(sanitize_key(wp_unslash($_GET[ $dismissNoticeParam ]))));
}
if (isset($_GET['ti-online-users-'.$pluginManagerInstance->getShortName()])) {
check_admin_referer('ti-online-users-'.$pluginManagerInstance->getShortName());
$page = isset($_REQUEST['p']) ? sanitize_text_field(wp_unslash($_REQUEST['p'])) : '';
$md5Value = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
$md5Value .= isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
echo esc_html($pluginManagerInstance->getOnlineUsers(md5($md5Value), $page));
exit;
}
});
add_action('wp_insert_site', function($site) use($pluginManagerInstance) {
switch_to_blog($site->blog_id);
$tiReviewsTableName = $pluginManagerInstance->get_tablename('reviews');
$tiViewsTableName = $pluginManagerInstance->get_tablename('views');
include $pluginManagerInstance->get_plugin_dir() . 'include' . DIRECTORY_SEPARATOR . 'schema.php';
foreach (array_keys($ti_db_schema) as $tableName) {
if (!$pluginManagerInstance->is_table_exists($tableName)) {
dbDelta(trim($ti_db_schema[ $tableName ]));
}
}
restore_current_blog();
});
add_action('admin_menu', [ $pluginManagerInstance, 'add_setting_menu' ], 10);
add_filter('plugin_action_links', [ $pluginManagerInstance, 'add_plugin_action_links' ], 10, 2);
add_filter('plugin_row_meta', [ $pluginManagerInstance, 'add_plugin_meta_links' ], 10, 2);
if (!function_exists('register_block_type')) {
add_action('widgets_init', [ $pluginManagerInstance, 'init_widget' ]);
add_action('widgets_init', [ $pluginManagerInstance, 'register_widget' ]);
}
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public file endpoint, see TrustindexAssetProxy::handleRequest()
if (isset($_GET['trustindex-asset']) && !defined('TRUSTINDEX_ASSET_REQUEST_HANDLED')) {
define('TRUSTINDEX_ASSET_REQUEST_HANDLED', true);
add_action('plugins_loaded', [ $pluginManagerInstance->getAssetProxy(), 'handleRequest' ], 1);
}
add_action('init', function() use($pluginManagerInstance) {
wp_register_script('trustindex-loader-js', $pluginManagerInstance->getAssetProxy()->getLoaderUrl(), [], null, [ // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The loader URL must not contain cache-busting query parameters.
'strategy' => is_admin() ? 'defer' : 'async',
'in_footer' => !is_admin(),
]);
});
add_action('init', [ $pluginManagerInstance, 'init_shortcode' ]);
if (!defined('TRUSTINDEX_WIDGET_HTML_WRAPPERS_REMOVED')) {
define('TRUSTINDEX_WIDGET_HTML_WRAPPERS_REMOVED', true);
add_filter('wp_template_enhancement_output_buffer', [$pluginManagerInstance, 'removeWidgetHtmlWrappers']);
add_action('wp_before_include_template', function() use ($pluginManagerInstance) {
if (defined('ELEMENTOR_VERSION') && !did_action('wp_template_enhancement_output_buffer_started')) {
ob_start([$pluginManagerInstance, 'removeWidgetHtmlWrappers']);
}
}, 1001);
}
add_filter('style_loader_tag', function($tag, $handle) use($pluginManagerInstance) {
if (0 !== strpos($handle, 'trustindex-widget-css-') || false !== strpos($handle, ',')) {
return $tag;
}
return $pluginManagerInstance->addOptimizerOptOutAttributes($pluginManagerInstance->preloadWidgetStylesheetTag($tag));
}, 10, 2);
add_filter('script_loader_tag', function($tag, $handle) {
if ('trustindex-loader-js' === $handle) {
$tag = str_replace('<script ', '<script data-ccm-injected="1" ', $tag);
$tag = preg_replace('/ src="'.preg_quote('https://cdn.trustindex.io/loader.js', '/').'(?![?#"])[^"]*"/', ' src="https://cdn.trustindex.io/loader.js"', $tag);
}
return $tag;
}, 10, 2);
add_action('elementor/controls/controls_registered', function($controlsManager) {
require_once(__DIR__ . '/include/elementor-widgets.php');
$controlsManager->register_control('choose', new \Elementor\Control_Choose2());
});
add_action('elementor/widgets/register', function ($widgetsManager) use ($pluginManagerInstance) {
if (method_exists($widgetsManager, 'register')) {
require_once(__DIR__ . '/include/elementor-widgets.php');
$widgetsManager->register(new \Elementor\TrustrindexElementorWidget_Szallashu([], [$pluginManagerInstance]));
}
});
add_action('elementor/widgets/widgets_registered', function ($widgetsManager) use ($pluginManagerInstance) {
if (method_exists($widgetsManager, 'register_widget_type')) {
require_once(__DIR__ . '/include/elementor-widgets.php');
$widgetsManager->register_widget_type(new \Elementor\TrustrindexElementorWidget_Szallashu([], [$pluginManagerInstance]));
}
});
add_action('init', [ $pluginManagerInstance, 'register_tinymce_features' ]);
add_action('wp_ajax_list_trustindex_widgets', [ $pluginManagerInstance, 'list_trustindex_widgets_ajax' ]);
add_action('admin_enqueue_scripts', [ $pluginManagerInstance, 'trustindex_add_scripts' ]);
add_action('rest_api_init', [ $pluginManagerInstance, 'init_restapi' ]);
if (function_exists('wp_register_ability')) {
add_action('wp_abilities_api_categories_init', function() use ($pluginManagerInstance) {
$pluginManagerInstance->getAbilities()->registerCategory();
});
add_action('wp_abilities_api_init', function() use ($pluginManagerInstance) {
$pluginManagerInstance->getAbilities()->registerAbilities();
});
add_filter('elementor/mcp/server/tools', function($tools) use ($pluginManagerInstance) {
return $pluginManagerInstance->getAbilities()->addElementorMcpTools($tools);
});
}
if (class_exists('Woocommerce') && !class_exists('TrustindexCollectorPlugin') && !function_exists('ti_woocommerce_notice')) {
function ti_woocommerce_notice() {
global $pluginManager;
if (!current_user_can($pluginManager::$permissionNeeded)) {
return;
}
$wcNotification = get_option('trustindex-wc-notification', time() - 1);
if ($wcNotification == 'hide' || (int)$wcNotification > time()) {
return;
}
?>
<div class="notice notice-warning trustindex-notification-row is-dismissible" style="margin: 5px 0 15px">
<p><strong><?php
/* translators: 1: plugin url, 2: plugin name */
echo wp_kses_post(sprintf(__('Download our new <a href="%1$s" target="_blank">%2$s</a> plugin and get features for free!', 'review-widgets-for-szallas-hu'), 'https://wordpress.org/plugins/customer-reviews-collector-for-woocommerce/', 'Customer Reviews Collector for WooCommerce'));
?></strong></p>
<ul style="list-style-type: disc; margin-left: 10px; padding-left: 15px">
<li><?php echo esc_html(__('Send unlimited review invitations for free', 'review-widgets-for-szallas-hu')); ?></li>
<li><?php echo esc_html(__('E-mail templates are fully customizable', 'review-widgets-for-szallas-hu')); ?></li>
<li><?php echo esc_html(__('Collect reviews on 100+ review platforms (Google, Facebook, Yelp, etc.)', 'review-widgets-for-szallas-hu')); ?></li>
</ul>
<p>
<a href="<?php echo esc_url(wp_nonce_url(admin_url("admin.php?page=review-widgets-for-szallas-hu/settings.php&wc_notification=open"), 'ti-wc-notification')); ?>" target="_blank" class="ti-close-notification" style="text-decoration: none">
<button class="button button-primary"><?php echo esc_html(__('Download plugin', 'review-widgets-for-szallas-hu')); ?></button>
</a>
<a href="<?php echo esc_url(wp_nonce_url(admin_url("admin.php?page=review-widgets-for-szallas-hu/settings.php&wc_notification=hide"), 'ti-wc-notification')); ?>"target="_blank" class="ti-hide-notification" style="text-decoration: none">
<button class="button button-secondary"><?php echo esc_html(__('Do not remind me again', 'review-widgets-for-szallas-hu')); ?></button>
</a>
</p>
</div>
<?php
}
add_action('admin_notices', 'ti_woocommerce_notice');
}


add_action('wp_ajax_nopriv_'. $pluginManagerInstance->getWebhookAction(), function() use ($pluginManagerInstance) {
// phpcs:ignore WordPress.Security.NonceVerification.Missing
$token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : "";
$downloadToken = get_option($pluginManagerInstance->get_option_name('review-download-token'));
// phpcs:ignore WordPress.Security.NonceVerification.Missing
if (isset($_POST['test']) && '' !== $token && is_string($downloadToken) && hash_equals($downloadToken, $token)) {
echo esc_html($token);
exit;
}
$ourToken = $pluginManagerInstance->get_review_download_token();
try {
if ('' === $token || null === $ourToken || !hash_equals($ourToken, $token)) {
throw new Exception('Token invalid');
}
if (!$pluginManagerInstance->is_noreg_linked() || !$pluginManagerInstance->is_table_exists('reviews')) {
throw new Exception('Platform not connected');
}
$name = 'Unknown source';
// phpcs:ignore WordPress.Security.NonceVerification.Missing
$error = isset($_POST['error']) ? sanitize_text_field(wp_unslash($_POST['error'])) : "";
if ($error) {
update_option($pluginManagerInstance->get_option_name('review-download-inprogress'), 'error', false);
}
else {
// phpcs:ignore WordPress.Security.NonceVerification.Missing
if (isset($_POST['details'])) {
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing
$pluginManagerInstance->save_details($_POST['details']);
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing
$pluginManagerInstance->save_reviews(isset($_POST['reviews']) ? $_POST['reviews'] : []);
}
delete_option($pluginManagerInstance->get_option_name('review-download-inprogress'));
delete_option($pluginManagerInstance->get_option_name('review-manual-download'));
}
update_option($pluginManagerInstance->get_option_name('download-timestamp'), time() + (86400 * 10), false);
$pluginManagerInstance->setNotificationParam('review-download-available', 'do-check', true);
$isConnecting = get_option($pluginManagerInstance->get_option_name('review-download-is-connecting'));
if (!$isConnecting && !$pluginManagerInstance->getNotificationParam('review-download-finished', 'hidden')) {
$pluginManagerInstance->setNotificationParam('review-download-finished', 'active', true);
}
delete_option($pluginManagerInstance->get_option_name('review-download-is-connecting'));
if (!$pluginManagerInstance->getNotificationParam('review-download-available', 'hidden')) {
$pluginManagerInstance->setNotificationParam('review-download-available', 'do-check', true);
$pluginManagerInstance->setNotificationParam('review-download-available', 'active', false);
}
if (!$isConnecting) {
$pluginManagerInstance->sendNotificationEmail('review-download-finished');
}
echo esc_html($ourToken);
}
catch(Exception $e) {
echo wp_kses_post('Error in WP: '. $e->getMessage());
}
exit;
});
add_action('admin_notices', function() use ($pluginManager, $pluginManagerInstance) {
if (!current_user_can($pluginManager::$permissionNeeded)) {
return;
}
$screen = get_current_screen();
$dashboardNotificationOptions = null !== $screen && 'dashboard' === $screen->id ? $pluginManagerInstance->getDashboardNotificationOptions() : [];
foreach ($pluginManagerInstance->getNotificationOptions() as $type => $options) {
if (!$pluginManagerInstance->isNotificationActive($type) || isset($dashboardNotificationOptions[$type])) {
continue;
}
echo '<div class="notice notice-'. esc_attr($options['type']) .' '. ($options['is-closeable'] ? 'is-dismissible' : '') .' trustindex-notification-row '. esc_attr($options['extra-class']).'" data-close-url="'. esc_url(wp_nonce_url(admin_url('admin.php?page='. $pluginManagerInstance->get_plugin_slug() .'/settings.php&notification='. $type .'&action=close'), 'ti-notification')) .'">';
if ($type === 'rate-us') {
echo '<div class="trustindex-star-row">&starf;&starf;&starf;&starf;&starf;</div>';
}
echo '<p>'. wp_kses_post($options['text']) .'<p>';
if ($type === 'rate-us') {
echo '
<a href="'. esc_url(wp_nonce_url(admin_url('admin.php?page='. $pluginManagerInstance->get_plugin_slug() .'/settings.php&notification='. $type .'&action=open'), 'ti-notification')) .'" class="ti-close-notification" target="_blank">
<button class="button ti-button-primary button-primary">'. esc_html(__('Write a review', 'review-widgets-for-szallas-hu')) .'</button>
</a>
<a href="'. esc_url(wp_nonce_url(admin_url('admin.php?page='. $pluginManagerInstance->get_plugin_slug() .'/settings.php&notification='. $type .'&action=later'), 'ti-notification')) .'" class="ti-remind-later">
'. esc_html(__('Maybe later', 'review-widgets-for-szallas-hu')) .'
</a>
<a href="'. esc_url(wp_nonce_url(admin_url('admin.php?page='. $pluginManagerInstance->get_plugin_slug() .'/settings.php&notification='. $type .'&action=hide'), 'ti-notification')) .'" class="ti-hide-notification" style="float: right; margin-top: 14px">
'. esc_html(__('Do not remind me again', 'review-widgets-for-szallas-hu')) .'
</a>
';
}
else {
if ($options['button-text']) {
echo '
<a href="' . esc_url(wp_nonce_url(admin_url('admin.php?page=' . $pluginManagerInstance->get_plugin_slug() . '/settings.php&notification=' . $type . '&action=open'), 'ti-notification')) . '">
<button class="button button-primary">' . esc_html($options['button-text']) . '</button>
</a>';
}
if ($options['remind-later-button']) {
echo '
<a href="'. esc_url(wp_nonce_url(admin_url('admin.php?page='. $pluginManagerInstance->get_plugin_slug() .'/settings.php&notification='. $type .'&action=later'), 'ti-notification')) .'" class="ti-remind-later" style="margin-left: 5px">
'. esc_html(__('Remind me later', 'review-widgets-for-szallas-hu')) .'
</a>';
}
}
echo '
</p>
</div>';
}
});
add_action('wp_dashboard_setup', function() use ($pluginManager, $pluginManagerInstance) {
if (!current_user_can($pluginManager::$permissionNeeded) || [] === $pluginManagerInstance->getDashboardNotificationOptions()) {
return;
}
wp_add_dashboard_widget('trustindex-dashboard-'. $pluginManagerInstance->getShortName(), "Review Widgets for Szallas.hu", function() use ($pluginManagerInstance) {
foreach ($pluginManagerInstance->getDashboardNotificationOptions() as $type => $options) {
echo '<div class="notice notice-'. esc_attr($options['type']) .' inline '. ($options['is-closeable'] ? 'is-dismissible' : '') .' trustindex-notification-row" data-close-url="'. esc_url(wp_nonce_url(admin_url('admin.php?page='. $pluginManagerInstance->get_plugin_slug() .'/settings.php&notification='. $type .'&action=close&dashboard=1'), 'ti-notification')) .'">';
echo '<p>'. wp_kses_post($options['text']) .'</p>';
if ($options['button-text']) {
echo '<p><a href="'. esc_url(wp_nonce_url(admin_url('admin.php?page='. $pluginManagerInstance->get_plugin_slug() .'/settings.php&notification='. $type .'&action=open&dashboard=1'), 'ti-notification')) .'" class="button button-primary">'. esc_html($options['button-text']) .'</a></p>';
}
echo '</div>';
}
});
});
unset($pluginManagerInstance);
?>
