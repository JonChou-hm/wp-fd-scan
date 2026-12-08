<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Deactivator {
    public static function deactivate() {
        flush_rewrite_rules();
    }
}