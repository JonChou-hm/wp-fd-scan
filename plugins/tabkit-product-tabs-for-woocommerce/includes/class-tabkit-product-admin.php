<?php
/**
 * Product edit screen: "Custom Tabs" panel in the Product data box.
 *
 * @package TabKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product admin UI and saving.
 */
class TabKit_Product_Admin {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'add_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'render_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Add our tab to the Product data box.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_data_tab( $tabs ) {
		$tabs['tabkit'] = array(
			'label'    => __( 'Custom Tabs', 'tabkit-product-tabs-for-woocommerce' ),
			'target'   => 'tabkit_product_data',
			'class'    => array(),
			'priority' => 90,
		);
		return $tabs;
	}

	/**
	 * Enqueue admin assets on product edit screens.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_editor();
		wp_enqueue_style( 'tabkit-admin', TABKIT_URL . 'assets/admin.css', array(), TABKIT_VERSION );
		wp_enqueue_script( 'tabkit-admin', TABKIT_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable', 'editor' ), TABKIT_VERSION, true );
		wp_localize_script(
			'tabkit-admin',
			'tabkitAdmin',
			array(
				'savedTabs'     => TabKit_Saved_Tabs::get_choices(),
				'confirmRemove' => __( 'Remove this tab from the product?', 'tabkit-product-tabs-for-woocommerce' ),
				'savedLabel'    => __( 'Saved tab', 'tabkit-product-tabs-for-woocommerce' ),
				'titleLabel'    => __( 'Tab title', 'tabkit-product-tabs-for-woocommerce' ),
				'removeLabel'   => __( 'Remove', 'tabkit-product-tabs-for-woocommerce' ),
				'editLink'      => admin_url( 'post.php?action=edit&post=' ),
				'editLabel'     => __( 'Edit saved tab', 'tabkit-product-tabs-for-woocommerce' ),
			)
		);
	}

	/**
	 * Render one custom tab row.
	 *
	 * @param array  $tab   Tab.
	 * @param string $index Row index.
	 */
	private static function render_row( $tab, $index ) {
		$name = 'tabkit_tabs[' . $index . ']';
		echo '<div class="tabkit-row" data-index="' . esc_attr( $index ) . '">';
		echo '<div class="tabkit-row-head"><span class="tabkit-handle dashicons dashicons-menu" title="' . esc_attr__( 'Drag to reorder', 'tabkit-product-tabs-for-woocommerce' ) . '"></span>';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[type]" value="' . esc_attr( $tab['type'] ) . '" />';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[key]" value="' . esc_attr( $tab['key'] ) . '" />';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[source]" value="' . esc_attr( $tab['source'] ) . '" />';
		if ( 'saved' === $tab['type'] ) {
			$title = get_the_title( (int) $tab['saved_id'] );
			echo '<input type="hidden" name="' . esc_attr( $name ) . '[saved_id]" value="' . esc_attr( (string) (int) $tab['saved_id'] ) . '" />';
			echo '<strong class="tabkit-saved-title">' . esc_html__( 'Saved tab', 'tabkit-product-tabs-for-woocommerce' ) . ': ' . esc_html( $title ) . '</strong> ';
			echo '<a href="' . esc_url( get_edit_post_link( (int) $tab['saved_id'] ) ) . '" target="_blank">' . esc_html__( 'Edit saved tab', 'tabkit-product-tabs-for-woocommerce' ) . '</a>';
		} else {
			echo '<input type="text" class="tabkit-title" name="' . esc_attr( $name ) . '[title]" value="' . esc_attr( $tab['title'] ) . '" placeholder="' . esc_attr__( 'Tab title', 'tabkit-product-tabs-for-woocommerce' ) . '" />';
		}
		echo ' <button type="button" class="button-link button-link-delete tabkit-remove">' . esc_html__( 'Remove', 'tabkit-product-tabs-for-woocommerce' ) . '</button></div>';
		if ( 'custom' === $tab['type'] ) {
			$editor_id = 'tabkit_content_' . $index;
			echo '<textarea class="tabkit-editor" id="' . esc_attr( $editor_id ) . '" name="' . esc_attr( $name ) . '[content]" rows="8">' . esc_textarea( $tab['content'] ) . '</textarea>';
		}
		echo '</div>';
	}

