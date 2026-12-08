<?php

require_once('ChatIo.class.php');

final class ChatIoAdmin extends ChatIo
{
	/**
	 * Plugin's version
	 */
	protected $plugin_version = null;

	/**
	 * Starts the plugin
	 */
	protected function __construct()
	{
		parent::__construct();

		add_action('init', array($this, 'load_translations'));

		add_action('init', array($this, 'load_assets'));
		add_action('admin_menu', array($this, 'admin_menu'));

    if(!$this->is_installed() && !(array_key_exists('page', $_GET) && $_GET['page'] === 'chatio_settings'))
      add_action('admin_notices', array($this, 'show_connect_notice'));

		// tricky error reporting
		if (defined('WP_DEBUG') && WP_DEBUG == true)
		{
			add_action('init', array($this, 'error_reporting'));
		}

		if ($_SERVER['REQUEST_METHOD'] == 'POST')
		{
			if (isset($_POST['reset']) && $_POST['reset'] == '1')
			{
				$this->reset_options();
			}
			elseif (isset($_POST['chatio_update_options']) && $_POST['chatio_update_options'] == '1')
			{
				$this->update_options($_POST);
			}
		}
	}

	/**
	 * Make translation ready
	 */
	public function load_translations()
	{
		load_plugin_textdomain(
			'chatio',
			false,
			'chatio/languages'
		);
	}

	public static function get_instance()
	{
		if (!isset(self::$instance))
		{
			$c = __CLASS__;
			self::$instance = new $c;
		}

		return self::$instance;
	}

	/**
	 * Set error reporting for debugging purposes
	 */
	public function error_reporting()
	{
		error_reporting(E_ALL & ~E_USER_NOTICE);
	}

	/**
	 * Returns this plugin's version
	 *
	 * @return string
	 */
	public function get_plugin_version()
	{
		if (is_null($this->plugin_version))
		{
			if (!function_exists('get_plugins'))
			{
				require_once(ABSPATH.'wp-admin/includes/plugin.php');
			}

			$plugin_folder = get_plugins('/'.plugin_basename(dirname(__FILE__).'/..'));
			$this->plugin_version = $plugin_folder['chatio.php']['Version'];
		}

		return $this->plugin_version;
	}

	public function load_assets()
	{
		wp_enqueue_script('chatio', $this->get_plugin_url().'js/app.js', 'jquery', $this->get_plugin_version(), true);
		wp_enqueue_style('chatio', $this->get_plugin_url().'css/styles.css', false, $this->get_plugin_version());

		wp_localize_script('chatio', 'chatioSettings', array(
			'pluginAdminUrl' => admin_url( 'admin.php?page=chatio_settings'),
			'notInstalled' => ChatIo::get_instance()->is_installed() ? 0 : 1
		));
	}

	public function admin_menu()
	{
		add_menu_page(
			'chat.io',
			'chat.io',
			'administrator',
			'chatio',
			array($this, 'chatio_settings_page'),
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMC42Ij48cGF0aCBkPSJNMi41IDE2LjloMTV2My43aC0xNXYtMy43em0xMC4zLTcuNWMtMSAxLjYtMy4yIDItNC44IDFTNiA3LjIgNyA1LjZzMy4yLTIgNC44LTFjLjQuMy43LjYgMSAxaDQuNGMtMS00LTUuMS02LjQtOS4xLTUuM1MxLjcgNS40IDIuOCA5LjRzNS4xIDYuNCA5LjEgNS4zYzIuNi0uNiA0LjYtMi42IDUuMy01LjNoLTQuNHoiIGZpbGw9IiNBMEE1QUEiLz48L3N2Zz4='
		);

		add_submenu_page(
			'chatio',
			__('Settings', 'chatio'),
			__('Settings', 'chatio'),
			'administrator',
			'chatio_settings',
			array($this, 'chatio_settings_page')
		);

		// remove the submenu that is automatically added
		if (function_exists('remove_submenu_page'))
		{
			remove_submenu_page('chatio', 'chatio');
		}

		// Settings link
		add_filter('plugin_action_links', array($this, 'chatio_settings_link'), 10, 2);
	}

	/**
	 * Displays settings page
	 */
	public function chatio_settings_page()
	{
		$this->get_helper('Settings');
	}

	public function chatio_settings_link($links, $file)
	{
		if (basename($file) !== 'chatio.php')
		{
			return $links;
		}

		$settings_link = sprintf('<a href="admin.php?page=chatio_settings">%s</a>', __('Settings'));
		array_unshift ($links, $settings_link); 
		return $links;
	}

	protected function reset_options()
	{
		delete_option('chatio_license_number');
		delete_option('chatio_email');
		$this->sendResponse(
			array(
				'removed' => true
			)
		);
	}

	protected function update_options($data)
	{
		// check if we are handling chat.io settings form
		if (isset($data['chatio_update_options']) == false)
		{
			return false;
		}

		$license_number = isset($data['chatio_license_number']) ? (int)$data['chatio_license_number'] : 0;
		$email = isset($data['chatio_login']) ? (string)$data['chatio_login'] : '';

		update_option('chatio_license_number', $license_number);
		update_option('chatio_email', $email);
		$this->sendResponse(
			array(
				'updated' => true
			)
		);
	}

	private function sendResponse($response = array())
	{
		header('Content-type: application/json');
		die(
			json_encode(
				$response
			)
		);
	}

  /**
   * Displays connect notice
   */
  public function show_connect_notice()
  {
    $this->get_helper('ConnectNotice');
  }
}