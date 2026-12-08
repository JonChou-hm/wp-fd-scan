<?php

namespace Rma\Admin\Settings\General;

defined( 'ABSPATH' ) || exit;

use Rma\Admin\Settings\General\AdvancedTab\AdvancedSettings;
use Rma\Admin\Settings\General\SettingsTab\Settings;
use Rma\Helpers\TemplateHelpers;

class GeneralPage
{
	private const MENU_SLUG = 'rma-settings';

	private const NONCE_KEY = RMA_NONCE_KEY;

	public function __construct()
	{
		add_action('admin_menu', [self::class, 'add_menu_item']);
	}

	static function add_menu_item()
	{
		//we use the same slug as the parent in order to have a different menu item as the first child (ie not RateMyAgent> RateMyAgent
		add_submenu_page(
			self::MENU_SLUG,
			__('ratemyagent-official', 'ratemyagent-official'),
			__('Api', 'ratemyagent-official'),
			'edit_pages',
			self::MENU_SLUG,
			[
				self::class,
				'render'
			]
		);
	}

	static function render()
	{
		$template = dirname(__FILE__) . '/partial.php';
		$nonce_key = self::NONCE_KEY;
		$page     = self::MENU_SLUG;
		$tab      = (isset($_GET['tab']) && check_admin_referer($nonce_key)) ? sanitize_text_field(wp_unslash($_GET['tab'])) : null;
		$content  = self::get_tab_content($tab);

		echo wp_kses(TemplateHelpers::render_partial($template, compact('page', 'tab', 'content', 'nonce_key')), TemplateHelpers::allowed_html());
	}

	private static function get_tab_content($tab)
	{
		switch ($tab) {
			case 'advanced':
				return AdvancedSettings::handle_tab();
			default:
				return Settings::handle_tab();
		}
	}
}
