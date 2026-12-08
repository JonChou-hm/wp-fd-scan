<?php
/**
 * Plugin Name:       JM Website Security Hardening
 * Description:       Lets an administrator decide what the site may load and who may use its files, then applies the matching security headers and Content Security Policy.
 * Version:           1.1.0
 * Requires at least: 6.3
 * Requires PHP:      8.0
 * Author:            Jose Mortellaro
 * Author URI:        https://josemortellaro.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       jm-website-security-hardening
 *
 * JM Website Security Hardening is free software: you can redistribute it
 * and/or modify it under the terms of the GNU General Public License as
 * published by the Free Software Foundation, either version 2 of the License,
 * or (at your option) any later version.
 *
 * @package Jmwsh
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '1.1.0';
const FILE    = __FILE__;
const OPTION  = 'jmwsh_settings';
const REPORTS = 'jmwsh_reports';

/**
 * Whether .htaccess status/debug UI is enabled via wp-config.php.
 *
 * Define `JMWSH_HTACCESS_DEBUG` as true in wp-config.php to show the panels.
 *
 * @since 1.0.17
 *
 * @return bool
 */
function htaccess_debug_enabled(): bool {
	return defined( 'JMWSH_HTACCESS_DEBUG' ) && JMWSH_HTACCESS_DEBUG;
}

require_once __DIR__ . '/includes/class-sources.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-headers.php';
require_once __DIR__ . '/includes/class-hotlink.php';
require_once __DIR__ . '/includes/class-reports.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-scan.php';
require_once __DIR__ . '/includes/class-plugin.php';

Plugin::boot();
