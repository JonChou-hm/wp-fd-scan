<?php
namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

/** Local-only WordPress filesystem API. Never asks for FTP credentials or changes filesystem mode. */
final class Filesystem
{
    public static function get(): \WP_Filesystem_Direct
    {
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        return new \WP_Filesystem_Direct(null);
    }
}
