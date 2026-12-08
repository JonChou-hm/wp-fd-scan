<?php
/**
 * Product settings for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the PersoNailit product tab and top-level save/render
 * orchestration.
 *
 * This class used to be over 1000 lines, with the "Elements" and
 * "Combinations" tabs' logic mixed together with WooCommerce's hook
 * registration. That per-tab logic was extracted to
 * PersoNailit_Products_Elements and PersoNailit_Products_Combinations
 * — this class now only registers WooCommerce hooks and renders the
 * panel's common skeleton (the "Enable" checkbox, the view-toggle
 * button), delegating the rest to the two collaborators.
 */
class PersoNailit_Products {

	/**
	 * Nonce action for the "Save Changes" AJAX request (the panel's own
	 * button, which saves elements + combos without needing the
	 * product's "Update").
	 *
	 * @var string
	 */
	const SAVE_PRODUCT_NONCE_ACTION = 'personailit_save_product';

	/**
	 * The panel's "Elements" tab — reading, rendering and saving the
	 * personalization element list.
	 *
	 * @var PersoNailit_Products_Elements
	 */
	private $elements;

	/**
	 * The panel's "Combinations" tab — reading, rendering, saving and
	 * generating combos.
	 *
	 * @var PersoNailit_Products_Combinations
	 */
	private $combinations;

	/**
	 * "Element Sets" (style presets) — saving the product's current
	 * elements as a reusable set, and adding an already-saved set.
	 * Unlike $elements and $combinations, it has no tab of its own: it
	 * lives inside the "Elements" tab (see add_product_panel()).
	 *
	 * @var PersoNailit_Products_Style_Presets
	 */
	private $style_presets;

