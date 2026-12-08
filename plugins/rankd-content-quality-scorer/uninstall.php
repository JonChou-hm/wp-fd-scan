<?php
// rankd uninstall — remove the local API token option only.
// The plugin writes no post-meta and no user-meta.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('rankd_api_token');
