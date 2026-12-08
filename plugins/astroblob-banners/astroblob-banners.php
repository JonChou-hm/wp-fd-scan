<?php
/**
 * Plugin Name:       AstroBlob Banners
 * Description:       Add AstroBlob banners and a gallery of your members' astrophotos to your site, linking to your astronomy association on AstroBlob, the platform for sharing robotic telescopes.
 * Version:           1.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            AstroBlob
 * Author URI:        https://www.astroblob.com/es
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       astroblob-banners
 * Domain Path:       /languages
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

define( 'ASTROBLOB_BANNERS_VERSION', '1.2.0' );
define( 'ASTROBLOB_BANNERS_FILE', __FILE__ );
define( 'ASTROBLOB_BANNERS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ASTROBLOB_BANNERS_URL', plugin_dir_url( __FILE__ ) );

require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-options.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-api.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-renderer.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-shortcode.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-block.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-image-marker.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-gallery.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-gallery-renderer.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-gallery-shortcode.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-gallery-block.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-settings.php';
require_once ASTROBLOB_BANNERS_DIR . 'includes/class-astroblob-plugin.php';

register_activation_hook( __FILE__, array( 'Astroblob_Gallery', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Astroblob_Gallery', 'deactivate' ) );

Astroblob_Plugin::instance()->init();
