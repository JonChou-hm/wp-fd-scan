<?php
if (!defined('ABSPATH')) exit;

/**
 * Plugin Name: Retorik Framework
 * Description: Plugin to configure and integrate retorik framework to your wordpress website
 * Version: 1.0
 * Author: DAVI
 * Author URI: https://davi.ai
 * Text Domain: retorik-framework
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Tested up to: 6.9
 * Requires PHP: 8.0
 */

define('RETORIK_FRAMEWORK_STAGE', '3.2.6');
define('RETORIK_PLUGIN_DIR', plugin_dir_url(__FILE__));
define('RETORIK_PERMISSION', 'manage_options');
// Secret key for application with limited rights, used in several other applications of the ecosystem, with no risk for users as it only allows to get basic information about agents and tenants (no personal data, no modification rights)
define('RETORIK_CLIENT_SECRET', 'wf6kRTubMq6EkCY6BsmbzY5SSY0lOrm5');

// Inclure les dépendances nécessaires
require_once __DIR__ . '/lib/AgentManager.php';
require_once __DIR__ . '/lib/Agent.php';
require_once __DIR__ . '/lib/PaasAgent.php';
require_once __DIR__ . '/include/utils/OpenIdService.php';

global $retorik_refreshToken, $retorik_accessToken;
$retorik_accessToken  = get_option('retorik_access_token_option');
$retorik_refreshToken = get_option('retorik_refresh_token_option');

global $retorik_oidcService;
$retorik_oidcService = new Retorik_OpenIDConnectService($retorik_refreshToken, $retorik_accessToken);

function retorik_plugin_menu() {
	add_menu_page(
		'Retorik',     
		'Retorik',
		RETORIK_PERMISSION,
		'retorik',
		'retorik_page',
		plugins_url('include/images/retorik_logo.svg', __FILE__),
		76
	);

	// Ajoute une sous-page "Option" sous la page principale "Retorik"
	add_submenu_page(
		'retorik',
		'Options',
		'Options',
		RETORIK_PERMISSION,
		'retorik-option',
		'retorik_option_page'
	);
}
add_action('admin_menu', 'retorik_plugin_menu');

function retorik_page() {
	// Check if user connected to paas
	include_once 'include/login.php';
}

function retorik_option_page() {
	include_once 'include/options.php';
}

// DB table creation on install
function retorik_install() {
	// Vérification de la version de PHP (minimum 8.0)
	if (version_compare(PHP_VERSION, '8.0', '<')) {
    wp_die('Retorik requires PHP 8.0+');
	}

	global $wpdb;
	require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

	$retorik_charset_collate = $wpdb->get_charset_collate();
	$retorik_table_name = $wpdb->prefix . "retorik_config";

	$sql = "CREATE TABLE $retorik_table_name (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		config_name varchar(120) NOT NULL,
		config_value varchar(255) NOT NULL,
		PRIMARY KEY  (id)
	) $retorik_charset_collate;";

	dbDelta($sql);

	// Helper pour éviter la répétition
	$defaults = array(
			'tenantId'                       => '',
			'tenant'                         => '',
			'prefix'                         => '',
			'renderInDivId'                  => '',
			'version'                        => RETORIK_FRAMEWORK_STAGE,
			'widget-button-display'          => 'true',
			'widget-button-text-content'     => '',
			'widget-button-text-color'       => '#707070',
			'widget-button-text-bold'        => 'false',
			'widget-button-image-url'        => '',
			'widget-button-image-position'   => '',
			'widget-button-image-height'     => '',
			'widget-button-image-marginY'    => '',
			'widget-button-border-color'     => '#707070',
			'widget-button-border-thickness' => '1',
			'widget-button-border-rounded'   => 'false',
			'widget-button-background-color' => '#FFFFFF00',
			'widget-button-position-top'     => '',
			'widget-button-position-bottom'  => '',
			'widget-button-position-left'    => '',
			'widget-button-position-right'   => '',
			'widget-height'                  => '630px',
			'widget-width'                   => '400px',
			'widget-position-top'            => '',
			'widget-position-bottom'         => '',
			'widget-position-left'           => '',
			'widget-position-right'          => '',
			'widget-border-color'            => '#707070',
			'widget-border-thickness'        => '1px',
			'widget-border-rounded'          => 'false',
	);

	foreach ($defaults as $config_name => $config_value) {
		$cache_key = 'retorik_install_' . $config_name;
		$cached    = wp_cache_get( $cache_key, 'retorik' );

		if ( false === $cached ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$entry = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE config_name = %s', $retorik_table_name, $config_name ) );
			wp_cache_set( $cache_key, $entry, 'retorik', 300 );
		} else {
			$entry = $cached;
		}

		if ( is_null($entry) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert( $retorik_table_name, array(
				'config_name'  => $config_name,
				'config_value' => $config_value,
			));
			wp_cache_delete( $cache_key, 'retorik' );
		}
  }
}
register_activation_hook(__FILE__, 'retorik_install');

