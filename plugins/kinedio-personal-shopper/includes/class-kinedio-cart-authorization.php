<?php
/**
 * Server-side guardrail for tools that mutate the cart.
 *
 * Language-agnostic: avoids per-language keywords and relies on structural signals
 * (explicit target reference in the current message, or short confirmation after an assistant proposal).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Cart_Authorization
 */
class Kinedio_Cart_Authorization {

	/**
	 * Tools that require explicit consent.
	 *
	 * @var array<int,string>
	 */
	private const GATED_TOOLS = array(
		'add_to_cart',
		'modify_cart_item',
		'clear_cart',
	);

	/**
	 * True when the tool requires user-intent check (cart mutations).
	 *
	 * @param string $tool_name Tool name.
	 * @return bool
	 */
	public static function is_cart_intent_gated( $tool_name ) {
		return in_array( (string) $tool_name, self::GATED_TOOLS, true );
	}

	/**
	 * Authorize or deny the cart mutation.
	 *
	 * @param string                $tool_name Tool name.
	 * @param Kinedio_Agent_Context $context   Turn context.
	 * @param array                 $input     Tool input.
	 * @return array{allowed:bool,reason:?string}
	 */
	public function authorize( $tool_name, Kinedio_Agent_Context $context, array $input ) {
		if ( ! self::is_cart_intent_gated( $tool_name ) ) {
			return array(
				'allowed' => true,
				'reason'  => null,
			);
		}

		$user_message       = trim( (string) $context->get_user_message() );
		$history            = $context->get_history();
		$target_descriptors = $this->build_target_descriptors( (string) $tool_name, $input );

		// Case 1: the current user message clearly references the target (name or identifier).
		if ( $this->message_references_target( $user_message, $target_descriptors ) ) {
			return array(
				'allowed' => true,
				'reason'  => 'direct_target_reference',
			);
		}

		// Case 2: short confirmation after an explicit assistant proposal about the same target.
		if ( $this->is_short_confirmation_like( $user_message ) ) {
			$assistant_text = $this->get_last_assistant_text( $history );
			if ( '' !== $assistant_text
				&& $this->assistant_looks_like_proposal( $assistant_text )
				&& $this->message_references_target( $assistant_text, $target_descriptors ) ) {
				return array(
					'allowed' => true,
					'reason'  => 'short_confirmation_after_proposal',
				);
			}
		}

		// Case 3: this turn already produced a successful resolve_variation for the target product.
		// Structural evidence the shopper has refined the variation in this exchange.
		if ( 'add_to_cart' === $tool_name && $this->resolve_variation_done_for_target( $context, $input ) ) {
			return array(
				'allowed' => true,
				'reason'  => 'resolve_variation_in_turn',
			);
		}

		// Case 4: short confirmation after an assistant proposal when the target is
		// unambiguous from PRODUCTS_IN_CONTEXT (single decision_unlocked product + resolved variation).
		// Language-agnostic: relies on proposal punctuation and focused-product context, not locale keywords.
		if ( 'add_to_cart' === $tool_name && $this->is_short_confirmation_like( $user_message ) ) {
			$assistant_text = $this->get_last_assistant_text( $history );
			if ( '' !== $assistant_text
				&& $this->assistant_looks_like_proposal( $assistant_text )
				&& $this->add_to_cart_target_matches_focused_context( $context, $input ) ) {
				return array(
					'allowed' => true,
					'reason'  => 'short_confirmation_with_focused_product',
				);
			}
		}

		// Case 5: short confirmation after a cross-turn add_to_cart proposal snapshot.
		if ( 'add_to_cart' === $tool_name && $this->is_short_confirmation_like( $user_message ) ) {
			if ( $context->has_add_to_cart_confirmation_pending()
				&& $context->add_to_cart_pending_matches_input( $input ) ) {
				return array(
					'allowed' => true,
					'reason'  => 'short_confirmation_after_add_proposal',
				);
			}
		}

		if ( 'clear_cart' === $tool_name ) {
			return $this->authorize_clear_cart( $user_message, $history, $context );
		}

		return array(
			'allowed' => false,
			'reason'  => 'requires_user_intent',
		);
	}

