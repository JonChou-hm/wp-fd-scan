<?php
namespace ProdScribe_AI\API;

use ProdScribe_AI\AI\Client;
use ProdScribe_AI\AI\PromptBuilder;
use ProdScribe_AI\WooCommerce\ProductData;
use ProdScribe_AI\Helpers\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GenerateController
 *
 * Handles AJAX requests for generation.
 */
class GenerateController {
	/**
	 * Init API. 
	 */
	public function init() {
		add_action( 'wp_ajax_prodscribe_ai_generate_description', [ $this, 'handle_generate_request' ] );
	}
	/**
	 * Handle AJAX request.
	 */
	public function handle_generate_request() {
		check_ajax_referer( 'prodscribe_ai_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( [ 'message' => 'Permission denied.' ] );
		}
		$product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
		if ( ! $product_id ) {
			wp_send_json_error( [ 'message' => 'Invalid Product ID.' ] );
		}
		// Get Product Data.
		$wc_data = new ProductData();
		$data    = $wc_data->get_product_data( $product_id );
		// Context and Template from request
		$template    = isset( $_POST['template'] ) ? sanitize_textarea_field( wp_unslash( $_POST['template'] ) ) : '';
		$extra       = isset( $_POST['extra_points'] ) ? sanitize_textarea_field( wp_unslash( $_POST['extra_points'] ) ) : '';
		$collection  = isset( $_POST['collection_context'] ) && is_array( $_POST['collection_context'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['collection_context'] ) ) : [];
		// Build Prompt.
		$builder = new PromptBuilder();
		$prompt  = $builder->build_prompt( $data, $template, $collection, $extra );
		// Call AI.
		$client    = new Client();
		$image_url = isset( $data['image_url'] ) ? $data['image_url'] : '';
		$response  = $client->generate( $prompt, $image_url );
		if ( is_wp_error( $response ) ) {
			Logger::log( $response->get_error_message(), 'error' );
			wp_send_json_error( [ 'message' => $response->get_error_message() ] );
		}

		// Increment Trial Count if applicable.
		$api_key = get_option( 'prodscribe_ai_api_key', '' );
		if ( empty( $api_key ) ) {
			$trial_count = (int) get_option( 'prodscribe_ai_trial_count', 0 );
			update_option( 'prodscribe_ai_trial_count', $trial_count + 1 );
		}

		// Save to product if requested (Bulk Mode).
		if ( isset( $_POST['save_result'] ) && 'true' === $_POST['save_result'] ) {
			$update_id = wp_update_post( [
				'ID'           => $product_id,
				'post_content' => $response,
			] );
			if ( is_wp_error( $update_id ) ) {
				wp_send_json_error( [ 'message' => 'Failed to save description.' ] );
			}
		}
		wp_send_json_success( [ 
			'description' => $response,
			'trial_count' => (int) get_option( 'prodscribe_ai_trial_count', 0 ),
			'is_trial'    => empty( $api_key ),
		] );
	}
}
