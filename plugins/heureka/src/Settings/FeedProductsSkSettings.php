<?php

namespace Heureka\Settings;

use Heureka\Enums\DeliveryMethods;
use Heureka\Settings;

class FeedProductsSkSettings extends FeedProductsCzSettings {


	public function setup() {
		add_action( 'init', array( $this, 'register_settings' ) );
		add_filter( 'pre_update_option_' . Settings::SECTION_FEED_PRODUCTS_SK, array( $this, 'apply_bulk_mapping' ), 10, 3 );
	}

	protected function get_category_key_prefix(): string {
		return 'category_sk_';
	}

	public function register_settings() {
		if ( ! $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_FEEDS ) ) {
			return [];
		}

		$load = ( ! empty( $_GET['section'] ) && $_GET['section'] === Settings::SECTION_FEED_PRODUCTS_SK ) || ( wp_is_json_request() && strpos( $_SERVER['REQUEST_URI'], 'wcf' ) !== false );

		if ( ! $load ) {
			$items = [];
		} else {
			$description     = __( 'Downloads the latest Heureka SK category tree. Run after Heureka announces changes or when new categories are missing.', 'heureka' );
			$last_update     = $this->feed_categories->get_last_update_time( 'sk' );
			if ( $last_update ) {
				$description .= ' ' . sprintf(
					/* translators: %s: formatted date and time of the last category update */
					__( 'Last update: %s', 'heureka' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_update )
				);
			}

			$items = array();

			$feed_language_field = $this->get_feed_language_field();
			if ( null !== $feed_language_field ) {
				$items[] = $feed_language_field;
			}

			$items[] = array(
				'id'          => 'update_categories_sk',
				'type'        => 'button',
				'title'       => __( 'Update Heureka SK categories', 'heureka' ),
				'description' => $description,
				'url'         => add_query_arg(
					array(
						'action'        => 'heureka-update-categories',
						'lang'          => 'sk',
						'heureka_nonce' => wp_create_nonce( 'heureka-update-categories' ),
					),
					admin_url()
				),
				'target'      => '_self',
			);

			$categories = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
				)
			);

			if ( ! is_wp_error( $categories ) ) {
				foreach ( $categories as $category ) {
					$items[] = array(
						'id'          => 'category_sk_' . $category->term_id,
						'label'       => sprintf( __( 'Heureka shopping category for %s', 'heureka' ), $category->name ),
						'description' => sprintf( __( 'Category full path: %s', 'heureka' ), $this->get_category_full_path( $category ) ),
						'type'        => 'select',
						'options'     => function ( $args ) {
							return $this->feed_categories->get_options( $args, 'sk' );
						},
						'list_id'     => 'heureka_sk_category_list',
						'async'       => true,
						'async_params' => array(
							'tab'       => 'heureka',
							'section'   => Settings::SECTION_FEED_PRODUCTS_SK,
						),
					);
				}
			}

			$items = array_merge(
				$items,
				$this->get_bulk_edit_fields( Settings::SECTION_FEED_PRODUCTS_SK, 'heureka_sk_bulk_list', 'sk' )
			);

			$items = array_merge( $items, array(
				array(
					'id'    => 'delivery_methods_title',
					'type'  => 'title',
					'title' => __( 'Delivery methods', 'heureka' ),
					'description'  => __( 'Select the delivery methods and prices', 'heureka' ),
				),
				array(
					'id'      => 'delivery_methods',
					'type'    => 'multi_group',
					'label'   => __( 'Delivery methods', 'heureka' ),
					'min'     => 0,
					'buttons' => array(
						'add'    => __( 'Add method', 'heureka' ),
					),
					'items'   => array(
						array(
							'id'      => 'method',
							'type'    => 'select',
							'options' => DeliveryMethods::sk(),
							'label'   => __( 'Delivery method', 'heureka' ),
							'description'    => __( 'Select delivery method', 'heureka' ),
						),
						array(
							'id'    => 'price',
							'type'  => 'text',
							'label' => __( 'Price', 'heureka' ),
							'description'  => __( 'Enter price for delivery.', 'heureka' ),
						),
						array(
							'id'    => 'price_cod',
							'type'  => 'text',
							'label' => __( 'Price COD', 'heureka' ),
							'description'  => __( 'Enter price for delivery with COD.', 'heureka' ),
						),
					),
				),
			) );
		}

		$this->create_woocommerce_settings(
			array(
				'section_id'  => Settings::SECTION_FEED_PRODUCTS_SK,
				'label'       => __( 'Product feed SK settings', 'heureka' ),
				'title'       => __( 'Map SK categories', 'heureka' ),
				'description' => __( 'Map WooCommerce categories to Heureka SK categories', 'heureka' ),
				'items'       => $items,
			)
		);
	}
}
