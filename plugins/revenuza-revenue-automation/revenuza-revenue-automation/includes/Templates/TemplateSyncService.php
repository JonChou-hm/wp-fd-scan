<?php
/**
 * Template synchronization service.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Templates;

use Revenuza\RevenueAutomation\API\APIResponse;
use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\API\WhatsAppClientFactory;
use Revenuza\RevenueAutomation\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Class TemplateSyncService
 */
final class TemplateSyncService {

	/**
	 * Template repository.
	 *
	 * @var TemplateRepository
	 */
	private TemplateRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param TemplateRepository|null $repository Template repository.
	 */
	public function __construct( ?TemplateRepository $repository = null ) {
		$this->repository = $repository ?? new TemplateRepository();
	}

	/**
	 * Refresh templates from the active API mode.
	 *
	 * @return APIResponse
	 */
	public function refresh_templates(): APIResponse {
		if ( WhatsAppAuth::is_test_mode() ) {
			return $this->seed_mock_templates();
		}

		$client = WhatsAppClientFactory::create();

		if ( null === $client ) {
			return APIResponse::failure(
				__( 'WhatsApp is not configured. Save your connection settings first.', 'revenuza-revenue-automation' )
			);
		}

		$response = $client->get_templates();

		if ( ! $response->success ) {
			return $response;
		}

		$templates   = $response->data['data'] ?? array();
		$synced      = 0;
		$synced_keys = array();
		$waba_id     = WhatsAppAuth::get_waba_id();

		foreach ( $templates as $template ) {
			if ( ! is_array( $template ) ) {
				continue;
			}

			$raw_components = is_array( $template['components'] ?? null ) ? $template['components'] : array();
			$name           = (string) ( $template['name'] ?? '' );
			$language       = (string) ( $template['language'] ?? '' );
			$status         = strtolower( (string) ( $template['status'] ?? 'draft' ) );

			$this->repository->upsert(
				array(
					'waba_id'       => $waba_id,
					'template_name' => $name,
					'language'      => $language,
					'category'      => (string) ( $template['category'] ?? '' ),
					'status'        => $status,
					'variables'     => $this->extract_variables_from_components( $raw_components ),
					'components'    => $this->extract_components_from_payload( $raw_components ),
				)
			);
			$synced_keys[] = $name . '|' . $language;
			$synced_keys[] = $name;
			++$synced;
		}

		$this->repository->delete_missing_templates( $waba_id, $synced_keys );

		Logger::log( 'info', 'WhatsApp templates synchronized.', array( 'count' => $synced, 'waba_id' => $waba_id ) );

		return APIResponse::success(
			array(
				'message' => sprintf(
					/* translators: %d: number of templates synced */
					__( 'Templates synchronized successfully. %d templates available.', 'revenuza-revenue-automation' ),
					$synced
				),
				'count'   => $synced,
			)
		);
	}

	/**
	 * Seed mock templates for Developer/Test Mode.
	 *
	 * @return APIResponse
	 */
	public function seed_mock_templates(): APIResponse {
		$waba_id        = WhatsAppAuth::get_waba_id();
		$mock_templates = array(
			array(
				'waba_id'       => $waba_id,
				'template_name' => 'order_confirmation_v1',
				'language'      => 'en_US',
				'category'      => 'UTILITY',
				'status'        => 'approved',
				'variables'     => array( '1', '2', '3' ),
				'components'    => array(
					array(
						'type' => 'BODY',
						'text' => 'Hi {{1}}, your order {{2}} has been confirmed. Total {{3}}.',
					),
				),
			),
			array(
				'waba_id'       => $waba_id,
				'template_name' => 'order_confirmation',
				'language'      => 'en_US',
				'category'      => 'UTILITY',
				'status'        => 'approved',
				'variables'     => array( 'customer_name', 'order_number', 'order_total', 'store_name' ),
				'components'    => array(
					array(
						'type' => 'BODY',
						'text' => 'Hi {{customer_name}}, order {{order_number}} of {{order_total}} is confirmed for {{store_name}}.',
					),
				),
			),
			array(
				'waba_id'       => $waba_id,
				'template_name' => 'order_processing',
				'language'      => 'en_US',
				'category'      => 'UTILITY',
				'status'        => 'approved',
				'variables'     => array( '1', 'customer_name', 'order_number', 'order_status', 'store_name' ),
				'components'    => array(
					array(
						'type'   => 'HEADER',
						'format' => 'TEXT',
						'text'   => 'Update for {{1}}',
					),
					array(
						'type' => 'BODY',
						'text' => 'Hi {{1}}, order {{2}} is {{3}} from {{4}}.',
					),
				),
			),
			array(
				'waba_id'       => $waba_id,
				'template_name' => 'order_completed',
				'language'      => 'en_US',
				'category'      => 'UTILITY',
				'status'        => 'approved',
				'variables'     => array( 'customer_name', 'order_number', 'order_total', 'order_url' ),
			),
			array(
				'waba_id'       => $waba_id,
				'template_name' => 'hello_world',
				'language'      => 'en_US',
				'category'      => 'UTILITY',
				'status'        => 'approved',
				'variables'     => array(),
				'components'    => array(
					array(
						'type' => 'BODY',
						'text' => 'Welcome and hello world!',
					),
				),
			),
			array(
				'waba_id'       => $waba_id,
				'template_name' => 'cart_recovery_reminder',
				'language'      => 'en_US',
				'category'      => 'UTILITY',
				'status'        => 'approved',
				'variables'     => array( 'customer_name', 'cart_total', 'cart_url', 'store_name' ),
			),
			array(
				'waba_id'       => $waba_id,
				'template_name' => 'cart_recovery_discount',
				'language'      => 'en_US',
				'category'      => 'MARKETING',
				'status'        => 'approved',
				'variables'     => array( 'customer_name', 'cart_total', 'cart_url', 'store_name' ),
			),
			array(
				'waba_id'       => $waba_id,
				'template_name' => 'mock_fail',
				'language'      => 'en_US',
				'category'      => 'UTILITY',
				'status'        => 'approved',
				'variables'     => array( 'customer_name', 'order_number' ),
			),
		);

		foreach ( $mock_templates as $template ) {
			$this->repository->upsert( $template );
		}

		Logger::log( 'info', 'Mock WhatsApp templates seeded.', array( 'count' => count( $mock_templates ) ) );

		return APIResponse::success(
			array(
				'message' => __( 'Mock templates loaded for Developer/Test Mode. These are not Meta-approved templates.', 'revenuza-revenue-automation' ),
				'count'   => count( $mock_templates ),
				'mock'    => true,
			)
		);
	}

