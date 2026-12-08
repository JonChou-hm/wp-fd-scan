<?php
defined('WP_UNINSTALL_PLUGIN') || exit;

// Удаляем только локальную настройку плагина, включая отдельные сайты Multisite.
if (is_multisite()) {
	$nakogda_offset = 0;
	do {
		$nakogda_site_ids = get_sites(array('fields' => 'ids', 'number' => 100, 'offset' => $nakogda_offset));
		foreach ($nakogda_site_ids as $nakogda_site_id) {
			switch_to_blog($nakogda_site_id);
			delete_option('nakogda_settings');
			restore_current_blog();
		}
		$nakogda_offset += count($nakogda_site_ids);
	} while (count($nakogda_site_ids) === 100);
} else {
	delete_option('nakogda_settings');
}