// [retorik_widget]
function retorik_widget_shortcode(): string {
	$param = retorik_get_param_data();

	// Load scripts and style
	retorik_scripts_and_style($param["version"]);

	wp_enqueue_script('retorik_main_widget', RETORIK_PLUGIN_DIR . 'include/js/main_widget.js', array(), '1.0', true);
	wp_localize_script('retorik_main_widget', 'retorik_config', $param);

	return '';
}
add_shortcode('retorik_widget', 'retorik_widget_shortcode');

// [retorik_agent]
function retorik_agent_shortcode(): string {
	$param = retorik_get_param_data();

	// Load scripts and style
	retorik_scripts_and_style($param["version"]);

	wp_enqueue_script('retorik_main_agent', RETORIK_PLUGIN_DIR . 'include/js/main_agent.js', array(), '1.0', true);
	wp_localize_script('retorik_main_agent', 'retorik_config', $param);

	return '';
}
add_shortcode('retorik_agent', 'retorik_agent_shortcode');

function retorik_get_param_data() {
	global $wpdb;
	$table_name = $wpdb->prefix . "retorik_config";

	$keys = array(
		'tenant', 'prefix', 'renderInDivId', 'version',
		'widget-button-display', 'widget-button-text-content', 'widget-button-text-color',
		'widget-button-text-bold', 'widget-button-image-url', 'widget-button-image-position',
		'widget-button-image-height', 'widget-button-image-marginY', 'widget-button-border-color',
		'widget-button-border-thickness', 'widget-button-border-rounded', 'widget-button-background-color',
		'widget-button-position-top', 'widget-button-position-bottom', 'widget-button-position-left',
		'widget-button-position-right', 'widget-height', 'widget-width',
		'widget-position-top', 'widget-position-bottom', 'widget-position-left',
		'widget-position-right', 'widget-border-color', 'widget-border-thickness', 'widget-border-rounded',
	);

	$values = array();
	foreach ($keys as $key) {
		$cache_key = 'retorik_config_' . $key;
		$cached    = wp_cache_get( $cache_key, 'retorik' );

		if ( false !== $cached ) {
			$values[$key] = $cached;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$value = $wpdb->get_var( $wpdb->prepare( 'SELECT config_value FROM %i WHERE config_name = %s', $table_name, $key ) );
			wp_cache_set( $cache_key, $value, 'retorik', 300 );
			$values[$key] = $value;
		}
	}

	return array(
		'tenant'                         => $values['tenant'],
		'prefix'                         => $values['prefix'],
		'version'                        => $values['version'],
		'widget_button_display'          => $values['widget-button-display'],
		'widget_button_text_content'     => $values['widget-button-text-content'],
		'widget_button_text_color'       => $values['widget-button-text-color'],
		'widget_button_text_bold'        => $values['widget-button-text-bold'],
		'widget_button_image_url'        => $values['widget-button-image-url'],
		'widget_button_image_position'   => $values['widget-button-image-position'],
		'widget_button_image_height'     => $values['widget-button-image-height'],
		'widget_button_image_marginY'    => $values['widget-button-image-marginY'],
		'widget_button_border_color'     => $values['widget-button-border-color'],
		'widget_button_border_thickness' => $values['widget-button-border-thickness'],
		'widget_button_border_rounded'   => $values['widget-button-border-rounded'],
		'widget_button_background_color' => $values['widget-button-background-color'],
		'widget_button_position_top'     => $values['widget-button-position-top'],
		'widget_button_position_bottom'  => $values['widget-button-position-bottom'],
		'widget_button_position_left'    => $values['widget-button-position-left'],
		'widget_button_position_right'   => $values['widget-button-position-right'],
		'widget_height'                  => $values['widget-height'],
		'widget_width'                   => $values['widget-width'],
		'widget_position_top'            => $values['widget-position-top'],
		'widget_position_bottom'         => $values['widget-position-bottom'],
		'widget_position_left'           => $values['widget-position-left'],
		'widget_position_right'          => $values['widget-position-right'],
		'widget_border_color'            => $values['widget-border-color'],
		'widget_border_thickness'        => $values['widget-border-thickness'],
		'widget_border_rounded'          => $values['widget-border-rounded'],
		'renderInDivId'                  => $values['renderInDivId'],
	);
}

