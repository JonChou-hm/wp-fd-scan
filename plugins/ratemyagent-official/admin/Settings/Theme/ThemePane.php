<?php

namespace RMA\Admin\Settings\Theme;

defined( 'ABSPATH' ) || exit;

use Rma\Helpers\TemplateHelpers;
use Rma\Options\RmaOptions;

class ThemePane
{
	const MENU_SLUG = 'rma-settings-theme';

	private const  INPUTS = [
		'star'           => 'rma_review_theme_star',
		'text_primary'   => 'rma_review_theme_text_primary',
		'text_secondary' => 'rma_review_theme_text_secondary',
		'bg'             => 'rma_review_theme_bg',
		'pagination'     => 'rma_review_pagination',
		'update_action'  => 'rma_admin_update_review_theme',
	];

	private const NONCE_KEY = 'rma-advanged-settings';


	public function __construct()
	{
		add_action('admin_menu', [self::class, 'add_submenu_item']);
	}

	public static function add_submenu_item()
	{
		add_submenu_page(
			'rma-settings',
			__('RateMyAgent theme settings', 'ratemyagent-official'),
			__('Theme', 'ratemyagent-official'),
			'edit_pages',
			self::MENU_SLUG,
			[self::class, 'render'],
			null
		);
	}


	public static function render(): void
	{
		$path         = dirname(__FILE__) . '/partial.php';
		$inputs       = (object) self::INPUTS;
		$notification = null;

		if (self::hasAction($inputs->update_action)) {
			$star = self::getColorFromPost($inputs->star);
			$text_primary = self::getColorFromPost($inputs->text_primary);
			$text_secondary = self::getColorFromPost($inputs->text_secondary);
			$bg = self::getColorFromPost($inputs->bg);
			$pagination = self::getColorFromPost($inputs->pagination);
			$notification = self::update($star, $text_primary, $text_secondary, $bg, $pagination);
		}

		$data = [
			'notification' 	=> $notification,
			'theme'        	=> RmaOptions::get_options()->review_theme,
			'inputs'       	=> $inputs,
			'nonce_key'   	=> self::NONCE_KEY,
		];

		echo wp_kses(TemplateHelpers::render_partial($path, $data), TemplateHelpers::allowed_html());
	}

	private static function getColorFromPost(string $key)
	{
		check_admin_referer(self::NONCE_KEY);
		return (isset($_POST[$key]))
			? sanitize_hex_color(wp_unslash($_POST[$key]))
			: '#000000';
	}


	private static function update(string $star, string $text_primary, string $text_secondary, string $bg, string $pagination)
	{
		RmaOptions::set_review_theme(compact('star', 'text_primary', 'text_secondary', 'bg', 'pagination'));

		return TemplateHelpers::notification('success', __('Theme settings have been updated', 'ratemyagent-official'));
	}

	private static function hasAction(string $action): bool
	{
		if (!isset($_POST[$action])) {
			return false;
		}
		check_admin_referer(self::NONCE_KEY);
		return wp_validate_boolean(boolval(wp_unslash($_POST[$action])));
	}
}
