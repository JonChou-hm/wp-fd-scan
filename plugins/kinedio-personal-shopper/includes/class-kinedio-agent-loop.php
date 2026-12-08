<?php
/**
 * Agent loop: Anthropic ↔ tool execution.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Agent_Loop
 */
class Kinedio_Agent_Loop {

	/**
	 * Reply-language resolution for the current turn (set once per run()).
	 *
	 * @var array{policy:string,reply_locale:string,client_locale_hint:string,store_locale:string}|null
	 */
	private $reply_language_resolved = null;

	/**
	 * Run until end_turn or iteration cap.
	 *
	 * @param string                    $user_message User message.
	 * @param array                     $history      History {role, content}[].
	 * @param Kinedio_Agent_Context     $context      Context.
	 * @param Kinedio_Turn_Emitter|null $emitter      Optional progress emitter.
	 * @return array|\WP_Error Key terminated_by: model_end_turn, model_max_tokens, model_stop_other,
	 *                          finalize_shop_reply, wall_clock, max_iterations, unknown (in addition to final_text, context, …).
	 */
	public function run( $user_message, array $history, Kinedio_Agent_Context $context, ?Kinedio_Turn_Emitter $emitter = null ) {
		if ( null === $emitter ) {
			$emitter = new Kinedio_Turn_Emitter_Noop();
		}
		$history = $this->sanitize_client_history_for_turn( $history );
		$context->set_turn_input( $user_message, $history );

		$this->reply_language_resolved = Kinedio_Response_Language::resolve();

		$client   = new Kinedio_Anthropic_Client();
		$policy   = new Kinedio_Tool_Policy();
		$registry = new Kinedio_Tool_Registry( $context );
		$tools    = $registry->get_definitions();

		$model = Kinedio_Model_Tiers::get_selected_model_id();
		$max_i = (int) get_option( 'kinedio_max_iterations', 8 );
		$max_i = max( 1, min( 12, $max_i ) );

		$messages   = $this->normalize_history( $history );
		$messages[] = array(
			'role'    => 'user',
			'content' => $this->format_user_message_for_model( $user_message ),
		);

		$iter         = 0;
		$tool_trace   = array();
		$api_calls_ms = array();
		$final_text   = '';
		$usage_total  = self::init_usage_totals();
		$max_tokens   = (int) apply_filters( 'kinedio_max_tokens', 4096 );
		$max_tokens   = max( 256, min( 8192, $max_tokens ) );

		$loop_t0       = microtime( true );
		$budget_sec    = Kinedio_Turn_Time_Budget::get_wall_clock_budget();
		$terminated_by = null;

		while ( $iter < $max_i ) {
			if ( ( microtime( true ) - $loop_t0 ) >= $budget_sec ) {
				$terminated_by = 'wall_clock';
				if ( '' === trim( $final_text ) ) {
					$final_text = __( 'This request is taking too long. Try a shorter question or try again shortly.', 'kinedio-personal-shopper' );
				}
				break;
			}

			$iteration = $iter + 1;
			$emitter->emit(
				'thinking',
				array(
					'i'  => $iteration,
					'ts' => time(),
				)
			);

			$system  = $this->build_system_blocks( $context );
			$payload = array(
				'model'       => $model,
				'max_tokens'  => $max_tokens,
				'system'      => $system,
				'messages'    => $messages,
				'tools'       => $tools,
				'tool_choice' => array( 'type' => 'auto' ),
			);

			if ( Kinedio_Turn_Time_Budget::is_exhausted_for_http() ) {
				return Kinedio_Turn_Time_Budget::exhausted_error();
			}

			$api_t0         = microtime( true );
			$data           = $client->messages( $payload );
			$api_calls_ms[] = (int) round( ( microtime( true ) - $api_t0 ) * 1000 );
			if ( is_wp_error( $data ) ) {
				return $data;
			}

			if ( isset( $data['usage'] ) && is_array( $data['usage'] ) ) {
				self::merge_usage_totals( $usage_total, $data['usage'] );
			}

			$stop    = isset( $data['stop_reason'] ) ? (string) $data['stop_reason'] : '';
			$content = isset( $data['content'] ) && is_array( $data['content'] ) ? $data['content'] : array();

			$messages[] = array(
				'role'    => 'assistant',
				'content' => $content,
			);

			$text_part = $this->extract_text_blocks( $content );
			if ( '' !== $text_part ) {
				$final_text = $text_part;
			}

			$tool_uses = $this->extract_tool_uses( $content );
			if ( empty( $tool_uses ) ) {
				if ( 'end_turn' === $stop || 'stop_sequence' === $stop || '' === $stop ) {
					$terminated_by = 'model_end_turn';
					break;
				}
				if ( 'max_tokens' === $stop ) {
					$terminated_by = 'model_max_tokens';
					break;
				}
				$terminated_by = 'model_stop_other';
				break;
			}

			$result_blocks             = array();
			$turn_finished_by_finalize = false;
			foreach ( $tool_uses as $tu ) {
				$name  = isset( $tu['name'] ) ? (string) $tu['name'] : '';
				$tid   = isset( $tu['id'] ) ? (string) $tu['id'] : '';
				$input = isset( $tu['input'] ) && is_array( $tu['input'] ) ? $tu['input'] : array();

				$allow = $policy->allow_tool( $name );
				if ( is_wp_error( $allow ) ) {
					$emitter->emit(
						'tool',
						array(
							'step' => sanitize_key( $name ),
							'i'    => $iteration,
							'ts'   => time(),
						)
					);
					$payload_err     = array(
						'ok'    => false,
						'error' => $allow->get_error_message(),
					);
					$result_blocks[] = array(
						'type'        => 'tool_result',
						'tool_use_id' => $tid,
						'content'     => wp_json_encode( $payload_err ),
					);
					$tool_trace[]    = array(
						'tool'  => $name,
						'input' => $input,
						'error' => $allow->get_error_code(),
					);
					$emitter->emit( 'tool_done', Kinedio_Turn_Progress::tool_done_data( $name, $iteration, $payload_err ) );
					continue;
				}

				$emitter->emit(
					'tool',
					array(
						'step' => sanitize_key( $name ),
						'i'    => $iteration,
						'ts'   => time(),
					)
				);

				$tool_t0 = microtime( true );
				$out     = $registry->run( $name, $input );
				$tool_ms = (int) round( ( microtime( true ) - $tool_t0 ) * 1000 );
				if ( is_wp_error( $out ) ) {
					$payload_err  = array(
						'ok'    => false,
						'error' => $out->get_error_message(),
					);
					$wrapped      = $payload_err;
					$tool_trace[] = array(
						'tool'        => $name,
						'input'       => $input,
						'error'       => $out->get_error_code(),
						'duration_ms' => $tool_ms,
					);
				} else {
					$wrapped      = $out;
					$tool_trace[] = array(
						'tool'        => $name,
						'input'       => $input,
						'result'      => $out,
						'duration_ms' => $tool_ms,
					);
					if ( 'finalize_shop_reply' === $name && is_array( $out ) && ! empty( $out['ok'] ) ) {
						$turn_finished_by_finalize = true;
					}
				}
				$emitter->emit( 'tool_done', Kinedio_Turn_Progress::tool_done_data( $name, $iteration, $wrapped ) );
				$result_blocks[] = array(
					'type'        => 'tool_result',
					'tool_use_id' => $tid,
					'content'     => wp_json_encode( $wrapped ),
				);
			}

			if ( ! empty( $result_blocks ) ) {
				$messages[] = array(
					'role'    => 'user',
					'content' => $result_blocks,
				);
			}

			++$iter;
			if ( $turn_finished_by_finalize ) {
				$terminated_by = 'finalize_shop_reply';
				break;
			}
		}

		if ( null === $terminated_by ) {
			$terminated_by = ( $iter >= $max_i ) ? 'max_iterations' : 'unknown';
		}

		if ( is_array( $context->finalize_reply ) && isset( $context->finalize_reply['text'] ) ) {
			$ft = trim( (string) $context->finalize_reply['text'] );
			if ( '' !== $ft ) {
				$final_text = $context->finalize_reply['text'];
			}
		}

		if ( '' === trim( $final_text ) ) {
			$final_text = __( 'I was unable to complete the reply. Please try again with a more specific request.', 'kinedio-personal-shopper' );
		}

		$context->refresh_clear_cart_confirmation_pending( $tool_trace, $final_text );
		$context->refresh_add_to_cart_confirmation_pending( $tool_trace, $final_text );

		return array(
			'final_text'     => $final_text,
			'context'        => $context,
			'iterations'     => $iter,
			'tool_trace'     => $tool_trace,
			'api_calls_ms'   => $api_calls_ms,
			'usage'          => $usage_total,
			'terminated_by'  => $terminated_by,
			'reply_language' => is_array( $this->reply_language_resolved ) ? $this->reply_language_resolved : array(),
		);
	}

