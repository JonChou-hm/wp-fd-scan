<?php
/**
 * Default Featured Image module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\FeaturedImage;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides a sitewide fallback featured image for public post types that
 * support thumbnails but don't have one set. Free scope is limited to
 * Posts and Pages by default; the eligible-post-type list itself is
 * discovered dynamically and filterable so Pro/Woo can widen it (e.g. to
 * WooCommerce Products) without touching this file.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'featured_image';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_tab(
			'media',
			__( 'Media', 'all-in-one-utilities' ),
			__( 'Settings related to images and attachments.', 'all-in-one-utilities' ),
			30
		);

		$settings->add_section(
			'media',
			'default_featured_image',
			__( 'Default Featured Image', 'all-in-one-utilities' ),
			__( 'Show a fallback featured image for content that does not have one set.', 'all-in-one-utilities' ),
			10
		);

		$settings->add_field(
			'media',
			'default_featured_image',
			new Field(
				'enabled',
				__( 'Enable Default Featured Image', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Use a fallback image when a post has none', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Default Featured Image', 'all-in-one-utilities' ),
					__( 'Applies a sitewide fallback thumbnail wherever a supported post has no featured image set.', 'all-in-one-utilities' ),
					__( 'The fallback never overwrites a real featured image; it only fills in visually when a post would otherwise have none.', 'all-in-one-utilities' )
				),
				10
			)
		);

		$settings->add_field(
			'media',
			'default_featured_image',
			new Field(
				'image_id',
				__( 'Fallback image', 'all-in-one-utilities' ),
				'media',
				0,
				array( 'depends_on' => 'enabled' ),
				null, // sanitize.
				new Doc(
					__( 'Fallback image', 'all-in-one-utilities' ),
					__( 'The image used whenever a supported post type has no featured image.', 'all-in-one-utilities' )
				),
				20
			)
		);

		$settings->add_field(
			'media',
			'default_featured_image',
			new Field(
				'post_types',
				__( 'Apply to', 'all-in-one-utilities' ),
				'post_types',
				array( 'post', 'page' ),
				// Worked out when the field is shown, not now: modules boot at
				// `init` priority 0, before most custom post types (and
				// WooCommerce Products) are registered.
				array(
					'choices'    => static function (): array {
						return PostTypes::eligible();
					},
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Supported content types', 'all-in-one-utilities' ),
					__( 'Only public post types that support featured images are shown here.', 'all-in-one-utilities' ),
					__( 'Additional post types (e.g. WooCommerce Products) can be unlocked by the Pro add-on.', 'all-in-one-utilities' )
				),
				30
			)
		);

		if ( $settings->get_value( 'media', 'default_featured_image', 'enabled', 0 ) ) {
			( new Feature() )->register();
		}
	}
}