	/**
	 * Authorize emptying the entire cart (clear_cart).
	 *
	 * Language-agnostic: get_cart in turn, pending cart snapshot across turns, or live line references.
	 *
	 * @param string                $user_message Current user message.
	 * @param array                 $history      Conversation history.
	 * @param Kinedio_Agent_Context $context      Turn context.
	 * @return array{allowed:bool,reason:?string}
	 */
	private function authorize_clear_cart( $user_message, array $history, Kinedio_Agent_Context $context ) {
		$user_message = trim( (string) $user_message );

		// Case A: same turn — get_cart reviewed the cart after a direct (non-question) shopper request.
		if ( $context->was_get_cart_called_this_turn()
			&& false === strpos( $user_message, '?' )
			&& ! $this->user_message_references_cart_subset_only( $user_message )
			&& self::live_cart_item_count() > 0 ) {
			return array(
				'allowed' => true,
				'reason'  => 'get_cart_reviewed_same_turn',
			);
		}

		// Case B: short confirmation with a pending full-cart snapshot from a prior turn.
		if ( $this->is_short_confirmation_like( $user_message )
			&& $context->has_clear_cart_confirmation_pending()
			&& $context->clear_cart_pending_matches_current_cart() ) {
			return array(
				'allowed' => true,
				'reason'  => 'short_confirmation_with_clear_pending',
			);
		}

		// Case B2: short confirmation after assistant proposal when the shopper already asked to clear the cart.
		if ( $this->is_short_confirmation_like( $user_message ) ) {
			$assistant_text = $this->get_last_assistant_text( $history );
			if ( '' !== $assistant_text
				&& $this->assistant_looks_like_proposal( $assistant_text )
				&& $this->recent_user_message_expresses_whole_cart_clear( $history ) ) {
				return array(
					'allowed' => true,
					'reason'  => 'short_confirmation_after_clear_intent',
				);
			}
		}

		// Case C: shopper message references every current cart line (structural, from live cart data).
		if ( $this->user_message_references_full_live_cart( $user_message ) ) {
			return array(
				'allowed' => true,
				'reason'  => 'direct_full_cart_reference',
			);
		}

		return array(
			'allowed' => false,
			'reason'  => 'requires_user_intent',
		);
	}

	/**
	 * Derive a pending clear_cart snapshot when this turn reviewed the cart and asked for confirmation.
	 *
	 * @param string                           $user_message         Current user message.
	 * @param array<int,array<string,mixed>> $tool_trace           Agent loop tool trace.
	 * @param string                           $shopper_visible_text Shopper-visible reply text.
	 * @return array{item_count:int,line_names:array<int,string>}|null
	 */
	/**
	 * Derive a pending add_to_cart target when this turn asked for cart confirmation.
	 *
	 * @param array<int,array<string,mixed>> $tool_trace           Agent loop tool trace.
	 * @param string                         $shopper_visible_text Shopper-visible reply text.
	 * @param Kinedio_Agent_Context          $context              Turn context.
	 * @return array{product_id:int,variation_id:int,product_name:string}|null
	 */
	public function derive_add_to_cart_confirmation_pending( array $tool_trace, $shopper_visible_text, Kinedio_Agent_Context $context ) {
		$visible = trim( (string) $shopper_visible_text );
		if ( '' === $visible || ! $this->assistant_looks_like_proposal( $visible ) ) {
			return null;
		}

		$product_id   = 0;
		$variation_id = 0;
		foreach ( array_reverse( $tool_trace ) as $step ) {
			if ( ! is_array( $step ) || 'add_to_cart' !== ( $step['tool'] ?? '' ) ) {
				continue;
			}
			$result = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			if ( ! empty( $result['ok'] ) ) {
				return null;
			}
			$input        = isset( $step['input'] ) && is_array( $step['input'] ) ? $step['input'] : array();
			$product_id   = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
			$variation_id = isset( $input['variation_id'] ) ? absint( $input['variation_id'] ) : 0;
			break;
		}

		if ( $product_id <= 0 ) {
			$product_id = $this->find_single_product_id_referenced_in_text( $visible, $context );
		}
		if ( $product_id <= 0 ) {
			return null;
		}

		$descriptors = $this->build_target_descriptors( 'add_to_cart', array( 'product_id' => $product_id ) );
		if ( ! $this->message_references_target( $visible, $descriptors ) ) {
			return null;
		}

		if ( $variation_id <= 0 ) {
			$variation_id = $context->guess_variation_id_for_product( $product_id );
		} elseif ( ! $this->is_valid_variation_for_product( $product_id, $variation_id ) ) {
			$guessed = $context->guess_variation_id_for_product( $product_id );
			if ( $guessed > 0 ) {
				$variation_id = $guessed;
			} else {
				$variation_id = 0;
			}
		}

		$name = '';
		if ( function_exists( 'wc_get_product' ) ) {
			$p = wc_get_product( $product_id );
			if ( $p && is_a( $p, 'WC_Product' ) ) {
				$name = trim( (string) $p->get_name() );
			}
		}

		return self::sanitize_add_to_cart_pending(
			array(
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'product_name' => $name,
			)
		);
	}