// Add style and scripts for options page
function retorik_admin_enqueue_scripts($hook) {
	wp_enqueue_style('retorik_options_style', RETORIK_PLUGIN_DIR . 'include/css/admin.css', array(), '1.2');

	// Target only the options page of the plugin
	if ($hook !== 'retorik_page_retorik-option') {
		return;
	}

	wp_enqueue_media();
	wp_enqueue_script('option', RETORIK_PLUGIN_DIR . 'include/js/option.js', array(), '1.2', true);
}
add_action('admin_enqueue_scripts', 'retorik_admin_enqueue_scripts');

add_action('admin_init', function() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lecture seule de la page courante, pas de traitement de formulaire
	if (isset($_GET['page']) && sanitize_text_field(wp_unslash($_GET['page'])) === 'retorik-option') {
		global $retorik_oidcService;
		if (!$retorik_oidcService->isAccessTokenValid()) {
			wp_safe_redirect(admin_url('admin.php?page=retorik'));
			exit;
		}
	}
});

function retorik_scripts_and_style($version) {
	// scripts
	wp_enqueue_script_module('retorik', 'https://cdn.retorik.ai/retorik-framework/' . ($version ?? RETORIK_FRAMEWORK_STAGE) . '/index.js');
}

function retorik_admin_set_connection_options() {
  if (!current_user_can(RETORIK_PERMISSION)) return;
  check_admin_referer('retorik_connection_action', 'retorik_connection_nonce');
	
	global $wpdb;
  $retorik_table = $wpdb->prefix . 'retorik_config';

  $tenant       = sanitize_text_field(wp_unslash($_POST['tenant'] ?? ''));
  $version      = sanitize_text_field(wp_unslash($_POST['version'] ?? ''));
  $renderInDivId = sanitize_text_field(wp_unslash($_POST['renderInDivId'] ?? ''));

	if (isset($tenant)) {
		$data = [ 'config_value' => $tenant ];
		$where = [ 'config_name' => 'tenantId' ];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $retorik_table, $data, $where );
	
		$agentManager = new Retorik_AgentManager();
		$agents = $agentManager->getAgents();

		// Initialiser une variable pour stocker l'objet trouvé
		$selectedTenant = null;

		// Parcourir les agents pour trouver celui avec l'id correspondant
		foreach ($agents as $agent) {
			if ($agent->idAgent == $tenant) {
				$selectedTenant = $agentManager->getAgentData($agent->idAgent);
				break; // Sortir de la boucle une fois l'agent trouvé
			}
		}

		if (!is_null($selectedTenant)) {
			// Set tenant in DB
			$dataTenant = [ 'config_value' => $selectedTenant->tenantName ];
			$whereTenant = [ 'config_name' => 'tenant' ];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $retorik_table, $dataTenant, $whereTenant );

			// Set prefix in DB
			$dataPrefix = [ 'config_value' => $selectedTenant->prefix ];
			$wherePrefix = [ 'config_name' => 'prefix' ];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $retorik_table, $dataPrefix, $wherePrefix );
		}
	}

	if (isset($version)) {
		$data = [ 'config_value' => $version ];
		$where = [ 'config_name' => 'version' ];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $retorik_table, $data, $where ); 
	}

	if (isset($renderInDivId)) {
		$data = [ 'config_value' => $renderInDivId ];
		$where = [ 'config_name' => 'renderInDivId' ];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $retorik_table, $data, $where ); 
	}
	
	$keys_to_clear = array('tenantId', 'tenant', 'prefix', 'version', 'renderInDivId');
	foreach ($keys_to_clear as $key) {
		wp_cache_delete('retorik_config_' . $key, 'retorik');
	}

  $previous = wp_get_referer() ?: admin_url('admin.php?page=retorik-option');
  wp_safe_redirect($previous); 
	exit;
}
add_action('admin_post_retorik_set_connection_options', 'retorik_admin_set_connection_options');

