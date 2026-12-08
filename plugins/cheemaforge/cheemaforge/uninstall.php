<?php
declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (!get_option('cheemaforge_delete_on_uninstall', false)) {
    return;
}

delete_option('cheemaforge_version');
delete_option('cheemaforge_delete_on_uninstall');