	/**
	 * Sanitize a pending add-to-cart confirmation snapshot.
	 *
	 * @param mixed $raw Raw pending snapshot.
	 * @return array{product_id:int,variation_id:int,product_name:string}|null
	 */
	public static function sanitize_add_to_cart_pending( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$product_id = isset( $raw['product_id'] ) ? absint( $raw['product_id'] ) : 0;
		if ( $product_id <= 0 ) {
			return null;
		}
		return array(
			'product_id'   => $product_id,
			'variation_id' => isset( $raw['variation_id'] ) ? max( 0, absint( $raw['variation_id'] ) ) : 0,
			'product_name' => isset( $raw['product_name'] ) ? trim( (string) $raw['product_name'] ) : '',
		);
	}

	/**
	 * Whether a variation belongs to the given parent product.
	 *
	 * @param int $product_id   Parent product ID.
	 * @param int $variation_id Variation ID.
	 * @return bool
	 */
	private function is_valid_variation_for_product( $product_id, $variation_id ) {
		$pid = absint( $product_id );
		$vid = absint( $variation_id );
		if ( $pid <= 0 || $vid <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}
		$vp = wc_get_product( $vid );
		return $vp && $vp->is_type( 'variation' ) && (int) $vp->get_parent_id() === $pid;
	}

	/**
	 * When exactly one product from chat context is named in text, return its ID.
	 *
	 * @param string                $text    Assistant text.
	 * @param Kinedio_Agent_Context $context Turn context.
	 * @return int
	 */
	private function find_single_product_id_referenced_in_text( $text, Kinedio_Agent_Context $context ) {
		$matched = array();
		foreach ( $context->get_products_in_context_names() as $row ) {
			if ( empty( $row['id'] ) || empty( $row['name'] ) ) {
				continue;
			}
			if ( $this->text_references_product_name( $this->normalize_text( $text ), (string) $row['name'] ) ) {
				$matched[] = (int) $row['id'];
			}
		}
		$matched = array_values( array_unique( $matched ) );
		return 1 === count( $matched ) ? (int) $matched[0] : 0;
	}

	/**
	 * Derive a pending clear-cart confirmation snapshot from the turn trace and reply.
	 *
	 * @param string                         $user_message         Shopper message.
	 * @param array<int,array<string,mixed>> $tool_trace           Agent loop tool trace.
	 * @param string                         $shopper_visible_text Final reply text.
	 * @return array{item_count:int,line_names:array<int,string>}|null
	 */
	public function derive_clear_cart_confirmation_pending( $user_message, array $tool_trace, $shopper_visible_text ) {
		$user_message = trim( (string) $user_message );
		if ( '' === $user_message ) {
			return null;
		}

		// Arming is gated structurally below: a successful get_cart in this turn plus an
		// assistant proposal that names every current cart line. A mere cart-inspection
		// turn that does not produce such a full-cart proposal never arms the snapshot,
		// and a stale snapshot is inert unless the model later calls clear_cart on its own.
		// We intentionally do NOT exclude question-phrased requests here ("can you empty the
		// cart?"): the structural checks below (get_cart + full-cart proposal) are the real
		// guard, and the shopper still has to confirm before clear_cart is authorized.
		$get_cart = $this->find_last_successful_get_cart_result( $tool_trace );
		if ( null === $get_cart ) {
			return null;
		}

		$snapshot = self::snapshot_from_get_cart_result( $get_cart );
		if ( null === $snapshot || empty( $snapshot['item_count'] ) ) {
			return null;
		}

		$visible = trim( (string) $shopper_visible_text );
		if ( '' === $visible || ! $this->assistant_looks_like_proposal( $visible ) ) {
			return null;
		}

		if ( ! $this->text_references_full_cart_snapshot( $visible, $snapshot ) ) {
			return null;
		}

		return $snapshot;
	}

