<?php

namespace Heureka\Settings;

use Heureka\Abstracts\AbstractSettings;
use Heureka\Enums\DeliveryMethods;
use Heureka\Feed\FeedCategories;
use Heureka\Integrations\MultilingualSupport;
use Heureka\Repositories\SettingsRepository;
use Heureka\Settings;
use HeurekaDeps\Wpify\CustomFields\CustomFields;

class FeedProductsCzSettings extends AbstractSettings {

	protected $feed_categories;
	protected MultilingualSupport $multilingual;

	public function __construct(
		CustomFields $wcf,
		SettingsRepository $settings_repository,
		FeedCategories $feed_categories,
		MultilingualSupport $multilingual
	) {
		parent::__construct( $wcf, $settings_repository );
		$this->feed_categories = $feed_categories;
		$this->multilingual    = $multilingual;
	}

	/**
	 * Return feed_language select field config, or null when no multilingual plugin is active.
	 *
	 * @return array|null
	 */
	protected function get_feed_language_field(): ?array {
		if ( ! $this->multilingual->is_active() ) {
			return null;
		}

		$options = $this->multilingual->get_available_languages();
		array_unshift(
			$options,
			array( 'value' => '', 'label' => __( '— No language filter —', 'heureka' ) )
		);

		return array(
			'id'          => 'feed_language',
			'type'        => 'select',
			'label'       => __( 'Feed language', 'heureka' ),
			'description' => __( 'Generate the feed from products in this language only. Leave empty to include all products regardless of language.', 'heureka' ),
			'options'     => $options,
			'default'     => '',
		);
	}

	public function setup() {
		add_action( 'init', array( $this, 'register_settings' ) );
		add_filter( 'pre_update_option_' . Settings::SECTION_FEED_PRODUCTS_CZ, array( $this, 'apply_bulk_mapping' ), 10, 3 );
	}

	/**
	 * Bulk edit group — lets admin map N WooCommerce categories to a single Heureka category
	 * by filling two fields and hitting "Save changes" (the regular WC submit button).
	 *
	 * @param string $async_section Settings section for async loader endpoint (SECTION_FEED_PRODUCTS_*).
	 * @param string $list_id       Unique datalist id for async Heureka select.
	 *
	 * @return array<int, array>
	 */
	protected function get_bulk_edit_fields( string $async_section, string $list_id, string $lang = 'cs' ): array {
		return array(
			array(
				'id'          => 'bulk_edit_title',
				'type'        => 'title',
				'title'       => __( 'Bulk edit mapping', 'heureka' ),
				'description' => __( 'Fill both fields below and click "Save changes" — the selected Heureka category will be applied to all selected WooCommerce categories. Fields reset after save.', 'heureka' ),
			),
			array(
				'id'           => 'bulk_heureka_category',
				'type'         => 'select',
				'label'        => __( 'Heureka category', 'heureka' ),
				'options'      => function ( $args ) use ( $lang ) {
					return $this->feed_categories->get_options( $args, $lang );
				},
				'list_id'      => $list_id,
				'async'        => true,
				'async_params' => array(
					'tab'     => 'heureka',
					'section' => $async_section,
				),
				'default'      => '',
			),
			array(
				'id'      => 'bulk_wc_categories',
				'type'    => 'multi_select',
				'label'   => __( 'WooCommerce categories to map', 'heureka' ),
				'options' => $this->get_wc_categories_options(),
				'default' => array(),
			),
			array(
				'id'          => 'bulk_include_subcategories',
				'type'        => 'toggle',
				'label'       => __( 'Include subcategories', 'heureka' ),
				'description' => __( 'Apply the Heureka category to all descendants of the selected WooCommerce categories as well.', 'heureka' ),
				'default'     => false,
			),
		);
	}

	/**
	 * Server-side list of WC product_cat terms for the bulk multi-select.
	 *
	 * @return array<int, array{label: string, value: string}>
	 */
	protected function get_wc_categories_options(): array {
		$categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		if ( is_wp_error( $categories ) ) {
			return array();
		}

		$options = array();
		foreach ( $categories as $category ) {
			$options[] = array(
				'label' => $this->get_category_full_path( $category ),
				'value' => (string) $category->term_id,
			);
		}

		return $options;
	}

