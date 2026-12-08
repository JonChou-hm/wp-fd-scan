<?php
/**
 * V1 tool registry (including finalize_shop_reply).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Registry
 */
class Kinedio_Tool_Registry {

	/**
	 * Registered tools.
	 *
	 * @var array<string,Kinedio_Tool_Abstract>
	 */
	private $tools = array();

	/**
	 * Agent context (optional, e.g. last search reference).
	 *
	 * @var Kinedio_Agent_Context|null
	 */
	private $context;

	/**
	 * Constructor.
	 *
	 * @param Kinedio_Agent_Context|null $context Context.
	 */
	public function __construct( ?Kinedio_Agent_Context $context = null ) {
		$this->context = $context;
		$this->register_defaults();
	}

	/**
	 * Register v1 tools.
	 *
	 * In catalog-only mode the cart tools are not registered at all: the frontend already
	 * rejects cart AJAX actions and the system prompt forbids purchase suggestions, so
	 * sending those schemas to the model would only waste input tokens on every iteration
	 * and invite tool calls that the policy must then refuse.
	 *
	 * @return void
	 */
	private function register_defaults() {
		$catalog_only = (bool) get_option( 'kinedio_catalog_only_mode', false );

		$tools = array(
			new Kinedio_Tool_Search_Catalog( $this->context ),
			new Kinedio_Tool_Get_Product_Recommendations( $this->context ),
			new Kinedio_Tool_Get_Product_Details( $this->context ),
			new Kinedio_Tool_List_Taxonomies(),
		);

		if ( ! $catalog_only ) {
			$tools[] = new Kinedio_Tool_Get_Cart();
			$tools[] = new Kinedio_Tool_Add_To_Cart( $this->context );
			$tools[] = new Kinedio_Tool_Resolve_Variation( $this->context );
			$tools[] = new Kinedio_Tool_Modify_Cart_Item();
			$tools[] = new Kinedio_Tool_Clear_Cart();
		}

		$tools[] = new Kinedio_Tool_Finalize_Shop_Reply( $this->context );

		foreach ( $tools as $t ) {
			$this->tools[ $t->get_name() ] = $t;
		}
		$this->tools = apply_filters( 'kinedio_tools', $this->tools, $this->context );
	}

	/**
	 * Definitions for Anthropic.
	 *
	 * @return array
	 */
	public function get_definitions() {
		$out = array();
		foreach ( $this->tools as $t ) {
			$out[] = $t->get_definition();
		}
		return $out;
	}

	/**
	 * Run a tool by name.
	 *
	 * @param string $name  Name.
	 * @param array  $input Input.
	 * @return array|\WP_Error
	 */
	public function run( $name, array $input ) {
		if ( empty( $this->tools[ $name ] ) ) {
			return new WP_Error( 'kinedio_no_tool', __( 'Unknown tool.', 'kinedio-personal-shopper' ) );
		}

		if ( $this->context && is_a( $this->context, 'Kinedio_Agent_Context' ) && Kinedio_Cart_Authorization::is_cart_intent_gated( (string) $name ) ) {
			$auth  = new Kinedio_Cart_Authorization();
			$check = $auth->authorize( (string) $name, $this->context, $input );
			if ( empty( $check['allowed'] ) ) {
				if ( class_exists( 'Kinedio_Turn_Logger' ) && method_exists( 'Kinedio_Turn_Logger', 'log_cart_auth_denied' ) ) {
					Kinedio_Turn_Logger::log_cart_auth_denied(
						array(
							'tool'           => (string) $name,
							'reason'         => isset( $check['reason'] ) ? (string) $check['reason'] : 'requires_user_intent',
							'input_snapshot' => $input,
						)
					);
				}
				return array(
					'ok'    => false,
					'error' => 'requires_user_intent',
					'hint'  => 'User intent for cart mutation was not explicit in this turn. Ask for confirmation and retry only after user confirms.',
				);
			}
		}

		try {
			$result = $this->tools[ $name ]->execute( $input );
		} catch ( Exception $e ) {
			return new WP_Error( 'kinedio_tool_exception', $e->getMessage() );
		}

		if ( $this->context && is_a( $this->context, 'Kinedio_Agent_Context' ) && is_array( $result ) ) {
			if ( 'get_cart' === $name && ! empty( $result['ok'] ) ) {
				$this->context->mark_get_cart_called_this_turn();
			}
			if ( 'clear_cart' === $name && ! empty( $result['ok'] ) ) {
				$this->context->clear_clear_cart_confirmation_pending();
			}
			if ( 'add_to_cart' === $name && ! empty( $result['ok'] ) ) {
				$this->context->clear_add_to_cart_confirmation_pending();
			}
		}

		return $result;
	}
}