	/**
	 * Cumulative usage structure (sum of Anthropic responses in the turn).
	 *
	 * @return array<string,int>
	 */
	private static function init_usage_totals() {
		return array(
			'input_tokens'                => 0,
			'output_tokens'               => 0,
			'cache_read_input_tokens'     => 0,
			'cache_creation_input_tokens' => 0,
		);
	}

	/**
	 * Sum usage counters into a mutable total.
	 *
	 * @param array<string,int>   $totals Cumulative totals (by reference).
	 * @param array<string,mixed> $row  Values from the API response.
	 * @return void
	 */
	private static function merge_usage_totals( array &$totals, array $row ) {
		$keys = array(
			'input_tokens',
			'output_tokens',
			'cache_read_input_tokens',
			'cache_creation_input_tokens',
		);
		foreach ( $keys as $k ) {
			if ( isset( $row[ $k ] ) ) {
				$totals[ $k ] += (int) $row[ $k ];
			}
		}
	}

	/**
	 * System as Anthropic blocks: rules + taxonomy (ephemeral cache) + session (no cache).
	 *
	 * The session block must stay local-only: cart state, "recent products", etc. belong only here
	 * (never in blocks 1–2) to avoid invalidating the prompt cache. The voice profile (personal shopper)
	 * lives in the rules block alongside the system file: same option values → same cacheable prefix.
	 *
	 * @param Kinedio_Agent_Context $context Turn context.
	 * @return array
	 */
	private function build_system_blocks( Kinedio_Agent_Context $context ) {
		$path = KINEDIO_PLUGIN_DIR . 'prompts/system-agent-v1.txt';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled prompt file.
		$base = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
		$base = apply_filters( 'kinedio_system_prompt_base', $base );

		// Catalog-only mode: no purchase suggestions / add-to-cart.
		$catalog_only = (bool) get_option( 'kinedio_catalog_only_mode', false );
		if ( $catalog_only ) {
			$base .= "\n\nCATALOG_ONLY_MODE: enabled.\n";
			$base .= "- The store is configured as catalog-only (no online checkout).\n";
			$base .= "- Cart tools (get_cart, add_to_cart, resolve_variation, modify_cart_item, clear_cart) are NOT available in this mode: ignore any instruction above that references them and never attempt to call them.\n";
			$base .= "- You MUST NOT suggest buying, placing orders, adding products to cart, or checking out.\n";
			$base .= "- Provide ONLY informational guidance about products and catalog browsing (features, differences, suitability).\n";
			$base .= "- Do NOT mention stock or availability in user_visible_text (e.g. \"Available\", \"Disponibile\", in stock / out of stock) — online purchase is disabled, so stock status is not actionable for the shopper.\n";
			$base .= "- NEVER mention purchase channels, where to buy, offline sales, or \"open the product page to see where to purchase\" unless the shopper explicitly asked where/how they can buy or purchase that product. Product pages do not always list sales channels — never assume or volunteer that.\n";
			$base .= "- BROWSE_CTA (search, recommendations, \"is this in the catalog?\", product follow-ups without buy intent): close with informational options only — more detail in chat, compare titles, see more results (pagination), or open the product page for fuller product information. Do NOT tie the product page to buying or sales channels. Do NOT ask \"which product interests you\", \"which one would you like\", or other purchase-funnel narrowing questions.\n";
			$base .= "- ONLINE_CHECKOUT QUESTIONS (shopper asks whether they can buy, order, purchase, pay online, add to cart, or check out on this site): explain clearly that this site is catalog-only and does NOT sell online. Suggest contacting the store owner; if SUPPORT_CONTACT_PAGE_URL is present, include it as a markdown link. Mention FAQs only when SUPPORT_FAQ_PAGE_URL is present, with that link. Do NOT volunteer the product page as a place to find sales channels unless they also ask where/how to buy the product.\n";
			$base .= "- WHERE_TO_BUY QUESTIONS (shopper explicitly asks where they can buy/purchase a product, which store/channel sells it, or how to obtain it offline): explain that this site is catalog-only and does NOT sell online. Then you MAY: (1) suggest checking the product page in case sales-channel details are listed there — use cautious wording (\"you can check whether…\", never \"open the page to see where to buy\" as a certainty); use the card link when a product is in context, or call get_product_details and link products[].url when they name a product; (2) suggest contacting the store; if SUPPORT_CONTACT_PAGE_URL is present, include it as a markdown link; mention FAQs only when SUPPORT_FAQ_PAGE_URL is present, with that link.\n";
			$base .= "- PRODUCT NAME FOLLOW-UP: When the shopper names or points at a product already shown (exact name, \"the first/second one\", etc.), treat it as a request for more information — call get_product_details in the same turn and answer with catalog facts. Do NOT use ONLINE_CHECKOUT or WHERE_TO_BUY replies unless they explicitly ask to buy, order, add to cart, check out, or where/how to purchase.\n";
			$base .= "- Use ONLINE_CHECKOUT / WHERE_TO_BUY replies ONLY for those explicit intents, not for browsing or product-detail follow-ups.\n";
		}

		$base .= "\n\nSUPPORT_ROUTING_RULES:\n";
		$base .= "- When the shopper asks for post-sales support or general assistance (returns, shipping issues, invoice/helpdesk questions, account/order help), route them to support channels.\n";
		$base .= "- If SUPPORT_CONTACT_PAGE_URL and/or SUPPORT_FAQ_PAGE_URL are present in session context, include the available links as markdown in user_visible_text.\n";
		$base .= "- Mention FAQs only when SUPPORT_FAQ_PAGE_URL is present. If both links are missing, use a generic sentence inviting the shopper to contact the store.\n";

		// Result counts visibility: when the merchant disables numerical totals, suppress them in shopper-facing text.
		$mention_counts = (bool) get_option( 'kinedio_mention_result_counts', true );
		if ( ! $mention_counts ) {
			$base .= "\n\nRESULT_COUNTS_POLICY: hidden.\n";
			$base .= "- Do NOT expose numerical result counts to the shopper (e.g. \"47 results\", \"I found 12 products\", \"showing 3 of 47\", \"page 2 of 8\", \"the first 3 items\").\n";
			$base .= "- Do NOT mention page_size_limit, total_found, returned, or any equivalent figure from tool output in user_visible_text.\n";
			$base .= "- Phrase invitations to keep browsing qualitatively: \"want me to show more options?\", \"I can keep looking if you'd like\", \"there are other items I haven't shown yet — shall I continue?\".\n";
			$base .= "- You still rely on total_found / returned / partial_listing internally to paginate correctly with search_catalog + cursor: never claim you listed every matching product when partial_listing=yes — simply avoid stating the figures.\n";
			$base .= "- Applies to user_visible_text in finalize_shop_reply and any other text the shopper reads.\n";
		}

		if ( class_exists( 'Kinedio_Persona_Config' ) ) {
			$base .= Kinedio_Persona_Config::build_system_prompt_fragment();
		}

		$snap       = new Kinedio_Taxonomy_Snapshot();
		$snap_data  = $snap->get_data();
		$i18n       = Kinedio_I18n::provider();
		$snap_block = $i18n->format_taxonomy_snapshot_block( $snap_data );

		$lang_resolved = is_array( $this->reply_language_resolved )
			? $this->reply_language_resolved
			: Kinedio_Response_Language::resolve();

		$session     = Kinedio_Response_Language::format_session_lines( $lang_resolved );
		$support_ext = $this->format_support_links_session_extension();
		if ( '' !== $support_ext ) {
			$session .= "\n\n" . $support_ext;
		}
		$catalog_ext = $context->format_catalog_session_extension();
		if ( '' !== $catalog_ext ) {
			$session .= "\n\n" . $catalog_ext;
		}
		$products_ext = $context->format_products_context_extension();
		if ( '' !== $products_ext ) {
			$session .= "\n\n" . $products_ext;
		}
		$browse_ext = $context->format_browse_fallback_session_extension();
		if ( '' !== $browse_ext ) {
			$session .= "\n\n" . $browse_ext;
		}

		return Kinedio_Anthropic_Client::build_system_blocks( $base, $snap_block, $session );
	}