	/**
	 * Extract body & header variable placeholders from Meta template components.
	 *
	 * @param array<int, mixed> $components Template components.
	 * @return array<int, string>
	 */
	private function extract_variables_from_components( array $components ): array {
		$variables = array();

		foreach ( $components as $component ) {
			if ( ! is_array( $component ) ) {
				continue;
			}

			$text = (string) ( $component['text'] ?? '' );

			if ( preg_match_all( '/{{\s*([a-z0-9_]+)\s*}}/i', $text, $matches ) ) {
				foreach ( $matches[1] as $match ) {
					$variables[] = sanitize_key( (string) $match );
				}
			}
		}

		return array_values( array_unique( $variables ) );
	}

	/**
	 * Extract component definitions from Meta template components payload.
	 *
	 * @param array<int, mixed> $components Template components.
	 * @return array<string, mixed>
	 */
	private function extract_components_from_payload( array $components ): array {
		$extracted = array();

		foreach ( $components as $component ) {
			if ( ! is_array( $component ) ) {
				continue;
			}

			$type = strtoupper( (string) ( $component['type'] ?? '' ) );

			if ( 'HEADER' === $type ) {
				$format    = strtoupper( (string) ( $component['format'] ?? 'TEXT' ) );
				$text      = (string) ( $component['text'] ?? '' );
				$comp_vars = array();
				if ( preg_match_all( '/{{\s*([a-z0-9_]+)\s*}}/i', $text, $matches ) ) {
					foreach ( $matches[1] as $match ) {
						$comp_vars[] = sanitize_key( (string) $match );
					}
				}
				$extracted['HEADER'] = array(
					'type'      => 'HEADER',
					'format'    => $format,
					'text'      => $text,
					'variables' => $comp_vars,
				);
			} elseif ( 'BODY' === $type ) {
				$text      = (string) ( $component['text'] ?? '' );
				$comp_vars = array();
				if ( preg_match_all( '/{{\s*([a-z0-9_]+)\s*}}/i', $text, $matches ) ) {
					foreach ( $matches[1] as $match ) {
						$comp_vars[] = sanitize_key( (string) $match );
					}
				}
				$extracted['BODY'] = array(
					'type'      => 'BODY',
					'text'      => $text,
					'variables' => $comp_vars,
				);
			} elseif ( 'BUTTONS' === $type ) {
				$raw_buttons    = is_array( $component['buttons'] ?? null ) ? $component['buttons'] : array();
				$parsed_buttons = array();

				foreach ( $raw_buttons as $btn_idx => $btn ) {
					if ( ! is_array( $btn ) ) {
						continue;
					}
					$btn_type = strtoupper( (string) ( $btn['type'] ?? '' ) );
					$url      = (string) ( $btn['url'] ?? '' );
					$text     = (string) ( $btn['text'] ?? '' );
					$has_var  = (bool) preg_match( '/{{\s*([a-z0-9_]+)\s*}}/i', $url );

					$parsed_buttons[] = array(
						'index'      => (int) $btn_idx,
						'type'       => $btn_type,
						'text'       => $text,
						'url'        => $url,
						'is_dynamic' => $has_var,
					);
				}

				$extracted['BUTTONS'] = array(
					'type'    => 'BUTTONS',
					'buttons' => $parsed_buttons,
				);
			}
		}

		return $extracted;
	}
}
