<?php

/**
 * Admin Hooks for AjaxPress
 *
 * @package AjaxPress
 * @since 2.0.0
 */
// Namespace.
namespace AjaxPress\Admin;

// Exit if access directly.
defined('ABSPATH') || die('Uhu, we don\'t do this here');

/**
 * Admin Hooks for AjaxPress
 */
class Hooks extends \AjaxPress\Base {


	/**
	 * Register actions.
	 */
	public function actions() {
		add_action('admin_menu', array( $this, 'register_admin_menu' ));
	}

	/**
	 * Filters.
	 */
	public function filters() {
		add_filter( 'plugin_action_links_' . plugin_basename(AJAXPRESS), array( $this, 'plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2);

		// Admin footer text - only on AjaxPress page
		add_action( 'current_screen', array( $this, 'maybe_add_footer_filters' ) );
	}

	/**
	 * Add footer filters only on AjaxPress page.
	 */
	public function maybe_add_footer_filters() {
		if ( $this->is_ajaxpress_page() ) {
			add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ) );
			add_filter( 'update_footer', array( $this, 'update_footer' ), 999 );
		}
	}

	/**
	 * Add admin menu
	 */
	public function register_admin_menu() {
		add_options_page(
			__('AjaxPress Settings', 'ajaxpress'),
			__('AjaxPress', 'ajaxpress'),
			'manage_options',
			'ajaxpress',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Settings page
	 */
	public function render_settings_page() {
		echo '<div id="ajaxpress-app"></div>';
	}

	/**
	 * Plugin action links
	 *
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {

		// Unshift settings.
		array_unshift(
			$links,
			wp_sprintf(
				'<a href="%s">%s</a>',
				admin_url('options-general.php?page=ajaxpress'),
				__('Settings', 'ajaxpress')
			)
		);

		return $links;
	}

	/**
	 * Check if current page is AjaxPress admin page.
	 *
	 * @return bool
	 */
	private function is_ajaxpress_page() {
		$screen = \get_current_screen();
		return $screen && strpos( $screen->id, 'ajaxpress' ) !== false;
	}

	/**
	 * Admin footer text.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public function admin_footer_text( $text ) {
		return 'AjaxPress ' . AJAXPRESS_VERSION;
	}

	/**
	 * Update footer.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public function update_footer( $text ) {
		return 'AjaxPress ' . AJAXPRESS_VERSION;
	}

	/**
	 * Plugin install action link.
	 *
	 * @param array $action_links Action link.
	 * @param string $plugin The plugin.
	 * @return array
	 */
	public function plugin_row_meta( $action_links, $plugin ) {

		if ( 'ajaxpress/ajaxpress.php' === $plugin && ! $this->is_license_active() ) {

			array_push( $action_links, wp_sprintf(
				'<a style="color: rgb(99 102 241); font-weight: 500;" href="%s">%s</a>',
				admin_url( 'options-general.php?page=ajaxpress#/license'),
				__('Activate License', 'ajaxpress')
			));
		}
		return $action_links;
	}
}

// Let's start.
Hooks::start();
