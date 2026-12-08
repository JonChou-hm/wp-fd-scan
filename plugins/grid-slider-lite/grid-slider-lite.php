<?php 
/*
Plugin Name: Grid Slider Lite
Plugin URI: http://grid-slider.coyotewp.com/
Description: Grid Slider Lite - Grid Slider is a multi-purpose plugin for WordPress that allows you to create presentations in the form of a very elegant grid.
Author: Coyote WP
Version: 1.0.0.1
Author URI: https://www.coyotewp.com/
Text Domain: text-grid-slider
Domain Path: /languages
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html        

*/
// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define Text Domain
define('GRID_TEXT_DOMAIN', 'text-grid-slider' );

// Main Files
require_once( 'functions.php' );
require_once( 'create-main-grid-slides.php' );
require_once( 'grid-settings.php' );
require_once( 'grid-post-type.php' );

// General Functions
require_once( 'admin/functions/functions-admin.php' );
require_once( 'admin/functions/show-all-slides.php' );
require_once( 'admin/functions/show-slides-types-grid.php' );
require_once( 'admin/functions/show-slides-types-list.php' );
require_once( 'admin/functions/editar-slider.php' );
require_once( 'admin/functions/grid-slider-settings.php' );
require_once( 'admin/functions/grid-slider-itens.php' );
require_once( 'admin/functions/get-grid-edit-mode.php' );
require_once( 'admin/functions/get-form-edit-grid.php' );
require_once( 'admin/functions/grid-type-content.php' );
require_once( 'admin/functions/form-edit-grid-type.php' );

// Crud
require_once( 'admin/functions/crud/create-slider.php' );
require_once( 'admin/functions/crud/remove-slider.php' );
require_once( 'admin/functions/crud/remove-slider-multiple.php' );
require_once( 'admin/functions/crud/remove-slider-grid-key.php' );
require_once( 'admin/functions/crud/duplicate-slider.php' );
require_once( 'admin/functions/crud/get-grid-settings.php' );
require_once( 'admin/functions/crud/activate-grid-sliders.php' );
require_once( 'admin/functions/crud/disabled-grid-sliders.php' );
require_once( 'admin/functions/crud/update-grid-positions.php' );
require_once( 'admin/functions/crud/modify-status-slider-grid-key.php' );

// Partials
require_once( 'admin/functions/partials/grid-slider-filters.php' );
require_once( 'admin/functions/partials/grid-bulk-actions.php' );
require_once( 'admin/functions/partials/grid-quick-access.php' );
				

// Layouts Grid
require_once( 'admin/functions/layouts/layout-01.php' ); // Other layouts - only available in PRO version


// Shortcode
require_once( 'shortcodes/shortcodes.php' );
require_once( 'shortcodes/get-grids-by-slide.php' );