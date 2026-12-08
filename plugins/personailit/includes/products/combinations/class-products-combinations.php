<?php
/**
 * Product "Combinations" tab (reading, rendering, saving and AJAX
 * generation) for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This class's responsibilities are split across 4 collaborators, one
// per responsibility: saving (Save), the "Generate Combinations" AJAX
// handler (Ajax), and rendering HTML — split further into the
// list/panel structure (List) and each combo's own content — edit
// fields, swatches, name (Fields). This file keeps only the "glue":
// the methods PersoNailit_Products (see
// includes/products/class-products.php) calls directly on this
// instance, each delegating to the right collaborator. This class's
// public API stays exactly the same as before — PersoNailit_Products
// needs no changes.
//
// The 4 collaborators + this file (more than 2 of the same kind) live
// together in includes/products/combinations/ — unlike
// includes/elements/{type}/class-element-{type}.php, this class is
// loaded via a manual require_once (see personailit.php), not via
// glob(), so there's no restriction on where this file can live.
require_once __DIR__ . '/class-products-combinations-fields.php';
require_once __DIR__ . '/class-products-combinations-list.php';
require_once __DIR__ . '/class-products-combinations-ajax.php';
require_once __DIR__ . '/class-products-combinations-save.php';

/**
 * Extracted from PersoNailit_Products (see PersoNailit_Products_Elements
 * for the same rationale). This class only handles the product panel's
 * "Combinations" tab — reading/rendering/saving the combos and the
 * "Generate Combinations" AJAX handler. Always reads the product's
 * elements directly from
 * PersoNailit_Elements::get_product_elements() (bypassing
 * PersoNailit_Products_Elements), because that class's "default text
 * element" fallback never affects the list of combinable elements —
 * box/color are the only combinable types (see
 * PersoNailit_Combinations::get_combinable_types()) — which keeps the two
 * collaborators completely independent of each other.
 */
class PersoNailit_Products_Combinations {

	/**
	 * Nonce action for the "Generate Combinations" AJAX request. Lives
	 * here (and not in PersoNailit_Products_Combinations_Ajax) because
	 * PersoNailit_Products_Combinations_List also needs it, to generate
	 * the button's own nonce — simpler than passing the value between
	 * the two collaborators.
	 *
	 * @var string
	 */
	const GENERATE_COMBINATIONS_NONCE_ACTION = 'personailit_generate_combinations';

	/**
	 * @var PersoNailit_Products_Combinations_Save
	 */
	private $save;

	/**
	 * @var PersoNailit_Products_Combinations_Ajax
	 */
	private $ajax;

	/**
	 * @var PersoNailit_Products_Combinations_List
	 */
	private $list;

	/**
	 * @var PersoNailit_Products_Combinations_Fields
	 */
	private $fields;

	/**
	 * List and Ajax receive the collaborators they depend on (see their
	 * constructors) — Fields never depends on anyone else, so it's
	 * always created first.
	 */
	public function __construct() {
		$this->fields = new PersoNailit_Products_Combinations_Fields();
		$this->list   = new PersoNailit_Products_Combinations_List( $this->fields );
		$this->ajax   = new PersoNailit_Products_Combinations_Ajax( $this->list, $this->fields );
		$this->save   = new PersoNailit_Products_Combinations_Save();
	}

	/**
	 * Saves the combo id selected in the "Active Combination" dropdown
	 * (_personailit_default_combination). Empty ('') is a valid value
	 * — it means "no pre-selected combo".
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function save_default_combination( $post_id ) {
		$this->save->save_default_combination( $post_id );
	}

	/**
	 * Saves the fields edited in each combo's panel.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function save_combinations( $post_id ) {
		$this->save->save_combinations( $post_id );
	}

	/**
	 * AJAX handler for the "Generate Combinations" button.
	 *
	 * @return void
	 */
	public function ajax_generate_combinations() {
		$this->ajax->ajax_generate_combinations();
	}

	/**
	 * Combinations tab: "Active combo" dropdown, "Generate
	 * Combinations", bulk actions, and the list of already-generated
	 * combos.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function render_combinations_panel( $product_id ) {
		$this->list->render_combinations_panel( $product_id );
	}
}
