<?php

declare (strict_types = 1);
namespace FunnelNode;

defined( 'ABSPATH' ) || exit;
final class Edition {
    public static function assets_subdir() : string {
        return 'free/';
    }

    public static function manage_url() : string {
        return admin_url( 'admin.php?page=' . Admin::PAGE_PRO );
    }

    public static function upgrade_url() : string {
        return ( function_exists( 'funnelnode_fs' ) ? (string) funnelnode_fs()->get_upgrade_url() : self::manage_url() );
    }

}
