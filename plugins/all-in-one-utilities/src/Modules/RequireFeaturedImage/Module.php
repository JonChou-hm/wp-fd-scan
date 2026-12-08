<?php
/**
 * Require Featured Image module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\RequireFeaturedImage;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\FeaturedImage\PostTypes;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after installing and reading the source of Require Featured Image
 * (https://wordpress.org/plugins/require-featured-image/) at the user's
 * request -- its readme documents no Pro/paid tier, so this is a Free-only
 * module. Blocks publishing a post (of a configured post type) that has no
 * featured image, or one smaller than a configured minimum size.
 *
 * Adds its own "Require Featured Image" section to the existing Settings →
 * Media tab (owned by the Default Featured Image module, whose
 * `PostTypes::eligible()` helper this reuses) -- this module must
 * therefore boot after that one; see `ModuleManager::built_in_modules()`.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'require_featured_image';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$this->register_settings( aiou()->settings() );

		( new Feature() )->register();
	}

	/**
	 * Register the "Require Featured Image" section.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$settings->add_section(
			'media',
			'require_featured_image',
			__( 'Require Featured Image', 'all-in-one-utilities' ),
			__( 'Block publishing for post types that don\'t have a featured image set (or one smaller than a configured minimum size). Only applies going forward -- content that already existed before this was turned on is never retroactively blocked.', 'all-in-one-utilities' ),
			30
		);

		$settings->add_field(
			'media',
			'require_featured_image',
			new Field(
				'enabled',
				__( 'Require featured image', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Block publishing without a qualifying featured image', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);

		$settings->add_field(
			'media',
			'require_featured_image',
			new Field(
				'post_types',
				__( 'Apply to', 'all-in-one-utilities' ),
				'post_types',
				array( 'post' ),
				array(
					'choices'    => static function (): array {
						return PostTypes::eligible();
					},
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Supported content types', 'all-in-one-utilities' ),
					__( 'Only public post types that support featured images are shown here.', 'all-in-one-utilities' )
				),
				20
			)
		);

		$settings->add_field(
			'media',
			'require_featured_image',
			new Field(
				'min_width',
				__( 'Minimum width (px)', 'all-in-one-utilities' ),
				'number',
				0,
				array(
					'depends_on' => 'enabled',
					'min'        => 0,
				),
				null, // sanitize.
				new Doc(
					__( 'Minimum size', 'all-in-one-utilities' ),
					__( 'Leave both dimensions at 0 to accept a featured image of any size -- a featured image is still required either way.', 'all-in-one-utilities' )
				),
				30
			)
		);

		$settings->add_field(
			'media',
			'require_featured_image',
			new Field(
				'min_height',
				__( 'Minimum height (px)', 'all-in-one-utilities' ),
				'number',
				0,
				array(
					'depends_on' => 'enabled',
					'min'        => 0,
				),
				null, // sanitize.
				null, // doc.
				40
			)
		);
	}
}
