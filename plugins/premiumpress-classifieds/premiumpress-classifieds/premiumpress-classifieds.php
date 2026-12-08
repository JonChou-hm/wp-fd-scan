<?php
/**
 * Plugin Name:       PremiumPress Classifieds – Buy, Sell & Swap Ads
 * Plugin URI:        https://www.premiumpress.com/plugin/premiumpress-classifieds/
 * Description:       Add a classified ads section to any WordPress site: ads for sale, rent, swap or free, with prices, search, a map, Mark as sold and front-end posting.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            PremiumPress
 * Author URI:        https://www.premiumpress.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       premiumpress-classifieds
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

define( 'PPCLASSIFIEDS_VERSION', '1.1.0' );
define( 'PPCLASSIFIEDS_NAME', 'PremiumPress Classifieds' );
define( 'PPCLASSIFIEDS_PROFILE', 'classifieds' );
define( 'PPCLASSIFIEDS_UTM', 'classifieds-plugin' );
define( 'PPCLASSIFIEDS_MODULES', array( 'PPClassifieds_Ads', 'PPClassifieds_Switch_Classifieds' ) );
define( 'PPCLASSIFIEDS_FILE', __FILE__ );
define( 'PPCLASSIFIEDS_DIR', plugin_dir_path( __FILE__ ) );
define( 'PPCLASSIFIEDS_URL', plugin_dir_url( __FILE__ ) );

require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-compat.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-profiles.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-post-types.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-meta.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-settings.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-fields.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-admin-ui.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-admin-editor.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-admin-reviews.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-admin-listings.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-listing.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-frontend.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-design.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-listings-grid.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-geo.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-map.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-search.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-pages.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-antispam.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-emails.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-lifecycle.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-submit.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-engage.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-sample.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-wizard.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-porting.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-switch.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-ads.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-switch-classifieds.php';
require_once PPCLASSIFIEDS_DIR . 'includes/class-ppclassifieds-plugin.php';

register_activation_hook( __FILE__, array( 'PPClassifieds_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PPClassifieds_Plugin', 'deactivate' ) );

PPClassifieds_Plugin::instance();