	/**
	 * Filter hooked on pre_update_option_{section}. Applies bulk mapping during settings save.
	 *
	 * After applying, the bulk fields themselves are reset so they render empty on the next view.
	 *
	 * @param mixed  $new_value
	 * @param mixed  $old_value
	 * @param string $option
	 * @return mixed
	 */
	public function apply_bulk_mapping( $new_value, $old_value, $option ) {
		if ( ! is_array( $new_value ) ) {
			return $new_value;
		}

		$heureka_category     = (string) ( $new_value['bulk_heureka_category'] ?? '' );
		$wc_category_ids      = array_filter( array_map( 'intval', (array) ( $new_value['bulk_wc_categories'] ?? array() ) ) );
		$include_subcategories = ! empty( $new_value['bulk_include_subcategories'] );

		// Always reset bulk fields so the UI shows a clean state after save.
		$new_value['bulk_heureka_category']      = '';
		$new_value['bulk_wc_categories']         = array();
		$new_value['bulk_include_subcategories'] = false;

		if ( '' === $heureka_category || empty( $wc_category_ids ) ) {
			return $new_value;
		}

		if ( $include_subcategories ) {
			$expanded = $wc_category_ids;
			foreach ( $wc_category_ids as $parent_id ) {
				$children = get_term_children( $parent_id, 'product_cat' );
				if ( ! is_wp_error( $children ) && is_array( $children ) ) {
					$expanded = array_merge( $expanded, array_map( 'intval', $children ) );
				}
			}
			$wc_category_ids = array_values( array_unique( $expanded ) );
		}

		$prefix = $this->get_category_key_prefix();
		foreach ( $wc_category_ids as $term_id ) {
			$new_value[ $prefix . $term_id ] = $heureka_category;
		}

		return $new_value;
	}

	/**
	 * Meta key prefix used for per-WC-category mappings (overridden in SK).
	 */
	protected function get_category_key_prefix(): string {
		return 'category_';
	}

	public function register_settings() {
		if ( ! $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_FEEDS ) ) {
			return [];
		}

		$load = ( ! empty( $_GET['section'] ) && $_GET['section'] === Settings::SECTION_FEED_PRODUCTS_CZ ) || ( wp_is_json_request() && strpos( $_SERVER['REQUEST_URI'], 'wcf' ) !== false );

		if ( ! $load ) {
			$items = [];
		} else {
			$description     = __( 'Downloads the latest Heureka CZ category tree. Run after Heureka announces changes or when new categories are missing.', 'heureka' );
			$last_update     = $this->feed_categories->get_last_update_time( 'cs' );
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
				'id'          => 'update_categories_cz',
				'type'        => 'button',
				'title'       => __( 'Update Heureka CZ categories', 'heureka' ),
				'description' => $description,
				'url'         => add_query_arg(
					array(
						'action'        => 'heureka-update-categories',
						'lang'          => 'cs',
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
						'id'          => 'category_' . $category->term_id,
						'label'       => sprintf( __( 'Heureka shopping category for %s', 'heureka' ), $category->name ),
						'description' => sprintf( __( 'Category full path: %s', 'heureka' ), $this->get_category_full_path( $category ) ),
						'type'        => 'select',
						'options'     => function ( $args ) {
							return $this->feed_categories->get_options( $args );
						},
						'list_id'     => 'heureka_cz_category_list',
						'async'       => true,
						'async_params' => array(
							'tab'       => 'heureka',
							'section'   => Settings::SECTION_FEED_PRODUCTS_CZ,
						),
					);
				}
			}

			$items = array_merge(
				$items,
				$this->get_bulk_edit_fields( Settings::SECTION_FEED_PRODUCTS_CZ, 'heureka_cz_bulk_list' )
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
							'options' => DeliveryMethods::cz(),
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
				'section_id'  => Settings::SECTION_FEED_PRODUCTS_CZ,
				'label'       => __( 'Product feed CZ settings', 'heureka' ),
				'title'       => __( 'Map categories', 'heureka' ),
				'description' => __( 'Map WooCommerce categories to Heureka categories', 'heureka' ),
				'items'       => $items,
			)
		);
	}

}
