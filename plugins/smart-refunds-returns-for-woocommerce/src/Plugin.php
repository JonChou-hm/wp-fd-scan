<?php
/**
 * Plugin main class.
 *
 * @package SmartRefundsReturns
 */

namespace HeadPlus\SmartRefunds;

use SrwVendor\Core\Integration;
use SrwVendor\PluginBuilder\Plugin\AbstractPlugin;
use SrwVendor\PluginBuilder\Plugin\Activateable;
use SrwVendor\PluginBuilder\Plugin\HookableCollection;
use SrwVendor\PluginBuilder\Plugin\HookableParent;
use SrwVendor\Srw_Plugin_Info;

/**
 * Main plugin class. The most important flow decisions are made here.
 */
class Plugin extends AbstractPlugin implements HookableCollection, Activateable {

	use HookableParent;

	/**
	 * @param Srw_Plugin_Info $plugin_info Plugin data.
	 */
	public function __construct( $plugin_info ) {
		$this->plugin_info = $plugin_info;
		parent::__construct( $this->plugin_info );

		$this->settings_url = admin_url( 'admin.php?page=wc-settings&tab=smart_refunds' );
		$this->docs_url     = Urls::DOCS_URL;
		$this->support_url  = Urls::SUPPORT_URL;
	}

	/**
	 * Integrate with WordPress and with other plugins using action/filter system.
	 *
	 * @return void
	 */
	public function hooks() {
		parent::hooks();
		$this->add_hookable( new Integration() );
		$this->hooks_on_hookable_objects();
	}

	/**
	 * @return void
	 */
	public function activate() {
		flush_rewrite_rules();
	}
}
