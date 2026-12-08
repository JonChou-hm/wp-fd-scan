<?php
/**
 * Plugin Name:       DF Views – 3D Product Viewer
 * Plugin URI:        https://dfviews.com/help/
 * Description:       Add an interactive 3D viewer to WooCommerce products and show the matching 3D model variation when shoppers choose product options. Products are created and published in DF Views Studio.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Digital Fusion
 * Author URI:        https://dfviews.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       df-views-3d-product-viewer
 * Domain Path:       /languages
 * WC requires at least: 11.0
 * WC tested up to:   11.3
 *
 * DF Views – 3D Product Viewer is free software: you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation, either version 2 of the License,
 * or any later version. It is distributed WITHOUT ANY WARRANTY; see the GNU GPL for details.
 *
 * The 3D viewer itself is a cloud service operated by Digital Fusion (https://dfviews.com). This plugin only
 * embeds it: no rendering code, geometry or materials are shipped in this package. See readme.txt for what
 * the service receives when a visitor opens a page with a 3D view.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/*
 * NAMES AND THE EARLIER TEST BUILD (1.0.1, docs/WOOCOMMERCE_PLUGIN.md §2.3з). Every global name of this plugin carries the
 * prefix `dfvi3dpr` (classes Dfvi3dpr_*, constants DFVI3DPR_*, options dfvi3dpr_*, product meta _dfvi3dpr_*, the
 * [dfvi3dpr_viewer] shortcode, the dfvi3dpr/viewer block, script handles dfvi3dpr-*). The earlier test build "DF Views for
 * WooCommerce" (folder df-views-for-woocommerce, up to 0.6.1) used other names, so both can be loaded at once without a
 * fatal error. This plugin never activates or deactivates another plugin and never writes the list of active plugins:
 * when the earlier build is loaded, it skips its own start-up and only explains on the Plugins screen what to do
 * (Dfvi3dpr_Plugin::boot()). Data of the earlier build is copied once, never moved or deleted (Dfvi3dpr_Settings::maybe_upgrade()).
 */

define( 'DFVI3DPR_VERSION', '1.0.1' );
define( 'DFVI3DPR_FILE', __FILE__ );
define( 'DFVI3DPR_DIR', plugin_dir_path( __FILE__ ) );
define( 'DFVI3DPR_URL', plugin_dir_url( __FILE__ ) );
define( 'DFVI3DPR_BASENAME', plugin_basename( __FILE__ ) );

/*
 * Viewer address: fixed and trusted. The default is the production viewer. A site may point the plugin at the
 * staging viewer with `define( 'DFVI3DPR_VIEWER_ORIGIN', 'https://staging-view.dfviews.com' );` in wp-config.php
 * (used by the DF test stand). Any other value is refused by Dfvi3dpr_Viewer::origin(): the plugin then
 * renders nothing and tells the administrator why. The address is deliberately not editable in the UI.
 */
if ( ! defined( 'DFVI3DPR_VIEWER_ORIGIN' ) ) {
	define( 'DFVI3DPR_VIEWER_ORIGIN', 'https://view.dfviews.com' );
}

require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-viewer.php';
require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-settings.php';
require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-widget.php';
require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-variants.php';
require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-shortcode.php';
require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-product-tab.php';
require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-frontend.php';
require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-admin.php';
require_once DFVI3DPR_DIR . 'includes/class-dfvi3dpr-plugin.php';

/**
 * Plugin instance accessor.
 *
 * @return Dfvi3dpr_Plugin
 */
function dfvi3dpr(): Dfvi3dpr_Plugin {
	return Dfvi3dpr_Plugin::instance();
}

dfvi3dpr();
