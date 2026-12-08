<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('rwr_sip_calculator_title');
delete_option('rwr_sip_calculator_title_color');
