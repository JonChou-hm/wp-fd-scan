<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('odpovidej_options');
delete_transient('odpovidej_admin_notice');
