<?php
/**
 * Plugin Name:     Job Manager With Structured Data
 * Description:     Job manager with structured data for SEO.
 * Author:          Divi Framework
 * Author URI:      https://www.diviframework.com
 * Text Domain:     df-job-manager
 * Domain Path:     /languages
 * Version:         1.1.0
 *
 * @package
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('DF_JOB_MANAGER_VERSION', '1.1.0');
define('DF_JOB_MANAGER_DIR', __DIR__);
define('DF_JOB_MANAGER_URL', plugins_url('/' . basename(__DIR__)));

require_once DF_JOB_MANAGER_DIR . '/vendor/autoload.php';

$container = \DF_JOB_MANAGER\Container::getInstance();
$container['plugin_name'] = 'Job Manager With Structured Data';
$container['plugin_version'] = DF_JOB_MANAGER_VERSION;
$container['plugin_file'] = __FILE__;
$container['plugin_dir'] = DF_JOB_MANAGER_DIR;
$container['plugin_url'] = DF_JOB_MANAGER_URL;
$container['plugin_slug'] = 'df-job-manager';

// activation hook.
register_activation_hook(__FILE__, array($container['activation'], 'install'));

$container->run();
