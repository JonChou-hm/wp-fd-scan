<?php

namespace Heureka\Settings;

use Heureka\Enums\DeliveryMethods;
use Heureka\Abstracts\AbstractSettings;
use Heureka\Feed\FeedCategories;
use Heureka\PostTypes\ProductPostType;
use Heureka\Repositories\SettingsRepository;
use HeurekaDeps\Wpify\CustomFields\CustomFields;

class ProductSettings extends AbstractSettings {

	private $feed_categories;

	public function __construct( CustomFields $wcf, SettingsRepository $settings_repository, FeedCategories $feed_categories ) {
		parent::__construct( $wcf, $settings_repository );
		$this->feed_categories = $feed_categories;
	}

	public function setup() {
		if ( ! $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_FEEDS ) ) {
			return;
		}

		add_action( 'woocommerce_product_after_variable_attributes', [ $this, 'add_custom_variations_fields' ], 10, 3 );
		add_action( 'woocommerce_save_product_variation', [ $this, 'save_custom_variation_fields' ], 10, 2 );
		add_action( 'init', array( $this, 'register_settings' ) );
	}

	public function register_settings() {
		$this->wcf->create_product_options(
			array(
				'tab'      => array(
					'id'       => 'heureka',
					'label'    => __( 'Heureka', 'heureka' ),
					'priority' => 100,
					'class'    => array(),
				),
				'meta_key' => '_heureka_feed',
				'items'    => array(
					array(
						'id'          => 'exclude',
						'label'       => __( 'Exclude from feed', 'heureka' ),
						'description' => __( 'Check for exclude this product from feed.', 'heureka' ),
						'type'        => 'toggle',
					),
					array(
						'id'          => 'bazaar',
						'label'       => __( 'Bazaar item', 'heureka' ),
						'description' => __( 'Mark this item as second-hand (adds the `bazaar="1"` attribute to SHOPITEM in the Heureka feed).', 'heureka' ),
						'type'        => 'toggle',
						'default'     => false,
					),
					array(
						'id'          => 'id',
						'label'       => __( 'Custom feed ID', 'heureka' ),
						'description' => __( 'Overwrite ITEM_ID. Product ID or custom field from Global Feed settings is used as default.', 'heureka' ),
						'type'        => 'text',
					),
					array(
						'id'          => 'name',
						'label'       => __( 'Product name', 'heureka' ),
						'description' => __( 'Overwrite default product name (used as <PRODUCTNAME>).', 'heureka' ),
						'type'        => 'text',
					),
					array(
						'id'          => 'title_suffix',
						'label'       => __( 'Product title suffix', 'heureka' ),
						'description' => __( 'Optional additional info appended to the product name in the <PRODUCT> tag (e.g. "osobní odběr v Praze"). Joined with " - " separator. Per Heureka spec: PRODUCT = PRODUCTNAME + distribution info.', 'heureka' ),
						'type'        => 'text',
					),
					array(
						'id'          => 'ean',
						'label'       => __( 'EAN', 'heureka' ),
						'description' => __( 'Set or overwrite global EAN code from custom field.', 'heureka' ),
						'type'        => 'text',
					),
					array(
						'id'          => 'brand',
						'label'       => __( 'Brand', 'heureka' ),
						'description' => __( 'Overwrite global brand settings from Feed settings', 'heureka' ),
						'type'        => 'text',
					),
					array(
						'id'      => 'category_cs',
						'type'    => 'select',
						'label'   => __( 'Category CZ', 'heureka' ),
						'options' => function ( $args ) {
							return $this->feed_categories->get_options( $args );
						},
						'async'   => true,
					),
					array(
						'id'      => 'category_sk',
						'type'    => 'select',
						'label'   => __( 'Category SK', 'heureka' ),
						'options' => function ( $args ) {
							return $this->feed_categories->get_options( $args, 'sk' );
						},
						'async'   => true,
					),
					array(
						'id'          => 'delivery_methods',
						'type'        => 'multi_group',
						'label'       => __( 'Delivery methods', 'heureka' ),
						'description' => __( 'Overwrite global delivery methods settings', 'heureka' ),
						'min'         => 0,
						'buttons'     => array(
							'add'    => __( 'Add method', 'heureka' ),
						),
						'default'     => [],
						'items'       => array(
							array(
								'id'          => 'method',
								'type'        => 'select',
								'options'     => DeliveryMethods::get(),
								'label'       => __( 'Delivery method', 'heureka' ),
								'description' => __( 'Select delivery method', 'heureka' ),
							),
							array(
								'id'          => 'price',
								'type'        => 'text',
								'label'       => __( 'Price', 'heureka' ),
								'description' => __( 'Enter price for delivery.', 'heureka' ),
							),
							array(
								'id'          => 'price_cod',
								'type'        => 'text',
								'label'       => __( 'Price COD', 'heureka' ),
								'description' => __( 'Enter price for delivery with COD.', 'heureka' ),
							),
						),
					),
					array(
						'id'      => 'main_image',
						'label'   => __( 'Main image', 'heureka' ),
						'type'    => 'attachment',
						'default' => 0,
					),
					array(
						'id'      => 'alternative_images',
						'label'   => __( 'Alternative images', 'heureka' ),
						'type'    => 'multi_attachment',
						'default' => [],
					),
					array(
						'id'    => 'video_url',
						'type'  => 'url',
						'label' => __( 'Video URL', 'heureka' ),
					),
					array(
						'id'          => 'description',
						'type'        => 'textarea',
						'label'       => __( 'Description', 'heureka' ),
						'description' => __( 'Overwrite default product description.', 'heureka' ),
					),
					array(
						'id'          => 'product_number',
						'type'        => 'text',
						'label'       => __( 'Product number', 'heureka' ),
						'description' => __( 'Set product number for PRODUCTNO parameter.', 'heureka' ),
					),
					array(
						'id'          => 'isbn',
						'type'        => 'text',
						'label'       => __( 'ISBN', 'heureka' ),
						'description' => __( 'An alphanumeric code designed to uniquely identify book editions.', 'heureka' ),
					),
					array(
						'id'          => 'heureka_cpc',
						'type'        => 'text',
						'label'       => __( 'Heureka CPC', 'heureka' ),
						'description' => __( 'Maximum price per click (bid). Use comma as decimal separator. Max: 1 000 Kč (CZ) / 50 € (SK). Leave empty to skip bidding — do not enter 0.', 'heureka' ),
					),
					array(
						'id'      => 'params',
						'type'    => 'multi_group',
						'label'   => __( 'Params', 'heureka' ),
						'default' => array(),
						'buttons' => array(
							'add'    => __( 'Add parameter', 'heureka' ),
						),
						'items'   => array(
							array(
								'id'      => 'name',
								'type'    => 'text',
								'label'   => __( 'Name', 'heureka' ),
								'default' => '',
							),
							array(
								'id'      => 'value',
								'type'    => 'text',
								'label'   => __( 'Value', 'heureka' ),
								'default' => '',
							)
						)
					),
					array(
						'id'    => 'gift',
						'type'  => 'text',
						'label' => __( 'Gift', 'heureka' ),
					),
					array(
						'id'      => 'extended_warranty',
						'type'    => 'group',
						'label'   => __( 'Extended_warranty', 'heureka' ),
						'default' => array(),
						'items'   => array(
							array(
								'id'          => 'months',
								'type'        => 'number',
								'label'       => __( 'Months', 'heureka' ),
								'description' => __( 'Length of warranty in number of months.', 'heureka' ),
							),
							array(
								'id'          => 'title',
								'type'        => 'text',
								'label'       => __( 'Title', 'heureka' ),
								'description' => __( 'The maximum length of the caption is 128 characters.', 'heureka' ),
								'default'     => '',
							),
						)
					),
					array(
						'id'      => 'accessory',
						'type'    => 'multi_group',
						'label'   => __( 'Accessory', 'heureka' ),
						'default' => array(),
						'buttons' => array(
							'add'    => __( 'Add accessory', 'heureka' ),
						),
						'items'   => array(
							array(
								'id'        => 'product_id',
								'type'      => 'post',
								'label'     => __( 'Product', 'heureka' ),
								'post_type' => ProductPostType::KEY,
								'default'   => 0,
							),
						)
					),
					array(
						'id'          => 'special_services',
						'type'        => 'multi_group',
						'label'       => __( 'Special services', 'heureka' ),
						'description' => __( 'Heureka XML feed will use only max. five services.', 'heureka' ),
						'default'     => array(),
						'buttons'     => array(
							'add'    => __( 'Add service', 'heureka' ),
						),
						'items'       => array(
							array(
								'id'          => 'title',
								'type'        => 'text',
								'label'       => __( 'Title', 'heureka' ),
								'description' => __( 'For example: free service, take out to the floor, etc.', 'heureka' ),
								'default'     => '',
							),
						)
					),
					array(
						'id'      => 'voucher',
						'type'    => 'group',
						'label'   => __( 'Sales voucher', 'heureka' ),
						'default' => array(),
						'items'   => array(
							array(
								'id'      => 'code',
								'type'    => 'text',
								'label'   => __( 'Code', 'heureka' ),
								'default' => ''
							),
							array(
								'id'      => 'discount',
								'type'    => 'number',
								'label'   => __( 'Discount in %', 'heureka' ),
								'default' => 0
							),
							array(
								'id'      => 'description',
								'type'    => 'text',
								'label'   => __( 'Description', 'heureka' ),
								'default' => '',
							),
						),
					),
				),
			)
		);
	}

	public function add_custom_variations_fields( $loop, $variation_data, $variation ) {
		echo '<div class="options_group heureka-feed">';
		echo '<hr><h3>' . __( 'Heureka', 'heureka' ) . '</h3>';

		woocommerce_wp_text_input(
			array(
				'id'            => '_heureka_product_id[' . $variation->ID . ']',
				'label'         => __( 'Custom feed ID', 'heureka' ),
				'description'   => __( 'Overwrite ITEM_ID. Product ID or custom field from Global Feed settings is used as default.', 'heureka' ),
				'desc_tip'      => true,
				'value'         => get_post_meta( $variation->ID, '_heureka_product_id', true ),
				'wrapper_class' => 'form-row form-row-first',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'            => '_heureka_product_ean[' . $variation->ID . ']',
				'label'         => __( 'EAN', 'heureka' ),
				'description'   => __( 'Set or overwrite global EAN code from custom field.', 'heureka' ),
				'desc_tip'      => true,
				'value'         => get_post_meta( $variation->ID, '_heureka_product_ean', true ),
				'wrapper_class' => 'form-row form-row-last',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'            => '_heureka_product_name[' . $variation->ID . ']',
				'label'         => __( 'Product name', 'heureka' ),
				'description'   => __( 'Overwrite default product name', 'heureka' ),
				'desc_tip'      => true,
				'value'         => get_post_meta( $variation->ID, '_heureka_product_name', true ),
				'wrapper_class' => 'form-row form-row-full',

			)
		);
		woocommerce_wp_text_input(
			array(
				'id'            => '_heureka_title_suffix[' . $variation->ID . ']',
				'label'         => __( 'Product title suffix', 'heureka' ),
				'description'   => __( 'Optional additional info appended to the product name in the <PRODUCT> tag (e.g. "osobní odběr v Praze"). Joined with " - " separator.', 'heureka' ),
				'desc_tip'      => true,
				'value'         => get_post_meta( $variation->ID, '_heureka_title_suffix', true ),
				'wrapper_class' => 'form-row form-row-full',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'            => '_heureka_product_number[' . $variation->ID . ']',
				'label'         => __( 'Product number', 'heureka' ),
				'description'   => __( 'Set product number for PRODUCTNO parameter.', 'heureka' ),
				'desc_tip'      => true,
				'value'         => get_post_meta( $variation->ID, '_heureka_product_number', true ),
				'wrapper_class' => 'form-row form-row-full',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'            => '_heureka_product_isbn[' . $variation->ID . ']',
				'label'         => __( 'ISBN', 'heureka' ),
				'description'   => __( 'ISBN-10 or ISBN-13 for this variation.', 'heureka' ),
				'desc_tip'      => true,
				'value'         => get_post_meta( $variation->ID, '_heureka_product_isbn', true ),
				'wrapper_class' => 'form-row form-row-first',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'            => '_heureka_product_delivery[' . $variation->ID . ']',
				'label'         => __( 'Delivery time', 'heureka' ),
				'description'   => __( 'Delivery days when in stock (overrides global setting).', 'heureka' ),
				'desc_tip'      => true,
				'type'          => 'number',
				'value'         => get_post_meta( $variation->ID, '_heureka_product_delivery', true ),
				'wrapper_class' => 'form-row form-row-last',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'            => '_heureka_product_delivery_out_of_stock[' . $variation->ID . ']',
				'label'         => __( 'Delivery time (out of stock)', 'heureka' ),
				'description'   => __( 'Delivery days when out of stock (overrides global setting).', 'heureka' ),
				'desc_tip'      => true,
				'type'          => 'number',
				'value'         => get_post_meta( $variation->ID, '_heureka_product_delivery_out_of_stock', true ),
				'wrapper_class' => 'form-row form-row-full',
			)
		);
		echo '</div>';
	}

	function save_custom_variation_fields( $post_id ) {
		if ( ! current_user_can( 'edit_products' ) ) {
			return;
		}

		$fields = array(
			'_heureka_product_id',
			'_heureka_product_ean',
			'_heureka_product_name',
			'_heureka_title_suffix',
			'_heureka_product_number',
			'_heureka_product_isbn',
			'_heureka_product_delivery',
			'_heureka_product_delivery_out_of_stock',
		);

		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ][ $post_id ] ) ) {
				update_post_meta( $post_id, $field, sanitize_text_field( $_POST[ $field ][ $post_id ] ) );
			}
		}
	}
}
