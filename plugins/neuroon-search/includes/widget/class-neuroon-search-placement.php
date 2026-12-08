<?php

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Search_Placement {

	const OPTION_SEARCH_PAGE_ID   = 'neuroon_search_page_id';
	const OPTION_GLOBAL_BUBBLE    = 'neuroon_global_bubble_enabled';
	const OPTION_MENU_BLOCK_HOOKS = 'neuroon_menu_block_hooks_enabled';
	const ACTION_CREATE_PAGE      = 'neuroon_create_search_page';
	const BLOCK_HOOKS_MIN_VERSION = '6.4';
	const SEARCH_BLOCK            = 'neuroon/search';
	const NAVIGATION_BLOCK        = 'core/navigation';
	const SEARCH_SHORTCODE        = 'neuroon_search';

	private static $headerNavigationClaimed = false;

	public static function init() {
		add_action('admin_post_' . self::ACTION_CREATE_PAGE, array(__CLASS__, 'handle_create_page'));
		add_action('wp_enqueue_scripts', array(__CLASS__, 'prepare_global_bubble'), 20);
		add_action('wp_footer', array(__CLASS__, 'render_global_bubble'), 5);
	}

	public static function mark_new_install_defaults() {
		if (self::has_previous_install()) {
			return;
		}

		if (null === get_option(self::OPTION_GLOBAL_BUBBLE, null)) {
			update_option(self::OPTION_GLOBAL_BUBBLE, '1', false);
		}

		if (null === get_option(self::OPTION_MENU_BLOCK_HOOKS, null)) {
			update_option(self::OPTION_MENU_BLOCK_HOOKS, '1', false);
		}
	}

	public static function has_previous_install() {
		return null !== get_option('neuroon_plugin_version', null)
			|| null !== get_option('neuroon_verified', null)
			|| null !== get_option('neuroon_api_key', null);
	}

	public static function is_global_bubble_enabled() {
		return '1' === get_option(self::OPTION_GLOBAL_BUBBLE, '0');
	}

	public static function is_global_bubble_active() {
		return self::is_global_bubble_enabled()
			&& 'bubble' === get_option('neuroon_widget_launcher_style', 'inline')
			&& Neuroon_Widget_Token::is_valid_config()
			&& !Neuroon_Widget_Token::store_has_no_gem();
	}

	public static function prepare_global_bubble() {
		if (!self::is_global_bubble_active()) {
			return;
		}

		Neuroon_Widget_Manager::enqueue_assets();
	}

	public static function render_global_bubble() {
		if (!self::is_global_bubble_active() || Neuroon_Widget_Manager::get_instance_count() > 0) {
			return;
		}

		echo wp_kses(Neuroon_Widget_Manager::render(array('class' => 'neuroon-global-bubble')), Neuroon_Widget_Manager::get_allowed_html());
	}

	public static function is_block_hooks_enabled() {
		return '1' === get_option(self::OPTION_MENU_BLOCK_HOOKS, '0');
	}

	public static function get_navigation_status() {
		if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
			return 'classic';
		}

		global $wp_version;

		if (version_compare($wp_version, self::BLOCK_HOOKS_MIN_VERSION, '<')) {
			return 'unsupported';
		}

		return 'available';
	}

	public static function is_menu_block_hooks_active() {
		return self::is_block_hooks_enabled() && Neuroon_Widget_Menu::is_enabled();
	}

	public static function save_settings($data) {
		update_option(self::OPTION_GLOBAL_BUBBLE, !empty($data['global_bubble']) ? '1' : '0');

		if (array_key_exists('menu_block_hooks', $data)) {
			update_option(self::OPTION_MENU_BLOCK_HOOKS, !empty($data['menu_block_hooks']) ? '1' : '0');
		}

		return true;
	}

	public static function get_search_page_id() {
		$page_id = absint(get_option(self::OPTION_SEARCH_PAGE_ID, 0));
		if (0 === $page_id) {
			return self::adopt_published_search_page();
		}

		$status = get_post_status($page_id);
		if (false === $status || 'trash' === $status) {
			return 0;
		}

		return $page_id;
	}

	private static function adopt_published_search_page() {
		$page_id = self::find_published_search_page_id();
		if ($page_id > 0) {
			update_option(self::OPTION_SEARCH_PAGE_ID, $page_id, false);
		}

		return $page_id;
	}

	private static function find_published_search_page_id() {
		$candidates = get_posts(array(
			'post_type'        => 'page',
			'post_status'      => 'publish',
			'posts_per_page'   => 50,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			's'                => 'neuroon',
			'fields'           => 'ids',
		));

		foreach ($candidates as $candidate_id) {
			$content = (string) get_post_field('post_content', $candidate_id);
			if (has_shortcode($content, self::SEARCH_SHORTCODE) || has_block(self::SEARCH_BLOCK, $content)) {
				return (int) $candidate_id;
			}
		}

		return 0;
	}

	public static function ensure_search_page() {
		$existing_page_id = self::get_search_page_id();
		if ($existing_page_id > 0) {
			return $existing_page_id;
		}

		$page_id = wp_insert_post(array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => __('Search', 'neuroon-search'),
			'post_content' => serialize_block(array(
				'blockName'    => self::SEARCH_BLOCK,
				'attrs'        => array('launcherStyle' => 'inline'),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)),
		), true);

		if (is_wp_error($page_id)) {
			return $page_id;
		}

		update_option(self::OPTION_SEARCH_PAGE_ID, (int) $page_id, false);

		return (int) $page_id;
	}

	public static function get_create_page_url($origen = '') {
		$url = admin_url('admin-post.php?action=' . self::ACTION_CREATE_PAGE);
		if ('' !== $origen) {
			$url = add_query_arg('origen', $origen, $url);
		}

		return wp_nonce_url($url, self::ACTION_CREATE_PAGE);
	}

	public static function handle_create_page() {
		check_admin_referer(self::ACTION_CREATE_PAGE);

		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('You do not have permission to modify this setting.', 'neuroon-search'));
		}

		$origen = isset($_GET['origen']) ? sanitize_key(wp_unslash($_GET['origen'])) : '';
		$result = self::ensure_search_page();
		if (is_wp_error($result)) {
			$notice = array(
				'type'    => 'error',
				'message' => sprintf(
					/* translators: %s: error message returned by WordPress */
					__('We could not create the search page: %s', 'neuroon-search'),
					$result->get_error_message()
				),
			);
		} else {
			$notice = array(
				'type'    => 'success',
				'message' => __('The search page is ready. Open it to check that the search works.', 'neuroon-search'),
			);
		}

		set_transient('neuroon_admin_notice', $notice, 45);

		if ('asistente' === $origen) {
			wp_safe_redirect(admin_url('admin.php?page=neuroon&neuroon_wizard=catalogue&neuroon_wizard_paso=4'));
			exit;
		}

		wp_safe_redirect(admin_url('admin.php?page=neuroon-search&tab=widget&widget_tab=integration'));
		exit;
	}

	public static function add_search_block_to_navigation($hooked_block_types, $relative_position, $anchor_block_type) {
		$expected_position = 'start' === Neuroon_Widget_Menu::get_position() ? 'first_child' : 'last_child';

		if (self::NAVIGATION_BLOCK !== $anchor_block_type || $expected_position !== $relative_position) {
			return $hooked_block_types;
		}

		$hooked_block_types[] = self::SEARCH_BLOCK;

		return $hooked_block_types;
	}

	public static function configure_navigation_search_block($parsed_block, ...$hook_arguments) {
		$context = isset($hook_arguments[3]) ? $hook_arguments[3] : null;
		if (!self::is_header_navigation($context)) {
			return null;
		}

		$attrs = isset($parsed_block['attrs']) && is_array($parsed_block['attrs']) ? $parsed_block['attrs'] : array();

		$attrs['launcherStyle'] = 'inline';
		$attrs['layout']        = Neuroon_Widget_Menu::get_layout();
		$attrs['theme']         = Neuroon_Widget_Menu::get_theme();

		$placeholder = Neuroon_Widget_Menu::get_placeholder();
		if ('' !== $placeholder) {
			$attrs['placeholder'] = $placeholder;
		}

		$parsed_block['attrs'] = $attrs;

		return $parsed_block;
	}

	private static function is_header_navigation($context) {
		$areaKnown = is_object($context) && isset($context->area) && 'uncategorized' !== $context->area;
		if ($areaKnown && 'header' !== $context->area) {
			return false;
		}

		if (!$areaKnown && self::$headerNavigationClaimed) {
			return false;
		}

		self::$headerNavigationClaimed = true;

		return true;
	}
}
