<?php
/**
 * Plugin Name: PromoTix Event Tickets
 * Description: Automatically display PromoTix events and open their hosted ticket checkout from WordPress.
 * Version: 1.0.5
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Author: PromoTix
 * Author URI: https://www.promotix.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: promotix-event-tickets
 */

defined( 'ABSPATH' ) || exit;

define( 'PROMOTIX_EMBED_VERSION', '1.0.5' );
define( 'PROMOTIX_EMBED_FILE', __FILE__ );
define( 'PROMOTIX_EMBED_DIR', plugin_dir_path( __FILE__ ) );
define( 'PROMOTIX_EMBED_URL', plugin_dir_url( __FILE__ ) );

require_once PROMOTIX_EMBED_DIR . 'includes/class-promotix-embed.php';
require_once PROMOTIX_EMBED_DIR . 'includes/class-promotix-embed-secrets.php';
require_once PROMOTIX_EMBED_DIR . 'includes/class-promotix-embed-api.php';
require_once PROMOTIX_EMBED_DIR . 'includes/class-promotix-embed-widget.php';

PromoTix_Embed::instance()->boot();
register_activation_hook( __FILE__, array( PromoTix_Embed::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( PromoTix_Embed::class, 'deactivate' ) );