function retorik_admin_set_colors_options() {
  if (!current_user_can(RETORIK_PERMISSION)) return;
  check_admin_referer('retorik_colors_action', 'retorik_colors_nonce');

	global $wpdb;
  $retorik_table = $wpdb->prefix . 'retorik_config';

  $widget_button_display    = sanitize_text_field(wp_unslash($_POST['widget_button_display'] ?? ''));
  $widget_button_text_content = sanitize_text_field(wp_unslash($_POST['widget_button_text_content'] ?? ''));
  $widget_button_text_color = sanitize_hex_color(wp_unslash($_POST['widget_button_text_color'] ?? ''));
  $widget_button_text_bold  = sanitize_text_field(wp_unslash($_POST['widget_button_text_bold'] ?? ''));
  $widget_button_image_url  = esc_url_raw(wp_unslash($_POST['widget_button_image_url'] ?? ''));
  $widget_button_image_position = sanitize_text_field(wp_unslash($_POST['widget_button_image_position'] ?? ''));
  $widget_button_image_height = sanitize_text_field(wp_unslash($_POST['widget_button_image_height'] ?? ''));
  $widget_button_image_marginY = sanitize_text_field(wp_unslash($_POST['widget_button_image_marginY'] ?? ''));
  $widget_button_border_color = sanitize_hex_color(wp_unslash($_POST['widget_button_border_color'] ?? ''));
  $widget_button_border_thickness = sanitize_text_field(wp_unslash($_POST['widget_button_border_thickness'] ?? ''));
  $widget_button_border_rounded = sanitize_text_field(wp_unslash($_POST['widget_button_border_rounded'] ?? ''));
  $widget_button_background_color = sanitize_hex_color(wp_unslash($_POST['widget_button_background_color'] ?? ''));
  $widget_button_position_top = sanitize_text_field(wp_unslash($_POST['widget_button_position_top'] ?? ''));
  $widget_button_position_bottom = sanitize_text_field(wp_unslash($_POST['widget_button_position_bottom'] ?? ''));
  $widget_button_position_left = sanitize_text_field(wp_unslash($_POST['widget_button_position_left'] ?? ''));
  $widget_button_position_right = sanitize_text_field(wp_unslash($_POST['widget_button_position_right'] ?? ''));
  $widget_height            = sanitize_text_field(wp_unslash($_POST['widget_height'] ?? ''));
  $widget_width             = sanitize_text_field(wp_unslash($_POST['widget_width'] ?? ''));
  $widget_position_top      = sanitize_text_field(wp_unslash($_POST['widget_position_top'] ?? ''));
  $widget_position_bottom   = sanitize_text_field(wp_unslash($_POST['widget_position_bottom'] ?? ''));
  $widget_position_left     = sanitize_text_field(wp_unslash($_POST['widget_position_left'] ?? ''));
  $widget_position_right    = sanitize_text_field(wp_unslash($_POST['widget_position_right'] ?? ''));
  $widget_border_color      = sanitize_hex_color(wp_unslash($_POST['widget_border_color'] ?? ''));
  $widget_border_thickness  = sanitize_text_field(wp_unslash($_POST['widget_border_thickness'] ?? ''));
  $widget_border_rounded    = sanitize_text_field(wp_unslash($_POST['widget_border_rounded'] ?? ''));
	
	$widget_border_rounded          = ($widget_border_rounded === 'on') ? 'true' : 'false';
	$widget_button_display          = ($widget_button_display === 'on') ? 'true' : 'false';
	$widget_button_text_bold        = ($widget_button_text_bold === 'on') ? 'true' : 'false';
	$widget_button_border_rounded   = ($widget_button_border_rounded === 'on') ? 'true' : 'false';

	// Helper local pour éviter la répétition du phpcs:ignore
	$updates = array(
		'widget-button-display'          => $widget_button_display,
		'widget-button-text-content'     => $widget_button_text_content,
		'widget-button-text-color'       => $widget_button_text_color,
		'widget-button-text-bold'        => $widget_button_text_bold,
		'widget-button-image-url'        => $widget_button_image_url,
		'widget-button-image-position'   => $widget_button_image_position,
		'widget-button-image-height'     => $widget_button_image_height,
		'widget-button-image-marginY'    => $widget_button_image_marginY,
		'widget-button-border-color'     => $widget_button_border_color,
		'widget-button-border-thickness' => $widget_button_border_thickness,
		'widget-button-border-rounded'   => $widget_button_border_rounded,
		'widget-button-background-color' => $widget_button_background_color,
		'widget-button-position-top'     => $widget_button_position_top,
		'widget-button-position-bottom'  => $widget_button_position_bottom,
		'widget-button-position-left'    => $widget_button_position_left,
		'widget-button-position-right'   => $widget_button_position_right,
		'widget-height'                  => $widget_height,
		'widget-width'                   => $widget_width,
		'widget-position-top'            => $widget_position_top,
		'widget-position-bottom'         => $widget_position_bottom,
		'widget-position-left'           => $widget_position_left,
		'widget-position-right'          => $widget_position_right,
		'widget-border-color'            => $widget_border_color,
		'widget-border-thickness'        => $widget_border_thickness,
		'widget-border-rounded'          => $widget_border_rounded,
	);

	foreach ($updates as $config_name => $config_value) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $retorik_table, [ 'config_value' => $config_value ], [ 'config_name' => $config_name ] );
	}

	$keys_to_clear = array(
		'widget-button-display', 'widget-button-text-content', 'widget-button-text-color',
		'widget-button-text-bold', 'widget-button-image-url', 'widget-button-image-position',
		'widget-button-image-height', 'widget-button-image-marginY', 'widget-button-border-color',
		'widget-button-border-thickness', 'widget-button-border-rounded', 'widget-button-background-color',
		'widget-button-position-top', 'widget-button-position-bottom', 'widget-button-position-left',
		'widget-button-position-right', 'widget-height', 'widget-width',
		'widget-position-top', 'widget-position-bottom', 'widget-position-left',
		'widget-position-right', 'widget-border-color', 'widget-border-thickness', 'widget-border-rounded',
	);
	foreach ($keys_to_clear as $key) {
		wp_cache_delete('retorik_config_' . $key, 'retorik');
	}

  $previous = wp_get_referer() ?: admin_url('admin.php?page=retorik-option');
  wp_safe_redirect($previous);
	exit;
}
add_action('admin_post_retorik_set_colors_options', 'retorik_admin_set_colors_options');

