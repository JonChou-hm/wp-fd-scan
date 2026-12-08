<?php

namespace PopupControl\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * No longer registered/reachable from the admin menu (see AdminMenu::register).
 * Popups can only be created by sending `/popup` to the Telegram bot, so
 * WordPress itself is never a second, uncoordinated place popups get
 * created from. Kept as an unused class rather than deleted outright, in
 * case a future "manual popup" mode is reintroduced.
 */
class PopupEditorPage
{
}

