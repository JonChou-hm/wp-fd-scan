<?php
/**
 * Settings page (Products > Tabs Settings) with the migration tool.
 *
 * @package TabKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class TabKit_Settings {

	const SLUG = 'tabkit-settings';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TABKIT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings page URL.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'edit.php?post_type=product&page=' . self::SLUG );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'tabkit-product-tabs-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the menu item.
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'Product Tabs Settings', 'tabkit-product-tabs-for-woocommerce' ),
			__( 'Tabs Settings', 'tabkit-product-tabs-for-woocommerce' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Register the setting.
	 */
	public static function register() {
		register_setting(
			'tabkit_settings_group',
			TABKIT_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'content_filter' => ( isset( $input['content_filter'] ) && 'basic' === $input['content_filter'] ) ? 'basic' : 'the_content',
			'show_heading'   => empty( $input['show_heading'] ) ? 0 : 1,
			'delete_data'    => empty( $input['delete_data'] ) ? 0 : 1,
		);
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s = tabkit_get_settings();
		echo '<div class="wrap"><h1>' . esc_html__( 'Product Tabs Settings', 'tabkit-product-tabs-for-woocommerce' ) . '</h1>';

		echo '<form method="post" action="options.php">';
		settings_fields( 'tabkit_settings_group' );
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row">' . esc_html__( 'Tab content formatting', 'tabkit-product-tabs-for-woocommerce' ) . '</th><td>';
		echo '<label><input type="radio" name="' . esc_attr( TABKIT_OPTION ) . '[content_filter]" value="the_content" ' . checked( $s['content_filter'], 'the_content', false ) . ' /> ' . esc_html__( 'Full (same as post content: blocks, embeds, shortcodes)', 'tabkit-product-tabs-for-woocommerce' ) . '</label><br />';
		echo '<label><input type="radio" name="' . esc_attr( TABKIT_OPTION ) . '[content_filter]" value="basic" ' . checked( $s['content_filter'], 'basic', false ) . ' /> ' . esc_html__( 'Basic (paragraphs and shortcodes only — use this if other plugins add unwanted content to tabs)', 'tabkit-product-tabs-for-woocommerce' ) . '</label></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Tab heading', 'tabkit-product-tabs-for-woocommerce' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( TABKIT_OPTION ) . '[show_heading]" value="1" ' . checked( $s['show_heading'], 1, false ) . ' /> ' . esc_html__( 'Show the tab title as a heading inside the tab', 'tabkit-product-tabs-for-woocommerce' ) . '</label></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Uninstall', 'tabkit-product-tabs-for-woocommerce' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( TABKIT_OPTION ) . '[delete_data]" value="1" ' . checked( $s['delete_data'], 1, false ) . ' /> ' . esc_html__( 'Delete all TabKit data when the plugin is deleted', 'tabkit-product-tabs-for-woocommerce' ) . '</label></td></tr>';
		echo '</table>';
		submit_button();
		echo '</form>';

		// Migration.
		echo '<hr /><h2>' . esc_html__( 'Migrate from YIKES Custom Product Tabs', 'tabkit-product-tabs-for-woocommerce' ) . '</h2>';
		$found = TabKit_Migration::detect();
		if ( ! $found['products'] && ! $found['saved'] ) {
			echo '<p>' . esc_html__( 'No YIKES Custom Product Tabs data was found on this site.', 'tabkit-product-tabs-for-woocommerce' ) . '</p>';
		} else {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: number of products, 2: number of saved tabs. */
					__( 'Found tabs on %1$d products and %2$d saved tabs.', 'tabkit-product-tabs-for-woocommerce' ),
					$found['products'],
					$found['saved']
				)
			) . '</p>';
			echo '<p>' . esc_html__( 'The migration copies the data. The original YIKES data is not changed or deleted, and you can run it again safely: tabs that were already imported are skipped. After checking your products, you can deactivate the YIKES plugin.', 'tabkit-product-tabs-for-woocommerce' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="tabkit_migrate_yikes" />';
			wp_nonce_field( 'tabkit_migrate_yikes' );
			submit_button( __( 'Migrate now', 'tabkit-product-tabs-for-woocommerce' ), 'primary', 'submit', false );
			echo '</form>';
		}

		$report = get_option( TabKit_Migration::REPORT_OPTION );
		if ( is_array( $report ) ) {
			echo '<h3>' . esc_html__( 'Last migration result', 'tabkit-product-tabs-for-woocommerce' ) . '</h3><ul class="ul-disc">';
			$lines = array(
				/* translators: %d: count. */
				__( 'Saved tabs created: %d', 'tabkit-product-tabs-for-woocommerce' )            => $report['saved_created'],
				/* translators: %d: count. */
				__( 'Saved tabs already imported (skipped): %d', 'tabkit-product-tabs-for-woocommerce' ) => $report['saved_skipped'],
				/* translators: %d: count. */
				__( 'Products processed: %d', 'tabkit-product-tabs-for-woocommerce' )            => $report['products'],
				/* translators: %d: count. */
				__( 'Product tabs imported: %d', 'tabkit-product-tabs-for-woocommerce' )         => $report['tabs_imported'],
				/* translators: %d: count. */
				__( 'Product tabs already imported (skipped): %d', 'tabkit-product-tabs-for-woocommerce' ) => $report['tabs_skipped'],
			);
			foreach ( $lines as $format => $count ) {
				echo '<li>' . esc_html( sprintf( $format, (int) $count ) ) . '</li>';
			}
			echo '</ul><p class="description">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $report['time'] ) ) . '</p>';
		}

		// TabKit Pro waitlist: a plain link, shown only on this settings page.
		echo '<hr /><div class="tabkit-pro-waitlist" style="max-width:640px;padding:8px 12px;border:1px solid #dcdcde;background:#fff;">';
		echo '<p>' . esc_html__( 'TabKit Pro is coming: tab templates, conditional tabs by category/tag, and more.', 'tabkit-product-tabs-for-woocommerce' ) . ' ';
		echo '<a href="' . esc_url( 'https://forms.gle/4u4jFR7qLSk5eSZB6' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Join the waitlist', 'tabkit-product-tabs-for-woocommerce' ) . '</a></p>';
		echo '</div>';
		echo '</div>';
	}
}
