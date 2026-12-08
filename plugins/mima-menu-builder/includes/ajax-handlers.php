<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


// Legacy view/procedural file; suppressed sniffs while refactoring.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.NonceVerification.Recommended

// Helper once (e.g., includes/helpers.php)
if (!function_exists('ezm_feature_enabled')) {
  function ezm_feature_enabled($key){
    $opt = get_option('mimamenu_features', []);
    return !empty($opt[$key]); // default OFF
  }
}

// register only if flag is ON
if (ezm_feature_enabled('addon_groups_reorder')) {
  add_action('wp_ajax_mimamenu_update_addon_group_order', function () {
      if (!mimamenu_user_can_manage_plugin()) wp_send_json_error(['message'=>'Forbidden'], 403);
      check_ajax_referer('mimamenu_admin_actions','mimamenu_nonce');

      global $wpdb;
      $table = $wpdb->prefix . 'mimamenu_addon_groups';
      $order = isset($_POST['order']) && is_array($_POST['order']) ? array_map('intval', $_POST['order']) : [];
      foreach ($order as $i => $id) {
        $wpdb->update($table, ['group_order' => (int)$i], ['id' => (int)$id], ['%d'], ['%d']);
      }
      wp_send_json_success(['updated' => count($order)]);
  });
}