	/**
	 * Build a snapshot of the live WooCommerce cart.
	 *
	 * @return array{item_count:int,line_names:array<int,string>}|null
	 */
	public static function build_live_cart_snapshot() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return null;
		}

		$names = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
				continue;
			}
			$name = trim( (string) $product->get_name() );
			if ( '' !== $name ) {
				$names[] = $name;
			}
		}

		return self::sanitize_cart_snapshot(
			array(
				'item_count' => (int) WC()->cart->get_cart_contents_count(),
				'line_names' => $names,
			)
		);
	}

	/**
	 * Sanitize a cart snapshot from raw input.
	 *
	 * @param mixed $raw Raw snapshot.
	 * @return array{item_count:int,line_names:array<int,string>}|null
	 */
	public static function sanitize_cart_snapshot( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$item_count = isset( $raw['item_count'] ) ? max( 0, (int) $raw['item_count'] ) : 0;
		$names      = array();
		if ( ! empty( $raw['line_names'] ) && is_array( $raw['line_names'] ) ) {
			foreach ( $raw['line_names'] as $name ) {
				$name = trim( (string) $name );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
		}
		$names = array_values( array_unique( $names ) );
		if ( $item_count <= 0 || empty( $names ) ) {
			return null;
		}
		return array(
			'item_count' => $item_count,
			'line_names' => $names,
		);
	}

	/**
	 * Whether two cart snapshots describe the same cart contents.
	 *
	 * @param array{item_count:int,line_names:array<int,string>}|null $a First snapshot.
	 * @param array{item_count:int,line_names:array<int,string>}|null $b Second snapshot.
	 * @return bool
	 */
	public static function cart_snapshots_match( $a, $b ) {
		$a = self::sanitize_cart_snapshot( $a );
		$b = self::sanitize_cart_snapshot( $b );
		if ( null === $a || null === $b ) {
			return false;
		}
		if ( (int) $a['item_count'] !== (int) $b['item_count'] ) {
			return false;
		}
		if ( count( $a['line_names'] ) !== count( $b['line_names'] ) ) {
			return false;
		}
		$norm_a = array_map( array( __CLASS__, 'normalize_text_static' ), $a['line_names'] );
		$norm_b = array_map( array( __CLASS__, 'normalize_text_static' ), $b['line_names'] );
		sort( $norm_a );
		sort( $norm_b );
		return $norm_a === $norm_b;
	}

	/**
	 * Return the live cart item count.
	 *
	 * @return int
	 */
	public static function live_cart_item_count() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0;
		}
		return (int) WC()->cart->get_cart_contents_count();
	}

	/**
	 * Find the last successful get_cart result in the tool trace.
	 *
	 * @param array<int,array<string,mixed>> $tool_trace Agent loop tool trace.
	 * @return array<string,mixed>|null
	 */
	private function find_last_successful_get_cart_result( array $tool_trace ) {
		$last = null;
		foreach ( $tool_trace as $step ) {
			if ( ! is_array( $step ) || 'get_cart' !== ( $step['tool'] ?? '' ) ) {
				continue;
			}
			$result = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			if ( ! empty( $result['ok'] ) ) {
				$last = $result;
			}
		}
		return $last;
	}

	/**
	 * Build a cart snapshot from a get_cart tool result.
	 *
	 * @param array<string,mixed> $get_cart_result get_cart tool result.
	 * @return array{item_count:int,line_names:array<int,string>}|null
	 */
	private static function snapshot_from_get_cart_result( array $get_cart_result ) {
		$names = array();
		if ( ! empty( $get_cart_result['items'] ) && is_array( $get_cart_result['items'] ) ) {
			foreach ( $get_cart_result['items'] as $line ) {
				if ( ! is_array( $line ) || empty( $line['name'] ) ) {
					continue;
				}
				$name = trim( (string) $line['name'] );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
		}
		return self::sanitize_cart_snapshot(
			array(
				'item_count' => isset( $get_cart_result['item_count'] ) ? (int) $get_cart_result['item_count'] : count( $names ),
				'line_names' => $names,
			)
		);
	}

	/**
	 * Whether text references every line in a cart snapshot.
	 *
	 * @param string                                             $text     Text.
	 * @param array{item_count:int,line_names:array<int,string>} $snapshot Cart snapshot.
	 * @return bool
	 */
	private function text_references_full_cart_snapshot( $text, array $snapshot ) {
		$text_norm = $this->normalize_text( $text );
		if ( '' === $text_norm || empty( $snapshot['line_names'] ) ) {
			return false;
		}

		$line_count = count( $snapshot['line_names'] );
		$listed     = 0;
		foreach ( $snapshot['line_names'] as $name ) {
			if ( $this->text_references_product_name( $text_norm, (string) $name ) ) {
				++$listed;
			}
		}

		// Listing every cart line is enough even when item_count differs (e.g. quantity > 1).
		if ( $listed >= $line_count ) {
			return true;
		}

		$count_ok = $this->contains_numeric_token( $text_norm, (string) (int) $snapshot['item_count'] )
			|| ( $line_count > 0 && $this->contains_numeric_token( $text_norm, (string) $line_count ) );
		if ( ! $count_ok ) {
			return false;
		}

		return $listed >= $line_count;
	}

	/**
	 * Whether normalized text references a product name.
	 *
	 * @param string $text_norm Normalized text.
	 * @param string $name      Product name.
	 * @return bool
	 */
	private function text_references_product_name( $text_norm, $name ) {
		$name_norm = $this->normalize_text( $name );
		if ( '' === $name_norm ) {
			return false;
		}
		if ( false !== strpos( $text_norm, $name_norm ) ) {
			return true;
		}
		if ( strlen( $name_norm ) >= 12 ) {
			$prefix = trim( substr( $name_norm, 0, 12 ) );
			return '' !== $prefix && false !== strpos( $text_norm, $prefix );
		}
		return false;
	}

	/**
	 * True when the shopper names some cart lines but not the full cart (partial removal intent).
	 *
	 * @param string $user_message User text.
	 * @return bool
	 */
	private function user_message_references_cart_subset_only( $user_message ) {
		$snapshot = self::build_live_cart_snapshot();
		if ( null === $snapshot || count( $snapshot['line_names'] ) <= 1 ) {
			return false;
		}

		$text_norm = $this->normalize_text( $user_message );
		if ( '' === $text_norm ) {
			return false;
		}

		$matched = 0;
		foreach ( $snapshot['line_names'] as $name ) {
			if ( $this->text_references_product_name( $text_norm, (string) $name ) ) {
				++$matched;
			}
		}

		return $matched > 0 && $matched < count( $snapshot['line_names'] );
	}

	/**
	 * Whether the user message references every line in the live cart.
	 *
	 * @param string $user_message User text.
	 * @return bool
	 */
	private function user_message_references_full_live_cart( $user_message ) {
		$snapshot = self::build_live_cart_snapshot();
		if ( null === $snapshot ) {
			return false;
		}
		return $this->text_references_full_cart_snapshot( $user_message, $snapshot );
	}

	/**
	 * True when resolve_variation has been resolved in this turn for the target product/variation.
	 *
	 * Uses Kinedio_Agent_Context::resolved_variation_id_by_parent_id, populated by resolve_variation.
	 *
	 * @param Kinedio_Agent_Context $context Turn context.
	 * @param array                 $input   add_to_cart input.
	 * @return bool
	 */
	private function resolve_variation_done_for_target( Kinedio_Agent_Context $context, array $input ) {
		$product_id   = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
		$variation_id = isset( $input['variation_id'] ) ? absint( $input['variation_id'] ) : 0;
		if ( $product_id <= 0 ) {
			return false;
		}
		$map = $context->resolved_variation_id_by_parent_id;
		if ( ! is_array( $map ) || empty( $map[ $product_id ] ) ) {
			return false;
		}
		$resolved_vid = (int) $map[ $product_id ];
		if ( $resolved_vid <= 0 ) {
			return false;
		}
		if ( $variation_id > 0 && $variation_id !== $resolved_vid ) {
			return false;
		}
		return true;
	}

	/**
	 * Build target identifiers (names/ids/line) used for matching.
	 *
	 * @param string $tool_name Tool.
	 * @param array  $input     Input.
	 * @return array<int,string>
	 */
	private function build_target_descriptors( $tool_name, array $input ) {
		$out = array();

		if ( 'add_to_cart' === $tool_name ) {
			$product_id   = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
			$variation_id = isset( $input['variation_id'] ) ? absint( $input['variation_id'] ) : 0;

			if ( $product_id > 0 ) {
				$out[]  = (string) $product_id;
				$parent = wc_get_product( $product_id );
				if ( $parent && is_a( $parent, 'WC_Product' ) ) {
					$out[] = (string) $parent->get_name();
				}
			}
			if ( $variation_id > 0 ) {
				$out[]     = (string) $variation_id;
				$variation = wc_get_product( $variation_id );
				if ( $variation && is_a( $variation, 'WC_Product' ) ) {
					$out[] = (string) $variation->get_name();
				}
			}
		}

		if ( 'modify_cart_item' === $tool_name ) {
			if ( ! empty( $input['line_key'] ) ) {
				$line_key = (string) $input['line_key'];
				$out[]    = $line_key;
				if ( function_exists( 'WC' ) && WC()->cart ) {
					$cart = WC()->cart->get_cart();
					if ( isset( $cart[ $line_key ]['data'] ) && is_a( $cart[ $line_key ]['data'], 'WC_Product' ) ) {
						/**
						 * Cart line product instance.
						 *
						 * @var WC_Product $cp
						 */
						$cp    = $cart[ $line_key ]['data'];
						$out[] = (string) $cp->get_name();
					}
				}
			}
		}

		$out = array_values(
			array_filter(
				array_map(
					static function ( $s ) {
						return trim( (string) $s );
					},
					$out
				)
			)
		);

		return array_slice( array_unique( $out ), 0, 10 );
	}

	/**
	 * Check whether a text references the target.
	 *
	 * @param string $text        Text.
	 * @param array  $descriptors Target identifiers.
	 * @return bool
	 */
	private function message_references_target( $text, array $descriptors ) {
		if ( '' === trim( (string) $text ) || empty( $descriptors ) ) {
			return false;
		}

		$msg_norm = $this->normalize_text( $text );
		foreach ( $descriptors as $d ) {
			$d_norm = $this->normalize_text( $d );
			if ( '' === $d_norm ) {
				continue;
			}
			if ( ctype_digit( $d_norm ) ) {
				if ( $this->contains_numeric_token( $msg_norm, $d_norm ) ) {
					return true;
				}
				continue;
			}
			if ( false !== strpos( $msg_norm, $d_norm ) ) {
				return true;
			}
			// For long names a robust prefix substring match is enough.
			if ( strlen( $d_norm ) >= 12 ) {
				$prefix = trim( substr( $d_norm, 0, 12 ) );
				if ( '' !== $prefix && false !== strpos( $msg_norm, $prefix ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Safe match for numeric descriptors (avoids partial matches such as 4682 in 46820).
	 *
	 * @param string $text_norm     Already-normalized text.
	 * @param string $numeric_token Numeric token.
	 * @return bool
	 */
	private function contains_numeric_token( $text_norm, $numeric_token ) {
		if ( '' === $text_norm || '' === $numeric_token ) {
			return false;
		}
		return (bool) preg_match( '/\b' . preg_quote( $numeric_token, '/' ) . '\b/u', $text_norm );
	}

	/**
	 * Language-agnostic short confirmation: short message, not a question.
	 *
	 * @param string $message User text.
	 * @return bool
	 */
	private function is_short_confirmation_like( $message ) {
		$message = trim( (string) $message );
		if ( '' === $message ) {
			return false;
		}
		if ( false !== strpos( $message, '?' ) ) {
			return false;
		}
		if ( $this->user_message_expresses_whole_cart_clear( $message ) ) {
			return false;
		}

		$words = preg_split( '/\s+/u', $message );
		$count = is_array( $words ) ? count( array_filter( $words ) ) : 0;
		if ( $count > 4 ) {
			return false;
		}

		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $message, 'UTF-8' ) <= 28;
		}
		return strlen( $message ) <= 28;
	}

	/**
	 * Heuristic: the latest assistant message looks like a proposal / ask-for-confirmation.
	 *
	 * Language-neutral: relies on punctuation and interrogative form.
	 *
	 * @param string $assistant_text Assistant text.
	 * @return bool
	 */
	private function assistant_looks_like_proposal( $assistant_text ) {
		$assistant_text = trim( (string) $assistant_text );
		if ( '' === $assistant_text ) {
			return false;
		}
		// Explicit question.
		if ( false !== strpos( $assistant_text, '?' ) ) {
			return true;
		}
		// "Action + colon" pattern often used before an explicit confirmation.
		return (bool) preg_match( '/:\s*$/u', $assistant_text );
	}

	/**
	 * True when add_to_cart input matches the sole decision_unlocked product in chat context.
	 *
	 * @param Kinedio_Agent_Context $context Turn context.
	 * @param array                 $input   add_to_cart input.
	 * @return bool
	 */
	private function add_to_cart_target_matches_focused_context( Kinedio_Agent_Context $context, array $input ) {
		$product_id   = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
		$variation_id = isset( $input['variation_id'] ) ? absint( $input['variation_id'] ) : 0;
		if ( $product_id <= 0 ) {
			return false;
		}

		$focused = $context->get_decision_unlocked_product_ids();
		if ( 1 !== count( $focused ) || (int) $focused[0] !== $product_id ) {
			return false;
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}

		if ( $product->is_type( 'variable' ) ) {
			$resolved = $context->get_resolved_variation_id_for_product( $product_id );
			if ( $resolved <= 0 || $variation_id <= 0 || $variation_id !== $resolved ) {
				return false;
			}
			return true;
		}

		return $variation_id <= 0;
	}

	/**
	 * True when the shopper asks to empty the entire cart (not a subset).
	 *
	 * Language-agnostic: a whole-cart clear is recognized structurally as a
	 * non-interrogative message that names every line currently in the live cart
	 * (matched against real product names, not locale keywords). A bare generic
	 * phrase such as "empty the cart" carries no structural anchor and is instead
	 * handled by the confirmation flow (get_cart in turn or a pending snapshot).
	 *
	 * @param string $user_message User text.
	 * @return bool
	 */
	private function user_message_expresses_whole_cart_clear( $user_message ) {
		$user_message = trim( (string) $user_message );
		if ( '' === $user_message || false !== strpos( $user_message, '?' ) ) {
			return false;
		}
		if ( $this->user_message_references_cart_subset_only( $user_message ) ) {
			return false;
		}
		return $this->user_message_references_full_live_cart( $user_message );
	}

	/**
	 * Whether recent user history includes a whole-cart clear request.
	 *
	 * @param array $history Conversation history.
	 * @return bool
	 */
	private function recent_user_message_expresses_whole_cart_clear( array $history ) {
		for ( $i = count( $history ) - 1; $i >= 0; --$i ) {
			$row = isset( $history[ $i ] ) && is_array( $history[ $i ] ) ? $history[ $i ] : array();
			if ( empty( $row['role'] ) || 'user' !== (string) $row['role'] ) {
				continue;
			}
			$text = isset( $row['content'] ) && is_string( $row['content'] ) ? trim( $row['content'] ) : '';
			if ( '' === $text ) {
				continue;
			}
			if ( $this->user_message_expresses_whole_cart_clear( $text ) ) {
				return true;
			}
			if ( $this->is_short_confirmation_like( $text ) ) {
				continue;
			}
		}
		return false;
	}

	/**
	 * Extract the text of the last assistant turn.
	 *
	 * @param array $history History.
	 * @return string
	 */
	private function get_last_assistant_text( array $history ) {
		for ( $i = count( $history ) - 1; $i >= 0; --$i ) {
			$row = isset( $history[ $i ] ) && is_array( $history[ $i ] ) ? $history[ $i ] : array();
			if ( empty( $row['role'] ) || 'assistant' !== (string) $row['role'] ) {
				continue;
			}
			if ( isset( $row['content'] ) && is_string( $row['content'] ) ) {
				return $row['content'];
			}
			if ( isset( $row['content'] ) && is_array( $row['content'] ) ) {
				$parts = array();
				foreach ( $row['content'] as $b ) {
					if ( is_array( $b ) && isset( $b['text'] ) && is_string( $b['text'] ) ) {
						$parts[] = $b['text'];
					}
				}
				return implode( ' ', $parts );
			}
			return '';
		}
		return '';
	}

	/**
	 * Text normalization for fuzzy comparisons.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private function normalize_text( $s ) {
		return self::normalize_text_static( $s );
	}

	/**
	 * Normalize text for fuzzy comparisons (static helper).
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function normalize_text_static( $s ) {
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
		$s = preg_replace( '/[^\p{L}\p{N}\s_-]+/u', ' ', $s );
		$s = preg_replace( '/\s+/u', ' ', (string) $s );
		return trim( (string) $s );
	}
}
