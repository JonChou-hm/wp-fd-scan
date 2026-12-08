<?php
namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

final class Access
{
    public static function canView(): bool { return current_user_can('arrkhive_view') || current_user_can('manage_options'); }
    public static function canContribute(): bool { return current_user_can('arrkhive_contribute') || current_user_can('manage_options'); }
    public static function canReview(): bool { return current_user_can('arrkhive_review') || current_user_can('manage_options'); }
    public static function canManage(): bool { return current_user_can('arrkhive_manage') || current_user_can('manage_options'); }
}
