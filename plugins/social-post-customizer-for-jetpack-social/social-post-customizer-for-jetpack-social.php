<?php

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plugin Name: Post Customizer for Jetpack Social
 * Description: Jetpack Socialの投稿文をカスタマイズします。
 * Version: 3.0.34
 * Author: Kusuworks
 * Author URI: https://kusuworks.com/
 * License: GPL-2.0-or-later
 * Text Domain: social-post-customizer-for-jetpack-social
 * Domain Path: /languages
 *
 * Requires at least: 6.8
 * Requires PHP: 8.3
 */

/*
|--------------------------------------------------------------------------
| Plugin Constants
|--------------------------------------------------------------------------
*/

defined('JSPC_VERSION') || define('JSPC_VERSION', '3.0.34');
defined('JSPC_DB_VERSION') || define('JSPC_DB_VERSION', '3.0.0');
defined('JSPC_PLUGIN_FILE') || define('JSPC_PLUGIN_FILE', __FILE__);
defined('JSPC_PLUGIN_DIR') || define('JSPC_PLUGIN_DIR', plugin_dir_path(__FILE__));
defined('JSPC_PLUGIN_URL') || define('JSPC_PLUGIN_URL', plugin_dir_url(__FILE__));
defined('JSPC_PLUGIN_BASENAME') || define('JSPC_PLUGIN_BASENAME', plugin_basename(__FILE__));

/*
|--------------------------------------------------------------------------
| Load Core
|--------------------------------------------------------------------------
*/

$jspc_autoloader = JSPC_PLUGIN_DIR . 'includes/Core/Autoloader.php';

if (!file_exists($jspc_autoloader)) {

  add_action(
  'admin_notices',
  static function () {

    echo '<div class="notice notice-error"><p>';
    echo esc_html__(
    'Post Customizer for Jetpack Social: Autoloader.php was not found.',
    'social-post-customizer-for-jetpack-social'
    );
    echo '</p></div>';

  }
  );

  return;
}

require_once $jspc_autoloader;

/*
 * Lifecycle dependencies.
 *
 * Load the small activation/deactivation dependency set explicitly before
 * registering lifecycle hooks. This keeps activation independent from the
 * normal runtime bootstrap path on clean WordPress installations.
 */
$jspc_lifecycle_files = array(
    JSPC_PLUGIN_DIR . 'includes/Core/Cache.php',
    JSPC_PLUGIN_DIR . 'includes/Repositories/LogRepository.php',
    JSPC_PLUGIN_DIR . 'includes/Core/Migration.php',
    JSPC_PLUGIN_DIR . 'includes/Core/Scheduler.php',
    JSPC_PLUGIN_DIR . 'includes/Core/Activator.php',
    JSPC_PLUGIN_DIR . 'includes/Core/Deactivator.php',
);

foreach ( $jspc_lifecycle_files as $jspc_lifecycle_file ) {
    if ( is_readable( $jspc_lifecycle_file ) ) {
        require_once $jspc_lifecycle_file;
    }
}

/*
|--------------------------------------------------------------------------
| Lifecycle Hooks
|--------------------------------------------------------------------------
*/

register_activation_hook(
    __FILE__,
    [ \JetpackSocialPostCustomizer\Core\Activator::class, 'activate' ]
);

register_deactivation_hook(
    __FILE__,
    [ \JetpackSocialPostCustomizer\Core\Deactivator::class, 'deactivate' ]
);

/*
|--------------------------------------------------------------------------
| Boot Plugin
|--------------------------------------------------------------------------
*/

try {

  add_action( 'plugins_loaded', static function () {

    \JetpackSocialPostCustomizer\Core\Plugin::init();

  } );

} catch (Throwable $e) {

  add_action(
  'admin_notices',
  static function () use ($e) {

    echo '<div class="notice notice-error"><p>';

    echo esc_html__(
    'Post Customizer for Jetpack Social failed to initialize.',
    'social-post-customizer-for-jetpack-social'
    );

    if (defined('WP_DEBUG') && WP_DEBUG) {
      echo '<br><code>' .
      esc_html($e->getMessage()) .
      '</code>';
    }

    echo '</p></div>';

  }
  );

}