	/**
	 * Register WooCommerce hooks.
	 */
	public function __construct() {

		$this->elements      = new PersoNailit_Products_Elements();
		$this->combinations  = new PersoNailit_Products_Combinations();
		$this->style_presets = new PersoNailit_Products_Style_Presets( $this->elements );

		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'add_product_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_data' ) );
		add_action( 'wp_ajax_personailit_generate_combinations', array( $this->combinations, 'ajax_generate_combinations' ) );
		add_action( 'wp_ajax_personailit_save_style_preset', array( $this->style_presets, 'ajax_save_preset' ) );
		add_action( 'wp_ajax_personailit_save_product', array( $this, 'ajax_save_product' ) );
	}

	/**
	 * Add PersoNailit product tab.
	 *
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public function add_product_tab( $tabs ) {
		$tabs['personailit'] = array(
			'label'    => __( 'PersoNailit', 'personailit' ),
			'target'   => 'personailit_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 21,
		);

		return $tabs;
	}

	/**
	 * Render PersoNailit product panel (WooCommerce hook — reads the
	 * product being edited from `global $post`).
	 *
	 * @return void
	 */
	public function add_product_panel() {
		global $post;

		if ( ! $post ) {
			return;
		}

		$this->render_panel( $post->ID );
	}

	/**
	 * Renders the whole PersoNailit panel for a product, from what is
	 * currently SAVED in post meta.
	 *
	 * Split off from add_product_panel() so ajax_save_product() can send
	 * the freshly rendered panel back after saving: several things in
	 * it are only decided by the server on save (ids of newly added
	 * colors/boxes, price/image fields disabled once Combinations are
	 * active, the "View Combinations" toggle, the combo list) and would
	 * otherwise only show up after reloading the page.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function render_panel( $post_id ) {

		$enabled       = $this->get_meta( $post_id, '_personailit_enable' );
		$wc_product    = wc_get_product( $post_id );
		$is_variable   = $wc_product && $wc_product->is_type( 'variable' );

		// Combinations are intentionally not offered on variable products
		// — see PersoNailit_Combinations::is_variable_product() for the
		// reasoning (native WooCommerce variations already own per-
		// combination price/stock/image on these products).
		$show_combinations_toggle = ! $is_variable && PersoNailit_Combinations::has_enough_combinable_elements( $this->elements->get_elements( $post_id ) );
		?>

<div id="personailit_product_data" class="panel woocommerce_options_panel">

	<div class="personailit-panel-save-bar">

		<span class="personailit-panel-save-notice" style="display:none;" role="status"></span>

		<button
			type="button"
			class="personailit-save-changes"
			data-product-id="<?php echo esc_attr( $post_id ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( self::SAVE_PRODUCT_NONCE_ACTION ) ); ?>"
			data-label-default="<?php echo esc_attr__( 'Save Changes', 'personailit' ); ?>"
			data-label-saving="<?php echo esc_attr__( 'Saving…', 'personailit' ); ?>">
			<svg class="personailit-save-changes-icon" viewBox="0 0 24 24" width="15" height="15" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M5 12.5L9.5 17L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
			<span class="personailit-save-changes-label"><?php esc_html_e( 'Save Changes', 'personailit' ); ?></span>
		</button>

	</div>

	<div class="options_group">

		<div class="personailit-enable-row">

			<?php
			woocommerce_wp_checkbox(
				array(
					'id'          => '_personailit_enable',
					'label'       => __( 'Enable PersoNailit', 'personailit' ),
					'description' => __( 'Enable personalization for this product.', 'personailit' ),
					'value'       => $enabled,
				)
			);
			?>

			<button
				type="button"
				class="button personailit-toggle-view"
				data-mode="elements"
				data-combinable-types="<?php echo esc_attr( implode( ',', PersoNailit_Combinations::get_combinable_types() ) ); ?>"
				data-label-elements="<?php echo esc_attr__( 'View Elements', 'personailit' ); ?>"
				data-label-combinations="<?php echo esc_attr__( 'View Combinations', 'personailit' ); ?>"
				<?php echo $show_combinations_toggle ? '' : 'style="display:none;"'; ?>>
				<?php esc_html_e( 'View Combinations', 'personailit' ); ?>
			</button>

		</div>

		<div class="personailit-view-panels" <?php echo ( 'yes' !== $enabled ) ? 'style="display:none;"' : ''; ?>>

			<div class="personailit-elements-container">

				<?php $this->style_presets->render_ui(); ?>

				<div class="personailit-elements">

					<?php $this->elements->render_elements( $post_id ); ?>

				</div>

				<p>
					<button
						type="button"
						class="button personailit-add-element">
						<?php esc_html_e( 'Add Element', 'personailit' ); ?>
					</button>
				</p>

				<div id="personailit-element-template" style="display:none;">

					<?php

					$this->elements->render_element(
						array(
							'id'       => '',
							'type'     => 'text',
							'settings' => array(),
						),
						'__INDEX__'
					);

					?>

				</div>

			</div>

			<div class="personailit-combinations-container" style="display:none;">

				<?php if ( $is_variable ) : ?>

					<p class="personailit-combinations-unavailable description">
						<?php esc_html_e( 'Combinations are not available on variable products. Use WooCommerce\'s own variations for per-variation price, stock and image, and personalize alongside them with individual Color/Box elements.', 'personailit' ); ?>
					</p>

				<?php else : ?>

					<?php $this->combinations->render_combinations_panel( $post_id ); ?>

				<?php endif; ?>

			</div>

		</div>

	</div>

</div>

		<?php
	}

	/**
	 * Saves the data submitted across every tab of the panel (Elements
	 * and Combinations), delegating each part to the right
	 * collaborator.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function save_product_data( $post_id ) {

		$this->save_checkbox(
			$post_id,
			'_personailit_enable'
		);

		$this->elements->save_elements( $post_id );

		// Combinations are intentionally not supported on variable
		// products (see PersoNailit_Combinations::is_variable_product())
		// — the admin UI already hides the tab for them, but a product
		// can also change type AFTER combos were configured (simple ->
		// variable), so this is enforced again here on every save: any
		// leftover combination data is wiped instead of staying around
		// unused and unreachable through the UI.
		$product = wc_get_product( $post_id );

		if ( $product && $product->is_type( 'variable' ) ) {

			delete_post_meta( $post_id, '_personailit_combinations' );
			delete_post_meta( $post_id, '_personailit_combinations_enabled' );
			delete_post_meta( $post_id, '_personailit_default_combination' );

			return;
		}

		$this->combinations->save_combinations( $post_id );

		// Whether the Combinations tab is active for the product also
		// needs saving here — without this,
		// PersoNailit_Combinations::is_enabled() would never return
		// true, and is_active_for_product() would never let the
		// frontend resolve price/image by combination.
		$this->save_checkbox(
			$post_id,
			'_personailit_combinations_enabled'
		);

		// The combo chosen as "Active Combination" in the dropdown also
		// needs saving here.
		$this->combinations->save_default_combination( $post_id );

		// Safeguard: combos that point at an element or color/box that
		// no longer exists (or ALL combos, when fewer than 2 combinable
		// elements are left) are deleted here, after everything else
		// was saved — otherwise they'd stay in post meta, hidden from
		// the UI, with no way to delete them.
		PersoNailit_Combinations::prune_orphan_combinations(
			$post_id,
			PersoNailit_Elements::get_product_elements( $post_id )
		);
	}

	/**
	 * "Save Changes" button (top-right corner of the panel): saves
	 * elements + combos via AJAX, without needing the product's
	 * "Update" (which reloads the whole page). Reuses
	 * save_product_data() as-is — the fields submitted by this AJAX
	 * request (serialized from #personailit_product_data, see
	 * products.js) are exactly the same ones a normal "Update" would
	 * send for this tab, so there's no new saving logic here: just
	 * request validation (nonce + permission + valid product) around
	 * the same call.
	 *
	 * @return void
	 */
	public function ajax_save_product() {

		check_ajax_referer( self::SAVE_PRODUCT_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You are not allowed to do this.', 'personailit' ) ),
				403
			);
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;

		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid product.', 'personailit' ) ),
				400
			);
		}

		$this->save_product_data( $product_id );

		wp_send_json_success(
			array(
				'message'    => __( 'Changes saved.', 'personailit' ),
				'panel_html' => $this->get_rendered_panel( $product_id ),
			)
		);
	}

	/**
	 * Renders the panel for a product into a string, outside the edit
	 * screen (AJAX).
	 *
	 * The color/box admin renderers read the product from `global $post`
	 * (see PersoNailit_Element_Color_Admin::is_price_and_image_disabled()),
	 * which isn't set during admin-ajax — so it's pointed at this product
	 * while rendering and restored afterwards.
	 *
	 * @param int $product_id Product ID.
	 * @return string Panel HTML (the full #personailit_product_data element).
	 */
	private function get_rendered_panel( $product_id ) {

		global $post;

		$previous_post = $post;
		$post          = get_post( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		ob_start();
		$this->render_panel( $product_id );
		$html = ob_get_clean();

		$post = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		return $html;
	}

	/**
	 * Saves a WooCommerce checkbox ('yes'/'no') based on whether the
	 * field is present in the POST.
	 *
	 * @param int    $post_id  Product ID.
	 * @param string $meta_key Post meta key.
	 * @return void
	 */
	private function save_checkbox( $post_id, $meta_key ) {
		$this->update_meta( $post_id, $meta_key, isset( $_POST[ $meta_key ] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * @param int    $post_id  Product ID.
	 * @param string $meta_key Post meta key.
	 * @param mixed  $value    Value to save.
	 * @return void
	 */
	private function update_meta( $post_id, $meta_key, $value ) {
		update_post_meta( $post_id, $meta_key, $value );
	}

	/**
	 * @param int    $post_id  Product ID.
	 * @param string $meta_key Post meta key.
	 * @return mixed
	 */
	private function get_meta( $post_id, $meta_key ) {
		return get_post_meta( $post_id, $meta_key, true );
	}
}