	/**
	 * Render the panel.
	 */
	public static function render_panel() {
		global $post;
		$tabs     = tabkit_get_product_tabs( $post->ID );
		$defaults = get_post_meta( $post->ID, TABKIT_META_DEFAULTS, true );
		$defaults = is_array( $defaults ) ? $defaults : array();
		$choices  = TabKit_Saved_Tabs::get_choices();

		echo '<div id="tabkit_product_data" class="panel woocommerce_options_panel hidden"><div class="tabkit-panel">';
		wp_nonce_field( 'tabkit_save_product', 'tabkit_nonce' );

		echo '<h3>' . esc_html__( 'Custom tabs', 'tabkit-product-tabs-for-woocommerce' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Drag tabs to reorder them. Custom tabs appear after the default WooCommerce tabs.', 'tabkit-product-tabs-for-woocommerce' ) . '</p>';
		echo '<div id="tabkit-rows">';
		foreach ( $tabs as $i => $tab ) {
			self::render_row( $tab, 'r' . $i );
		}
		echo '</div>';

		echo '<p class="tabkit-actions"><button type="button" class="button" id="tabkit-add-custom">' . esc_html__( 'Add custom tab', 'tabkit-product-tabs-for-woocommerce' ) . '</button> ';
		if ( $choices ) {
			echo '<select id="tabkit-saved-select"><option value="">' . esc_html__( 'Choose a saved tab…', 'tabkit-product-tabs-for-woocommerce' ) . '</option>';
			foreach ( $choices as $id => $title ) {
				echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( $title ) . '</option>';
			}
			echo '</select> <button type="button" class="button" id="tabkit-add-saved">' . esc_html__( 'Add saved tab', 'tabkit-product-tabs-for-woocommerce' ) . '</button>';
		} else {
			echo '<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . TabKit_Saved_Tabs::POST_TYPE ) ) . '">' . esc_html__( 'Create a saved tab to reuse it on many products', 'tabkit-product-tabs-for-woocommerce' ) . '</a>';
		}
		echo '</p>';

		echo '<h3>' . esc_html__( 'Default WooCommerce tabs', 'tabkit-product-tabs-for-woocommerce' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Leave the title empty to keep the default. Lower order numbers appear first (defaults: 10, 20, 30; custom tabs start at 50).', 'tabkit-product-tabs-for-woocommerce' ) . '</p>';
		echo '<table class="widefat tabkit-defaults"><thead><tr><th>' . esc_html__( 'Tab', 'tabkit-product-tabs-for-woocommerce' ) . '</th><th>' . esc_html__( 'Hide', 'tabkit-product-tabs-for-woocommerce' ) . '</th><th>' . esc_html__( 'New title', 'tabkit-product-tabs-for-woocommerce' ) . '</th><th>' . esc_html__( 'Order', 'tabkit-product-tabs-for-woocommerce' ) . '</th></tr></thead><tbody>';
		foreach ( tabkit_default_tab_labels() as $key => $label ) {
			$conf = isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) ? $defaults[ $key ] : array();
			$base = 'tabkit_defaults[' . $key . ']';
			echo '<tr><td>' . esc_html( $label ) . '</td>';
			echo '<td><input type="checkbox" name="' . esc_attr( $base ) . '[hidden]" value="1" ' . checked( ! empty( $conf['hidden'] ), true, false ) . ' /></td>';
			echo '<td><input type="text" name="' . esc_attr( $base ) . '[title]" value="' . esc_attr( isset( $conf['title'] ) ? $conf['title'] : '' ) . '" /></td>';
			echo '<td><input type="number" class="small-text" name="' . esc_attr( $base ) . '[priority]" value="' . esc_attr( isset( $conf['priority'] ) ? (string) $conf['priority'] : '' ) . '" /></td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	/**
	 * Save product tabs.
	 *
	 * @param int $post_id Product ID.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST['tabkit_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tabkit_nonce'] ) ), 'tabkit_save_product' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$tabs = array();
		// Sanitized per field in tabkit_sanitize_tab().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = isset( $_POST['tabkit_tabs'] ) && is_array( $_POST['tabkit_tabs'] ) ? wp_unslash( $_POST['tabkit_tabs'] ) : array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = tabkit_sanitize_tab( $row );
			if ( $clean ) {
				$tabs[] = $clean;
			}
		}
		if ( $tabs ) {
			update_post_meta( $post_id, TABKIT_META_TABS, $tabs );
		} else {
			delete_post_meta( $post_id, TABKIT_META_TABS );
		}

		$defaults = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_def = isset( $_POST['tabkit_defaults'] ) && is_array( $_POST['tabkit_defaults'] ) ? wp_unslash( $_POST['tabkit_defaults'] ) : array();
		foreach ( array_keys( tabkit_default_tab_labels() ) as $key ) {
			$conf = isset( $raw_def[ $key ] ) && is_array( $raw_def[ $key ] ) ? $raw_def[ $key ] : array();
			$item = array(
				'hidden'   => empty( $conf['hidden'] ) ? 0 : 1,
				'title'    => isset( $conf['title'] ) ? sanitize_text_field( $conf['title'] ) : '',
				'priority' => ( isset( $conf['priority'] ) && '' !== $conf['priority'] ) ? (int) $conf['priority'] : '',
			);
			if ( $item['hidden'] || '' !== $item['title'] || '' !== $item['priority'] ) {
				$defaults[ $key ] = $item;
			}
		}
		if ( $defaults ) {
			update_post_meta( $post_id, TABKIT_META_DEFAULTS, $defaults );
		} else {
			delete_post_meta( $post_id, TABKIT_META_DEFAULTS );
		}
	}
}
