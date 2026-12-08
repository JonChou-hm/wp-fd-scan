<?php
/**
 * Disable Comments module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DisableComments;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Performance → Comments: switch comments off across the site
 * (see `Feature`), optionally keeping them on some content types, such as
 * WooCommerce product reviews.
 */
final class Module implements ModuleInterface {

	public const SECTION = 'comments';

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'disable_comments';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_section(
			'performance',
			self::SECTION,
			__( 'Comments', 'all-in-one-utilities' ),
			__( 'For sites that don\'t use comments: switch them off everywhere instead of on each post.', 'all-in-one-utilities' ),
			45
		);

		$fields = array(
			new Field(
				'disable',
				__( 'Disable comments', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Turn off comments and pingbacks across the whole site', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Disable comments globally', 'all-in-one-utilities' ),
					__( 'Closes comments and pingbacks on all content, removes the Comments menu, toolbar item, dashboard widget, comment feeds, and the comments REST API, and refuses new comments however they\'re sent.', 'all-in-one-utilities' ),
					__( 'Nothing is deleted: switch this off and comments come back as they were. To remove stored comments, use Tools → Database Cleanup.', 'all-in-one-utilities' )
				),
				10
			),
			new Field(
				'hide_existing',
				__( 'Existing comments', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Hide comments already posted', 'all-in-one-utilities' ),
					'depends_on'   => 'disable',
				),
				null, // sanitize.
				null, // doc.
				20
			),
			new Field(
				'except',
				__( 'Keep comments on', 'all-in-one-utilities' ),
				'checklist',
				array( 'product' ),
				array(
					'choices'     => static function (): array {
						return Feature::post_type_choices();
					},
					'description' => __( 'For example, WooCommerce product reviews are comments on Products.', 'all-in-one-utilities' ),
					'depends_on'  => 'disable',
				),
				null, // sanitize.
				null, // doc.
				30
			),
		);

		foreach ( $fields as $field ) {
			$settings->add_field( 'performance', self::SECTION, $field );
		}

		( new Feature() )->register();
	}
}
