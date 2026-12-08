<?php
/**
 * Plugin Name: Arrkhive Memory
 * Description: Catalogue local files, links and notes, search records, and retain continuity metadata for clubs and volunteer associations.
 * Version: 0.3.11
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Jim Dobbin
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: arrkhive-memory
 */

namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

define('ARRKHIVE_MEMORY_VERSION', '0.3.11');
// Experimental extension contract. This declares an API; it contains no paid implementation.
define('ARRKHIVE_MEMORY_EXTENSION_API',1);
require_once __DIR__ . '/includes/RoleRegistry.php';
require_once __DIR__ . '/includes/Access.php';
require_once __DIR__ . '/includes/Filesystem.php';
require_once __DIR__ . '/includes/ProtectedUploads.php';
require_once __DIR__ . '/includes/PrivateLocalFiles.php';
require_once __DIR__ . '/includes/Export.php';
require_once __DIR__ . '/includes/RecordSchema.php';
require_once __DIR__ . '/includes/Core.php';
require_once __DIR__ . '/includes/OptionalTools.php';
require_once __DIR__ . '/includes/MailMessage.php';
require_once __DIR__ . '/includes/MailIntake.php';
require_once __DIR__ . '/includes/GmailSetup.php';

register_activation_hook(__FILE__, [Core::class, 'activate']);
add_action('plugins_loaded', [Core::class, 'boot']);
