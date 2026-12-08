<?php

/**
 * Plugin Name: Builderius Community
 * Plugin URI: https://builderius.io
 * Description: Professional site builder for WordPress.
 * Version: 2.0
 * Edition: free
 * Edition Rank: 1
 * Author: Builderius
 * Text Domain: builderius
 * Requires at least: 6.4
 * Tested up to: 7.1
 * Requires PHP: 8.2
 * License: GPL v2.0 or later
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Nothing may be declared before the guard: when two Builderius plugins are active, WordPress
// loads both main files, and only the one the guard picks may go on. See guard.php.
$builderiusGuard = __DIR__ . '/vendor-prefixed/builderius/builderius/src/Bootstrap/guard.php';
if (is_file($builderiusGuard) && (require $builderiusGuard)(__FILE__)) {
    require_once __DIR__ . '/vendor-prefixed/autoload.php';
    \Builderius\Bootstrap\Application::boot(__FILE__);
}
unset($builderiusGuard);