	/**
	 * Session block fragment with optional support URLs configured in admin.
	 *
	 * @return string
	 */
	private function format_support_links_session_extension() {
		$contact_url = $this->get_support_page_url_from_option( 'kinedio_support_contact_page_id' );
		$faq_url     = $this->get_support_page_url_from_option( 'kinedio_support_faq_page_id' );

		if ( '' === $contact_url && '' === $faq_url ) {
			return 'SUPPORT_LINKS: none configured.';
		}

		$lines = array( 'SUPPORT_LINKS:' );
		if ( '' !== $contact_url ) {
			$lines[] = 'SUPPORT_CONTACT_PAGE_URL: ' . $contact_url;
		}
		if ( '' !== $faq_url ) {
			$lines[] = 'SUPPORT_FAQ_PAGE_URL: ' . $faq_url;
		}

		return implode( "\n", $lines );
	}

	/**
	 * Resolve a published page permalink from a page-id option.
	 *
	 * @param string $option_name Option key.
	 * @return string
	 */
	private function get_support_page_url_from_option( $option_name ) {
		$page_id = absint( get_option( $option_name, 0 ) );
		if ( $page_id <= 0 ) {
			return '';
		}
		$page = get_post( $page_id );
		if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			return '';
		}
		$url = get_permalink( $page_id );
		return is_string( $url ) ? esc_url_raw( $url ) : '';
	}

	/**
	 * Format the current shopper message for the model (API only; browser history stays clean).
	 *
	 * Under user_message policy, prepend a short per-turn language reminder so catalog/locale
	 * context cannot override a clear message language.
	 *
	 * @param string $user_message Raw shopper message.
	 * @return string
	 */
	private function format_user_message_for_model( $user_message ) {
		$user_message = (string) $user_message;
		$policy       = is_array( $this->reply_language_resolved ) && isset( $this->reply_language_resolved['policy'] )
			? (string) $this->reply_language_resolved['policy']
			: '';

		if ( 'user_message' !== $policy ) {
			return $user_message;
		}

		$prefix = '[Reply-language reminder: write all shopper-facing text in the same natural language as the shopper message below. Do not switch to STORE_DEFAULT_LOCALE or the browser locale when that message language is clear.]';
		return $prefix . "\n\n" . $user_message;
	}

	/**
	 * Remove assistant messages that only echo API errors (avoids loops and invalid history entries).
	 *
	 * @param array $history Client history.
	 * @return array
	 */
	private function sanitize_client_history_for_turn( array $history ) {
		$out = array();
		foreach ( $history as $row ) {
			if ( ! is_array( $row ) || empty( $row['role'] ) ) {
				continue;
			}
			if ( 'assistant' === $row['role'] && isset( $row['content'] ) && is_string( $row['content'] ) ) {
				$trim = trim( $row['content'] );
				if ( '' !== $trim && preg_match( '/^messages\.\d+\.content\.\d+\.tool_use\.input:/', $trim ) ) {
					continue;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Normalize history into Anthropic messages (content strings only).
	 *
	 * @param array $history History.
	 * @return array
	 */
	private function normalize_history( array $history ) {
		$out   = array();
		$limit = (int) apply_filters( 'kinedio_history_max_messages', 20 );
		$tail  = array_slice( $history, -$limit );
		foreach ( $tail as $row ) {
			if ( empty( $row['role'] ) || ! isset( $row['content'] ) ) {
				continue;
			}
			$role = 'assistant' === $row['role'] ? 'assistant' : 'user';
			$txt  = is_string( $row['content'] ) ? $row['content'] : wp_json_encode( $row['content'] );
			$txt  = wp_strip_all_tags( $txt );
			if ( '' === trim( $txt ) ) {
				continue;
			}
			$out[] = array(
				'role'    => $role,
				'content' => $txt,
			);
		}
		return self::merge_consecutive_history_messages( $out );
	}

	/**
	 * Anthropic requires alternating user/assistant roles; merge consecutive rows (e.g. welcome + prior reply).
	 *
	 * @param array<int,array{role:string,content:string}> $messages Normalized messages.
	 * @return array<int,array{role:string,content:string}>
	 */
	private static function merge_consecutive_history_messages( array $messages ) {
		$merged = array();
		foreach ( $messages as $msg ) {
			if ( ! is_array( $msg ) || empty( $msg['role'] ) || ! isset( $msg['content'] ) ) {
				continue;
			}
			$n = count( $merged );
			if ( $n > 0 && $merged[ $n - 1 ]['role'] === $msg['role'] ) {
				$prev = trim( (string) $merged[ $n - 1 ]['content'] );
				$next = trim( (string) $msg['content'] );
				if ( '' !== $next ) {
					$merged[ $n - 1 ]['content'] = '' !== $prev ? $prev . "\n\n" . $next : $next;
				}
				continue;
			}
			$merged[] = $msg;
		}
		return $merged;
	}

	/**
	 * Extract text from blocks.
	 *
	 * @param array $blocks API content blocks.
	 * @return string
	 */
	private function extract_text_blocks( array $blocks ) {
		$parts = array();
		foreach ( $blocks as $b ) {
			if ( isset( $b['type'] ) && 'text' === $b['type'] && ! empty( $b['text'] ) ) {
				$parts[] = $b['text'];
			}
		}
		return trim( implode( "\n", $parts ) );
	}

	/**
	 * Extract tool_use blocks.
	 *
	 * @param array $blocks Blocks.
	 * @return array
	 */
	private function extract_tool_uses( array $blocks ) {
		$uses = array();
		foreach ( $blocks as $b ) {
			if ( isset( $b['type'] ) && 'tool_use' === $b['type'] && ! empty( $b['name'] ) ) {
				$uses[] = $b;
			}
		}
		return $uses;
	}
}
