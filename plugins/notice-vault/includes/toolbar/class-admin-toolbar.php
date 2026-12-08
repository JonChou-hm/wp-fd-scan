<?php
/**
 * Admin Toolbar Class
 *
 * Adds notice counter to WordPress admin bar.
 *
 * @package Notice_Vault
 * @subpackage Toolbar
 */

namespace Notice_Vault\Toolbar;

use Notice_Vault\Notices\Notice_Storage;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Toolbar Class
 *
 * Integrates with WordPress admin bar.
 *
 * @since 1.0.0
 */
class Admin_Toolbar {

	/**
	 * Notice Storage instance.
	 *
	 * @var \Notice_Vault\Notices\Notice_Storage
	 */
	protected $storage;

	/**
	 * Constructor.
	 *
	 * @param \Notice_Vault\Notices\Notice_Storage $storage Notice Storage instance.
	 */
	public function __construct( $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Add toolbar item to admin bar.
	 *
	 * @since 1.0.0
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @return void
	 */
	public function add_toolbar_item( $wp_admin_bar ) {
		// Admin-only feature: don't show the toolbar item to users who can't manage options.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Get unread notice count.
		$count = $this->storage->get_unread_count();

		// Build title with count.
		$title = $this->get_toolbar_title( $count );

		// Add parent menu item.
		$wp_admin_bar->add_node(
			array(
				'id'    => 'notice-vault-notices',
				'title' => $title,
				'href'  => '#',
				'meta'  => array(
					'class' => 'notice-vault-toolbar-item',
					'title' => __( 'View Notices', 'notice-vault' ),
				),
			)
		);

		// Add submenu items if there are notices.
		if ( $count > 0 ) {
			$this->add_submenu_items( $wp_admin_bar );
		}
	}

	/**
	 * Get toolbar title with count badge.
	 *
	 * @since 1.0.0
	 * @param int $count Notice count.
	 * @return string HTML title.
	 */
	private function get_toolbar_title( $count ) {
		$icon = '<span class="ab-icon dashicons dashicons-bell"></span>';
		$text = esc_html__( 'Notices', 'notice-vault' );
		// Always render the badge element — hidden via inline style when there's
		// nothing to show — so JS can update it from 0 to N without needing to
		// inject the element. Without this, going from 0 unread to N unread
		// (e.g. after a future "refresh" action) would silently fail to update.
		$badge = sprintf(
			'<span class="notice-vault-count-badge"%1$s>%2$s</span>',
			$count > 0 ? '' : ' style="display:none;"',
			esc_html( (string) $count )
		);
		return $icon . '<span class="ab-label">' . $text . '</span>' . $badge;
	}

	/**
	 * Add submenu items.
	 *
	 * @since 1.0.0
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @return void
	 */
	private function add_submenu_items( $wp_admin_bar ) {
		// Get recent notices (limit to 5).
		// 'preview' skips the MEDIUMTEXT `html` column: the toolbar only renders a
		// short text excerpt, so pulling full notice markup on every admin page
		// load was pure overhead.
		$notices = $this->storage->get_all(
			array(
				'is_read' => false,
				'limit'   => 5,
				'columns' => 'preview',
			)
		);

		foreach ( $notices as $notice ) {
			$wp_admin_bar->add_node(
				array(
					'parent' => 'notice-vault-notices',
					'id'     => 'notice-vault-notice-' . $notice['id'],
					'title'  => $this->get_notice_preview( $notice ),
					'href'   => '#',
					// Only `class`, `html` and `tabindex` meta are rendered by
					// WP_Admin_Bar::_render_item(); data-* keys were silently dropped.
					// A preview click opens the popup (popup.js binds the parent node).
					'meta'   => array(
						'class' => 'notice-vault-notice-preview',
					),
				)
			);
		}

		// Add "View All" link.
		$wp_admin_bar->add_node(
			array(
				'parent' => 'notice-vault-notices',
				'id'     => 'notice-vault-view-all',
				'title'  => esc_html__( 'View All Notices', 'notice-vault' ),
				'href'   => '#',
				'meta'   => array(
					'class' => 'notice-vault-view-all',
				),
			)
		);
	}

	/**
	 * Get notice preview text.
	 *
	 * @since 1.0.0
	 * @param array $notice Notice data.
	 * @return string Preview HTML.
	 */
	private function get_notice_preview( $notice ) {
		$content = isset( $notice['content'] ) ? $notice['content'] : '';

		// Strip tags to prevent broken HTML when truncating.
		$content = wp_strip_all_tags( $content );

		// Truncate to 50 characters.
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $content ) : strlen( $content );
		if ( $length > 50 ) {
			$content = ( function_exists( 'mb_substr' ) ? mb_substr( $content, 0, 50 ) : substr( $content, 0, 50 ) ) . '...';
		}

		// Get icon.
		$icon_class = \Notice_Vault\Notices\Notice_Classifier::get_icon( $notice['type'] );

		return sprintf(
			'<span class="dashicons %s"></span> %s',
			esc_attr( $icon_class ),
			esc_html( $content )
		);
	}
}