function retorik_admin_login() {
  check_admin_referer('retorik_login_action', 'retorik_login_nonce');
  if (!current_user_can(RETORIK_PERMISSION)) wp_die('Unauthorized');

  if (isset($_POST['login_submit'])) {
    $username = sanitize_text_field(wp_unslash($_POST['username'] ?? ''));
    $password = sanitize_text_field(wp_unslash($_POST['password'] ?? ''));

    global $retorik_oidcService;
    $result = $retorik_oidcService->authenticate($username, $password);

    if ($result) {
      wp_safe_redirect(admin_url('admin.php?page=retorik'));
    } else {
      wp_safe_redirect(admin_url('admin.php?page=retorik&login_error=1'));
    }
    exit;
  }

  wp_safe_redirect(admin_url('admin.php?page=retorik'));
  exit;
}
add_action('admin_post_retorik_login', 'retorik_admin_login');

function retorik_admin_logout() {
  check_admin_referer('retorik_logout_action', 'retorik_logout_nonce');
  if (!current_user_can(RETORIK_PERMISSION)) wp_die('Unauthorized');

  if (isset($_POST['logout_submit'])) {
    // Supprimer les tokens
    delete_option('retorik_access_token_option');
    delete_option('retorik_refresh_token_option');
		delete_option('retorik_username_option');

		global $retorik_oidcService;
  	$retorik_oidcService = new Retorik_OpenIDConnectService(null, null);
		
    wp_safe_redirect(admin_url('admin.php?page=retorik'));
    exit;
  }

  if (isset($_POST['option_submit'])) {
    wp_safe_redirect(admin_url('admin.php?page=retorik-option'));
    exit;
  }

  wp_safe_redirect(admin_url('admin.php?page=retorik'));
  exit;
}
add_action('admin_post_retorik_logout', 'retorik_admin_logout');

if (!function_exists('retorik_write_log')) {
  function retorik_write_log($log) {
    if (defined('WP_DEBUG') && WP_DEBUG === true) {
      if (is_array($log) || is_object($log)) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions
        error_log(print_r($log, true));
      } else {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions
        error_log($log);
      }
    }
  }
}
