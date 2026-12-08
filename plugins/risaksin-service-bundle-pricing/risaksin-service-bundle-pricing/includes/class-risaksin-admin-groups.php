<?php
/**
 * Admin: Service groups tab (list, add, edit, delete).
 *
 * @package RisaksinServiceBundlePricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class RISAKSIN_Admin_Groups
 */
class RISAKSIN_Admin_Groups {

	/**
	 * Error from a failed save, shown above the form.
	 *
	 * @var WP_Error|null
	 */
	protected $error = null;

	/**
	 * Values from a failed save, so the form keeps what was entered.
	 *
	 * @var array|null
	 */
	protected $posted = null;

	/**
	 * Run an action. Called on the page's load hook, before output.
	 *
	 * @param string $action save_group or delete_group.
	 */
	public function handle( $action ) {
		if ( 'save_group' === $action ) {
			$this->save();
		} elseif ( 'delete_group' === $action ) {
			$this->delete();
		}
	}

	/**
	 * Save the submitted group.
	 */
	protected function save() {
		check_admin_referer( 'risaksin_save_group' );

		$slug = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
		$raw  = array(
			'label'        => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'category_ids' => isset( $_POST['category_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['category_ids'] ) ) : array(),
			'products'     => isset( $_POST['products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['products'] ) ) : array(),
		);

		$result = RISAKSIN_Store::save_group( $slug, $raw );
		if ( is_wp_error( $result ) ) {
			$this->error  = $result;
			$this->posted = RISAKSIN_Store::sanitize_group( $raw );
			return;
		}

		RISAKSIN_Admin::redirect( 'groups', 'group_saved' );
	}

	/**
	 * Delete a group from a nonce-protected link.
	 */
	protected function delete() {
		$slug = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce for this group is checked on the next line.
		check_admin_referer( 'risaksin_delete_group_' . $slug );

		$result = RISAKSIN_Store::delete_group( $slug );

		if ( false === $result ) {
			RISAKSIN_Admin::redirect( 'groups', 'not_found' );
		}

		RISAKSIN_Admin::redirect( 'groups', 'group_deleted', array( 'risaksin_count' => $result ) );
	}

	/**
	 * Render the tab: the form when adding or editing, otherwise the list.
	 */
	public function render() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.

		if ( null !== $this->posted || in_array( $action, array( 'new', 'edit' ), true ) ) {
			$this->render_form();
			return;
		}

		$this->render_list();
	}

	/**
	 * List of service groups.
	 */
	protected function render_list() {
		$groups = RISAKSIN_Store::get_groups();

		echo '<p class="risaksin-intro">' . esc_html__( 'A service group is a set of products that count as one service, such as "Cardboard recycling". You pick products by category, one by one, or both. Discounts are then built from these groups.', 'risaksin-service-bundle-pricing' ) . '</p>';

		if ( empty( $groups ) ) {
			echo '<div class="risaksin-empty"><p><strong>' . esc_html__( 'No service groups yet.', 'risaksin-service-bundle-pricing' ) . '</strong></p>';
			echo '<p>' . esc_html__( 'Add one group for each service you sell, then create a discount for the services customers buy together.', 'risaksin-service-bundle-pricing' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url(
				RISAKSIN_Admin::page_url(
					array(
						'tab'    => 'groups',
						'action' => 'new',
					)
				)
			) . '">' . esc_html__( 'Add service group', 'risaksin-service-bundle-pricing' ) . '</a></p></div>';
			return;
		}

		echo '<table class="widefat striped risaksin-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Name', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Categories', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Products', 'risaksin-service-bundle-pricing' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $groups as $slug => $group ) {
			$slug       = (string) $slug;
			$edit_url   = RISAKSIN_Admin::page_url(
				array(
					'tab'    => 'groups',
					'action' => 'edit',
					'group'  => $slug,
				)
			);
			$delete_url = wp_nonce_url(
				RISAKSIN_Admin::page_url(
					array(
						'tab'             => 'groups',
						'risaksin_action' => 'delete_group',
						'group'           => $slug,
					)
				),
				'risaksin_delete_group_' . $slug
			);
			$label      = isset( $group['label'] ) ? (string) $group['label'] : $slug;

			echo '<tr><td class="column-primary"><strong><a href="' . esc_url( $edit_url ) . '">' . esc_html( $label ) . '</a></strong>';
			/* translators: %s: service group name */
			echo '<div class="row-actions"><span class="edit"><a href="' . esc_url( $edit_url ) . '" aria-label="' . esc_attr( sprintf( __( 'Edit %s', 'risaksin-service-bundle-pricing' ), $label ) ) . '">' . esc_html__( 'Edit', 'risaksin-service-bundle-pricing' ) . '</a> | </span>';
			/* translators: %s: service group name */
			echo '<span class="trash"><a href="' . esc_url( $delete_url ) . '" class="submitdelete" aria-label="' . esc_attr( sprintf( __( 'Delete %s', 'risaksin-service-bundle-pricing' ), $label ) ) . '" onclick="return window.confirm(\'' . esc_js( __( 'Delete this service group? Discounts that use it as a condition will be turned off.', 'risaksin-service-bundle-pricing' ) ) . '\');">' . esc_html__( 'Delete', 'risaksin-service-bundle-pricing' ) . '</a></span></div></td>';
			echo '<td>' . esc_html( $this->category_names( isset( $group['category_ids'] ) ? (array) $group['category_ids'] : array() ) ) . '</td>';
			echo '<td>' . esc_html( $this->product_names( isset( $group['products'] ) ? (array) $group['products'] : array() ) ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Add / edit form.
	 */
	protected function render_form() {
		$slug  = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$group = RISAKSIN_Store::get_group( $slug );

		if ( '' !== $slug && null === $group && null === $this->posted ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'That service group no longer exists.', 'risaksin-service-bundle-pricing' ) . '</p></div>';
			echo '<p><a href="' . esc_url( RISAKSIN_Admin::page_url( array( 'tab' => 'groups' ) ) ) . '">' . esc_html__( 'Back to service groups', 'risaksin-service-bundle-pricing' ) . '</a></p>';
			return;
		}
		if ( null === $group ) {
			$slug = '';
		}

		$values = null !== $this->posted ? $this->posted : wp_parse_args(
			(array) $group,
			array(
				'label'        => '',
				'category_ids' => array(),
				'products'     => array(),
			)
		);

		echo '<h2>' . esc_html( '' === $slug ? __( 'Add service group', 'risaksin-service-bundle-pricing' ) : __( 'Edit service group', 'risaksin-service-bundle-pricing' ) ) . '</h2>';

		if ( $this->error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $this->error->get_error_message() ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url(
			RISAKSIN_Admin::page_url(
				array_filter(
					array(
						'tab'    => 'groups',
						'action' => '' === $slug ? 'new' : 'edit',
						'group'  => $slug,
					)
				)
			)
		) . '">';
		wp_nonce_field( 'risaksin_save_group' );
		echo '<input type="hidden" name="risaksin_action" value="save_group">';
		echo '<input type="hidden" name="group" value="' . esc_attr( $slug ) . '">';

		echo '<table class="form-table" role="presentation"><tbody>';

		// Name.
		echo '<tr><th scope="row"><label for="risaksin-label">' . esc_html__( 'Name', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<input type="text" id="risaksin-label" name="label" class="regular-text" value="' . esc_attr( $values['label'] ) . '" required>';
		echo '<p class="description">' . esc_html__( 'For example "Cardboard recycling". Only you see this name.', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		// Categories.
		echo '<tr><th scope="row"><label for="risaksin-categories">' . esc_html__( 'Categories', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<select id="risaksin-categories" name="category_ids[]" class="wc-enhanced-select risaksin-select" multiple="multiple" data-placeholder="' . esc_attr__( 'Choose categories…', 'risaksin-service-bundle-pricing' ) . '">';
		$selected_categories = array_map( 'intval', (array) $values['category_ids'] );
		foreach ( self::category_options() as $term_id => $name ) {
			echo '<option value="' . esc_attr( $term_id ) . '"' . selected( in_array( (int) $term_id, $selected_categories, true ), true, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Every product in these categories, and in their sub-categories, belongs to this group.', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		// Products.
		echo '<tr><th scope="row"><label for="risaksin-products">' . esc_html__( 'Products', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<select id="risaksin-products" name="products[]" class="wc-product-search risaksin-select" multiple="multiple" data-placeholder="' . esc_attr__( 'Search for a product…', 'risaksin-service-bundle-pricing' ) . '" data-action="woocommerce_json_search_products_and_variations">';
		foreach ( (array) $values['products'] as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				echo '<option value="' . esc_attr( $product->get_id() ) . '" selected="selected">' . esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ) . '</option>';
			}
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Optional. Add single products or variations that are not in one of the categories above.', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		echo '</tbody></table>';

		echo '<p class="submit">';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Save service group', 'risaksin-service-bundle-pricing' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( RISAKSIN_Admin::page_url( array( 'tab' => 'groups' ) ) ) . '">' . esc_html__( 'Cancel', 'risaksin-service-bundle-pricing' ) . '</a>';
		echo '</p></form>';
	}

	/**
	 * All product categories as term ID => indented name, parents first.
	 *
	 * @return array
	 */
	public static function category_options() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$children = array();
		foreach ( $terms as $term ) {
			$children[ (int) $term->parent ][] = $term;
		}

		$options = array();
		self::add_category_options( $children, 0, 0, $options );
		return $options;
	}

	/**
	 * Walk the category tree.
	 *
	 * @param array $children Terms grouped by parent ID.
	 * @param int   $parent_id Parent term ID.
	 * @param int   $depth    Current depth.
	 * @param array $options  Output, passed by reference.
	 */
	protected static function add_category_options( array $children, $parent_id, $depth, array &$options ) {
		if ( empty( $children[ $parent_id ] ) || $depth > 20 ) {
			return;
		}
		foreach ( $children[ $parent_id ] as $term ) {
			$options[ (int) $term->term_id ] = str_repeat( '— ', $depth ) . $term->name;
			self::add_category_options( $children, (int) $term->term_id, $depth + 1, $options );
		}
	}

	/**
	 * Comma-separated category names.
	 *
	 * @param int[] $ids Term IDs.
	 * @return string
	 */
	protected function category_names( array $ids ) {
		$names = array();
		foreach ( $ids as $id ) {
			$term = get_term( (int) $id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$names[] = $term->name;
			}
		}
		return empty( $names ) ? '—' : implode( ', ', $names );
	}

	/**
	 * Comma-separated product names.
	 *
	 * @param int[] $ids Product IDs.
	 * @return string
	 */
	protected function product_names( array $ids ) {
		$names = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( $product ) {
				$names[] = wp_strip_all_tags( $product->get_formatted_name() );
			}
		}
		return empty( $names ) ? '—' : implode( ', ', $names );
	}
}
