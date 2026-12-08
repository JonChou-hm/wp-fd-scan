<?php
declare(strict_types=1);

namespace FunnelNode;

defined('ABSPATH') || exit;

final class Activator
{
    public static function activate(): void
    {
        (new FunnelCpt())->register_post_type();

        Migrations::install();
        update_option('funnelnode_db_version', FUNNELNODE_VERSION);

        Jobs::schedule_recurring();

        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        Jobs::unschedule_all();
        flush_rewrite_rules();
    }
}
