<?php
/**
 * Language switcher shortcode and Elementor widget integration.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// Sub-modules loaded in dependency order:
require_once __DIR__ . '/language-switcher/core.php';
require_once __DIR__ . '/language-switcher/widget.php';
require_once __DIR__ . '/language-switcher/block.php';
