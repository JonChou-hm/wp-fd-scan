<?php
/**
 * Plugin Name: VDL AI SEO
 * Plugin URI: https://www.vaultdevlabs.com/products/ai-seo/ai-seo-wordpress-plugin
 * Description: Analyze weak WordPress drafts, refresh old posts, and insert optimized content from the editor.
 * Version: 1.0.52
 * Author: Vault Dev Labs
 * Text Domain: vdl-ai-seo
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('VDL_AI_SEO_VERSION', '1.0.52');
define('VDL_AI_SEO_DIR', plugin_dir_path(__FILE__));
define('VDL_AI_SEO_URL', plugin_dir_url(__FILE__));

define('VDL_AI_SEO_OPTION_KEY', 'vdl_ai_seo_settings');

define('VDL_AI_SEO_DEFAULT_BASE_URL', 'https://ai-seo-api-bey2.onrender.com');

require_once VDL_AI_SEO_DIR . 'includes/http.php';
require_once VDL_AI_SEO_DIR . 'includes/status.php';
require_once VDL_AI_SEO_DIR . 'includes/admin.php';
require_once VDL_AI_SEO_DIR . 'includes/editor.php';
