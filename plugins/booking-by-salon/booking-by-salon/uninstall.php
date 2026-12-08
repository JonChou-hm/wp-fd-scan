<?php
defined('WP_UNINSTALL_PLUGIN') || exit;

$bbs_wp_cleanup = static function () {
    delete_option('bbs_wp_public_link');
    delete_option('bbs_wp_connection');
    delete_option('bbs_wp_install_seed');
    wp_clear_scheduled_hook('bbs_wp_refresh');
};
if (is_multisite()) {
    $bbs_wp_offset = 0;
    do {
        $bbs_wp_ids = get_sites(['fields'=>'ids', 'number'=>100, 'offset'=>$bbs_wp_offset, 'orderby'=>'id', 'order'=>'ASC']);
        foreach ($bbs_wp_ids as $bbs_wp_id) {
            switch_to_blog($bbs_wp_id);
            $bbs_wp_cleanup();
            restore_current_blog();
        }
        $bbs_wp_offset += count($bbs_wp_ids);
    } while (count($bbs_wp_ids) === 100);
} else {
    $bbs_wp_cleanup();
}
