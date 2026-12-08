<?php

namespace Heureka\Abstracts;

use Heureka\Repositories\SettingsRepository;
use HeurekaDeps\Wpify\CustomFields\CustomFields;
use parallel\Events\Event\Type;
use WP_Term;

abstract class AbstractSettings {

	public $wcf;
	public $settings_repository;

	public function __construct( CustomFields $wcf, SettingsRepository $settings_repository ) {
		$this->wcf                 = $wcf;
		$this->settings_repository = $settings_repository;
		$this->setup();
	}

	abstract public function setup();

	/**
	 * Create WooCommerce settings section under the Heureka tab.
	 *
	 * Adds a title item at the top of the items array using the provided title/description.
	 *
	 * @param array $args {
	 *     @type string $section_id   Required. WooCommerce settings section ID.
	 *     @type string $label        Optional. Section label. Defaults to section_id.
	 *     @type string $title        Optional. Title item label. Defaults to label.
	 *     @type string $description  Optional. Title item description.
	 *     @type array  $items        Required. List of setting items.
	 * }
	 */
	public function create_woocommerce_settings( array $args ): void {
		$section_id  = $args['section_id'] ?? '';
		$label       = $args['label'] ?? $section_id;
		$title       = $args['title'] ?? $label;
		$description = $args['description'] ?? '';
		$items       = $args['items'] ?? array();

		if ( empty( $section_id ) ) {
			return;
		}

		$this->wcf->create_woocommerce_settings(
			array(
				'id'          => $section_id,
				'tab'         => array(
					'id'    => 'heureka',
					'label' => __( 'Heureka', 'heureka' ),
				),
				'section'     => array(
					'id'    => $section_id,
					'label' => $label,
				),
				'option_name' => $section_id,
				'items'       => array_merge(
					array(
						array(
							'type'        => 'title',
							'title'       => $title,
							'description' => $description,
						),
					),
					$items,
				),
			)
		);
	}

	/**
	 * Get category full path.
	 *
	 * @param WP_Term $category Category.
	 *
	 * @return string
	 */
	public function get_category_full_path( WP_Term $category ): string {
		$path   = $this->get_category_parent_path( $category->parent );
		$path[] = $category->name;

		return implode( ' -> ', $path );
	}

	/**
	 * Get category parent path.
	 *
	 * @param int $parent_id Parent category ID.
	 *
	 * @return array
	 */
	private function get_category_parent_path( int $parent_id ): array {
		$path = array();
		if ( 0 !== $parent_id ) {
			$parent_category = get_term( $parent_id, 'product_cat' );

			if ( 0 !== $parent_category->parent ) {
				$path = array_merge( $this->get_category_parent_path( $parent_category->parent ), $path );

			}
			$path[] = $parent_category->name;
		}

		return $path;
	}

}
