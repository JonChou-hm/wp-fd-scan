<?php
/**
 * Per-turn policy: tool limits, cart-mutation authorizations.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Policy
 */
class Kinedio_Tool_Policy {

	/**
	 * Counters per tool name in the current turn.
	 *
	 * @var array<string,int>
	 */
	private $counts = array();

	/**
	 * Default per-turn limits per tool.
	 *
	 * @return array<string,int>
	 */
	private function limits() {
		return array(
			'search_catalog'              => (int) apply_filters( 'kinedio_limit_search_catalog', 6 ),
			'list_taxonomies'             => (int) apply_filters( 'kinedio_limit_list_taxonomies', 4 ),
			'get_product_details'         => (int) apply_filters( 'kinedio_limit_get_product', 10 ),
			'get_product_recommendations' => (int) apply_filters( 'kinedio_limit_get_product_recommendations', 8 ),
			'get_cart'                    => (int) apply_filters( 'kinedio_limit_get_cart', 6 ),
			'add_to_cart'                 => (int) apply_filters( 'kinedio_limit_add_to_cart', 3 ),
			'resolve_variation'           => (int) apply_filters( 'kinedio_limit_resolve_variation', 8 ),
			'modify_cart_item'            => (int) apply_filters( 'kinedio_limit_modify_cart', 4 ),
			'clear_cart'                  => (int) apply_filters( 'kinedio_limit_clear_cart', 1 ),
			'finalize_shop_reply'         => (int) apply_filters( 'kinedio_limit_finalize_shop_reply', 4 ),
		);
	}

	/**
	 * Check whether the tool may be executed.
	 *
	 * @param string $tool_name Tool name.
	 * @return true|\WP_Error
	 */
	public function allow_tool( $tool_name ) {
		$limits = $this->limits();
		if ( ! isset( $limits[ $tool_name ] ) ) {
			return new WP_Error( 'kinedio_unknown_tool', __( 'Tool not allowed.', 'kinedio-personal-shopper' ) );
		}
		$n = isset( $this->counts[ $tool_name ] ) ? (int) $this->counts[ $tool_name ] : 0;
		if ( $n >= $limits[ $tool_name ] ) {
			return new WP_Error(
				'kinedio_tool_limit',
				sprintf(
					/* translators: %s: tool name */
					__( 'Call limit for this turn exceeded (%s).', 'kinedio-personal-shopper' ),
					$tool_name
				)
			);
		}
		$this->counts[ $tool_name ] = $n + 1;
		return true;
	}
}
