<?php
/**
 * Plugin Name:       Web357 Mail Connect for Microsoft Outlook 365
 * Plugin URI:        https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin?utm_source=ms365wp&utm_medium=plugins_list&utm_campaign=product_page&utm_content=plugin_uri
 * Description:       Web357 Mail Connect for Microsoft Outlook 365 is a WordPress plugin that sends WordPress emails through Microsoft 365 / Outlook using secure OAuth 2.0 and the Microsoft Graph API.
 * Version:           1.0.4
 * Author:            Web357
 * Author URI:        https://www.web357.com/?utm_source=ms365wp&utm_medium=plugins_list&utm_campaign=homepage&utm_content=author_uri
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       web357-mail-connect-for-microsoft-outlook-365
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/libraries/additional-libraries/autoload.php';

use Web357\WP\MicrosoftOutlook365MailConnect\Hooks\PluginInstallHook;
use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;


Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine::getInstance();

register_activation_hook(__FILE__, [PluginInstallHook::class, 'onPluginInstall']);
register_deactivation_hook(__FILE__, [PluginInstallHook::class, 'onPluginDeactivate']);
register_uninstall_hook(__FILE__, [PluginInstallHook::class, 'onPluginUninstall']);

